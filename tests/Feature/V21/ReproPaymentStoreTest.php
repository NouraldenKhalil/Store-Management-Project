<?php

namespace Tests\Feature\V21;

use Tests\Feature\V13\V13TestCase;

/**
 * إعادة إنتاج فشل «إضافة دفعة» المبلَّغ عنه من التطبيق.
 *
 * الفرق الجوهري عن الاختبارات القائمة: التطبيق يرسل **multipart** لا JSON،
 * فتصل كل القيم نصوصاً ('1500.0' لا 1500.0)، ويرسل `note` معها.
 */
class ReproPaymentStoreTest extends V13TestCase
{
    private function report(string $label, $response): void
    {
        fwrite(STDERR, "\n[{$label}] status={$response->status()} body=" . $response->getContent() . "\n");
    }

    public function test_app_shaped_multipart_payload_is_accepted(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون', ['debts_value' => -500]);

        $response = $this->asStore($store)->post('/api/payment/store', [
            'contact_id' => (string) $customer->id,
            'value' => '1500.0',
            'created_at' => now()->format('Y-m-d H:i:s'),
            'direction' => 'قبض',
            'note' => 'دفعة تجريبية',
        ]);

        $this->report('multipart+note', $response);
        $response->assertStatus(201);
    }

    public function test_payload_without_note_is_accepted(): void
    {
        $store = $this->createStore();
        $customer = $this->createContact($store, 'زبون');

        $response = $this->asStore($store)->post('/api/payment/store', [
            'contact_id' => (string) $customer->id,
            'value' => '250',
            'created_at' => now()->format('Y-m-d H:i:s'),
            'direction' => 'قبض',
        ]);

        $this->report('no-note', $response);
        $response->assertStatus(201);
    }

    public function test_both_type_contact_outbound_is_accepted(): void
    {
        $store = $this->createStore();
        $contact = $this->createContact($store, 'زبون ومورد');

        $response = $this->asStore($store)->post('/api/payment/store', [
            'contact_id' => (string) $contact->id,
            'value' => '99.5',
            'created_at' => now()->format('Y-m-d H:i:s'),
            'direction' => 'دفع',
        ]);

        $this->report('both-outbound', $response);
        $response->assertStatus(201);
    }
}
