<?php

namespace App\Modules\CustomerSession\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\CustomerSession\Services\SessionInvitationService;
use App\Modules\Outlet\Services\OutletAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionParticipantController extends Controller
{
    public function index(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ) {
        $this->authorizeScope(
            'customer-sessions.participants.view',
            $hotel, $outlet, $session
        );

        $participants = $session->participants()
            ->orderBy('id')
            ->paginate(20);

        $participants->through(fn ($participant) => [
            'public_id' => $participant->public_id,
            'display_name' => $participant->display_name,
            'participant_type' => $participant->participant_type,
            'status' => $participant->status,
            'joined_at' => $participant->joined_at,
            'expires_at' => $participant->expires_at,
            'revoked_at' => $participant->revoked_at,
        ]);

        return response()->json($participants)
            ->header('Cache-Control', 'private, no-store');
    }

    public function invite(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        SessionInvitationService $service
    ) {
        $this->authorizeScope(
            'customer-sessions.participants.add',
            $hotel, $outlet, $session
        );

        return response()->json([
            'data' => $service->issue(
                $hotel, $outlet, $session, $request->user()
            ),
        ], 201)->header(
            'Cache-Control',
            'private, no-store'
        );
    }

    public function revoke(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        string $participant,
        SessionApprovalService $approval
    ) {
        $this->authorizeScope(
            'customer-sessions.participants.revoke',
            $hotel, $outlet, $session
        );

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use (
            $hotel, $outlet, $session, $participant,
            $approval, $request, $data
        ) {
            [$table, $session] = $approval->lockContext(
                $hotel, $outlet, $session
            );

            if ($session->isTerminal()) {
                throw ValidationException::withMessages([
                    'session' => 'Session has already ended.',
                ]);
            }

            $guest = $session->participants()
                ->where('public_id', $participant)
                ->lockForUpdate()
                ->firstOrFail();

            if ($guest->revoked_at !== null) {
                return;
            }

            $guest->forceFill([
                'status' => 'revoked',
                'revoked_at' => now(),
            ])->save();

            $session->histories()->create([
                'performed_by' => $request->user()->id,
                'actor_type' => 'staff',
                'event' => 'participant_revoked',
                'reason' => $data['reason'],
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Customer access revoked.',
        ]);
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ): void {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id &&
            (int) $session->hotel_id === (int) $hotel->id &&
            (int) $session->outlet_id === (int) $outlet->id,
            404
        );

        app(OutletAccess::class)->authorize(
            $permission,
            $hotel,
            $outlet
        );
    }
}
