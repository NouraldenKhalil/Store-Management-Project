<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;

/**
 * نسخة احتياطية من قاعدة البيانات إلى ملف `.sql` قابل للاسترجاع.
 *
 * **بـPHP خالص لا `mysqldump`:** الاستضافات المشتركة تعطّل `shell_exec`
 * و`proc_open` غالباً، فأمرٌ يعتمد على ثنائي خارجي قد لا يعمل على الخادم
 * الذي كُتب من أجله — وأسوأ ما في نسخة احتياطية أن تكتشف عطلها يوم تحتاجها.
 *
 * **ما تحميه وما لا تحميه:** الملف يُكتب على الخادم نفسه، فيحمي من هجرة
 * خاطئة أو حذف غير مقصود أو جدول تلف. أما موت الخادم فلا يحمي منه إلا
 * نسخة خارجه — نزّل الملف دورياً أو انسخه إلى مكان آخر.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database
        {--keep=14 : عدد النسخ المحفوظة؛ الأقدم يُحذف}
        {--path= : مجلد الحفظ (الافتراضي storage/app/backups)}';

    protected $description = 'نسخة احتياطية من قاعدة البيانات إلى ملف sql';

    /** صفوف لكل عبارة INSERT — توازن بين حجم الملف وحدود الاستعلام. */
    private const ROWS_PER_INSERT = 200;

    /** صفوف تُقرأ دفعةً واحدة — جدول كبير لا يُحمَّل كاملاً في الذاكرة. */
    private const CHUNK = 500;

    public function handle(): int
    {
        $directory = $this->option('path')
            ?: storage_path('app/backups');

        File::ensureDirectoryExists($directory);

        $name = 'backup_' . now()->format('Y-m-d_His') . '.sql';
        $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;

        $handle = fopen($path, 'w');
        if ($handle === false) {
            $this->error("تعذّر الكتابة في $path");
            return self::FAILURE;
        }

        try {
            $this->write($handle);
        } catch (\Throwable $e) {
            fclose($handle);
            // ملف ناقص أسوأ من لا ملف: يبدو نسخةً صالحة وهو ليس كذلك.
            File::delete($path);
            $this->error('فشلت النسخة: ' . $e->getMessage());
            return self::FAILURE;
        }

        fclose($handle);

        $size = round(filesize($path) / 1024, 1);
        $this->info("تم حفظ النسخة: $name ({$size} KB)");

        $this->prune($directory);

        return self::SUCCESS;
    }

    /** @param resource $handle */
    private function write($handle): void
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $database = $connection->getDatabaseName();

        fwrite($handle, "-- نسخة احتياطية: $database\n");
        fwrite($handle, '-- التاريخ: ' . now()->toDateTimeString() . "\n\n");
        fwrite($handle, "SET NAMES utf8mb4;\n");
        fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        foreach ($this->tables($connection) as $table) {
            $this->line("  … $table");
            $this->writeTable($handle, $pdo, $table);
        }

        fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
    }

    /** @return array<int, string> */
    private function tables($connection): array
    {
        $names = [];
        foreach ($connection->select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $names[] = array_values((array) $row)[0];
        }
        sort($names);

        return $names;
    }

    /** @param resource $handle */
    private function writeTable($handle, PDO $pdo, string $table): void
    {
        $quoted = '`' . str_replace('`', '``', $table) . '`';

        $create = (array) DB::selectOne("SHOW CREATE TABLE $quoted");
        $createSql = $create['Create Table'] ?? array_values($create)[1] ?? null;

        fwrite($handle, "DROP TABLE IF EXISTS $quoted;\n");
        if ($createSql !== null) {
            fwrite($handle, $createSql . ";\n\n");
        }

        $offset = 0;
        $buffer = [];

        while (true) {
            $rows = DB::select("SELECT * FROM $quoted LIMIT " . self::CHUNK . " OFFSET $offset");
            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $values = array_map(
                    fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value),
                    array_values((array) $row)
                );
                $buffer[] = '(' . implode(',', $values) . ')';

                if (count($buffer) >= self::ROWS_PER_INSERT) {
                    $this->flush($handle, $quoted, $buffer);
                }
            }

            $offset += self::CHUNK;
        }

        $this->flush($handle, $quoted, $buffer);
        fwrite($handle, "\n");
    }

    /**
     * @param resource $handle
     * @param array<int, string> $buffer
     */
    private function flush($handle, string $quoted, array &$buffer): void
    {
        if ($buffer === []) {
            return;
        }

        fwrite($handle, "INSERT INTO $quoted VALUES\n" . implode(",\n", $buffer) . ";\n");
        $buffer = [];
    }

    /** يُبقي أحدث [keep] نسخة ويحذف ما قبلها — القرص المشترك محدود. */
    private function prune(string $directory): void
    {
        $keep = max(1, (int) $this->option('keep'));

        $files = collect(File::files($directory))
            ->filter(fn ($file) => str_starts_with($file->getFilename(), 'backup_'))
            ->sortByDesc(fn ($file) => $file->getFilename())
            ->values();

        $extra = $files->slice($keep);
        foreach ($extra as $file) {
            File::delete($file->getPathname());
        }

        if ($extra->isNotEmpty()) {
            $this->line('  حُذفت ' . $extra->count() . ' نسخة قديمة');
        }
    }
}
