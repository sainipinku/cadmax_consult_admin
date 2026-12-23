<?php

namespace Tests\Unit;

use App\Http\Requests\StoreVehicleRequest;
use App\Models\Vehicle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class VehicleNumberSoftDeleteReuseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('vehicle_id')->unique();
            $table->string('vehicle_type')->nullable();
            $table->string('vehicle_number')->unique();
            $table->string('vehicle_name')->nullable();
            $table->string('brand')->nullable();
            $table->string('fuel_type')->nullable();
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_soft_deleted_vehicle_number_can_be_reused_after_migration(): void
    {
        $migration = require base_path('database/migrations/2026_12_22_000001_allow_reusing_soft_deleted_vehicle_numbers.php');
        $migration->up();

        $first = Vehicle::create([
            'vehicle_type' => 'Motorcycle',
            'vehicle_number' => 'RJ60AS4213',
            'fuel_type' => 'Petrol',
            'status' => 0,
        ]);

        $first->delete();

        $request = StoreVehicleRequest::create('/super/vehicles/store', 'POST', [
            'vehicle_type' => 'Motorcycle',
            'vehicle_number' => '  RJ60AS4213  ',
            'fuel_type' => 'Petrol',
            'status' => 0,
        ]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setRouteResolver(fn () => new class {
            public function parameter($key, $default = null)
            {
                return $default;
            }
        });
        $request->validateResolved();

        $validated = $request->validated();
        $this->assertSame('RJ60AS4213', $validated['vehicle_number']);

        $second = Vehicle::create([
            'vehicle_type' => $validated['vehicle_type'],
            'vehicle_number' => $validated['vehicle_number'],
            'fuel_type' => $validated['fuel_type'],
            'status' => $validated['status'],
        ]);

        $this->assertNotEquals($first->id, $second->id);
        $this->assertSame('RJ60AS4213', $second->vehicle_number);

        // Active duplicate must still fail validation
        $duplicateValidator = Validator::make($validated, $request->rules(), $request->messages());
        $this->assertTrue($duplicateValidator->fails());
        $this->assertArrayHasKey('vehicle_number', $duplicateValidator->errors()->toArray());
    }
}
