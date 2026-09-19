<?php

namespace App\Repositories;

use App\enums\ContactType;
use App\Models\Contact;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Facades\JWTAuth;

class ContactRepository
{
    public function find(int $contact_id): Contact
    {
        return Contact::find($contact_id);
    }

    /**
     * جهة الاتصال الجديدة تبدأ دائماً بـ debts_value = 0 (§3.7).
     * توافق مع التطبيق القديم (≤1.2.1): إن أُرسل opening_balance ≠ 0 يُنشأ قيد
     * في opening_balances، والقيد نفسه هو من يطبّق الأثر على الرصيد.
     * عمود contacts.opening_balance محذوف — لا يُكتب إطلاقاً.
     */
    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $opening_balance = (float) ($data['opening_balance'] ?? 0);
            unset($data['opening_balance']);

            $data['store_id'] = JWTAuth::user()->id;
            $data['debts_value'] = 0;
            $contact = Contact::create($data);

            if ($opening_balance != 0) {
                app(OpeningBalanceRepository::class)->create([
                    'contact_id' => $contact->id,
                    'value' => $opening_balance,
                    'note' => 'رصيد سابق',
                    'created_at' => $contact->created_at->format('Y-m-d H:i:s'),
                ]);
                $contact->refresh();
            }

            return $contact;
        });
    }

    public function update(array $data, Contact $contact)
    {
        return $contact->update($data);
    }

    public function update_debts_value(float $value, Contact $contact) {
        $new_debts = $contact->debts_value + $value;
        return $contact->update(['debts_value' => $new_debts]);
    }

    public function delete(Contact $contact)
    {
        return $contact->delete();
    }

    public function getAllContacts($type)
    {
        $query = Contact::query()
            ->where('store_id', JWTAuth::user()->id);
        if ($type != null) {
            $query = $query->whereIn('type', [$type, ContactType::BOTH->value]);
        }
        return $query->orderBy('name', 'asc')->get();
    }

    public function search($type, string $keyword)
    {
        $search_fields = [
            'name',
            'store_name',
            'phone_number',
        ];

        $query = Contact::query()
            ->where('store_id', JWTAuth::user()->id);
        if ($type != null) {
            $query = $query->whereIn('type', [$type, ContactType::BOTH->value]);
        }
        return $query->whereAny($search_fields, 'like', $keyword . '%')
            ->orderBy('name', 'asc')
            ->get();
    }

    /**
     * بحث منتج عند جهة اتصال (§2.10): سطور فواتيرها ومرتجعاتها التي يطابق اسم منتجها الكلمة.
     *
     * Query Builder لا يمرّ بالـ global scopes، لذلك الفلترة بـ store_id صريحة على كل جدول.
     * المنتجات والوحدات المحذوفة ناعماً مشمولة عمداً (لا فلتر على deleted_at).
     */
    public function searchProductLines(int $contact_id, string $keyword): Collection
    {
        $store_id = JWTAuth::user()->id;
        $like = '%' . $this->escapeLike($keyword) . '%';

        $billLines = DB::table('bill_items')
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->join('products', 'products.id', '=', 'bill_items.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->where('bills.store_id', $store_id)
            ->where('bill_items.store_id', $store_id)
            ->where('products.store_id', $store_id)
            ->where('bills.contact_id', $contact_id)
            ->where('products.name', 'like', $like)
            ->select([
                DB::raw("'bill' as source"),
                'bills.id as document_id',
                'bills.type as bill_type',
                'bills.created_at as created_at',
                'products.id as product_id',
                'products.name as product_name',
                'units.name as unit_name',
                'bill_items.quantity as quantity',
                'bill_items.price as price',
                DB::raw('COALESCE(bill_items.discount, 0) as discount'),
            ]);

        $returnLines = DB::table('bill_return_items')
            ->join('bill_returns', 'bill_returns.id', '=', 'bill_return_items.bill_return_id')
            ->join('products', 'products.id', '=', 'bill_return_items.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->where('bill_returns.store_id', $store_id)
            ->where('bill_return_items.store_id', $store_id)
            ->where('products.store_id', $store_id)
            ->where('bill_returns.contact_id', $contact_id)
            ->where('products.name', 'like', $like)
            ->select([
                DB::raw("'return' as source"),
                'bill_returns.id as document_id',
                DB::raw('NULL as bill_type'),
                'bill_returns.created_at as created_at',
                'products.id as product_id',
                'products.name as product_name',
                'units.name as unit_name',
                'bill_return_items.quantity as quantity',
                'bill_return_items.price as price',
                DB::raw('0 as discount'),
            ]);

        return $billLines
            ->unionAll($returnLines)
            ->orderBy('created_at', 'desc')
            ->orderBy('document_id', 'desc')
            ->get();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
