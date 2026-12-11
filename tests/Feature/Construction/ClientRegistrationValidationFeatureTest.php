<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\SuperAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClientRegistrationValidationFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdminWithCompany(): array
    {
        $suffix = Str::lower(Str::random(6));

        $company = Company::create([
            'name' => "Client Validation Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => "SA {$suffix}",
            'email' => "sa_client_{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        return [$company, $superAdmin];
    }

    public function test_store_requires_valid_10_digit_phone_and_allows_optional_fields_blank(): void
    {
        [$company, $superAdmin] = $this->createSuperAdminWithCompany();

        // Missing primary phone must fail validation
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.clients.store'), [
                'company_id' => $company->id,
                'client_type' => 'individual',
                'name' => 'No Phone Client',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('phone');

        // Partial primary phone (not 10 digits) must fail validation
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.clients.store'), [
                'company_id' => $company->id,
                'client_type' => 'individual',
                'name' => 'Short Phone Client',
                'phone' => '98765',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('phone');

        // Partial optional alternate phone must fail validation
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.clients.store'), [
                'company_id' => $company->id,
                'client_type' => 'individual',
                'name' => 'Bad Alt Phone Client',
                'phone' => '9876543210',
                'alternate_phone' => '1234',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('alternate_phone');

        // Valid 10-digit phone with all optional fields empty succeeds
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.clients.store'), [
                'company_id' => $company->id,
                'client_type' => 'individual',
                'name' => 'Valid Minimal Client',
                'phone' => '9876543210',
                'email' => null,
                'alternate_phone' => '',
                'gst_number' => '22AAAAA0000A1Z5',
                'client_address' => '',
                'status' => 'active',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('construction_clients', [
            'company_id' => $company->id,
            'name' => 'Valid Minimal Client',
            'phone' => '9876543210',
            'client_address' => null,
            'gst_number' => null,
        ]);
    }

    public function test_update_enforces_10_digit_phone_validation(): void
    {
        [$company, $superAdmin] = $this->createSuperAdminWithCompany();

        $client = Client::create([
            'company_id' => $company->id,
            'client_type' => 'company',
            'name' => 'Original Client',
            'client_code' => Client::generateUniqueClientCode(),
            'phone' => '9123456789',
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin, 'superadmin')
            ->put(route('super.construction.clients.update', $client->id), [
                'company_id' => $company->id,
                'client_type' => 'company',
                'name' => 'Updated Client',
                'phone' => '123',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('phone');
    }

    public function test_store_persists_gst_number_for_company_client(): void
    {
        [$company, $superAdmin] = $this->createSuperAdminWithCompany();

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.clients.store'), [
                'company_id' => $company->id,
                'client_type' => 'company',
                'name' => 'Company Client',
                'phone' => '9876543210',
                'gst_number' => '22AAAAA0000A1Z5',
                'status' => 'active',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('construction_clients', [
            'company_id' => $company->id,
            'name' => 'Company Client',
            'client_type' => 'company',
            'gst_number' => '22AAAAA0000A1Z5',
        ]);
    }
}
