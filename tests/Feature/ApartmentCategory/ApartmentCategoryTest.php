<?php

use App\Models\ApartmentCategory;
use App\Models\ApartmentCategoryImage;
use App\Models\Hotel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);
beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')->and(config('database.connections.sqlite.database'))->toBe(':memory:')->and(config('database.connections.sqlite.url'))->toBeEmpty();
    Storage::fake('local');
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin@ashbhub.com')->firstOrFail();
    $this->hotel = Hotel::factory()->create()->refresh();
    $this->base = '/api/v1/hotels/'.$this->hotel->public_id.'/apartment-categories';
    $this->website = str_replace('/v1/', '/v1/public/', $this->base);
    $this->payload = ['name' => 'One-Bedroom Apartment', 'bedrooms' => 1, 'description' => 'A furnished apartment with one bedroom.'];
    $this->withToken($this->admin->createToken('test')->plainTextToken);
});
function createApartment(TestCase $test): string
{
    return $test->postJson($test->base, $test->payload)->assertSuccessful()->json('data.public_id');
}
function uploadApartments(TestCase $test, string $id): array
{
    return $test->postJson($test->base.'/'.$id.'/images', ['images' => [UploadedFile::fake()->image('a.jpg', 120, 90), UploadedFile::fake()->image('b.png', 90, 80)]])->assertOk()->json('data');
}
it('requires a bearer token', function (): void {
    $this->withoutToken()->getJson($this->base)->assertUnauthorized();
});
it('hides unauthorized properties from unrelated users', function (): void {
    $this->withToken(User::factory()->create()->createToken('other')->plainTextToken)->getJson($this->base)->assertNotFound();
});
it('denies a visible property without a category grant', function (): void {
    $user = User::factory()->create();
    Role::where('slug', 'platform_support')->firstOrFail()->assignments()->forceCreate(['user_id' => $user->id]);
    $this->withToken($user->createToken('support')->plainTextToken)->postJson($this->base, $this->payload)->assertForbidden();
});
it('creates drafts, reserves codes and slugs, and keeps a slug stable on rename', function (): void {
    $id = createApartment($this);
    $this->getJson($this->base.'/'.$id)->assertOk()->assertJsonPath('data.category_code', 'APT-001')->assertJsonPath('data.slug', 'one-bedroom')->assertJsonPath('data.is_published', false)->assertJsonPath('data.size_sqm', null);
    $this->postJson($this->base, $this->payload)->assertInvalid('slug');
    $this->postJson($this->base, ['name' => 'Other', 'slug' => 'one-bedroom'])->assertInvalid('slug');
    $this->patchJson("$this->base/$id", ['name' => 'New name'])->assertOk()->assertJsonPath('data.slug', 'one-bedroom');
    $this->deleteJson("$this->base/$id")->assertOk();
    $this->getJson("$this->base/$id")->assertNotFound();
    $this->getJson("$this->base?deleted=1")->assertJsonPath('meta.total', 1);
    $this->postJson($this->base, ['name' => 'Other'])->assertJsonPath('data.category_code', 'APT-002');
    $this->patchJson("$this->base/$id/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    expect(ApartmentCategory::where('public_id', $id)->first()->created_by)->toBe($this->admin->id);
});
it('rejects invalid quantities and lifecycle bypasses', function (array $fields, string $key): void {
    $this->postJson($this->base, $fields + ['name' => 'Draft'])->assertInvalid($key);
})->with([
    [['name' => ''], 'name'], [['bedrooms' => 0], 'bedrooms'], [['bathrooms' => -1], 'bathrooms'], [['kitchens' => -1], 'kitchens'], [['max_guests' => 0], 'max_guests'], [['max_guests' => 2, 'max_adults' => 3], 'max_adults'], [['max_guests' => 1, 'max_children' => 2], 'max_children'], [['size_sqm' => 0], 'size_sqm'], [['is_published' => true], 'is_published'], [['slug' => 'featured'], 'slug'], [['hotel_id' => 1], 'hotel_id'],
]);
it('checks capacity against persisted fields on partial edits', function (): void {
    $id = createApartment($this);
    $this->patchJson("$this->base/$id", ['max_guests' => 4, 'max_children' => 3])->assertOk();
    $this->patchJson("$this->base/$id", ['max_guests' => 2])->assertInvalid('max_children');
});
it('orders, searches, filters and counts only current categories', function (): void {
    $id = createApartment($this);
    $second = $this->postJson($this->base, ['name' => 'Two', 'bedrooms' => 2])->json('data.public_id');
    $this->patchJson("$this->base/reorder", ['ids' => [$id, $id]])->assertUnprocessable();
    $this->patchJson("$this->base/reorder", ['ids' => [$second, $id]])->assertOk();
    $this->getJson("$this->base?per_page=1")->assertOk()->assertJsonPath('data.0.public_id', $second)->assertJsonPath('meta.last_page', 2);
    $this->getJson("$this->base?search=APT-001")->assertJsonPath('data.0.public_id', $id);
    $this->getJson("$this->base?search=Two&bedrooms=2&is_active=1&is_published=0&is_featured=0")->assertJsonPath('meta.total', 1);
    $this->getJson("$this->base?sort=unknown")->assertInvalid('sort');
    $this->getJson("$this->base?per_page=101")->assertInvalid('per_page');
    uploadApartments($this, $id);
    $this->getJson("$this->base/statistics")->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.total_photographs', 2)->assertJsonPath('data.without_photographs', 1);
});
it('rejects invalid image bytes and rolls back earlier files', function (): void {
    $id = createApartment($this);
    $this->postJson("$this->base/$id/images", ['images' => [UploadedFile::fake()->image('ok.png'), UploadedFile::fake()->createWithContent('unsafe.jpg', '<svg/>')]])->assertUnprocessable();
    expect(ApartmentCategoryImage::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});
it('orders images, updates metadata and replaces a removed cover', function (): void {
    $id = createApartment($this);
    [$a,$b] = uploadApartments($this, $id);
    expect($a['is_cover'])->toBeTrue()->and($b['is_cover'])->toBeFalse();
    $base = "$this->base/$id/images";
    $first = $a['public_id'];
    $last = $b['public_id'];
    $this->get($a['url'])->assertOk();
    $this->patchJson("$base/$last", ['alt_text' => 'Bedroom'])->assertOk()->assertJsonPath('data.1.alt_text', 'Bedroom');
    $this->patchJson("$base/$last/cover")->assertOk()->assertJsonPath('data.0.is_cover', false)->assertJsonPath('data.1.is_cover', true);
    $this->patchJson("$base/$last/cover")->assertJsonPath('data.1.is_cover', true);
    $this->patchJson("$base/reorder", ['ids' => [$last, $first]])->assertOk()->assertJsonPath('data.0.public_id', $last);
    $this->deleteJson("$base/$last")->assertOk()->assertJsonPath('data.0.is_cover', true);
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});
it('protects publication, public media, status changes and the final cover', function (): void {
    $id = createApartment($this);
    $base = "$this->base/$id";
    $url = "$this->website/one-bedroom";
    $this->getJson($url)->assertNotFound();
    $this->patchJson("$base/publish")->assertInvalid('publication');
    [$a,$b] = uploadApartments($this, $id);
    $this->patchJson("$base/publish")->assertOk();
    $this->patchJson($base, ['description' => 'Short'])->assertInvalid('publication');
    $this->getJson($this->website)->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson("$base/feature")->assertOk();
    $this->getJson("$this->website/featured")->assertJsonCount(1, 'data');
    $photo = $this->getJson($url)->assertOk()->assertJsonMissingPath('data.category_code')->assertJsonMissingPath('data.gallery.0.original_filename')->json('data.cover_image_url');
    $this->get($photo)->assertOk();
    $this->patchJson("$base/deactivate")->assertOk();
    $this->getJson($url)->assertNotFound();
    $this->getJson($photo)->assertNotFound();
    $this->patchJson("$base/activate")->assertOk();
    $this->patchJson("$base/unfeature")->assertOk();
    $this->getJson("$this->website/featured")->assertJsonCount(0, 'data');
    $this->deleteJson("$base/images/".$a['public_id'])->assertOk();
    $this->deleteJson("$base/images/".$b['public_id'])->assertUnprocessable();
    $this->patchJson("$base/unpublish")->assertOk();
    $this->getJson($url)->assertNotFound();
    $this->deleteJson("$base/images/".$b['public_id'])->assertOk();
});
it('isolates properties, organizations and nested image bindings', function (): void {
    $id = createApartment($this);
    $image = uploadApartments($this, $id)[0]['public_id'];
    $second = $this->postJson($this->base, ['name' => 'Another'])->json('data.public_id');
    $this->patchJson("$this->base/$second/images/$image/cover")->assertNotFound();
    $this->patchJson("$this->base/$id/publish")->assertOk();
    foreach ([Hotel::factory()->create(), Hotel::factory()->create(['organization_id' => $this->hotel->organization_id])] as $other) {
        $base = str_replace($this->hotel->public_id, $other->public_id, $this->base);
        $this->getJson("$base/$id")->assertNotFound();
        $this->deleteJson("$base/$id/images/$image")->assertNotFound();
        $this->getJson("$base/statistics")->assertJsonPath('data.total', 0);
        $this->getJson(str_replace('/v1/', '/v1/public/', $base).'/one-bedroom')->assertNotFound();
        $this->postJson($base, $this->payload)->assertJsonPath('data.category_code', 'APT-001');
    }
    $this->hotel->organization->forceFill(['status' => 'suspended'])->save();
    $this->getJson($this->website)->assertNotFound();
});
it('dry runs and repeats the five category import without duplicates or sample publication', function (): void {
    $args = ['--hotel' => $this->hotel->public_id, '--actor' => $this->admin->email];
    $this->artisan('apartments:import-categories', $args + ['--dry-run' => true])->assertSuccessful();
    expect(ApartmentCategory::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
    $this->artisan('apartments:import-categories', $args)->assertSuccessful();
    $this->artisan('apartments:import-categories', $args)->assertSuccessful();
    expect(ApartmentCategory::count())->toBe(5)->and(ApartmentCategoryImage::count())->toBe(15)->and(Storage::disk('local')->allFiles())->toHaveCount(15);
    $first = ApartmentCategory::where('slug', 'one-bedroom')->firstOrFail();
    expect($first->images->pluck('original_filename')->all())->toBe(['hero3.jpg', 'about1.jpg', 'hero1.jpg'])->and($first->max_guests)->toBeNull();
    $this->patchJson("$this->base/$first->public_id/publish")->assertInvalid('publication');
    $this->getJson($this->website)->assertJsonCount(0, 'data');
});

it('rejects suspended hotels, hidden gallery paths and incomplete publication', function (): void {
    $id = $this->postJson($this->base, ['name' => 'Incomplete'])->assertSuccessful()->json('data.public_id');
    $gallery = uploadApartments($this, $id);
    $this->patchJson("$this->base/$id/publish")->assertInvalid('publication');
    $this->getJson("$this->website/media/".$gallery[0]['public_id'])->assertNotFound();
    $this->hotel->forceFill(['status' => 'suspended'])->save();
    $this->getJson($this->website)->assertNotFound();
    $this->getJson($this->base)->assertForbidden();
});
it('rejects oversized images and repeated file data', function (): void {
    $id = createApartment($this);
    $url = "$this->base/$id/images";
    $this->postJson($url, ['images' => [UploadedFile::fake()->image('large.jpg')->size(10241)]])->assertUnprocessable();
    $file = UploadedFile::fake()->image('safe.jpg');
    $this->postJson($url, ['images' => [$file, $file]])->assertUnprocessable();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});
it('serves published data without authentication and denies private files to guests', function (): void {
    $id = createApartment($this);
    [$photo] = uploadApartments($this, $id);
    $this->patchJson("$this->base/$id/publish")->assertOk();
    app('auth')->forgetGuards();
    $this->withoutToken()->getJson($photo['url'])->assertUnauthorized();
    $url = $this->getJson("$this->website/one-bedroom")->assertOk()->json('data.cover_image_url');
    $this->get($url)->assertOk();
});
