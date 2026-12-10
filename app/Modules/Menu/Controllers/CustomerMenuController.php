<?php

namespace App\Modules\Menu\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MenuItemImage;
use App\Modules\Menu\Services\CustomerMenuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CustomerMenuController extends Controller
{
    public function index(
        Request $request,
        CustomerMenuService $service
    ) {
        $session = $request->attributes->get(
            'customer_session'
        );

        $participant = $request->attributes->get(
            'customer_participant'
        );

        abort_unless($session && $participant, 401);

        $data = $request->validate([
            'language' => ['nullable', 'in:en,fr,rw,sw'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $service->get(
                $session,
                $participant,
                $data['language'] ?? 'en'
            ),
        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }

    public function image(
        Request $request,
        string $image,
        CustomerMenuService $service
    ) {
        $session = $request->attributes->get(
            'customer_session'
        );

        $participant = $request->attributes->get('customer_participant');

        abort_unless($session && $participant, 401);

        $service->authorizeBrowsing($session, $participant);

        $record = MenuItemImage::query()
            ->where('public_id', $image)
            ->whereHas('menuItem', function ($query) use ($session) {
                $query->where('hotel_id', $session->hotel_id)
                    ->where('outlet_id', $session->outlet_id)
                    ->where('status', 'active')
                    ->whereHas('menu', function ($menu) use ($session) {
                        $menu->where('hotel_id', $session->hotel_id)
                            ->where('outlet_id', $session->outlet_id)
                            ->where('status', 'published')
                            ->whereNotNull('published_at');
                    })
                    ->whereHas('category', fn ($category) => $category->where('status', 'active')
                    );
            })
            ->firstOrFail();

        $disk = Storage::disk(
            config('menu_content.image_disk', 'local')
        );

        abort_unless(
            $disk->exists($record->storage_path),
            404
        );

        return $disk->response(
            $record->storage_path,
            $record->public_id,
            [
                'Content-Type' => $record->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ],
            'inline'
        );
    }
}
