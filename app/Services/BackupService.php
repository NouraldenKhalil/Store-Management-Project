<?php

namespace App\Services;

use App\Support\Tenant;
use App\Traits\ApiResponseTrait;
use App\Traits\ImageTrait;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * نسخة احتياطية كاملة لبيانات المتجر الحالي (قراءة فقط — لا يوجد استرجاع).
 *
 * الصفوف تُقرأ خاماً بـ DB::table (بلا resources ولا global scopes) فتشمل
 * المحذوف ناعماً بعمود deleted_at، والملف نسخة أمينة من الجداول.
 */
class BackupService
{
    use ApiResponseTrait;
    use ImageTrait;

    public const FORMAT_VERSION = 1;

    /**
     * أعمدة المتجر المسموح بإخراجها — قائمة بيضاء عمداً حتى لا يتسرّب أي
     * عمود سرّي (password, token_version...) يُضاف لاحقاً.
     */
    private const STORE_COLUMNS = [
        'id',
        'name',
        'email',
        'owner_name',
        'phone_number',
        'expire_date',
        'allowed_platforms',
        'business_name',
        'business_phone',
        'business_address',
        'logo',
        'exchange_rate',
        'created_at',
        'updated_at',
    ];

    public function backup()
    {
        $storeId = Tenant::id();

        $data = $this->inConsistentSnapshot(function () use ($storeId) {
            // أول قراءة داخل المعاملة — هي التي تثبّت اللقطة في InnoDB.
            $store = DB::table('stores')
                ->where('id', $storeId)
                ->first(self::STORE_COLUMNS);

            $tables = [];
            foreach ($this->tableQueries($storeId) as $table => $query) {
                $tables[$table] = $query->orderBy("{$table}.id")->get()->all();
            }

            return [$store, $tables];
        });

        [$store, $tables] = $data;

        $storePayload = (array) $store;
        $storePayload['logo'] = empty($store->logo)
            ? null
            : $this->getImageUrlFromPath($store->logo);

        return $this->sendResponse([
            'format_version' => self::FORMAT_VERSION,
            'generated_at' => Carbon::now()->format('Y-m-d H:i:s'),
            'store' => $storePayload,
            'counts' => array_map('count', $tables),
            'tables' => $tables,
        ], 'تم إنشاء النسخة الاحتياطية');
    }

    /**
     * كل جداول بيانات المتجر. الجداول الفرعية تُقيَّد عبر store_id الأب
     * (لا عبر عمودها الخاص) حتى لا يظهر سطر إلا مع فاتورته/مرتجعه.
     *
     * @return array<string, Builder>
     */
    private function tableQueries(int $storeId): array
    {
        $own = fn (string $table) => DB::table($table)->where("{$table}.store_id", $storeId);

        return [
            'categories' => $own('categories'),
            'discount_tiers' => $own('discount_tiers'),
            'discount_tier_rules' => $own('discount_tier_rules'),
            'units' => $own('units'),
            'products' => $own('products'),
            'contacts' => $own('contacts'),
            'opening_balances' => $own('opening_balances'),
            'bills' => $own('bills'),
            'bill_items' => DB::table('bill_items')->whereIn(
                'bill_items.bill_id',
                DB::table('bills')->select('id')->where('store_id', $storeId)
            ),
            'payments' => $own('payments'),
            'bill_returns' => $own('bill_returns'),
            'bill_return_items' => DB::table('bill_return_items')->whereIn(
                'bill_return_items.bill_return_id',
                DB::table('bill_returns')->select('id')->where('store_id', $storeId)
            ),
            'expenses' => $own('expenses'),
            'cash_box_closings' => $own('cash_box_closings'),
            'stock_adjustments' => $own('stock_adjustments'),
        ];
    }

    /**
     * يقرأ كل الجداول من لقطة واحدة متّسقة: فاتورة أُنشئت أثناء النسخ لا
     * تظهر بلا سطورها.
     *
     * REPEATABLE READ صراحةً للمعاملة التالية (لا نعتمد على إعداد الخادم)، ثم
     * DB::transaction؛ في InnoDB تُثبَّت اللقطة عند أول قراءة متّسقة وتُستعمل
     * لكل القراءات بعدها. لا نستعمل START TRANSACTION WITH CONSISTENT SNAPSHOT
     * خاماً لأن Laravel لا يتتبّعها (وتُنهي ضمنياً أي معاملة مفتوحة).
     * داخل معاملة قائمة (الاختبارات) لا يُسمح بتغيير العزل، فنكتفي بها.
     */
    private function inConsistentSnapshot(callable $callback): mixed
    {
        $connection = DB::connection();

        if ($connection->transactionLevel() === 0
            && in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        return $connection->transaction($callback);
    }
}
