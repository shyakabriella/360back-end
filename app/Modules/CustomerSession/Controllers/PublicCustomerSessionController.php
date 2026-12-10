<?php

namespace App\Modules\CustomerSession\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CustomerSession\Resources\CustomerSessionResource;
use App\Modules\CustomerSession\Services\CustomerSessionService;
use Illuminate\Http\Request;

class PublicCustomerSessionController extends Controller
{
    public function store(
        Request $request,
        CustomerSessionService $service
    ) {
        $result = $service->requestFromQr(
            $request->all()
        );

        return response()->json([
            'success' => true,
            'data' => [
                'session' => new CustomerSessionResource(
                    $result['session']
                ),
                'participant_public_id' => $result['participant']->public_id,
                'access_token' => $result['access_token'],
                'token_type' => 'Bearer',
                'expires_at' => $result['participant']->expires_at,
            ],
        ], 201)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function current(Request $request)
    {
        $session = $request->attributes->get(
            'customer_session'
        );

        $participant = $request->attributes->get(
            'customer_participant'
        );

        abort_unless($session && $participant, 401);

        return response()->json([
            'success' => true,
            'data' => [
                'session' => new CustomerSessionResource($session),
                'participant_public_id' => $participant->public_id,
                'participant_type' => $participant->participant_type,
                'expires_at' => $participant->expires_at,
            ],
        ]);
    }
}
