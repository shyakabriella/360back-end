<?php

namespace App\Modules\Settings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Modules\Settings\Requests\UpdateHotelSettingsRequest;
use App\Modules\Settings\Services\HotelSettingsService;
use App\Modules\Settings\Services\SettingsPermissionService;
use App\Modules\Settings\Services\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SettingsController extends Controller
{
    public function defaults(
        SettingsRegistry $registry
    ): JsonResponse {
        Gate::authorize('settings.defaults.view');

        return response()->json([
            'success' => true,
            'data' => $registry->defaults(),
            'meta' => [
                'categories' => count($registry->categories()),
                'settings_count' => $registry->count(),
            ],
        ]);
    }

    public function categories(
        Request $request,
        Hotel $hotel,
        SettingsRegistry $registry,
        SettingsPermissionService $permissions
    ): JsonResponse {
        Gate::authorize('manage', [$hotel, 'hotels.view']);
        $categories = [];

        foreach ($registry->categories() as $category) {
            $canView = $request->user()->can(
                $permissions->permission($category, 'view'),
                $hotel
            );

            if (! $canView) {
                continue;
            }

            $categories[] = [
                'key' => $category,

                'name' => ucwords(
                    str_replace('_', ' ', $category)
                ),

                'can_update' => $request->user()->can(
                    $permissions->permission(
                        $category,
                        'update'
                    ),
                    $hotel
                ),

                'settings_count' => count(
                    $registry->category($category)
                ),
            ];
        }

        abort_if($categories === [], 403);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    public function index(
        Request $request,
        Hotel $hotel,
        SettingsRegistry $registry,
        SettingsPermissionService $permissions,
        HotelSettingsService $settings
    ): JsonResponse {
        Gate::authorize('manage', [$hotel, 'hotels.view']);
        $allowed = [];

        foreach ($registry->categories() as $category) {
            if ($request->user()->can(
                $permissions->permission($category, 'view'),
                $hotel
            )) {
                $allowed[] = $category;
            }
        }

        abort_if($allowed === [], 403);

        $resolved = $settings->all($hotel);

        return response()->json([
            'success' => true,
            'data' => array_intersect_key(
                $resolved,
                array_flip($allowed)
            ),
        ]);
    }

    public function show(
        Hotel $hotel,
        string $category,
        SettingsPermissionService $permissions,
        HotelSettingsService $settings
    ): JsonResponse {
        Gate::authorize(
            $permissions->permission($category, 'view'),
            $hotel
        );

        return response()->json([
            'success' => true,
            'category' => $category,
            'data' => $settings->category(
                $hotel,
                $category
            ),
        ]);
    }

    public function update(
        UpdateHotelSettingsRequest $request,
        Hotel $hotel,
        string $category,
        HotelSettingsService $settings
    ): JsonResponse {
        $result = $settings->update(
            $hotel,
            $category,
            $request->validated()['settings'],
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Hotel settings updated successfully.',
            'category' => $category,
            'data' => $result,
        ]);
    }

    public function reset(
        Request $request,
        Hotel $hotel,
        string $category,
        SettingsPermissionService $permissions,
        HotelSettingsService $settings
    ): JsonResponse {
        Gate::authorize(
            $permissions->permission($category, 'update'),
            $hotel
        );

        $result = $settings->reset(
            $hotel,
            $category,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Settings restored to system defaults.',
            'category' => $category,
            'data' => $result,
        ]);
    }
}
