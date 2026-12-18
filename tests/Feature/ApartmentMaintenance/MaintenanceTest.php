<?php

use App\Models\Hotel;
use App\Models\HotelMembership;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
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
    $this->base = $this->root.'/maintenance';
    $category = $this->postJson($this->root.'/apartment-categories', ['name' => 'Test category'])->assertCreated()->json('data.public_id');
    $this->unit = app(ApartmentUnitService::class)->create(['category_public_id' => $category, 'unit_number' => 'TEST'], $this->admin);
    $this->hotel = $hotel;
    $this->payload = ['title' => 'Test request', 'unit_id' => $this->unit->public_id, 'blocks_unit' => 1, 'category' => 'Test category', 'priority' => 'normal', 'type' => 'preventive', 'start_date' => '2026-01-10', 'end_date' => '2026-01-12', 'currency' => 'USD'];
    $this->blocks = $this->root.'/availability/blocks';
    Auth::forgetGuards();
});
function maintenanceUrl(TestCase $test, array $changes = []): string
{
    return $test->base.'/'.$test->postJson($test->base, $changes + $test->payload)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.public_id');
}
function independentBlock(TestCase $test): string
{
    return $test->postJson($test->blocks, ['unit_public_id' => $test->unit->public_id, 'start_date' => '2026-01-17', 'end_date' => '2026-01-19', 'title' => 'Unrelated', 'block_type' => 'maintenance', 'reason' => 'Independent'])->assertCreated()->json('data.public_id');
}
it('requires bearer authentication', function (): void {
    $this->withoutToken()->getJson($this->base)->assertUnauthorized();
});
it('checks permission', function (): void {
    $user = User::factory()->create();
    Role::where('slug', 'platform_support')->firstOrFail()->assignments()->forceCreate(['user_id' => $user->id]);
    $this->withToken($user->createToken('other')->plainTextToken)->getJson($this->base)->assertForbidden();
});
it('isolates properties', function (): void {
    $this->getJson('/api/v1/hotels/'.Hotel::factory()->create()->public_id.'/maintenance')->assertNotFound();
});
it('owns exactly one linked block and rolls back conflicts', function (): void {
    $other = independentBlock($this);
    $url = maintenanceUrl($this);
    $block = $this->getJson($url)->assertOk()->assertJsonPath('data.reference', 'MT-000001')->assertJsonPath('data.overdue', true)->json('data.block_id');
    $this->getJson($this->blocks.'/'.$block)->assertJsonPath('data.maintenance_reference', 'MT-000001');
    $this->patchJson($this->blocks.'/'.$block, ['title' => 'Edit'])->assertInvalid('block');
    $this->patchJson($this->blocks.'/'.$block.'/cancel', ['reason' => 'Cancel'])->assertInvalid('block');
    $this->patchJson($url, ['end_date' => '2026-01-15'] + $this->payload)->assertOk()->assertJsonPath('data.block_id', $block);
    $this->patchJson($url, ['end_date' => '2026-01-18'] + $this->payload)->assertInvalid('start_date');
    $this->getJson($url)->assertJsonPath('data.end_date', '2026-01-15');
    $this->assertDatabaseHas('apartment_availability_blocks', ['public_id' => $block, 'end_date' => '2026-01-15', 'status' => 'active']);
    $this->assertDatabaseCount('apartment_availability_blocks', 2);
    $this->patchJson($url, ['blocks_unit' => 0] + $this->payload)->assertOk()->assertJsonPath('data.block_id', null);
    $this->assertDatabaseHas('apartment_availability_blocks', ['public_id' => $other, 'status' => 'active']);
    $this->assertDatabaseHas('apartment_availability_blocks', ['public_id' => $block, 'status' => 'cancelled']);
});
it('confirms completion and reopens without changing operational status', function (): void {
    $this->unit->forceFill(['operational_status' => 'maintenance'])->save();
    $url = maintenanceUrl($this);
    $path = $url.'/status';
    $this->patchJson($path, ['status' => 'completed', 'confirmed' => true])->assertInvalid('status');
    foreach (['in_progress', 'on_hold', 'in_progress'] as $status) {
        $this->patchJson($path, compact('status'))->assertOk();
    }
    $this->patchJson($path, ['status' => 'completed'])->assertInvalid('confirmed');
    $this->patchJson($path, ['status' => 'completed', 'confirmed' => true])->assertOk()->assertJsonPath('data.block_id', null)->assertJsonPath('data.overdue', false);
    $this->patchJson($url, $this->payload)->assertInvalid('status');
    $this->patchJson($path, ['status' => 'pending'])->assertInvalid('note');
    $this->patchJson($path, ['status' => 'pending', 'note' => 'Recheck'])->assertOk()->assertJsonPath('data.status', 'pending');
    $this->assertDatabaseHas('apartment_availability_blocks', ['status' => 'active']);
    $this->patchJson($path, ['status' => 'cancelled'])->assertInvalid('note');
    $this->patchJson($path, ['status' => 'cancelled', 'note' => 'Duplicate'])->assertOk();
    $this->assertDatabaseMissing('apartment_availability_blocks', ['status' => 'active']);
    expect($this->unit->refresh()->operational_status)->toBe('maintenance');
    $this->getJson($url.'/history')->assertJsonPath('data.0.note', 'Duplicate')->assertJsonPath('data.1.action', 'reopened');
    $this->assertDatabaseHas('module_one_audits', ['action' => 'apartment-maintenance.completed']);
});
it('creates preventive series atomically and does not duplicate expenses', function (): void {
    independentBlock($this);
    $this->postJson($this->base, ['recurrence' => 'weekly', 'occurrences' => 3] + $this->payload)->assertInvalid('start_date');
    $this->assertDatabaseCount('maintenance_tickets', 0);
    $this->assertDatabaseCount('apartment_availability_blocks', 1);
    $this->postJson($this->base, ['recurrence' => 'monthly', 'occurrences' => 3, 'materials' => '1.20', 'labour' => '0.11'] + $this->payload)->assertCreated()->assertJsonPath('count', 3)->assertJsonPath('data.actual', '1.31');
    $this->getJson($this->base)->assertJsonCount(3, 'data')->assertJsonPath('data.0.start_date', '2026-03-10')->assertJsonPath('data.0.actual', null);
    $this->assertDatabaseCount('apartment_availability_blocks', 4);
});
it('assigns active staff for common areas', function (): void {
    OrganizationMembership::forceCreate(['organization_id' => $this->hotel->organization_id, 'user_id' => $this->admin->id, 'status' => 'active']);
    $member = HotelMembership::forceCreate(['hotel_id' => $this->hotel->id, 'organization_id' => $this->hotel->organization_id, 'user_id' => $this->admin->id, 'status' => 'active']);
    $url = maintenanceUrl($this, ['unit_id' => null, 'common_area' => 'Test area', 'blocks_unit' => false]);
    $this->patchJson($url.'/status', ['status' => 'assigned'])->assertInvalid('staff_id');
    $this->patchJson($url.'/status', ['status' => 'assigned', 'staff_id' => $member->public_id])->assertOk()->assertJsonPath('data.staff_name', $this->admin->name);
    $this->assertDatabaseCount('apartment_availability_blocks', 0);
});
it('stores private evidence and notes with scoped downloads', function (): void {
    $url = maintenanceUrl($this);
    $other = maintenanceUrl($this, ['blocks_unit' => 0]);
    $this->postJson($url.'/entries', ['note' => 'Inspection'])->assertOk();
    $this->postJson($url.'/entries', ['kind' => 'before', 'file' => UploadedFile::fake()->createWithContent('bad.txt', 'not an image')])->assertInvalid('file');
    $file = UploadedFile::fake()->image('photo.jpg', 32, 32);
    $id = $this->postJson($url.'/entries', ['kind' => 'before', 'file' => $file])->assertOk()->assertJsonMissingPath('data.files.0.content')->json('data.files.0.public_id');
    $this->getJson($url.'/files/'.$id.'/file')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->getJson($other.'/files/'.$id.'/file')->assertNotFound();
    $this->getJson($url.'/history')->assertJsonPath('data.1.note', 'Inspection');
});
it('validates maintenance data', function (array $values, string $key): void {
    $this->postJson($this->base, $values + $this->payload)->assertInvalid($key);
})->with([[['type' => 'corrective', 'recurrence' => 'weekly', 'occurrences' => 2], 'recurrence'], [['currency' => 'RWF', 'estimated' => '1.50'], 'estimated'], [['materials' => -1], 'materials'], [['unit_id' => null, 'common_area' => 'Test'], 'unit_id'], [['end_date' => null], 'end_date'], [['status' => 'completed'], 'status'], [['priority' => 'invalid'], 'priority']]);
