<?php

use App\Models\Hotel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);
beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')->and(config('database.connections.sqlite.database'))->toBe(':memory:');
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@ashbhub.com')->firstOrFail();
    $this->withToken($this->admin->createToken('test')->plainTextToken);
    $hotel = Hotel::factory()->create(['code' => '360-KABEZA'])->refresh();
    config(['apartment_units.property_public_id' => $hotel->public_id]);
    $this->root = '/api/v1/hotels/'.$hotel->public_id;
    $this->base = $this->root.'/reservations';
    $category = $this->postJson($this->root.'/apartment-categories', ['name' => 'Test category'])->assertCreated()->json('data.public_id');
    $this->unit = app(ApartmentUnitService::class)->create(['category_public_id' => $category, 'unit_number' => 'TEST'], $this->admin);
    $this->hotel = $hotel;
    $this->category = $category;
    $this->rate = ['scope' => 'category', 'target' => $category, 'name' => 'Test', 'currency' => 'USD', 'period' => 'nightly', 'amount' => '10.01', 'minimum_nights' => 1, 'kind' => 'base'];
    $this->rateId = $this->postJson($this->root.'/pricing-rates', $this->rate)->assertCreated()->json('data.public_id');
    $this->dates = ['start_date' => '2028-04-01', 'end_date' => '2028-04-03', 'currency' => 'USD', 'period' => 'nightly'];
    $this->payload = $this->dates + ['unit_ids' => [$this->unit->public_id], 'submission_id' => (string) Str::uuid(), 'guest_name' => 'Test guest', 'email' => 'test@example.test', 'telephone' => '12345678', 'adults' => 1, 'children' => 0, 'source' => 'direct', 'internal_notes' => 'Private'];
    $this->travelTo(CarbonImmutable::parse('2028-04-01 15:00', 'Africa/Kigali')->utc());
    $this->desk = $this->root.'/front-desk';
    $this->arrival = ['unit_id' => $this->unit->public_id, 'assignment_confirmed' => true, 'verified' => true, 'identity_type' => 'passport', 'identity_number' => 'TEST-DOC', 'keys' => 'Test key'];
    $this->out = ['confirmed' => 1, 'condition' => 'Good', 'keys_returned' => 1, 'reason' => 'Requested departure'];
    Auth::forgetGuards();
});
function deskBooking(TestCase $t, array $changes = []): string
{
    $id = $t->postJson($t->base, ['submission_id' => (string) Str::uuid()] + $changes + $t->payload)->assertCreated()->json('data.public_id');
    $t->patchJson($t->base.'/'.$id.'/confirm')->assertOk();

    return $t->desk.'/arrivals/'.$id;
}
function deskStay(TestCase $t, string $url, array $data = []): string
{
    return $t->desk.'/stays/'.$t->postJson($url, $data + $t->arrival)->assertSuccessful()->json('data.public_id');
}
it('requires authentication', function (): void {
    $this->withoutToken()->getJson($this->desk)->assertUnauthorized();
});
it('protects encrypted identity files', function (): void {
    Storage::fake('local');
    $url = deskBooking($this);
    $this->postJson($url, ['verified' => 0] + $this->arrival)->assertInvalid('verified');
    $stay = deskStay($this, $url, ['document' => UploadedFile::fake()->image('test.jpg')]);
    $this->getJson($stay)->assertJsonMissingPath('data.identity');
    $this->getJson($stay.'/identity')->assertJsonPath('data.number', 'TEST-DOC');
    $this->get($stay.'/identity/file')->assertOk();
    expect(DB::table('apartment_stays')->value('identity'))->not->toContain('TEST-DOC');
    $this->assertDatabaseHas('module_one_audits', ['action' => 'front-desk.document']);
});
it('requires cleaning and excludes duplicate arrivals and departures', function (): void {
    $url = deskBooking($this);
    $stay = deskStay($this, $url);
    $this->postJson($url, $this->arrival)->assertUnprocessable();
    $this->postJson($stay.'/checkout', $this->out)->assertOk();
    $this->postJson($stay.'/checkout', $this->out)->assertUnprocessable();
    $next = deskBooking($this);
    $this->postJson($next, $this->arrival)->assertInvalid('stay');
    $clean = $this->getJson($this->desk)->assertOk()->json('cleaning.0.id');
    $this->postJson($this->desk.'/cleaning/'.$clean, ['confirmed' => 1])->assertOk();
    deskStay($this, $next);
    expect($this->unit->refresh()->operational_status)->toBe('active');
});
it('extends transfers and records charges', function (): void {
    $other = app(ApartmentUnitService::class)->create(['category_public_id' => $this->category, 'unit_number' => 'TEST2'], $this->admin);
    $stay = deskStay($this, deskBooking($this));
    $this->postJson($stay.'/extend', ['end_date' => '2028-04-04', 'reason' => 'Request'])->assertOk()->assertJsonPath('data.extension_minor', 1001);
    $this->postJson($stay.'/transfer', ['unit_id' => $other->public_id, 'keys' => 'New', 'reason' => 'Request'])->assertOk()->assertJsonPath('data.unit_number', 'TEST2');
    $this->postJson($stay.'/guests', ['companions' => ['Fixture'], 'reason' => 'Added'])->assertOk();
    $this->postJson($stay.'/charges', ['charge_minor' => 120, 'charge_reason' => 'Fixture'])->assertOk()->assertJsonPath('data.additional_minor', 120);
    $this->getJson($stay.'/history')->assertJsonCount(5, 'data');
    $this->assertDatabaseHas('apartment_reservations', ['total_minor' => 2002, 'payment_status' => null]);
});
it('blocks overlapping extension and simultaneous occupancy after overdue departure', function (): void {
    $stay = deskStay($this, deskBooking($this));
    $next = deskBooking($this, ['start_date' => '2028-04-03', 'end_date' => '2028-04-05']);
    $this->postJson($stay.'/extend', ['end_date' => '2028-04-04', 'reason' => 'Request'])->assertUnprocessable();
    $this->travel(2)->days();
    $this->postJson($next, $this->arrival)->assertInvalid('stay');
    $this->postJson($stay.'/checkout', ['reason' => null] + $this->out)->assertInvalid('stay');
});
it('handles partial checkouts', function (): void {
    $other = app(ApartmentUnitService::class)->create(['category_public_id' => $this->category, 'unit_number' => 'TEST2'], $this->admin);
    $url = deskBooking($this, ['unit_ids' => [$this->unit->public_id, $other->public_id]]);
    $a = deskStay($this, $url);
    $b = deskStay($this, $url, ['unit_id' => $other->public_id]);
    $this->postJson($a.'/checkout', $this->out)->assertOk();
    $this->assertDatabaseHas('apartment_reservations', ['status' => 'checked_in']);
    $this->getJson($this->root.'/availability/search?'.http_build_query($this->dates))->assertJsonCount(1, 'data');
    $this->postJson($b.'/checkout', $this->out)->assertOk();
    $this->assertDatabaseHas('apartment_reservations', ['status' => 'checked_out']);
});

