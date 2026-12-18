<?php

use App\Models\ApartmentStay;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);
it('serializes two competing check-ins on isolated MySQL', function (): void {
    expect(config('database.default'))->toBe('mysql')->and(DB::connection()->getDatabaseName())->toBe('reservation_concurrency_test')->and(config('database.connections.mysql.unix_socket'))->toStartWith('/tmp/360-mysql-');
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    if (! User::exists()) {
        $this->seed(DatabaseSeeder::class);
    }
    $admin = User::where('email', 'admin@ashbhub.com')->firstOrFail();
    $hotel = Hotel::where('code', '360-KABEZA')->first() ?? Hotel::factory()->create(['code' => '360-KABEZA'])->refresh();
    config(['apartment_units.property_public_id' => $hotel->public_id]);
    $token = $admin->createToken('race')->plainTextToken;
    $this->withToken($token);
    $root = '/api/v1/hotels/'.$hotel->public_id;
    $category = $this->postJson($root.'/apartment-categories', ['name' => 'Concurrency '.Str::random(8)])->assertCreated()->json('data.public_id');
    $unit = app(ApartmentUnitService::class)->create(['category_public_id' => $category, 'unit_number' => Str::random(8)], $admin);
    $this->postJson($root.'/pricing-rates', ['scope' => 'category', 'target' => $category, 'name' => 'Fixture', 'currency' => 'USD', 'period' => 'nightly', 'amount' => '10.01', 'minimum_nights' => 1, 'kind' => 'base'])->assertCreated();
    $payload = ['start_date' => now('Africa/Kigali')->toDateString(), 'end_date' => now('Africa/Kigali')->addDays(2)->toDateString(), 'currency' => 'USD', 'period' => 'nightly', 'unit_ids' => [$unit->public_id], 'guest_name' => 'Fixture', 'adults' => 1, 'children' => 0, 'source' => 'direct'];
    $id = $this->postJson($root.'/reservations', $payload + ['submission_id' => (string) Str::uuid()])->assertCreated()->json('data.public_id');
    $this->patchJson($root.'/reservations/'.$id.'/confirm')->assertOk();
    $payload = ['booking' => $id, 'unit_id' => $unit->public_id, 'assignment_confirmed' => true, 'verified' => true, 'identity_type' => 'passport', 'identity_number' => 'TEST', 'keys' => 'Test', 'reason' => 'Fixture'];
    $workers = [];
    $start = microtime(true) + 3;
    foreach ([1, 2] as $i) {
        $worker = new Process([PHP_BINARY, __DIR__.'/stay-worker.php'], base_path());
        $worker->setInput(json_encode([$hotel->public_id, $token, $payload, $start], JSON_THROW_ON_ERROR));
        $worker->start();
        $workers[] = $worker;
    }
    $codes = [];
    foreach ($workers as $worker) {
        $worker->wait();
        expect($worker->getErrorOutput())->toBe('');
        $codes[] = trim($worker->getOutput());
    }
    expect($codes)->toEqualCanonicalizing(['201', '422']);
    expect(ApartmentStay::where('active_unit_id', $unit->id)->count())->toBe(1);
});
