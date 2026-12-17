<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Authentication\Requests\ProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(ProfileRequest $request): JsonResponse
    {
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->isActive() && ! $user->must_change_password, 403);
            if ($user->email !== $request->validated('email')) {
                if (! Hash::check((string) $request->validated('current_password'), $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Incorrect current password.']);
                }
                Password::broker()->deleteToken($user);
                $user->email = $request->validated('email');
                $user->email_verified_at = null;
                Password::broker()->deleteToken($user);
                $user->tokens()->whereKeyNot($request->user()->currentAccessToken()->id)->delete();
            }
            $user->name = $request->validated('name');
            $user->save();
        });

        return response()->json(['success' => true]);
    }

    public function photo(Request $request): JsonResponse
    {
        $path = $request->user()->profilePhotoPath();
        $disk = Storage::disk('local');
        if ($request->isMethod('delete')) {
            abort_unless($disk->delete($path), 500);
        } else {
            $request->validate(['photo' => ['bail', 'required', 'file', 'max:2048', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=3000,max_height=3000']]);
            $image = @imagecreatefromstring($request->file('photo')->get());
            if (! $image) {
                throw ValidationException::withMessages(['photo' => 'Invalid image.']);
            }
            $size = min(imagesx($image), imagesy($image));
            $thumb = imagecreatetruecolor(384, 384);
            imagecopyresampled($thumb, $image, 0, 0, intdiv(imagesx($image) - $size, 2), intdiv(imagesy($image) - $size, 2), 384, 384, $size, $size);
            ob_start();
            imagejpeg($thumb, null, 88);
            $bytes = ob_get_clean();
            abort_unless($bytes && $disk->put($path, $bytes, 'private'), 500);
        }

        return response()->json(['success' => true]);
    }
}
