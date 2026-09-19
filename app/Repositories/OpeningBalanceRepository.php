<?php

namespace App\Repositories;

use App\Models\Contact;
use App\Models\OpeningBalance;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * الرصيد السابق (§2.8 · §3.7): قيود مستقلة تُضاف لأي جهة اتصال بأي وقت.
 *
 * القيمة موقّعة أصلاً وفق §0.1 (موجب = له · سالب = عليه)، لذلك:
 *   الإضافة → debts_value += value
 *   الحذف   → debts_value -= value
 */
class OpeningBalanceRepository
{
    public function getAll(?int $contact_id = null)
    {
        $query = OpeningBalance::query()
            ->where('store_id', JWTAuth::user()->id);

        if (!empty($contact_id)) {
            $query->where('contact_id', $contact_id);
        }

        return $query->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();
    }

    public function create(array $data): OpeningBalance
    {
        return DB::transaction(function () use ($data) {
            $store_id = JWTAuth::user()->id;

            // قفل السطر حتى لا تضيع زيادة الرصيد مع عملية متزامنة
            $contact = Contact::query()
                ->where('store_id', $store_id)
                ->lockForUpdate()
                ->findOrFail($data['contact_id']);

            $openingBalance = OpeningBalance::create([
                'contact_id' => $contact->id,
                'value' => (float) $data['value'],
                'note' => $data['note'] ?? null,
                'created_at' => $data['created_at'],
                'store_id' => $store_id,
            ]);

            app(ContactRepository::class)->update_debts_value((float) $data['value'], $contact);

            return $openingBalance;
        });
    }

    public function delete(OpeningBalance $openingBalance)
    {
        return DB::transaction(function () use ($openingBalance) {
            // جهة الاتصال قد تكون محذوفة ناعماً — نعكس الأثر عليها مع ذلك
            $contact = Contact::withTrashed()
                ->where('store_id', $openingBalance->store_id)
                ->lockForUpdate()
                ->find($openingBalance->contact_id);

            if ($contact) {
                app(ContactRepository::class)->update_debts_value(-((float) $openingBalance->value), $contact);
            }

            return $openingBalance->delete();
        });
    }
}
