<?php

namespace App\Modules\QrCode\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCode\Services\PublicQrResolver;
use Illuminate\Http\Request;

class PublicQrController extends Controller
{
    public function resolve(
        Request $request,
        PublicQrResolver $resolver
    ) {
        $token = $request->input('token');

        abort_unless(
            is_string($token) && strlen($token) === 64,
            404
        );

        return response()->json([
            'success' => true,
            'data' => $resolver->resolve($token),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
