<?php

namespace App\Modules\Business\Controllers;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\BusinessProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessProfileController
{
    private function ownerAccess(
        Request $request,
        BusinessProfile $business
    ): Organization {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->isActive(),
            403
        );

        $organization = $business->organization()
            ->where('status', 'active')
            ->firstOrFail();

        $allowed = DB::table('user_roles as grants')
            ->join('roles', 'roles.id', '=', 'grants.role_id')
            ->join(
                'organization_memberships as membership',
                function ($join) {
                    $join->on(
                        'membership.organization_id',
                        '=',
                        'grants.organization_id'
                    )->on(
                        'membership.user_id',
                        '=',
                        'grants.user_id'
                    );
                }
            )
            ->where('grants.user_id', $user->id)
            ->where('grants.organization_id', $organization->id)
            ->whereNull('grants.hotel_id')
            ->where('roles.slug', 'hotel_owner')
            ->where('roles.scope', 'organization')
            ->where('roles.status', 'active')
            ->where('membership.status', 'active')
            ->exists();

        abort_unless($allowed, 404);

        return $organization;
    }

    private function resource(BusinessProfile $business): array
    {
        return array_merge(
            $business->only([
                'public_id',
                'business_reference',
                'display_name',
                'business_type',
                'structure',
                'legal_name',
                'registration_number',
                'tax_number',
                'email',
                'phone',
                'website',
                'description',
                'address',
                'country',
                'timezone',
                'currency',
                'language',
                'primary_color',
                'secondary_color',
                'onboarding_status',
                'onboarding_step',
                'onboarding_completed_at',
            ]),
            [
                'has_logo' => $business->logo_path !== null,
                'has_cover' => $business->cover_path !== null,
            ]
        );
    }

    public function context(Request $request): JsonResponse
    {
        $user = $request->user();

        $platform = app(TenantAccess::class)
            ->hasPlatformGrant($user);

        $organizations = app(TenantAccess::class)
            ->visibleOrganizations(
                Organization::query(),
                $user
            )
            ->where('organizations.status', 'active');

        $profiles = BusinessProfile::query()
            ->whereIn('organization_id', $organizations->select('organizations.id'))
            ->get();

        return response()->json([
            'data' => [
                'workspace_type' => $platform
                    ? 'platform'
                    : 'business',

                'businesses' => $profiles->map(
                    fn ($business) => [
                        'id' => $business->public_id,
                        'name' => $business->display_name,
                        'type' => $business->business_type,
                        'onboarding_status' => $business->onboarding_status,
                        'has_logo' => $business->logo_path !== null,
                    ]
                )->values(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $this->ownerAccess($request, $business);

        return response()->json([
            'data' => $this->resource($business),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $organization = $this->ownerAccess($request, $business);

        $data = $request->validate([
            'display_name' => ['sometimes', 'required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:500'],
            'primary_color' => [
                'sometimes',
                'required',
                'regex:/^#[0-9a-fA-F]{6}$/',
            ],
            'secondary_color' => [
                'nullable',
                'regex:/^#[0-9a-fA-F]{6}$/',
            ],
        ]);

        DB::transaction(function () use (
            $organization,
            $business,
            $data
        ): void {
            $locked = BusinessProfile::query()
                ->lockForUpdate()
                ->findOrFail($business->id);

            $locked->fill($data)->save();

            $attributes = [];

            if (array_key_exists('display_name', $data)) {
                $attributes['name'] = $data['display_name'];
            }

            foreach ([
                'legal_name',
                'registration_number',
                'email',
                'phone',
                'website',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = $data[$field];
                }
            }

            $organization->forceFill($attributes)->save();

            if (! $locked->hasCompletedOnboarding()) {
                $locked->forceFill([
                    'onboarding_step' => max(
                        2, $locked->onboarding_step
                    ),
                ])->save();
            }
        });

        return response()->json([
            'data' => $this->resource($business->refresh()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function upload(
        Request $request,
        BusinessProfile $business,
        string $kind
    ): JsonResponse {
        $this->ownerAccess($request, $business);

        abort_unless(in_array($kind, ['logo', 'cover'], true), 404);

        $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $file = $request->file('image');

        $mime = $file->getMimeType();

        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        abort_unless($extension !== null, 422, 'Invalid image format.');

        $bytes = file_get_contents($file->getRealPath());

        abort_unless(
            $bytes !== false &&
            function_exists('imagecreatefromstring'),
            503,
            'Image processing unavailable.'
        );

        $image = @imagecreatefromstring($bytes);

        abort_unless($image !== false, 422, 'Invalid image contents.');

        $directory = 'business-branding/'.$business->public_id;

        $path = $directory.'/'.Str::uuid().'.'.$extension;

        $disk = Storage::disk('local');

        abort_unless($disk->put($path, $bytes), 500);

        $field = $kind.'_path';

        try {
            $old = DB::transaction(function () use (
                $business,
                $field,
                $path,
                $kind
            ) {
                $locked = BusinessProfile::query()
                    ->lockForUpdate()
                    ->findOrFail($business->id);

                $old = $locked->{$field};

                $locked->forceFill([
                    $field => $path,
                ])->save();

                if (
                    $kind === 'logo' &&
                    ! $locked->hasCompletedOnboarding()
                ) {
                    $locked->forceFill([
                        'onboarding_step' => max(
                            3, $locked->onboarding_step
                        ),
                    ])->save();
                }

                return $old;
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($old && str_starts_with($old, $directory.'/')) {
            $disk->delete($old);
        }

        return response()->json([
            'message' => 'Business image uploaded.',
            'data' => $this->resource($business->refresh()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function image(
        Request $request,
        BusinessProfile $business,
        string $kind
    ) {
        $this->ownerAccess($request, $business);

        abort_unless(in_array($kind, ['logo', 'cover'], true), 404);

        $path = $business->{$kind.'_path'};

        abort_unless(
            is_string($path) &&
            str_starts_with(
                $path,
                'business-branding/'.$business->public_id.'/'
            ),
            404
        );

        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        $mime = $disk->mimeType($path);

        abort_unless(in_array($mime, [
            'image/jpeg',
            'image/png',
            'image/webp',
        ], true), 404);

        return response($disk->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function complete(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $organization = $this->ownerAccess($request, $business);

        DB::transaction(function () use (
            $business,
            $organization
        ): void {
            $locked = BusinessProfile::query()
                ->lockForUpdate()
                ->findOrFail($business->id);

            $errors = [];

            foreach ([
                'display_name',
                'email',
                'phone',
                'address',
            ] as $field) {
                if (blank($locked->{$field})) {
                    $errors[$field] = 'This field is required.';
                }
            }

            if (
                ! $locked->logo_path ||
                ! Storage::disk('local')->exists($locked->logo_path)
            ) {
                $errors['logo'] = 'Upload your business logo.';
            }

            if (! $organization->hotels()
                ->where('status', 'active')->exists()) {
                $errors['location'] = 'An active location is required.';
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            if (! $locked->hasCompletedOnboarding()) {
                $locked->forceFill([
                    'onboarding_status' => 'completed',
                    'onboarding_step' => 4,
                    'onboarding_completed_at' => now(),
                ])->save();
            }
        });

        return response()->json([
            'message' => 'Business profile setup completed.',
            'data' => $this->resource($business->refresh()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function dashboard(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $organization = $this->ownerAccess($request, $business);

        abort_unless(
            $business->hasCompletedOnboarding(),
            403,
            'Complete your business profile first.'
        );

        $locations = $organization->hotels()
            ->where('status', 'active');

        return response()->json([
            'data' => [
                'business' => $this->resource($business),
                'statistics' => [
                    'locations' => (clone $locations)->count(),
                    'employees' => DB::table('organization_memberships')
                        ->where('organization_id', $organization->id)
                        ->where('status', 'active')
                        ->count(),
                    'outlets' => DB::table('outlets')
                        ->whereIn(
                            'hotel_id',
                            (clone $locations)->select('id')
                        )->count(),
                    'tables' => DB::table('outlet_tables')
                        ->whereIn(
                            'hotel_id',
                            (clone $locations)->select('id')
                        )->count(),
                ],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
