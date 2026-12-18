<?php

use App\Models\Hotel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
    Auth::forgetGuards();
});
function bookStay(TestCase $test, array $changes = []): string
{
    return $test->base.'/'.$test->postJson($test->base, $changes + $test->payload)->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.payment_status', null)->json('data.public_id');
}
it('requires a bearer token', function (): void {
    $this->withoutToken()->getJson($this->base)->assertUnauthorized();
});
it('protects guest data and scopes the hotel', function (): void {
    $this->getJson('/api/v1/hotels/'.Hotel::factory()->create()->public_id.'/reservations')->assertNotFound();
    $user = User::factory()->create();
    Role::where('slug', 'platform_support')->firstOrFail()->assignments()->forceCreate(['user_id' => $user->id]);
    Auth::forgetGuards();
    $this->withToken($user->createToken('other')->plainTextToken)->getJson($this->base.'/guests')->assertForbidden();
});
it('rejects duplicates, shows holds on both calendars and releases inventory on cancellation', function (): void {
    $url = bookStay($this);
    $this->postJson($this->base, $this->payload)->assertInvalid('reservation');
    $next = ['submission_id' => (string) Str::uuid()] + $this->payload;
    $this->postJson($this->base, $next)->assertInvalid('unit_ids');
    $calendar = $this->root.'/availability/calendar?'.http_build_query($this->dates);
    $this->getJson($calendar)->assertOk()->assertJsonPath('data.0.blocks.0.block_type', 'hold')->assertJsonMissing(['guest_name' => 'Test guest']);
    $this->patchJson($url.'/confirm')->assertOk()->assertJsonPath('data.status', 'confirmed');
    $this->getJson($calendar)->assertJsonPath('data.0.blocks.0.block_type', 'reserved');
    $this->postJson($this->base, $next)->assertInvalid('unit_ids');
    $this->getJson($this->base.'/inventory?'.http_build_query($this->dates))->assertJsonCount(0, 'data');
    $this->patchJson($url.'/cancel', ['reason' => 'Change of plans'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson($calendar)->assertJsonPath('data.0.available_for_period', true);
    $this->postJson($this->base, $next)->assertCreated();
    $this->getJson($url.'/history')->assertJsonCount(3, 'data')->assertJsonPath('data.0.reason', 'Change of plans');
    $this->assertDatabaseHas('module_one_audits', ['action' => 'apartment-reservations.cancelled']);
});
it('accepts checkout-day arrivals and prevents conflicting extensions', function (): void {
    $url = bookStay($this);
    $this->patchJson($url.'/confirm')->assertOk();
    bookStay($this, ['submission_id' => (string) Str::uuid(), 'start_date' => '2028-04-03', 'end_date' => '2028-04-05']);
    $edit = $this->payload;
    unset($edit['submission_id']);
    $this->patchJson($url, ['end_date' => '2028-04-04'] + $edit)->assertInvalid('unit_ids');
    $this->getJson($url)->assertJsonPath('data.end_date', '2028-04-03');
});
it('releases stale holds immediately and audits expiration once', function (): void {
    config(['apartment_reservations.hold_minutes' => 2]);
    $url = bookStay($this);
    $this->travel(3)->minutes();
    $this->patchJson($url.'/confirm')->assertInvalid('reservation');
    bookStay($this, ['submission_id' => (string) Str::uuid()]);
    $this->artisan('reservations:expire')->assertSuccessful();
    $this->artisan('reservations:expire')->assertSuccessful();
    $this->getJson($url.'/history')->assertJsonCount(2, 'data')->assertJsonPath('data.0.action', 'expired');
});
it('prevents maintenance conflicts in both directions', function (): void {
    $job = ['title' => 'Repair', 'category' => 'Test', 'type' => 'corrective', 'priority' => 'normal', 'blocks_unit' => true, 'unit_id' => $this->unit->public_id] + $this->dates;
    $url = bookStay($this);
    $this->postJson($this->root.'/maintenance', $job)->assertInvalid('start_date');
    $this->patchJson($url.'/cancel', ['reason' => 'Test'])->assertOk();
    $this->postJson($this->root.'/maintenance', $job)->assertCreated();
    $this->postJson($this->base, ['submission_id' => (string) Str::uuid()] + $this->payload)->assertInvalid('unit_ids');
});
it('preserves confirmed snapshots on edits and prices additional nights separately', function (): void {
    $url = bookStay($this);
    $this->patchJson($url.'/confirm')->assertJsonPath('data.total_minor', 2002);
    $this->patchJson($this->root.'/pricing-rates/'.$this->rateId, ['amount' => '20.00'] + $this->rate)->assertOk();
    $guest = $this->getJson($this->base.'/guests')->assertJsonMissingPath('data.0.email')->json('data.0.public_id');
    $edit = $this->payload;
    unset($edit['submission_id']);
    $edit['guest_id'] = $guest;
    $this->patchJson($url, $edit)->assertOk()->assertJsonPath('data.total_minor', 2002);
    $this->patchJson($url, ['end_date' => '2028-04-04'] + $edit)->assertOk()->assertJsonPath('data.total_minor', 4002);
    $this->assertDatabaseCount('reservation_guests', 1);
    $this->getJson($this->base)->assertJsonMissingPath('data.0.internal_notes')->assertJsonMissingPath('data.0.guest');
    expect(DB::table('reservation_guests')->value('profile'))->not->toContain('Test guest');
});
it('supports multiple apartments and releases removed units', function (): void {
    $other = app(ApartmentUnitService::class)->create(['category_public_id' => $this->category, 'unit_number' => 'TEST2'], $this->admin);
    $url = bookStay($this, ['unit_ids' => [$other->public_id, $this->unit->public_id]]);
    $this->getJson($url)->assertJsonPath('data.total_minor', 4004);
    $edit = $this->payload;
    unset($edit['submission_id']);
    $this->patchJson($url, ['unit_ids' => [$other->public_id]] + $edit)->assertOk()->assertJsonCount(1, 'data.units');
    bookStay($this, ['submission_id' => (string) Str::uuid()]);
});
it('requires configured rates and a reason for approved overrides', function (): void {
    $this->postJson($this->base, ['currency' => 'RWF', 'override_minor' => 100, 'override_reason' => 'Reason'] + $this->payload)->assertInvalid('period');
    $this->postJson($this->base, ['override_minor' => 100] + $this->payload)->assertInvalid('override_reason');
    $this->postJson($this->base, ['override_minor' => 100, 'override_reason' => 'Approved'] + $this->payload)->assertCreated()->assertJsonPath('data.total_minor', 100)->assertJsonPath('data.calculated_minor', 2002);
    $this->assertDatabaseHas('apartment_reservations', ['approved_by' => $this->admin->id]);
});
it('applies configured seasonal rates and discounts', function (): void {
    $this->postJson($this->root.'/pricing-rates', ['kind' => 'seasonal', 'amount' => '20', 'start_date' => '2028-04-01', 'end_date' => '2028-04-02'] + $this->rate)->assertSuccessful();
    $this->postJson($this->root.'/pricing-rates', ['kind' => 'promotion', 'amount' => '10'] + $this->rate)->assertSuccessful();
    $this->postJson($this->base, $this->payload)->assertCreated()->assertJsonPath('data.total_minor', 2701);
});
it('permits no-show only for due confirmed arrivals', function (): void {
    $this->travelTo(now()->parse('2028-03-31 12:00:00'));
    $url = bookStay($this);
    $this->patchJson($url.'/confirm')->assertOk();
    $this->patchJson($url.'/no-show', ['reason' => 'Absent'])->assertInvalid('reservation');
    $this->travel(1)->day();
    $this->patchJson($url.'/no-show', ['reason' => 'Absent'])->assertOk()->assertJsonPath('data.status', 'no_show');
    bookStay($this, ['submission_id' => (string) Str::uuid()]);
});

it('denies an override from a booking creator without approval permission', function (): void {
    $role = Role::where('slug', 'platform_support')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', ['apartment-reservations.view', 'apartment-reservations.create'])->pluck('id'));
    $user = User::factory()->create();
    $role->assignments()->forceCreate(['user_id' => $user->id]);
    $this->withToken($user->createToken('booking')->plainTextToken);
    $this->postJson($this->base, ['override_minor' => 100, 'override_reason' => 'Test'] + $this->payload)->assertForbidden();
    $this->postJson($this->base, $this->payload)->assertCreated();
});
it('prices each whole rental period', function (string $period, string $end): void {
    $this->postJson($this->root.'/pricing-rates', ['period' => $period, 'amount' => '12.31'] + $this->rate)->assertSuccessful();
    $this->postJson($this->base, ['period' => $period, 'end_date' => $end] + $this->payload)->assertCreated()->assertJsonPath('data.total_minor', 1231);
})->with([['weekly', '2028-04-08'], ['monthly', '2028-05-01'], ['yearly', '2029-04-01']]);
