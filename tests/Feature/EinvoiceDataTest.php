<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EinvoiceUnit;
use App\Models\Partner;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ZATCA Phase 2, step 1: buyer and seller details, and the encrypted signing unit. */
class EinvoiceDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_partner_keeps_saudi_buyer_details_and_rejects_malformed_ones(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $base = ['name' => 'Al Noor Trading', 'type' => 'customer', 'is_business' => '1', 'country' => 'sa', 'is_active' => '1'];

        $this->post('/partners', $base + ['vat_number' => '12345', 'postal_code' => '123', 'building_number' => '12'])
            ->assertSessionHasErrors(['vat_number', 'postal_code', 'building_number']);

        $this->post('/partners', $base + ['vat_number' => '399999999900003', 'street' => 'King Fahd Rd', 'building_number' => '1234',
            'district' => 'Olaya', 'city' => 'Riyadh', 'postal_code' => '12214'])->assertSessionHasNoErrors();

        $p = Partner::where('name', 'Al Noor Trading')->firstOrFail();
        $this->assertTrue($p->is_business);
        $this->assertSame('SA', $p->country);
        $this->assertSame('399999999900003', $p->vat_number);
    }

    public function test_seller_details_are_saved_on_the_company_and_validated(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $company = Company::findOrFail(Tenant::id());

        $this->put("/companies/{$company->id}/seller", ['postal_code' => '99'])->assertSessionHasErrors('postal_code');
        $this->put("/companies/{$company->id}/seller", ['crn' => '1010123456', 'street' => 'Prince Sultan Rd', 'building_number' => '4321', 'district' => 'Al Malaz', 'city' => 'Riyadh', 'postal_code' => '11564'])
            ->assertSessionHasNoErrors();

        $this->assertSame('11564', $company->fresh()->settings['seller']['postal_code']);
    }

    public function test_unit_secrets_are_encrypted_in_the_database_and_hidden_in_output(): void
    {
        $unit = EinvoiceUnit::create(['common_name' => 'ERP-1', 'serial' => '1-ERP|2-1|3-0001', 'private_key' => 'PRIVATE-KEY-TEXT', 'production_secret' => 'SECRET-TEXT']);

        $raw = DB::table('einvoice_units')->where('id', $unit->id)->first();
        $this->assertStringNotContainsString('PRIVATE-KEY-TEXT', $raw->private_key);
        $this->assertStringNotContainsString('SECRET-TEXT', $raw->production_secret);
        $this->assertSame('PRIVATE-KEY-TEXT', $unit->fresh()->private_key);
        $this->assertArrayNotHasKey('private_key', $unit->fresh()->toArray());
    }

    public function test_commercial_registration_number_has_ten_digits(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $company = Company::findOrFail(Tenant::id());

        $this->put("/companies/{$company->id}/seller", ['crn' => 'ABC123'])->assertSessionHasErrors('crn');
    }
}
