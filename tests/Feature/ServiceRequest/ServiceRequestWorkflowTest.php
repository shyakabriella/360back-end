<?php

namespace Tests\Feature\ServiceRequest;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\CustomerSession\Services\SessionExpirationService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\ServiceRequest\Events\ServiceRequestAcknowledged;
use App\Modules\ServiceRequest\Events\ServiceRequestCreated;
use App\Modules\ServiceRequest\Events\ServiceRequestEscalated;
use App\Modules\ServiceRequest\Events\ServiceRequestEvent;
use App\Modules\ServiceRequest\Events\ServiceRequestPriorityChanged;
use App\Modules\ServiceRequest\Policies\ServiceRequestAuthorization;
use App\Modules\ServiceRequest\Services\CustomerServiceRequestService;
use App\Modules\ServiceRequest\Services\ServiceRequestEscalationService;
use App\Modules\ServiceRequest\Services\ServiceRequestLifecycleService;
use App\Modules\ServiceRequest\Services\ServiceRequestPriorityService;
use App\Modules\ServiceRequest\Services\ServiceRequestSessionSynchronizationService;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ServiceRequestWorkflowTest extends TestCase
{
    private array $overrides = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' ||
            config('database.connections.sqlite.url')) {
            throw new \RuntimeException('Only isolated SQLite memory is permitted.');
        }

        DB::purge('sqlite');
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));

        foreach ([
            'create_users_table', 'create_personal_access_tokens_table', 'add_authentication_fields_to_users_table',
            'create_module_one_tenant_tables',
            'create_department_templates_table', 'create_departments_table', 'create_outlets_table',
            'create_outlet_memberships_table',
            'create_outlet_service_areas_table', 'create_outlet_operating_hours_table', 'create_outlet_tables_table',
            'create_table_qr_codes_table', 'create_customer_sessions_table', 'create_customer_session_participants_table',
            'create_customer_session_histories_table', 'create_customer_service_requests_table', 'create_customer_service_request_histories_table',
            'enforce_service_request_integrity',
        ] as $name) {
            $files = glob(database_path('migrations/*_'.$name.'.php'));
            $this->assertCount(1, $files);
            (require $files[0])->up();
        }

        $settings = $this->createMock(HotelSettingsRepository::class);
        $settings->method('getOverrides')->willReturnCallback(fn (Hotel $hotel): array => $this->overrides[$hotel->id] ?? []);
        $this->app->instance(HotelSettingsRepository::class, $settings);

        $hotelAccess = $this->createMock(HotelQrAccessVerifier::class);
        $hotelAccess->method('allowsQrAccess')->willReturnCallback(fn (Hotel $hotel): bool => $hotel->status === 'active');
        $this->app->instance(HotelQrAccessVerifier::class, $hotelAccess);

        Gate::define(
            'outlets.create',
            fn (User $user, Hotel $hotel): bool => false
        );

    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    public function test_customer_creation_retries_and_withdrawal_are_scoped_and_private(): void
    {
        [$session, $participant, $token] = $this->visit();
        [, $otherParticipantToken] = $this->participant($session);
        $this->overrides[$session->hotel_id] = ['restaurant' => ['waiter_response_seconds' => 90]];
        $data = $this->payload();
        $url = '/api/v1/customer/service-requests';

        $this->postJson($url, $data)->assertUnauthorized();
        $this->postJson($url, $data, $this->bearer('1|employee-token'))->assertUnauthorized();

        $response = $this->postJson($url, $data, $this->bearer($token))->assertCreated()
            ->assertJsonPath('created', true)->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.staff_note')->assertJsonMissingPath('data.idempotency_key')
            ->assertJsonMissingPath('data.customer_session_participant_id');
        $id = $response->json('data.public_id');
        $record = CustomerServiceRequest::where('public_id', $id)->firstOrFail();
        $this->assertSame(90.0, $record->requested_at->diffInSeconds($record->response_due_at));

        $this->getJson($url.'/'.$id, $this->bearer($otherParticipantToken))->assertNotFound();
        [, , $otherSessionToken] = $this->visit();
        $this->getJson($url.'/'.$id, $this->bearer($otherSessionToken))->assertNotFound();
        $this->postJson($url, [...$data, 'customer_note' => 'Changed'], $this->bearer($token))
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->postJson($url, $this->payload(), $this->bearer($token))->assertUnprocessable();

        $this->overrides[$session->hotel_id]['restaurant']['call_waiter_enabled'] = false;
        $this->postJson($url, $data, $this->bearer($token))->assertOk()
            ->assertJsonPath('created', false)->assertJsonPath('data.public_id', $id);
        $this->assertDatabaseCount('customer_service_request_histories', 1);

        $this->postJson($url.'/'.$id.'/withdraw', [], $this->bearer($token))->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson($url.'/'.$id.'/withdraw', [], $this->bearer($token))->assertOk();
        $this->assertNull($record->refresh()->active_slot);
        $this->assertDatabaseCount('customer_service_request_histories', 2);

        $this->postJson($url, $this->payload(), $this->bearer($token))->assertUnprocessable();
        $participant->forceFill(['revoked_at' => now(), 'status' => 'revoked'])->save();
        $this->postJson($url, $data, $this->bearer($token))->assertUnauthorized();
    }

    public function test_closed_restaurant_stops_orders_but_allows_assistance_and_payment_requests(): void
    {
        [$session, , $token] = $this->visit();
        $session->outlet->forceFill(['operational_status' => 'closed'])->save();
        $url = '/api/v1/customer/service-requests';

        $this->postJson($url, $this->payload('make_order'), $this->bearer($token))
            ->assertUnprocessable()->assertJsonValidationErrors('outlet');
        foreach (['call_waiter', 'request_payment'] as $type) {
            $this->postJson($url, $this->payload($type), $this->bearer($token))->assertCreated();
        }

        $session->forceFill(['status' => 'payment_pending'])->save();
        $this->postJson($url, $this->payload('make_order'), $this->bearer($token))->assertForbidden();

        [$pending, , $pendingToken] = $this->visit('pending');
        $pending->outlet->forceFill(['operational_status' => 'closed'])->save();
        $this->postJson($url, $this->payload(), $this->bearer($pendingToken))->assertCreated();
        $this->postJson($url, $this->payload('make_order'), $this->bearer($pendingToken))->assertForbidden();
        $pending->forceFill(['request_expires_at' => now()])->save();
        $this->postJson($url, $this->payload(), $this->bearer($pendingToken))->assertUnauthorized();
    }

    public function test_staff_transitions_timestamps_idempotency_and_financial_boundary(): void
    {
        [$session, $participant, $token, $actor] = $this->visit();
        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $lifecycle = app(ServiceRequestLifecycleService::class);
        $request = $this->createRequest($session, $participant, $token);
        $this->travel(5)->seconds();

        $request = $lifecycle->transition($hotel, $outlet, $request, $actor, 'acknowledged');
        $this->assertSame($actor->id, $request->acknowledged_by);
        $this->assertSame(5, $request->responseTimeSeconds());
        $lifecycle->transition($hotel, $outlet, $request, $actor, 'acknowledged');
        $request = $lifecycle->transition($hotel, $outlet, $request, $actor, 'in_progress');
        $this->assertNotNull($request->started_at);
        $request = $lifecycle->transition($hotel, $outlet, $request, $actor, 'completed');
        $this->assertNotNull($request->completed_at);
        $this->assertNull($request->active_slot);
        $this->assertSame(4, $request->histories()->count());

        try {
            $lifecycle->transition($hotel, $outlet, $request, $actor, 'acknowledged');
            $this->fail('Expected terminal requests to remain closed.');
        } catch (ValidationException) {
            $this->assertSame('completed', $request->refresh()->status);
        }

        $payment = $this->createRequest($session, $participant, $token, 'request_payment');
        $payment = $lifecycle->transition($hotel, $outlet, $payment, $actor, 'acknowledged');
        try {
            $lifecycle->transition($hotel, $outlet, $payment, $actor, 'completed');
            $this->fail('Expected completion to require financial resolution.');
        } catch (ValidationException) {
            $this->assertSame('acknowledged', $payment->refresh()->status);
            $this->assertSame(2, $payment->histories()->count());
        }

        $cancelled = $lifecycle->transition($hotel, $outlet, $payment, $actor, 'cancelled', 'Handled independently');
        $this->assertSame('Handled independently', $cancelled->closure_reason);
        $this->assertNotNull($cancelled->cancelled_at);
        $request = $this->createRequest($session, $participant, $token);
        $rejected = $lifecycle->transition($hotel, $outlet, $request, $actor, 'rejected', 'Duplicate staff dispatch');
        $this->assertNotNull($rejected->rejected_at);
    }

    public function test_events_and_priority_follow_the_outer_commit_and_rollback(): void
    {
        [$session, $participant, $token, $actor] = $this->visit();
        $events = [];
        Event::listen([ServiceRequestCreated::class, ServiceRequestPriorityChanged::class, ServiceRequestAcknowledged::class], function (ServiceRequestEvent $event) use (&$events): void {
            $events[] = $event;
        });
        $record = DB::transaction(function () use ($session, $participant, $token, &$events): CustomerServiceRequest {
            $record = $this->createRequest($session, $participant, $token);
            $this->assertSame([], $events);

            return $record;
        });

        $this->assertInstanceOf(ServiceRequestCreated::class, $events[0]);
        $this->assertSame($record->public_id, $events[0]->requestPublicId);
        $this->assertStringNotContainsString($token, json_encode($events, JSON_THROW_ON_ERROR));
        $priority = app(ServiceRequestPriorityService::class);

        DB::beginTransaction();
        try {
            $priority->change($session->hotel, $session->outlet, $record, $actor, ['priority' => 'urgent', 'reason' => 'Urgent assistance']);
            $this->assertCount(1, $events);
            $this->assertSame(2, $record->histories()->count());
        } finally {
            DB::rollBack();
        }
        $this->assertCount(1, $events);
        $this->assertDatabaseCount('customer_service_request_histories', 1);
        $this->assertSame('normal', $record->refresh()->priority);

        $priority->change($session->hotel, $session->outlet, $record, $actor, ['priority' => 'high', 'reason' => 'Assistance']);
        $priority->change($session->hotel, $session->outlet, $record, $actor, ['priority' => 'high', 'reason' => 'Assistance']);
        $this->assertCount(2, $events);
        app(ServiceRequestLifecycleService::class)->transition($session->hotel, $session->outlet, $record, $actor, 'acknowledged');
        $this->assertInstanceOf(ServiceRequestAcknowledged::class, $events[2]);
    }

    public function test_automatic_escalation_measures_from_response_deadline_and_is_retry_safe(): void
    {
        [$session, $participant, $token] = $this->visit();
        $this->overrides[$session->hotel_id] = [
            'restaurant' => ['waiter_response_seconds' => 30],
            'notifications' => ['escalation_seconds' => 20],
        ];
        $record = $this->createRequest($session, $participant, $token);
        $originalDeadline = $record->response_due_at;
        $originalRequestedAt = $record->requested_at;
        Event::fake([ServiceRequestEscalated::class]);

        $this->travel(49)->seconds();
        $this->artisan('irp:service-requests-escalate')->expectsOutput('Examined: 1. Escalated: 0. Reconciled: 0. Failed: 0.')->assertSuccessful();
        $this->travel(1)->seconds();
        $this->artisan('irp:service-requests-escalate')->expectsOutput('Examined: 1. Escalated: 1. Reconciled: 0. Failed: 0.')->assertSuccessful();
        $this->artisan('irp:service-requests-escalate')->expectsOutput('Examined: 0. Escalated: 0. Reconciled: 0. Failed: 0.')->assertSuccessful();

        $record->refresh();
        $this->assertSame('pending', $record->status);
        $this->assertSame('high', $record->priority);
        $this->assertEquals($originalDeadline, $record->response_due_at);
        $this->assertEquals($originalRequestedAt, $record->requested_at);
        $this->assertNotNull($record->escalated_at);
        Event::assertDispatchedOnce(ServiceRequestEscalated::class);
    }

    public function test_manual_escalation_requires_scoped_permission_and_assignment_or_supervision(): void
    {
        [$session, $participant, $token, $actor] = $this->visit();
        $record = $this->createRequest($session, $participant, $token);
        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $service = app(ServiceRequestEscalationService::class);
        $this->assignServiceOutlet($session, $actor);

        // Initially the employee has no supervisor access.
        Gate::define(
            'service-requests.view-all',
            fn (User $user, Hotel $hotel, $outlet): bool => false
        );

        Gate::define('service-requests.escalate', fn (User $user, Hotel $scopeHotel, $scopeOutlet): bool => $user->id === $actor->id
            && $scopeHotel->id === $hotel->id && $scopeOutlet->id === $outlet->id);
        try {
            $service->manual($hotel, $outlet, $record, $actor, 'Supervisor follow-up');
            $this->fail('Expected an unassigned waiter to be denied.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertNull($record->refresh()->escalated_at);
        }

        Gate::define('service-requests.view-all', fn (User $user, Hotel $scopeHotel, $scopeOutlet): bool => $user->id === $actor->id
            && $scopeHotel->id === $hotel->id && $scopeOutlet->id === $outlet->id);
        $record = $service->manual($hotel, $outlet, $record, $actor, 'Supervisor follow-up');
        $this->assertNotNull($record->escalated_at);
        $service->manual($hotel, $outlet, $record, $actor, 'Supervisor follow-up');
        $this->assertSame(1, $record->histories()->where('event', 'request_escalated')->where('performed_by', $actor->id)->count());

        [$other] = $this->visit();
        $this->expectException(HttpException::class);
        app(ServiceRequestAuthorization::class)->authorize($actor, $other->hotel, $other->outlet, 'service-requests.escalate', $record);
    }

    public function test_staff_http_binding_filters_and_tenant_isolation_with_scoped_grants(): void
    {
        [$session, $participant, $token, $actor] = $this->visit();
        $this->assignServiceOutlet($session, $actor);
        [$sameHotel] = $this->visit(hotelId: $session->hotel_id);
        [$differentHotel] = $this->visit();
        $record = $this->createRequest($session, $participant, $token);
        $url = fn (CustomerSession $scope): string => '/api/v1/hotels/'.$scope->hotel->public_id
            .'/outlets/'.$scope->outlet->public_id.'/service-requests';

        foreach (['view', 'view-all', 'escalate'] as $ability) {
            Gate::define('service-requests.'.$ability, fn (User $user, Hotel $hotel, $outlet): bool => $user->id === $actor->id
                && $hotel->id === $session->hotel_id && $outlet->id === $session->outlet_id);
        }

        $routes = collect(Route::getRoutes()->getRoutes())->filter(
            fn ($route): bool => str_starts_with($route->getActionName(), 'App\\Modules\\ServiceRequest\\Controllers\\')
        );
        $this->assertCount(13, $routes);
        $this->getJson($url($session))->assertUnauthorized();
        $headers = $this->bearer($actor->createToken('staff test')->plainTextToken);
        $this->getJson($url($session).'?table='.$session->outletTable->public_id.'&status=pending', $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $record->public_id);
        $this->getJson($url($session).'?table='.$sameHotel->outletTable->public_id, $headers)
            ->assertOk()->assertJsonCount(0, 'data');

        foreach ([$sameHotel, $differentHotel] as $scope) {
            $this->getJson($url($scope).'/'.$record->public_id, $headers)->assertNotFound();
        }
        $this->postJson($url($session).'/'.$record->public_id.'/escalate', ['reason' => 'Supervisor follow-up'], $headers)
            ->assertOk()->assertJsonPath('data.priority', 'high');
    }

    public function test_outlet_membership_restricts_service_request_supervisors(): void
    {
        [$session, $participant, $token, $actor] = $this->visit();

        [$other, $otherParticipant, $otherToken] = $this->visit(
            hotelId: $session->hotel_id
        );

        $this->assertNotSame(
            $session->outlet_id,
            $other->outlet_id
        );

        $this->assignServiceOutlet($session, $actor);

        $record = $this->createRequest(
            $session,
            $participant,
            $token
        );

        $otherRecord = $this->createRequest(
            $other,
            $otherParticipant,
            $otherToken
        );

        foreach (['view', 'view-all'] as $ability) {
            Gate::define(
                'service-requests.'.$ability,
                fn (User $user, Hotel $hotel, $outlet): bool => $user->id === $actor->id &&
                    $hotel->id === $session->hotel_id
            );
        }

        $url = fn (CustomerSession $scope): string => '/api/v1/hotels/'.$scope->hotel->public_id
            .'/outlets/'.$scope->outlet->public_id
            .'/service-requests';

        $headers = $this->bearer(
            $actor->createToken('outlet isolation test')->plainTextToken
        );

        $this->getJson($url($session), $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_id', $record->public_id);

        $this->getJson($url($other), $headers)
            ->assertNotFound();

        $this->getJson(
            $url($other).'/'.$otherRecord->public_id,
            $headers
        )->assertNotFound();

        $session->outlet->memberships()
            ->where('user_id', $actor->id)
            ->update(['status' => 'inactive']);

        $this->getJson($url($session), $headers)
            ->assertNotFound();
    }

    public function test_batch_isolates_invalid_configuration_to_the_affected_request(): void
    {
        [$invalid, $firstParticipant, $firstToken] = $this->visit();
        [$valid, $secondParticipant, $secondToken] = $this->visit();
        $first = $this->createRequest($invalid, $firstParticipant, $firstToken);
        $second = $this->createRequest($valid, $secondParticipant, $secondToken);
        $this->overrides[$invalid->hotel_id] = ['notifications' => ['escalation_seconds' => 5]];
        $this->travel(10)->minutes();

        $this->artisan('irp:service-requests-escalate')
            ->expectsOutput('Request '.$first->public_id.' failed (ValidationException).')
            ->expectsOutput('Examined: 2. Escalated: 1. Reconciled: 0. Failed: 1.')
            ->assertFailed();
        $this->assertNull($first->refresh()->escalated_at);
        $this->assertNotNull($second->refresh()->escalated_at);
    }

    public function test_session_reconciliation_preserves_financial_requests_and_is_idempotent(): void
    {
        [$session, $participant, $token] = $this->visit();
        $assistance = $this->createRequest($session, $participant, $token);
        $payment = $this->createRequest($session, $participant, $token, 'request_payment');
        $this->travel(5)->minutes();
        $session->forceFill(['status' => 'completed'])->save();

        $this->artisan('irp:service-requests-escalate', ['--reconcile' => true])
            ->expectsOutput('Examined: 0. Escalated: 0. Reconciled: 1. Failed: 0.')->assertSuccessful();
        $this->assertSame('cancelled', $assistance->refresh()->status);
        $this->assertNotNull($assistance->cancelled_at);
        $this->assertNull($assistance->active_slot);
        $this->assertSame('system', $assistance->histories()->latest('id')->firstOrFail()->actor_type);
        $this->assertSame('pending', $payment->refresh()->status);
        $this->assertNull($payment->escalated_at);
        $this->assertSame(0, app(ServiceRequestSessionSynchronizationService::class)->synchronize($session->id));
        $this->assertSame(2, $assistance->histories()->count());
    }

    public function test_module09_expiration_synchronizes_waiter_requests_after_commit(): void
    {
        config(['service_requests.schedule_enabled' => true]);
        [$session, $participant, $token] = $this->visit('pending');
        $record = $this->createRequest($session, $participant, $token);
        $this->travel(10)->minutes();

        DB::transaction(function () use ($record): void {
            $this->assertSame(1, app(SessionExpirationService::class)->expirePending());
            $this->assertSame('pending', $record->refresh()->status);
        });

        $this->assertSame('cancelled', $record->refresh()->status);
        $this->assertSame('Customer session expired', $record->closure_reason);
    }

    public function test_integrity_triggers_reject_inconsistent_slots_and_cross_session_history(): void
    {
        [$session, $participant, $token] = $this->visit();
        [, $otherParticipant] = $this->visit();
        $record = $this->createRequest($session, $participant, $token);

        try {
            DB::table('customer_service_requests')->where('id', $record->id)->update(['active_slot' => null]);
            $this->fail('Expected invalid active slot to fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Invalid customer service request integrity', $exception->getMessage());
        }

        $this->expectException(QueryException::class);
        $record->histories()->create([
            'customer_session_participant_id' => $otherParticipant->id,
            'actor_type' => 'customer', 'event' => 'request_withdrawn',
        ]);
    }

    public function test_modules_migrations_roll_back_and_reapply(): void
    {
        $paths = glob(database_path('migrations/*_create_customer_service_request*_table.php'));
        $paths[] = glob(database_path('migrations/*_enforce_service_request_integrity.php'))[0];

        foreach (array_reverse($paths) as $path) {
            (require $path)->down();
        }
        $this->assertFalse(Schema::hasTable('customer_service_requests'));

        foreach ($paths as $path) {
            (require $path)->up();
        }
        $this->assertTrue(Schema::hasTable('customer_service_request_histories'));
    }

    private function assignServiceOutlet(
        CustomerSession $session,
        User $actor
    ): void {
        $session->outlet->memberships()->create([
            'user_id' => $actor->id,
            'assignment_type' => 'manager',
            'status' => 'active',
            'assigned_by' => $actor->id,
            'assigned_at' => now(),
        ]);
    }

    private function visit(string $status = 'active', ?int $hotelId = null): array
    {
        $actor = User::factory()->create()->refresh();
        $hotelId ??= Hotel::factory()->create(['status' => 'active'])->id;
        $outletId = DB::table('outlets')->insertGetId([
            'public_id' => (string) Str::ulid(), 'hotel_id' => $hotelId, 'name' => 'Restaurant',
            'code' => Str::random(8), 'slug' => 'restaurant-'.Str::random(8), 'type' => 'restaurant', 'status' => 'active', 'operational_status' => 'open',
        ]);
        $tableId = DB::table('outlet_tables')->insertGetId([
            'public_id' => (string) Str::ulid(), 'hotel_id' => $hotelId, 'outlet_id' => $outletId,
            'name' => 'Table one', 'code' => 'T1', 'shape' => 'square', 'status' => 'active',
            'service_status' => $status === 'pending' ? 'available' : 'occupied',
        ]);
        $qrId = DB::table('table_qr_codes')->insertGetId([
            'public_id' => (string) Str::ulid(), 'hotel_id' => $hotelId, 'outlet_table_id' => $tableId,
            'token' => (string) Str::uuid(), 'token_hash' => hash('sha256', (string) Str::uuid()), 'generated_at' => now(), 'generated_by' => $actor->id,
        ]);
        $session = new CustomerSession;
        $session->forceFill([
            'hotel_id' => $hotelId, 'outlet_id' => $outletId, 'outlet_table_id' => $tableId, 'table_qr_code_id' => $qrId,
            'status' => $status, 'requested_at' => now(), 'request_expires_at' => now()->addMinutes(10),
        ])->save();
        [$participant, $token] = $this->participant($session);

        return [$session, $participant, $token, $actor];
    }

    private function participant(CustomerSession $session): array
    {
        $tokens = app(CustomerTokenService::class);
        $token = $tokens->generate();
        $participant = new CustomerSessionParticipant;
        $participant->forceFill([
            'customer_session_id' => $session->id, 'token_hash' => $tokens->hash($token),
            'status' => 'active', 'joined_at' => now(), 'expires_at' => now()->addHour(),
        ])->save();

        return [$participant, $token];
    }

    private function payload(string $type = 'call_waiter'): array
    {
        return ['request_type' => $type, 'idempotency_key' => (string) Str::uuid()];
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function createRequest(CustomerSession $session, CustomerSessionParticipant $participant, string $token, string $type = 'call_waiter'): CustomerServiceRequest
    {
        return app(CustomerServiceRequestService::class)->create($session, $participant, $token, $this->payload($type))['request'];
    }
}
