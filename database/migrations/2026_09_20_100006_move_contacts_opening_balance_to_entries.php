<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الرصيد السابق يصبح قيوداً منفصلة (§3.7).
 *
 * لكل جهة اتصال بـ opening_balance <> 0 يُدرج قيد في opening_balances بنفس القيمة
 * وتاريخ إنشاء جهة الاتصال. debts_value لا يُمسّ لأن المبلغ محسوب فيه أصلاً.
 * ثم يُحذف العمود contacts.opening_balance.
 *
 * idempotent: إن كان العمود محذوفاً فالهجرة تمّت؛ وإن توقّفت بعد الإدراج وقبل حذف
 * العمود، فإعادة التشغيل لا تُدرج القيد مرتين (شرط NOT EXISTS).
 */
return new class extends Migration
{
    private const NOTE = 'رصيد سابق';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('contacts', 'opening_balance')) {
            return;
        }

        // يشمل جهات الاتصال المحذوفة ناعماً (SQL خام بلا scopes)
        DB::statement('
            INSERT INTO opening_balances (contact_id, value, note, created_at, store_id)
            SELECT c.id, c.opening_balance, ?, c.created_at, c.store_id
            FROM contacts c
            WHERE c.opening_balance <> 0
              AND NOT EXISTS (
                  SELECT 1 FROM opening_balances ob
                  WHERE ob.contact_id = c.id
                    AND ob.note = ?
                    AND ob.value = c.opening_balance
                    AND ob.created_at <=> c.created_at
              )
        ', [self::NOTE, self::NOTE]);

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('opening_balance');
        });
    }

    /**
     * Reverse the migrations.
     *
     * يعيد العمود ويجمع فيه كل القيود لكل جهة اتصال، ثم يحذف القيود التي صار
     * العمود يمثّلها (كلها) حتى لا تُرحَّل مرتين إن أُعيد up().
     */
    public function down(): void
    {
        if (! Schema::hasColumn('contacts', 'opening_balance')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->double('opening_balance')->default(0)->after('type');
            });
        }

        if (! Schema::hasTable('opening_balances')) {
            return;
        }

        DB::transaction(function () {
            // إسناد (=) لا إضافة (+=): إعادة down() بعد توقّف جزئي لا تضاعف القيمة
            DB::statement('
                UPDATE contacts c
                JOIN (
                    SELECT contact_id, SUM(value) AS total
                    FROM opening_balances
                    GROUP BY contact_id
                ) ob ON ob.contact_id = c.id
                SET c.opening_balance = ob.total
            ');

            DB::table('opening_balances')->delete();
        });
    }
};
