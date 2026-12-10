<?php

namespace App\Modules\CustomerSession\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CustomerSession\Resources\CustomerSessionResource;
use App\Modules\CustomerSession\Services\SessionCredentialRenewalService;
use App\Modules\CustomerSession\Services\SessionInvitationService;
use Illuminate\Http\Request;

class CustomerCredentialController extends Controller
{
    public function join(
        Request $request,
        SessionInvitationService $service
    ) {
        $result = $service->redeem(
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
                'expires_at' => $result['participant']->expires_at,
                'token_type' => 'Bearer',
            ],
        ], 201)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function renew(
        Request $request,
        SessionCredentialRenewalService $service
    ) {
        $participant = $request->attributes->get(
            'customer_participant'
        );

        $token = $request->bearerToken();

        abort_unless(
            $participant && is_string($token),
            401
        );

        return response()->json([
            'success' => true,
            'data' => $service->renew(
                $participant,
                $token
            ),
        ])->header(
            'Cache-Control',
            'private, no-store'
        );
    }
}
