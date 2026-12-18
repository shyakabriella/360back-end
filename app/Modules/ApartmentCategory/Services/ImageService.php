<?php

namespace App\Modules\ApartmentCategory\Services;

use App\Models\ApartmentCategory;
use App\Models\ApartmentCategoryImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImageService
{
    public function inspect(UploadedFile $file): array
    {
        validator(['image' => $file], ['image' => ['bail', 'required', 'file', 'max:'.config('apartment_categories.max_kb'), 'image', 'mimes:jpeg,jpg,png,webp', 'dimensions:min_width=1,min_height=1,max_width=8192,max_height=8192']])->validate();
        [$w,$h,$type] = getimagesize($file->getPathname());
        if ($w * $h > 24000000 || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['image' => 'Invalid format or more than 24 megapixels.']);
        }
        $image = @imagecreatefromstring($file->get());
        if (! $image) {
            throw ValidationException::withMessages(['image' => 'Image decoding failed.']);
        }

        return [$image, $w, $h, $type];
    }

    public function add(ApartmentCategory $category, UploadedFile $file, User $user, bool $sample = false): ApartmentCategoryImage
    {
        [$image,$w,$h,$type] = $this->inspect($file);
        $hash = hash_file('sha256', $file->getPathname());
        if ($existing = $category->images()->where('checksum', $hash)->first()) {
            if ($sample) {
                return $existing;
            }
            throw ValidationException::withMessages(['images' => 'This photo is already in the gallery.']);
        }
        $ext = image_type_to_extension($type, false);
        $path = 'apartments/categories/'.$category->public_id.'/'.Str::ulid().'.'.$ext;
        imagesavealpha($image, true);
        ob_start();
        try {
            $ok = match ($type) {
                IMAGETYPE_JPEG => imagejpeg($image, null, 92),IMAGETYPE_PNG => imagepng($image),IMAGETYPE_WEBP => imagewebp($image, null, 92)
            };
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        abort_unless($ok && $bytes, 500);
        $disk = Storage::disk('local');
        DB::afterRollBack(fn () => $disk->delete($path));
        abort_unless($disk->put($path, $bytes, 'private'), 500);
        $row = new ApartmentCategoryImage;
        $row->forceFill(['disk' => 'local', 'image_path' => $path, 'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'checksum' => $hash, 'mime_type' => image_type_to_mime_type($type), 'width' => $w, 'height' => $h, 'file_size' => strlen($bytes), 'uploaded_by' => $user->id, 'is_sample' => $sample, 'is_cover' => $category->images()->where('is_cover', true)->exists() ? null : true, 'display_order' => 1 + $category->images()->reorder()->max('display_order')]);
        $category->images()->save($row);

        return $row;
    }

    public function remove(ApartmentCategory $category, ApartmentCategoryImage $image): void
    {
        $next = $category->images()->whereKeyNot($image->id)->first();
        if (! $next && $category->is_published) {
            throw ValidationException::withMessages(['image' => 'Unpublish before removing the final photo.']);
        }
        $image->delete();
        if ($image->is_cover && $next) {
            $next->is_cover = true;
            $next->save();
        }
        $disk = Storage::disk($image->disk);
        $path = $image->image_path;
        $bytes = $disk->get($path);
        if ($bytes !== null) {
            DB::afterRollBack(fn () => $disk->put($path, $bytes, 'private'));
            abort_unless($disk->delete($path), 500);
        }
    }

    public function stream(ApartmentCategoryImage $image): StreamedResponse
    {
        $disk = Storage::disk($image->disk);
        abort_unless($disk->exists($image->image_path), 404);

        return $disk->response($image->image_path, null, ['Content-Type' => $image->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
