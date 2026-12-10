<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\TableQrCode;
use App\Modules\QrCode\Services\PublicQrResolver;
use App\Modules\QrCode\Services\QrTokenService;
use App\Modules\Settings\Services\HotelSettingsService;
use App\Modules\Table\Services\TableLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CustomerSessionService
{
    public function __construct(
        private QrTokenService $tokens,
        private PublicQrResolver $resolver,
        private TableLifecycleService $tables,
        private ParticipantCredentialService $credentials,
        private HotelSettingsService $settings
    ) {}

    public function requestFromQr(array $data): array
    {
        $data = Validator::make($data, [
            'qr_token' => [
                'required',
                'string',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'guest_count' => [
                'required', 'integer', 'min:1', 'max:100',
            ],
            'display_name' => [
                'nullable', 'string', 'max:100',
            ],
            'device_name' => [
                'nullable', 'string', 'max:100',
            ],
        ])->validate();

        $hash = $this->tokens->hash($data['qr_token']);

        $qr = TableQrCode::query()
            ->where('token_hash', $hash)
            ->firstOrFail();

        $hotel = $qr->hotel;
        $table = $qr->outletTable;
        $outlet = $table?->outlet;

        abort_unless($hotel && $outlet && $table, 404);

        return DB::transaction(function () use (
            $hotel, $outlet, $table, $data, $hash
        ) {
            $table = $this->tables->lockTable(
                $hotel, $outlet, $table
            );

            $qr = TableQrCode::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_table_id', $table->id)
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->firstOrFail();

            $resolved = $this->resolver->resolve(
                $data['qr_token']
            );

            if (! $resolved['service_available']) {
                throw ValidationException::withMessages([
                    'table' => 'Restaurant service is unavailable.',
                ]);
            }

            if (! $table->isAvailable()) {
                throw ValidationException::withMessages([
                    'table' => 'Table is not available for a new visit.',
                ]);
            }

            if ($data['guest_count'] > $table->capacity) {
                throw ValidationException::withMessages([
                    'guest_count' => 'Guest count exceeds table capacity.',
                ]);
            }

            $exists = CustomerSession::query()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->where('outlet_table_id', $table->id)
                ->where(function ($query) {
                    $query->whereIn('status', [
                        'active', 'payment_pending',
                    ])->orWhere(function ($query) {
                        $query->where('status', 'pending')
                            ->where('request_expires_at', '>', now());
                    });
                })
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'table' => 'A visit or pending request already exists.',
                ]);
            }

            $session = new CustomerSession;

            $session->forceFill([
                'hotel_id' => $hotel->id,
                'outlet_id' => $outlet->id,
                'outlet_table_id' => $table->id,
                'table_qr_code_id' => $qr->id,
                'qr_version' => $qr->version,
                'status' => 'pending',
                'source' => 'qr',
                'guest_count' => $data['guest_count'],
                'requested_at' => now(),
                'request_expires_at' => now()->addMinutes(
                    config('customer_sessions.request_timeout_minutes', 10)
                ),
                'last_activity_at' => now(),
            ])->save();

            $duration = (int) $this->settings->get(
                $hotel,
                'restaurant.customer_session_minutes'
            );

            $credentials = $this->credentials
                ->issueForAuthorizedJoin(
                    $session,
                    [
                        'display_name' => $data['display_name'] ?? null,
                        'device_name' => $data['device_name'] ?? null,
                        'participant_type' => 'host',
                    ],
                    $duration
                );

            $session->histories()->create([
                'actor_type' => 'customer',
                'event' => 'session_requested',
                'new_status' => 'pending',
            ]);

            return [
                'session' => $session->fresh(),
                'participant' => $credentials['participant'],
                'access_token' => $credentials['access_token'],
            ];
        });
    }
}
