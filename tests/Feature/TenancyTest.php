<?php

namespace Tests\Feature;

use App\Models\AccountOffer;
use App\Models\Group;
use App\Tenancy\CurrentAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_scope_shows_only_current_account_rows(): void
    {
        [$a, $groupA] = $this->readyAccount();
        [$b, $groupB] = $this->readyAccount(['name' => 'Grupo B']);

        CurrentAccount::set($a);
        $this->assertSame([$groupA->id], Group::pluck('id')->all());
        CurrentAccount::set($b);
        $this->assertSame([$groupB->id], Group::pluck('id')->all());
    }

    public function test_new_rows_get_current_account_automatically(): void
    {
        [$a] = $this->readyAccount();
        CurrentAccount::set($a);
        $g = Group::create(['name' => 'Novo', 'external_group_id' => 'x@g.us']);
        $this->assertSame($a->id, $g->account_id);
    }

    public function test_client_cannot_open_other_clients_group(): void
    {
        [$a] = $this->readyAccount();
        [, $groupB] = $this->readyAccount();

        $this->actingAs($a->owner)->get(route('app.groups.edit', $groupB->id))->assertNotFound();
        $this->actingAs($a->owner)->put(route('app.groups.update', $groupB->id), ['name' => 'hack'])->assertNotFound();
        $this->assertNotSame('hack', Group::withoutGlobalScopes()->find($groupB->id)->name);
    }

    public function test_client_cannot_touch_other_clients_offers(): void
    {
        [$a] = $this->readyAccount();
        [$b, $groupB] = $this->readyAccount();
        $product = \App\Models\Product::create(['store_id' => 1, 'external_id' => '9', 'title' => 'X', 'url' => 'https://shopee.com.br/x-i.1.9', 'current_price' => 10]);
        $offerB = AccountOffer::withoutGlobalScopes()->create(['account_id' => $b->id, 'product_id' => $product->id, 'group_id' => $groupB->id, 'status' => 'pending', 'price' => 10]);

        $this->actingAs($a->owner)->post(route('app.offers.bulk'), ['ids' => [$offerB->id], 'action' => 'approve'])->assertRedirect();
        $this->assertSame('pending', $offerB->fresh()->status);
    }


    public function test_non_admin_cannot_open_admin(): void
    {
        [$a] = $this->readyAccount();
        $this->actingAs($a->owner)->get(route('admin.dashboard'))->assertForbidden();
    }
}
