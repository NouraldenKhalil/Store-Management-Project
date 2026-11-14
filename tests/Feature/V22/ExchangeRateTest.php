<?php

namespace Tests\Feature\V22;

use Tests\Feature\V13\V13TestCase;

/**
 * سعر صرف الدولار بالليرة — يُحفظ مع هوية المحل للطباعة فقط.
 */
class ExchangeRateTest extends V13TestCase
{
    public function test_it_is_null_until_set(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertOk()
            ->assertJsonPath('data.exchange_rate', null);
    }

    public function test_it_is_saved_and_read_back(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => 13250.5])
            ->assertOk()
            ->assertJsonPath('data.exchange_rate', 13250.5);

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertJsonPath('data.exchange_rate', 13250.5);
    }

    public function test_saving_other_fields_keeps_the_rate(): void
    {
        $store = $this->createStore();
        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => 13000])->assertOk();

        $this->asStore($store)->postJson('/api/account/profile', ['business_name' => 'محل'])->assertOk();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertJsonPath('data.exchange_rate', 13000);
    }

    public function test_an_empty_value_clears_it(): void
    {
        $store = $this->createStore();
        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => 13000])->assertOk();

        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => ''])->assertOk();

        $this->asStore($store)->getJson('/api/account/profile')
            ->assertJsonPath('data.exchange_rate', null);
    }

    public function test_zero_and_negative_rates_are_rejected(): void
    {
        $store = $this->createStore();

        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => 0])->assertStatus(422);
        $this->asStore($store)->postJson('/api/account/profile', ['exchange_rate' => -5])->assertStatus(422);
    }
}
