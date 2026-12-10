<?php

namespace App\Modules\CustomerSession\Middleware;

use App\Modules\CustomerSession\Services\ParticipantCredentialService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCustomerSession
{
    public function __construct(
        private ParticipantCredentialService $credentials,
        private HotelQrAccessVerifier $hotels
    ) {}

    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $token = $request->bearerToken();

        abort_unless(is_string($token), 401);

        $participant = $this->credentials->authenticate($token);

        $session = $participant->customerSession;

        $hotel = $session->hotel;

        abort_unless(
            $hotel && $this->hotels->allowsQrAccess($hotel),
            403
        );

        $request->attributes->set(
            'customer_participant',
            $participant
        );

        $request->attributes->set(
            'customer_session',
            $session
        );

        $response = $next($request);

        $response->headers->set(
            'Cache-Control',
            'private, no-store'
        );

        return $response;
    }
}
