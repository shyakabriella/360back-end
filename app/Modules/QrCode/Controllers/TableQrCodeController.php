<?php

namespace App\Modules\QrCode\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\QrCode\Resources\TableQrCodeResource;
use App\Modules\QrCode\Services\BulkQrCodeService;
use App\Modules\QrCode\Services\QrImageService;
use App\Modules\QrCode\Services\TableQrCodeService;
use Illuminate\Http\Request;

class TableQrCodeController extends Controller
{
    public function index(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeScope(
            'qr-codes.view', $hotel, $outlet
        );

        $codes = TableQrCode::query()
            ->where('hotel_id', $hotel->id)
            ->whereHas('outletTable', fn ($query) => $query->where('outlet_id', $outlet->id)
            )
            ->with('outletTable')
            ->latest('id')
            ->paginate(20);

        return TableQrCodeResource::collection($codes);
    }

    public function show(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table
    ) {
        $this->authorizeScope(
            'qr-codes.view', $hotel, $outlet, $table
        );

        return new TableQrCodeResource(
            $this->findQr($hotel, $table)
        );
    }

    public function generate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableQrCodeService $service
    ) {
        $this->authorizeScope(
            'qr-codes.generate', $hotel, $outlet, $table
        );

        return new TableQrCodeResource(
            $service->generate(
                $hotel,
                $outlet,
                $table,
                $request->user()
            )
        );
    }

    public function regenerate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableQrCodeService $service
    ) {
        $this->authorizeScope(
            'qr-codes.regenerate', $hotel, $outlet, $table
        );

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return new TableQrCodeResource(
            $service->regenerate(
                $hotel,
                $outlet,
                $table,
                $request->user(),
                $data['reason']
            )
        );
    }

    public function revoke(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableQrCodeService $service
    ) {
        $this->authorizeScope(
            'qr-codes.revoke', $hotel, $outlet, $table
        );

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return new TableQrCodeResource(
            $service->revoke(
                $hotel,
                $outlet,
                $table,
                $request->user(),
                $data['reason']
            )
        );
    }

    public function bulkGenerate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        BulkQrCodeService $service
    ) {
        $this->authorizeScope(
            'qr-codes.bulk-generate', $hotel, $outlet
        );

        $data = $request->validate([
            'tables' => ['required', 'array', 'min:1', 'max:100'],
            'tables.*' => ['required', 'ulid', 'distinct'],
        ]);

        return TableQrCodeResource::collection(
            $service->generate(
                $hotel,
                $outlet,
                $request->user(),
                $data['tables']
            )
        );
    }

    public function download(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        QrImageService $images
    ) {
        $this->authorizeScope(
            'qr-codes.download', $hotel, $outlet, $table
        );

        $qr = $this->findQr($hotel, $table);

        abort_unless($qr->isActive(), 404);

        $svg = $images->svg($qr->token);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="table-'.$table->public_id.'.svg"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function printCard(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        QrImageService $images
    ) {
        $this->authorizeScope(
            'qr-codes.print', $hotel, $outlet, $table
        );

        $qr = $this->findQr($hotel, $table);

        abort_unless($qr->isActive(), 404);

        return response()->view(
            'qr-codes.table-card',
            [
                'hotelName' => $hotel->name,
                'outletName' => $outlet->name,
                'tableCode' => $table->code,
                'qrImage' => base64_encode(
                    $images->svg($qr->token)
                ),
            ]
        )->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; frame-ancestors 'none'",
        ]);
    }

    public function history(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table
    ) {
        $this->authorizeScope(
            'qr-codes.history.view', $hotel, $outlet, $table
        );

        $qr = $this->findQr($hotel, $table);

        return response()->json([
            'data' => $qr->histories()
                ->with('performedBy:id,name')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    private function findQr(
        Hotel $hotel,
        OutletTable $table
    ): TableQrCode {
        return TableQrCode::query()
            ->where('hotel_id', $hotel->id)
            ->where('outlet_table_id', $table->id)
            ->firstOrFail();
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        ?OutletTable $table = null
    ): void {
        app(OutletAccess::class)->authorize(
            $permission,
            $hotel,
            $outlet
        );

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        if ($table) {
            abort_unless(
                (int) $table->hotel_id === (int) $hotel->id &&
                (int) $table->outlet_id === (int) $outlet->id,
                404
            );
        }
    }
}
