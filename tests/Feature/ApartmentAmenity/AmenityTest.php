<?php

use App\Models\Hotel;
use App\Models\Role;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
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
    $this->base = $this->root.'/amenities';
    $category = $this->postJson($this->root.'/apartment-categories', ['name' => 'Test category'])->assertCreated()->json('data.public_id');
    $this->unit = app(ApartmentUnitService::class)->create(['category_public_id' => $category, 'unit_number' => 'TEST'], $this->admin);
    $this->category = $category;
    $this->website = str_replace('/v1/', '/v1/public/', $this->base);
    $this->group = $this->postJson($this->base.'/groups', ['name' => 'Test group', 'display_order' => 0])->assertCreated()->json('data.public_id');
    $this->payload = ['name' => 'Fixture', 'icon' => 'Wifi', 'group_id' => $this->group, 'display_order' => 1, 'paid' => 0, 'published' => 1, 'featured' => 0];
    Auth::forgetGuards();
});
function amenityFixture(TestCase $test): string
{
    return $test->base.'/'.$test->postJson($test->base, $test->payload)->assertCreated()->assertJsonPath('data.active', false)->assertJsonPath('data.assignments', [])->json('data.public_id');
}
it('requires authentication', function (): void {
    $this->withoutToken()->getJson($this->base)->assertUnauthorized();
});
it('requires permission', function (): void {
    $user = User::factory()->create();
    Role::where('slug', 'platform_support')->firstOrFail()->assignments()->forceCreate(['user_id' => $user->id]);
    $this->withToken($user->createToken('other')->plainTextToken)->getJson($this->base)->assertForbidden();
});
it('isolates the property', function (): void {
    $other = Hotel::factory()->create();
    foreach (['/api/v1', '/api/v1/public'] as $prefix) {
        $this->getJson("$prefix/hotels/$other->public_id/amenities")->assertNotFound();
    }
});
it('requires activation, publication and confirmed assignment, and records history', function (): void {
    $url = amenityFixture($this);
    $this->getJson($this->base)->assertOk()->assertJsonPath('data.0.group.name', 'Test group');
    $this->patchJson($url.'/activate')->assertOk();
    $this->getJson($this->website)->assertJsonCount(0, 'data');
    $assignment = ['scope' => 'property', 'mode' => 'include'];
    $this->patchJson($url.'/assignments', $assignment)->assertInvalid('confirmed');
    foreach ([1, 2] as $i) {
        $this->patchJson($url.'/assignments', $assignment + ['confirmed' => true])->assertOk()->assertJsonCount(1, 'data.assignments');
    }
    $this->getJson($this->website)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.assignments')->assertJsonMissingPath('data.0.active');
    $this->patchJson($url, ['published' => 0] + $this->payload)->assertOk();
    $this->getJson($this->website)->assertJsonCount(0, 'data');
    $this->patchJson($url, $this->payload)->assertOk();
    $this->patchJson($url.'/deactivate')->assertOk();
    $this->getJson($this->website)->assertJsonCount(0, 'data');
    $this->getJson($url.'/history')->assertOk()->assertJsonPath('data.0.before.active', true)->assertJsonPath('data.0.after.active', false);
    $this->assertDatabaseHas('module_one_audits', ['action' => 'amenities.assign', 'actor_id' => $this->admin->id]);
});
it('inherits property and category settings with unit overrides', function (): void {
    $url = amenityFixture($this);
    $this->patchJson($url.'/activate')->assertOk();
    $public = $this->website.'?unit_public_id='.$this->unit->public_id;
    $this->getJson($public)->assertNotFound();
    $this->unit->category->forceFill(['is_published' => true, 'published_at' => now()])->save();
    foreach ([['property', 'include', 1], ['category', 'exclude', 0], ['unit', 'include', 1], ['unit', 'inherit', 0], ['category', 'include', 1], ['unit', 'exclude', 0]] as [$scope,$mode,$count]) {
        $body = compact('scope', 'mode') + ['confirmed' => true];
        if ($scope !== 'property') {
            $body['targets'] = [$scope === 'unit' ? $this->unit->public_id : $this->category];
        }
        $this->patchJson($url.'/assignments', $body)->assertOk();
        $this->getJson($public)->assertOk()->assertJsonCount($count, 'data');
    }
    $this->getJson($this->website.'?category_public_id='.$this->category)->assertJsonCount(1, 'data');
});
it('validates an entire batch before applying overrides', function (): void {
    $url = amenityFixture($this).'/assignments';
    $unit = app(ApartmentUnitService::class)->create(['category_public_id' => $this->category, 'unit_number' => 'TEST2'], $this->admin);
    $body = ['scope' => 'unit', 'confirmed' => true, 'mode' => 'include'];
    foreach ([$unit->public_id, (string) Str::ulid()] as $invalid) {
        $this->patchJson($url, $body + ['targets' => [$unit->public_id, $invalid]])->assertUnprocessable();
        $this->assertDatabaseCount('amenity_assignments', 0);
    }
    $this->patchJson($url, $body + ['targets' => [$unit->public_id, $this->unit->public_id]])->assertOk()->assertJsonCount(2, 'data.assignments');
});
it('edits categories and paid details without rounding', function (): void {
    $this->patchJson($this->base.'/groups/'.$this->group, ['name' => 'Updated', 'display_order' => 2])->assertOk();
    $this->getJson($this->base.'/'.$this->group.'/history')->assertJsonPath('data.0.before.name', 'Test group');
    $url = amenityFixture($this);
    $this->postJson($this->base, $this->payload)->assertInvalid('name');
    $this->patchJson($url, ['paid' => 1, 'price' => '1.20', 'currency' => 'USD', 'frequency' => 'per_day'] + $this->payload)->assertJsonPath('data.price', '1.20');
    $this->patchJson($url, ['paid' => 1] + $this->payload)->assertJsonPath('data.price', null);
});
it('rejects invalid input', function (array $fields, string $key): void {
    $this->postJson($this->base, $fields + $this->payload)->assertInvalid($key);
})->with([[['icon' => 'unknown'], 'icon'], [['price' => '10'], 'price'], [['paid' => 1, 'currency' => 'RWF', 'price' => '1.1'], 'price'], [['paid' => 1, 'price' => '2'], 'currency'], [['active' => 1], 'active'], [['display_order' => -1], 'display_order']]);

it('serves anonymous read-only results in display order without private identifiers', function (): void {
    foreach (['A' => 3, 'B' => 1] as $name => $order) {
        $id = $this->postJson($this->base, ['name' => $name, 'display_order' => $order] + $this->payload)->assertCreated()->json('data.public_id');
        $this->patchJson($this->base.'/'.$id.'/activate')->assertOk();
        $this->patchJson($this->base.'/'.$id.'/assignments', ['confirmed' => true, 'scope' => 'property', 'mode' => 'include'])->assertOk();
    }
    Auth::forgetGuards();
    $this->withoutToken()->getJson($this->website)->assertOk()->assertJsonPath('data.0.name', 'B')->assertJsonPath('data.1.name', 'A')->assertJsonMissingPath('data.0.hotel_id');
    $this->postJson($this->website, $this->payload)->assertMethodNotAllowed();
});
