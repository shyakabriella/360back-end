<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemImage;
use App\Models\Outlet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class MenuImageService
{
    public function __construct(
        private MenuItemLifecycleService $items
    ) {}

    public function upload(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        UploadedFile $image,
        ?string $altText = null
    ): MenuItemImage {
        Validator::make([
            'image' => $image,
            'alt_text' => $altText,
        ], [
            'image' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:max_width=4096,max_height=4096',
            ],
            'alt_text' => [
                'nullable', 'string', 'max:255',
            ],
        ])->validate();

        $dimensions = getimagesize(
            $image->getRealPath()
        );

        $mime = $image->getMimeType();

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (! $dimensions || ! isset($extensions[$mime])) {
            throw ValidationException::withMessages([
                'image' => 'Unsupported image content.',
            ]);
        }

        $disk = Storage::disk(
            config('menu_content.image_disk', 'local')
        );

        $path = null;

        try {
            return DB::transaction(function () use (
                $hotel, $outlet, $menu, $item,
                $image, $altText, $dimensions,
                $mime, $extensions, $disk, &$path
            ) {
                $item = $this->items->lockItem(
                    $hotel, $outlet, $menu, $item
                );

                $count = $item->images()->count();

                if (
                    $count >=
                    config('digital_menu.maximum_images_per_item', 5)
                ) {
                    throw ValidationException::withMessages([
                        'image' => 'Maximum image count reached.',
                    ]);
                }

                $directory = 'menu-images/'.$hotel->id
                    .'/'.$item->public_id;

                $filename = Str::uuid().'.'.$extensions[$mime];

                $path = $directory.'/'.$filename;

                $stored = $disk->putFileAs(
                    $directory,
                    $image,
                    $filename,
                    ['visibility' => 'private']
                );

                if ($stored === false) {
                    throw new RuntimeException(
                        'Image storage failed.'
                    );
                }

                $record = new MenuItemImage;

                $record->forceFill([
                    'menu_item_id' => $item->id,
                    'storage_path' => $path,
                    'mime_type' => $mime,
                    'file_size' => $image->getSize(),
                    'width' => $dimensions[0],
                    'height' => $dimensions[1],
                    'alt_text' => $altText,
                    'is_primary' => ! $item->images()->where('is_primary', true)->exists(),
                    'sort_order' => $count,
                ]);

                if (! $record->save()) {
                    throw new RuntimeException('Image creation was cancelled.');
                }

                return $record->fresh();
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $disk->delete($path);
            }

            throw $exception;
        }
    }

    public function setPrimary(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemImage $image
    ): MenuItemImage {
        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $image
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $image = $item->images()
                ->lockForUpdate()
                ->findOrFail($image->id);

            $item->images()->whereKeyNot($image->id)->update([
                'is_primary' => false,
            ]);

            if (! $image->forceFill(['is_primary' => true])->save()) {
                throw new RuntimeException('Primary image update was cancelled.');
            }

            return $image->fresh();
        });
    }

    public function remove(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemImage $image
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $image
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $image = $item->images()
                ->lockForUpdate()
                ->findOrFail($image->id);

            $path = $image->storage_path;
            $primary = $image->is_primary;

            if (! $image->delete()) {
                throw new RuntimeException('Image deletion was cancelled.');
            }

            if ($primary || ! $item->images()->where('is_primary', true)->exists()) {
                $replacement = $item->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();

                if ($replacement) {
                    $this->setPrimary($hotel, $outlet, $menu, $item, $replacement);
                }
            }

            DB::afterCommit(function () use ($path) {
                try {
                    Storage::disk(
                        config('menu_content.image_disk', 'local')
                    )->delete($path);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        });
    }
}
