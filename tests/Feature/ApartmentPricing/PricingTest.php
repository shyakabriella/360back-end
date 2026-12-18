<?php

use App\Models\Hotel;
use App\Models\Role;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
    $this->base = $this->root.'/pricing-rates';
    $category = $this->postJson($this->root.'/apartment-categories', ['name' => 'Test category'])->assertCreated()->json('data.public_id');
    $this->unit = app(ApartmentUnitService::class)->create(['category_public_id' => $category, 'unit_number' => 'TEST'], $this->admin);
    $this->payload = ['name' => 'Fixture', 'kind' => 'base', 'scope' => 'category', 'target' => $category, 'currency' => 'USD', 'period' => 'nightly', 'amount' => '10.05', 'minimum_nights' => 1];
    Auth::forgetGuards();
    $this->dates = ['unit_public_id' => $this->unit->public_id, 'start_date' => '2028-01-07', 'end_date' => '2028-01-09', 'currency' => 'USD', 'period' => 'nightly'];
});
function pricingQuote(TestCase $test, array $fields = []): TestResponse
{
    return $test->getJson($test->base.'/calculate?'.http_build_query($fields + $test->dates));
}
it('requires a bearer token', function (): void {
    $this->withoutToken()->getJson($this->base)->assertUnauthorized();
});
it('rejects another hotel', function (): void {
    $this->getJson('/api/v1/hotels/'.Hotel::factory()->create()->public_id.'/pricing-rates')->assertNotFound();
});
it('requires pricing permission', function (): void {
    $user = User::factory()->create();
    Role::where('slug', 'platform_support')->firstOrFail()->assignments()->forceCreate(['user_id' => $user->id]);
    $this->withToken($user->createToken('other')->plainTextToken)->getJson($this->base)->assertForbidden();
});
it('records mutations and blocks conflicting reactivation', function (): void {
    $id = $this->postJson($this->base, $this->payload)->assertSuccessful()->json('data.public_id');
    $url = $this->base.'/'.$id;
    $this->getJson($this->base)->assertOk()->assertJsonPath('data.0.amount', '10.05');
    $this->patchJson($url, ['amount' => '12.10'] + $this->payload)->assertOk();
    $this->patchJson($url.'/deactivate')->assertOk()->assertJsonPath('data.active', false);
    $this->patchJson($url.'/activate')->assertOk()->assertJsonPath('data.active', true);
    $this->patchJson($url.'/deactivate')->assertOk();
    $this->postJson($this->base, $this->payload)->assertSuccessful();
    $this->patchJson($url.'/activate')->assertInvalid('start_date');
    $this->getJson($url.'/history')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.3.before.amount', '10.05')->assertJsonPath('data.3.after.amount', '12.10');
    $this->assertDatabaseHas('module_one_audits', ['action' => 'apartment-pricing.update', 'actor_id' => $this->admin->id]);
});
it('selects rates by scope, season and weekend and applies one rounded discount', function (): void {
    foreach ([[], ['kind' => 'weekend', 'amount' => '12'], ['kind' => 'extended', 'minimum_nights' => 2, 'amount' => '20'], ['kind' => 'promotion', 'amount' => '10']] as $fields) {
        $this->postJson($this->base, $fields + $this->payload)->assertSuccessful();
    }
    pricingQuote($this)->assertOk()->assertJsonPath('data.subtotal', 2205)->assertJsonPath('data.discount', 221)->assertJsonPath('data.total', 1984);
    $this->postJson($this->base, ['kind' => 'seasonal', 'start_date' => '2028-01-08', 'end_date' => '2028-01-09', 'amount' => '15'] + $this->payload)->assertSuccessful();
    pricingQuote($this)->assertJsonPath('data.subtotal', 2505);
    $this->postJson($this->base, ['scope' => 'unit', 'target' => $this->unit->public_id, 'amount' => '11'] + $this->payload)->assertSuccessful();
    pricingQuote($this)->assertJsonPath('data.total', 1980);
    pricingQuote($this, ['currency' => 'RWF'])->assertInvalid('period');
});
it('prices whole periods in francs', function (string $period, string $end): void {
    $this->postJson($this->base, ['period' => $period, 'currency' => 'RWF', 'amount' => '101'] + $this->payload)->assertSuccessful();
    pricingQuote($this, ['currency' => 'RWF', 'period' => $period, 'end_date' => $end])->assertOk()->assertJsonPath('data.total', 101);
})->with([['weekly', '2028-01-14'], ['monthly', '2028-02-07'], ['yearly', '2029-01-07']]);
it('enforces stay length and availability', function (): void {
    $this->postJson($this->base, ['minimum_nights' => 3] + $this->payload)->assertSuccessful();
    pricingQuote($this)->assertInvalid('start_date');
    $this->postJson($this->root.'/availability/blocks', ['title' => 'Test', 'reason' => 'Test', 'block_type' => 'maintenance'] + $this->dates)->assertSuccessful();
    pricingQuote($this)->assertInvalid('unit_public_id');
});
it('validates price rules', function (array $fields, string $key): void {
    $this->postJson($this->base, $fields + $this->payload)->assertInvalid($key);
})->with([[['kind' => 'seasonal'], 'start_date'], [['currency' => 'RWF'], 'amount'], [['amount' => '1.005'], 'amount'], [['amount' => '101', 'kind' => 'promotion'], 'amount'], [['period' => 'monthly', 'kind' => 'weekend'], 'period'], [['target' => '01ma2ew079v5ehzkvw7dn97pz2'], 'target'], [['active' => true], 'active']]);

it('accepts adjacent dates but rejects overlapping edits and creates', function (): void {
    $first = ['end_date' => '2028-01-08'] + $this->payload;
    $this->postJson($this->base, $first)->assertSuccessful();
    $this->postJson($this->base, $this->payload)->assertInvalid('start_date');
    $second = ['start_date' => '2028-01-08', 'amount' => '11'] + $this->payload;
    $id = $this->postJson($this->base, $second)->assertSuccessful()->json('data.public_id');
    $this->patchJson($this->base.'/'.$id, $this->payload)->assertInvalid('start_date');
    pricingQuote($this)->assertOk()->assertJsonPath('data.total', 2105);
});
it('uses the longest qualifying extended stay without stacking', function (): void {
    $this->postJson($this->base, $this->payload)->assertSuccessful();
    foreach ([2, 3, 5] as $days) {
        $this->postJson($this->base, ['kind' => 'extended', 'minimum_nights' => $days, 'amount' => (string) $days] + $this->payload)->assertSuccessful();
    }
    pricingQuote($this, ['end_date' => '2028-01-10'])->assertOk()->assertJsonPath('data.discount', 90);
});
