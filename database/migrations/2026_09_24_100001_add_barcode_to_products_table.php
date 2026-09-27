<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * §1.1 — باركود المنتج: نصّ قصير اختياري، فريد داخل المتجر الواحد.
 *
 * الفرادة مركّبة (store_id, barcode) لأن الرمز نفسه قد يتكرّر بين متجرين.
 * MySQL/MariaDB لا يعتبران NULL مكرّراً في فهرس الفرادة، فيبقى أي عدد من المنتجات
 * بلا باركود مسموحاً — ولهذا يُحوّل النص الفارغ إلى NULL في طلبَي المنتج (§1.2).
 *
 * idempotent: العمود والفهرس يُضافان فقط إن لم يكونا موجودين.
 */
return new class extends Migration
{
    /** @var array<int, string> أعمدة فهرس الفرادة بترتيبها */
    private const INDEX_COLUMNS = ['store_id', 'barcode'];

    private const INDEX_NAME = 'products_store_id_barcode_unique';

    /** اسم فهرس المفتاح الأجنبي على store_id كما تسمّيه لارافيل */
    private const STORE_INDEX_NAME = 'products_store_id_foreign';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'barcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('barcode', 64)->nullable()->after('image');
            });
        }

        if ($this->uniqueIndexName() === null) {
            Schema::table('products', function (Blueprint $table) {
                $table->unique(self::INDEX_COLUMNS, self::INDEX_NAME);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $indexName = $this->uniqueIndexName();

        if ($indexName !== null) {
            // InnoDB يحذف فهرس المفتاح الأجنبي (store_id) عند إضافة فهرس يبدأ بالعمود
            // نفسه، فيصبح القيد الأجنبي معتمداً على فهرس الفرادة هذا ويُرفض حذفه
            // (خطأ 1553). يُعاد فهرس store_id أولاً ليبقى القيد مغطّى.
            if (!$this->hasOtherStoreIdIndex($indexName)) {
                Schema::table('products', function (Blueprint $table) {
                    $table->index('store_id', self::STORE_INDEX_NAME);
                });
            }

            Schema::table('products', function (Blueprint $table) use ($indexName) {
                $table->dropUnique($indexName);
            });
        }

        // الحذف بعد إسقاط الفهرس: إسقاط عمود من فهرس مركّب يُعيد بناء الفهرس
        // بالأعمدة الباقية، أي UNIQUE(store_id) وحده — وهو ما يجب تفاديه.
        if (Schema::hasColumn('products', 'barcode')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('barcode');
            });
        }
    }

    /**
     * اسم فهرس الفرادة على (store_id, barcode) إن وُجد — يُبحث عنه بالأعمدة
     * لا بالاسم، حتى لو أُنشئ يدوياً باسم آخر على الإنتاج.
     */
    private function uniqueIndexName(): ?string
    {
        if (!Schema::hasColumn('products', 'barcode')) {
            return null;
        }

        foreach (Schema::getIndexes('products') as $index) {
            if ($index['unique'] && $index['columns'] === self::INDEX_COLUMNS) {
                return $index['name'];
            }
        }

        return null;
    }

    /**
     * هل يوجد فهرس آخر (غير فهرس الفرادة) يبدأ بـ store_id فيغطّي القيد الأجنبي؟
     */
    private function hasOtherStoreIdIndex(string $uniqueIndexName): bool
    {
        foreach (Schema::getIndexes('products') as $index) {
            if ($index['name'] !== $uniqueIndexName && ($index['columns'][0] ?? null) === 'store_id') {
                return true;
            }
        }

        return false;
    }
};
