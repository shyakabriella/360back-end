<?php

namespace App\Console\Commands;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\User;
use App\Modules\ApartmentCategory\Services\CategoryService;
use App\Modules\ApartmentCategory\Services\ImageService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImportApartmentCategories extends Command
{
    protected $signature = 'apartments:import-categories {--hotel= : Property public ULID} {--actor= : Authorized operator email} {--dry-run : Inspect source without writing}';

    protected $description = 'Import website categories as unpublished sample drafts';

    public function handle(CategoryService $categories, ImageService $images, TenantAccess $access): int
    {
        $dry = $this->option('dry-run');
        $target = $this->option('hotel');
        if ((! $dry || $target || $this->option('actor')) && (! $this->option('actor') || ! Str::isUlid((string) $target))) {
            $this->error('Specify --hotel and --actor together.');

            return self::FAILURE;
        }
        $hotel = null;
        $actor = null;
        if ($target) {
            $hotel = Hotel::where('public_id', $target)->firstOrFail();
            $actor = User::where('email', $this->option('actor'))->where('status', 'active')->where('must_change_password', false)->firstOrFail();
            foreach (['create', 'images'] as $action) {
                $access->hotel($actor, $hotel, 'apartment-categories.'.$action)->authorize();
            }
        }
        $root = config('apartment_categories.frontend');
        $items = json_decode(file_get_contents($root.'/content/apartments.json'), true, flags: JSON_THROW_ON_ERROR);
        $public = realpath($root.'/public');
        $this->warn('Sample photography. Imported drafts cannot be published until sample images are removed.');
        $count = 0;
        $created = 0;
        $skipped = 0;
        foreach ($items as $i => $item) {
            $data = validator($item, ['name' => 'required|string|max:255', 'description' => 'required|string|max:15000', 'bedrooms' => 'required|integer|min:1|max:65535'])->validate();
            $data['slug'] = Str::slug(preg_replace('/ apartment$/i', '', $data['name']));
            $files = [];
            foreach ($item['images'] as $relative) {
                $path = realpath($public.'/'.$relative);
                if (! $public || ! $path || ! str_starts_with($path, $public.'/') || ! is_file($path)) {
                    $this->warn("Missing photograph: $relative");

                    continue;
                }
                $file = new UploadedFile($path, basename($path), null, null, true);
                try {
                    $images->inspect($file);
                } catch (ValidationException) {
                    $this->warn("Invalid photograph: $relative");

                    continue;
                }
                $files[hash_file('sha256', $path)] = $file;
            }
            $count += count($files);
            $this->line($data['slug'].' | '.$data['bedrooms'].' bedrooms | '.count($files).' images');
            if (! $hotel) {
                continue;
            }
            $key = 'website:'.$item['id'];
            $added = DB::transaction(function () use ($data, $files, $hotel, $actor, $images, $categories, $key, $dry, $access): bool {
                $org = Organization::query()->lockForUpdate()->findOrFail($hotel->organization_id);
                $property = $org->hotels()->lockForUpdate()->findOrFail($hotel->id);
                $property->setRelation('organization', $org);
                foreach (['create', 'images'] as $action) {
                    $access->hotel($actor, $property, 'apartment-categories.'.$action)->authorize();
                }
                if ($property->categories()->withTrashed()->where(fn ($q) => $q->where('slug', $data['slug'])->orWhere('import_key', $key))->exists()) {
                    $this->warn('Already present, skipped.');

                    return false;
                }
                if (! $dry) {
                    $category = $categories->create($property, $actor, $data);
                    $category->import_key = $key;
                    $category->save();
                    foreach ($files as $file) {
                        $images->add($category, $file, $actor, true);
                    }
                    ModuleOneAudit::record($actor, 'apartments.import', $category->public_id, ['hotel' => $property->public_id]);
                }

                return true;
            });
            if ($added) {
                $created++;
            } else {
                $skipped++;
            }
        }
        $this->info(count($items)." categories, $count gallery images. ".($dry ? 'Dry run. No writes.' : 'Imported as drafts.').($hotel ? " New: $created, skipped: $skipped" : ' Source only.'));

        return self::SUCCESS;
    }
}