it('rejects closed and expired reservations', function (string $action): void {
    $url = deskBooking($this);
    $id = basename($url);
    if ($action === 'expired') {
        $this->travel(3)->days();
    } else {
        $this->patchJson($this->base.'/'.$id.'/'.$action, ['reason' => 'Fixture'])->assertOk();
    }
    $this->postJson($url, $this->arrival)->assertInvalid('stay');
    $this->assertDatabaseCount('apartment_stays', 0);
})->with(['expired', 'cancel', 'no-show']);

it('prevents a transfer into maintenance and leaves the original stay intact', function (): void {
    $other = app(ApartmentUnitService::class)->create(['category_public_id' => $this->category, 'unit_number' => 'TEST2'], $this->admin);
    $stay = deskStay($this, deskBooking($this));
    $this->postJson($this->root.'/maintenance', ['title' => 'Test', 'category' => 'Test', 'type' => 'corrective', 'priority' => 'normal', 'blocks_unit' => true, 'unit_id' => $other->public_id] + $this->dates)->assertCreated();
    $this->postJson($stay.'/transfer', ['unit_id' => $other->public_id, 'keys' => 'New', 'reason' => 'Request'])->assertUnprocessable();
    $this->getJson($stay)->assertJsonPath('data.unit_number', 'TEST');
    $this->assertDatabaseCount('unit_cleanings', 0);
    $this->assertDatabaseHas('apartment_availability_blocks', ['apartment_unit_id' => $other->id, 'status' => 'active']);
});

it('requires a separate identity grant and early arrival approval', function (): void {
    $stay = deskStay($this, deskBooking($this));
    $url = deskBooking($this, ['start_date' => '2028-04-04', 'end_date' => '2028-04-05']);
    $role = Role::where('slug', 'platform_support')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', ['front-desk.view', 'front-desk.check_in'])->pluck('id'));
    $user = User::factory()->create();
    $role->assignments()->forceCreate(['user_id' => $user->id]);
    Auth::forgetGuards();
    $this->withToken($user->createToken('desk')->plainTextToken);
    $this->getJson($stay)->assertOk()->assertJsonMissingPath('data.identity');
    $this->getJson($stay.'/identity')->assertForbidden();
    $this->getJson($stay.'/identity/file')->assertForbidden();
    $this->postJson($url, ['reason' => 'Requested'] + $this->arrival)->assertForbidden();
});
