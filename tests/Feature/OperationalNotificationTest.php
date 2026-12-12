<?php

use App\Models\BarTicket;
use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Models\Hotel;
use App\Models\KitchenTicket;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Services\BarAudit;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use App\Modules\Kitchen\Contracts\KitchenStaffEligibilityVerifier;
use App\Modules\Notification\Contracts\NotificationTransport;
use App\Modules\Notification\Jobs\ProcessNotification;
use App\Modules\Notification\Services\NotificationDelivery;
use App\Modules\Notification\Services\NotificationSources;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\ServiceRequest\Events\ServiceRequestCreated;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use App\Modules\WaiterAssignment\Services\WaiterAssignmentHistoryService;
use Database\Seeders\NotificationPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
        throw new RuntimeException('Notification tests require isolated in-memory SQLite.');
    }

    DB::purge('sqlite');
    $migrations = [
        'create_users_table', 'create_cache_table', 'create_jobs_table', 'create_personal_access_tokens_table',
        'create_roles_table', 'create_permissions_table', 'create_user_roles_table', 'create_role_permissions_table',
        'add_authentication_fields_to_users_table', 'create_module_one_tenant_tables', 'complete_module_one_role_scaffolds',
        'create_department_templates_table', 'create_departments_table', 'create_outlets_table', 'create_outlet_service_areas_table',
        'create_outlet_memberships_table', 'create_outlet_preparation_stations_table', 'create_outlet_tables_table',
        'create_table_qr_codes_table', 'create_customer_sessions_table', 'create_customer_session_participants_table',
        'create_customer_session_histories_table', 'create_customer_service_requests_table',
        'create_customer_service_request_histories_table', 'enforce_service_request_integrity', 'create_waiter_profiles_table',
        'create_waiter_table_assignments_table', 'create_waiter_session_assignments_table',
        'create_waiter_request_assignments_table', 'create_waiter_assignment_histories_table',
        'create_kitchen_station_profiles_table', 'create_kitchen_staff_assignments_table', 'create_kitchen_tickets_table',
        'create_kitchen_ticket_items_table', 'create_kitchen_ticket_histories_table', 'create_bar_station_profiles_table',
        'create_bar_staff_assignments_table', 'create_bar_tickets_table', 'create_bar_ticket_items_table',
        'create_bar_ticket_histories_table', 'extend_bar_preparation_tracking', 'create_operational_notifications',
    ];

    foreach ($migrations as $name) {
        (require glob(database_path('migrations/*_'.$name.'.php'))[0])->up();
    }

    $employment = $this->createMock(HotelMembershipVerifier::class);
    $employment->method('isActiveMember')->willReturnCallback(fn (Hotel $hotel, User $user): bool => DB::table('outlet_memberships')
        ->join('outlets', 'outlets.id', '=', 'outlet_memberships.outlet_id')->where('outlets.hotel_id', $hotel->id)
        ->where('outlet_memberships.user_id', $user->id)->where('outlet_memberships.status', 'active')->exists());
    $this->app->instance(HotelMembershipVerifier::class, $employment);
    $eligibility = $this->createMock(WaiterEligibilityVerifier::class);
    $eligibility->method('isEligible')->willReturnCallback(fn (Hotel $hotel, $outlet, User $user): bool => DB::table('outlet_memberships')
        ->where('outlet_id', $outlet->id)->where('user_id', $user->id)->where('assignment_type', 'waiter')->exists());
    $this->app->instance(WaiterEligibilityVerifier::class, $eligibility);
    $access = $this->createMock(HotelQrAccessVerifier::class);
    $access->method('allowsQrAccess')->willReturnCallback(fn (Hotel $hotel): bool => $hotel->status === 'active');
    $this->app->instance(HotelQrAccessVerifier::class, $access);
    foreach (['notifications.view', 'service-requests.view', 'customer-sessions.view'] as $ability) {
        Gate::define($ability, fn (User $user, Hotel $hotel, $outlet): bool => DB::table('outlet_memberships')
            ->where('outlet_id', $outlet->id)->where('user_id', $user->id)->where('status', 'active')->exists());
    }
});

afterEach(function (): void {
    DB::purge('sqlite');
});

function notificationVisit(?int $hotel = null): array
{
    $hotel ??= Hotel::factory()->create(['status' => 'active'])->id;
    $outlet = DB::table('outlets')->insertGetId([
        'public_id' => (string) Str::ulid(), 'hotel_id' => $hotel, 'name' => 'Restaurant',
        'code' => Str::random(8), 'slug' => Str::random(12), 'type' => 'restaurant', 'status' => 'active', 'operational_status' => 'open',
    ]);
    $table = DB::table('outlet_tables')->insertGetId([
        'public_id' => (string) Str::ulid(), 'hotel_id' => $hotel, 'outlet_id' => $outlet,
        'code' => 'T1', 'name' => 'Table one', 'shape' => 'square', 'status' => 'active', 'service_status' => 'occupied',
    ]);
    $session = new CustomerSession;
    $session->forceFill([
        'hotel_id' => $hotel, 'outlet_id' => $outlet, 'outlet_table_id' => $table, 'status' => 'active', 'requested_at' => now(),
    ])->save();
    $tokens = app(CustomerTokenService::class);
    $token = $tokens->generate();
    $participant = new CustomerSessionParticipant;
    $participant->forceFill([
        'customer_session_id' => $session->id, 'token_hash' => $tokens->hash($token), 'status' => 'active',
        'participant_type' => 'host', 'joined_at' => now(), 'expires_at' => now()->addHour(),
    ])->save();

    return [$session, $participant, ['Authorization' => 'Bearer '.$token]];
}

function notificationWaiter(CustomerSession $session, bool $assign = true): array
{
    $user = User::factory()->create()->refresh();
    DB::table('outlet_memberships')->insert([
        'outlet_id' => $session->outlet_id, 'user_id' => $user->id, 'status' => 'active', 'assignment_type' => 'waiter',
    ]);
    $profile = new WaiterProfile;
    $profile->forceFill([
        'hotel_id' => $session->hotel_id, 'outlet_id' => $session->outlet_id,
        'user_id' => $user->id, 'status' => 'active', 'availability_status' => 'available',
    ])->save();
    if ($assign) {
        $assignment = new WaiterSessionAssignment;
        $assignment->forceFill([
            'outlet_id' => $session->outlet_id, 'customer_session_id' => $session->id, 'waiter_profile_id' => $profile->id,
            'status' => 'active', 'assignment_source' => 'manual', 'assigned_at' => now(),
        ])->save();
    }

    return [$user, $profile];
}

function notificationRequest(CustomerSession $session, CustomerSessionParticipant $participant): CustomerServiceRequest
{
    $request = new CustomerServiceRequest;
    $request->forceFill([
        'customer_session_id' => $session->id, 'customer_session_participant_id' => $participant->id,
        'idempotency_key' => (string) Str::uuid(), 'request_type' => 'call_waiter', 'requested_at' => now(),
        'status' => 'pending', 'priority' => 'urgent', 'customer_note' => 'private customer note',
    ])->save();
    ServiceRequestCreated::record($request, [
        'actor_type' => 'customer', 'event' => 'request_created', 'new_status' => 'pending',
        'customer_session_participant_id' => $participant->id,
    ]);

    return $request;
}

function notificationEmployeeUrl(CustomerSession $session): string
{
    return '/api/v1/hotels/'.$session->hotel->public_id.'/outlets/'.$session->outlet->public_id.'/notifications';
}

function notificationBearer(User $user): array
{
    auth()->forgetGuards();

    return ['Authorization' => 'Bearer '.$user->createToken('notifications')->plainTextToken];
}

test('captures source histories atomically, recovers the outbox and deduplicates replay', function (): void {
    [$session, $participant] = notificationVisit();
    [$waiter] = notificationWaiter($session);
    DB::beginTransaction();
    notificationRequest($session, $participant);
    $this->assertDatabaseCount('notification_outbox', 1);
    $this->assertDatabaseCount('operational_notifications', 0);
    DB::rollBack();
    $this->assertDatabaseCount('notification_outbox', 0);
    $request = DB::transaction(fn () => notificationRequest($session, $participant));
    app(NotificationSources::class)->append('service_request', $request->histories()->value('id'), 'request_created');

    $this->artisan('irp:notifications-process', ['--reconcile' => true])->assertSuccessful();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseCount('notification_outbox', 1);
    $this->assertDatabaseCount('operational_notifications', 1);
    $this->assertDatabaseHas('notification_recipients', ['user_id' => $waiter->id, 'status' => 'accepted']);
    $this->assertDatabaseCount('notification_delivery_attempts', 1);
    $this->assertDatabaseHas('notification_delivery_attempts', ['sequence' => 1, 'channel' => 'inbox', 'outcome' => 'accepted']);
    expect(Str::isUlid(DB::table('operational_notifications')->value('public_id')))->toBeTrue();
});

test('exposes scoped inbox filters, separate acknowledgment and read, counts, preferences and reporting permissions', function (): void {
    [$session, $participant] = notificationVisit();
    [$waiter] = notificationWaiter($session);
    [$otherOutlet] = notificationVisit($session->hotel_id);
    [$otherHotel] = notificationVisit();
    $request = notificationRequest($session, $participant);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $notice = DB::table('operational_notifications')->first();
    $url = notificationEmployeeUrl($session);
    $this->getJson($url)->assertUnauthorized();
    $this->getJson($url, ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
    $headers = notificationBearer($waiter);
    $this->getJson($url.'?priority=urgent&per_page=1&read=0', $headers)->assertOk()
        ->assertJsonPath('data.0.public_id', $notice->public_id)
        ->assertJsonPath('data.0.alerts.repeat_seconds', 30)->assertJsonPath('meta.per_page', 1)
        ->assertJsonMissingPath('data.0.user_id')->assertJsonMissingPath('data.0.recipient_key')
        ->assertDontSee('private customer note');
    $this->getJson($url.'?per_page=101', $headers)->assertUnprocessable();
    $this->getJson($url.'?category=kitchen', $headers)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($url.'/counts', $headers)->assertOk()->assertJsonPath('data.unread', 1)
        ->assertJsonPath('data.pending_acknowledgment', 1);
    $this->postJson($url.'/'.$notice->public_id.'/acknowledge', [], $headers)->assertOk()->assertJsonPath('data.updated', 1);
    $this->postJson($url.'/'.$notice->public_id.'/acknowledge', [], $headers)->assertOk()->assertJsonPath('data.updated', 0);
    $this->getJson($url.'/counts', $headers)->assertOk()->assertJsonPath('data.unread', 1)
        ->assertJsonPath('data.pending_acknowledgment', 0);
    expect($request->refresh()->status)->toBe('pending');
    $this->postJson($url.'/bulk-read', ['ids' => [$notice->public_id, (string) Str::ulid()]], $headers)->assertNotFound();
    $this->getJson($url.'/'.$notice->public_id, $headers)->assertOk()->assertJsonPath('data.read_at', null);
    $this->postJson($url.'/bulk-read', ['ids' => [$notice->public_id]], $headers)->assertOk()->assertJsonPath('data.updated', 1);
    $this->postJson($url.'/'.$notice->public_id.'/unread', [], $headers)->assertOk()->assertJsonPath('data.updated', 1);
    $this->patchJson($url.'/preferences', ['sound' => false, 'language' => 'rw'], $headers)->assertOk()->assertJsonPath('data.language', 'rw');
    $this->getJson($url.'/'.$notice->public_id, $headers)->assertOk()->assertJsonPath('data.alerts.sound', false);
    $this->getJson($url.'/reports/summary', $headers)->assertForbidden();
    $this->postJson($url.'/reports/'.$notice->public_id.'/retry', [], $headers)->assertForbidden();
    $this->getJson(notificationEmployeeUrl($otherOutlet).'/'.$notice->public_id, $headers)->assertForbidden();
    $this->getJson(notificationEmployeeUrl($otherHotel).'/'.$notice->public_id, $headers)->assertForbidden();

    Gate::define('notifications.report', fn (User $user): bool => $user->id === $waiter->id);
    $this->getJson($url.'/reports/summary', $headers)->assertOk()->assertJsonPath('data.acknowledged', 1);
    $this->getJson($url.'/reports/history', $headers)->assertOk()->assertJsonMissingPath('data.0.recipient_id');
});

test('keeps customer participants and private subscriptions isolated', function (): void {
    [$session, $participant, $headers] = notificationVisit();
    [$otherSession, , $otherHeaders] = notificationVisit($session->hotel_id);
    $tokens = app(CustomerTokenService::class);
    $guestToken = $tokens->generate();
    $guest = new CustomerSessionParticipant;
    $guest->forceFill([
        'customer_session_id' => $session->id, 'token_hash' => $tokens->hash($guestToken), 'status' => 'active',
        'participant_type' => 'guest', 'joined_at' => now(), 'expires_at' => now()->addHour(),
    ])->save();
    $guestHeaders = ['Authorization' => 'Bearer '.$guestToken];
    [$employee] = notificationWaiter($session);
    $request = notificationRequest($session, $participant);
    $request->histories()->create(['actor_type' => 'system', 'event' => 'request_acknowledged', 'new_status' => 'acknowledged']);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $notice = DB::table('operational_notifications')->where('type', 'request_acknowledged')->first();
    $url = '/api/v1/customer/notifications';
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson($url.'/'.$notice->public_id, $otherHeaders)->assertNotFound();
    $this->getJson($url.'/'.$notice->public_id, $guestHeaders)->assertNotFound();
    $this->postJson($url.'/'.$notice->public_id.'/read', [], $headers)->assertOk();
    $this->getJson($url.'/'.$notice->public_id.'/history', $headers)->assertOk()->assertJsonPath('data.0.event', 'read');
    $this->getJson($url.'/'.$notice->public_id.'/history', $guestHeaders)->assertNotFound();
    $this->postJson($url.'/'.$notice->public_id.'/acknowledge', [], $headers)->assertConflict();
    $this->postJson($url.'/'.$notice->public_id.'/unread', [], $headers)->assertNotFound();

    $transport = $this->createMock(NotificationTransport::class);
    $transport->method('channel')->willReturn('broadcast');
    $transport->expects($this->once())->method('authorize')->willReturn(['auth' => 'test-signature']);
    $this->app->instance(NotificationTransport::class, $transport);
    $channel = $this->getJson($url.'/channel', $headers)->assertOk()->json('data.channel');
    $input = ['channel_name' => $channel, 'socket_id' => '123.456'];
    $this->postJson($url.'/channel/auth', $input, $otherHeaders)->assertForbidden();
    $this->postJson($url.'/channel/auth', $input, $guestHeaders)->assertForbidden();
    $employeeHeaders = notificationBearer($employee);
    $employeeChannel = $this->getJson(notificationEmployeeUrl($session).'/channel', $employeeHeaders)->assertOk()->json('data.channel');
    DB::table('outlet_memberships')->insert([
        'outlet_id' => $otherSession->outlet_id, 'user_id' => $employee->id, 'status' => 'active', 'assignment_type' => 'waiter',
    ]);
    $this->postJson(notificationEmployeeUrl($otherSession).'/channel/auth', [
        'channel_name' => $employeeChannel, 'socket_id' => '123.456',
    ], $employeeHeaders)->assertForbidden();
    $this->postJson(notificationEmployeeUrl($session).'/channel/auth', $input, notificationBearer($employee))->assertForbidden();
    auth()->forgetGuards();
    $this->postJson($url.'/channel/auth', $input, $headers)->assertOk()->assertJsonPath('auth', 'test-signature');
    $participant->forceFill(['revoked_at' => now(), 'status' => 'revoked'])->save();
    $this->postJson($url.'/channel/auth', $input, $headers)->assertUnauthorized();
});

test('honors Module 05 overrides and keeps failed sends recoverable', function (): void {
    [$session, $participant] = notificationVisit();
    notificationWaiter($session);
    $repository = $this->createMock(HotelSettingsRepository::class);
    $repository->method('getOverrides')->willReturn(['notifications' => ['enabled' => false]]);
    $this->app->instance(HotelSettingsRepository::class, $repository);
    notificationRequest($session, $participant);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseCount('operational_notifications', 0);

    [$other, $customer] = notificationVisit();
    [$waiter] = notificationWaiter($other);
    $this->app->forgetInstance(HotelSettingsRepository::class);
    $transport = $this->createMock(NotificationTransport::class);
    $transport->method('channel')->willReturn('broadcast');
    $transport->expects($this->exactly(2))->method('send')->willReturnCallback(function ($channel, $publicId, $sequence): void {
        if ($sequence === 1) {
            throw new RuntimeException('Transport failed');
        }
    });
    $this->app->instance(NotificationTransport::class, $transport);
    notificationRequest($other, $customer);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $recipient = DB::table('notification_recipients')->first();
    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'status' => 'failed', 'accepted_at' => null]);
    app(NotificationDelivery::class)->deliver($recipient->id);
    $this->assertDatabaseCount('notification_delivery_attempts', 1);
    $this->travel(16)->seconds();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_delivery_attempts', ['sequence' => 2, 'outcome' => 'accepted']);
    $waiter->forceFill(['status' => 'suspended'])->save();
    $this->travel(31)->seconds();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'status' => 'cancelled']);
    $this->assertDatabaseCount('notification_delivery_attempts', 2);
});

test('recovers expired processing leases and stops repetitions when the source resolves', function (): void {
    [$session, $participant] = notificationVisit();
    notificationWaiter($session);
    $request = notificationRequest($session, $participant);
    $entry = DB::table('notification_outbox')->first();
    app()->call([(new ProcessNotification($entry->id, true)), 'handle']);
    $recipient = DB::table('notification_recipients')->first();
    $transport = $this->createMock(NotificationTransport::class);
    $transport->method('channel')->willReturn('broadcast');
    $transport->expects($this->exactly(2))->method('send');
    $this->app->instance(NotificationTransport::class, $transport);

    DB::table('notification_recipients')->where('id', $recipient->id)->update([
        'status' => 'processing', 'lease_until' => now()->addSeconds(10), 'due_at' => null,
    ]);
    DB::table('notification_delivery_attempts')->insert([
        'recipient_id' => $recipient->id, 'sequence' => 1, 'channel' => 'broadcast', 'outcome' => 'processing', 'created_at' => now(),
    ]);
    app(NotificationDelivery::class)->deliver($recipient->id);
    $this->assertDatabaseCount('notification_delivery_attempts', 1);
    $this->travel(11)->seconds();
    app(NotificationDelivery::class)->deliver($recipient->id);
    $this->assertDatabaseHas('notification_delivery_attempts', ['sequence' => 1, 'outcome' => 'lease_expired']);
    $this->assertDatabaseHas('notification_delivery_attempts', ['sequence' => 2, 'outcome' => 'accepted']);
    $this->travel(30)->seconds();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'repeat_count' => 1]);
    $request->fillForHistory(['status' => 'completed']);
    $this->travel(31)->seconds();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'status' => 'resolved']);
    $this->assertDatabaseCount('notification_delivery_attempts', 3);
});

test('rejects cross-tenant recipient writes and can roll back and reapply its schema', function (): void {
    [$session, $participant] = notificationVisit();
    [$other, $otherParticipant] = notificationVisit();
    [$unrelated] = notificationWaiter($other);
    notificationWaiter($session);
    notificationRequest($session, $participant);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $notification = DB::table('operational_notifications')->first();

    expect(fn () => DB::table('notification_recipients')->insert([
        'notification_id' => $notification->id, 'user_id' => $unrelated->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('notification_recipients')->insert([
        'notification_id' => $notification->id, 'participant_id' => $otherParticipant->id, 'customer_session_id' => $other->id,
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('notification_recipients')->insert([
        'notification_id' => $notification->id, 'participant_id' => $participant->id,
    ]))->toThrow(QueryException::class);
    $migration = require glob(database_path('migrations/*_create_operational_notifications.php'))[0];
    $migration->down();
    expect(Schema::hasTable('notification_outbox'))->toBeFalse();
    $migration->up();
    expect(Schema::hasTable('notification_delivery_attempts'))->toBeTrue();
});

test('uses the database queue only after commit and materializes a recoverable inbox item', function (): void {
    config(['operational_notifications.queue_connection' => 'database']);
    [$session, $participant] = notificationVisit();
    notificationWaiter($session);

    DB::transaction(function () use ($session, $participant): void {
        notificationRequest($session, $participant);
        $this->assertDatabaseCount('jobs', 0);
    });

    $this->assertDatabaseHas('jobs', ['queue' => 'notifications']);
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true])->assertSuccessful();
    $this->assertDatabaseHas('jobs', ['queue' => 'notifications']);
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true])->assertSuccessful();
    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseCount('failed_jobs', 0);
    $this->assertDatabaseHas('notification_delivery_attempts', ['channel' => 'inbox', 'outcome' => 'accepted']);
});

test('reassigns an outstanding alert after handover while retaining the former waiter history', function (): void {
    [$session, $participant] = notificationVisit();
    [$previous] = notificationWaiter($session);
    [$replacement, $profile] = notificationWaiter($session, assign: false);
    notificationRequest($session, $participant);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $original = DB::table('operational_notifications')->where('type', 'request_created')->first();
    $assignment = WaiterSessionAssignment::where('customer_session_id', $session->id)->firstOrFail();

    DB::transaction(function () use ($assignment, $session, $profile): void {
        $assignment->forceFill(['status' => 'transferred', 'ended_at' => now()])->save();
        $next = new WaiterSessionAssignment;
        $next->forceFill([
            'outlet_id' => $session->outlet_id, 'customer_session_id' => $session->id, 'waiter_profile_id' => $profile->id,
            'status' => 'active', 'assignment_source' => 'manual', 'assigned_at' => now(),
        ])->save();
        app(WaiterAssignmentHistoryService::class)->record(
            $session->hotel, $session->outlet, null, 'session_transferred', 'session_assignment', $next->public_id,
        );
    });

    $this->travel(30)->seconds();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_recipients', ['notification_id' => $original->id, 'user_id' => $previous->id, 'status' => 'cancelled']);
    $this->assertDatabaseHas('notification_recipients', ['notification_id' => $original->id, 'user_id' => $replacement->id, 'status' => 'accepted']);
    $handover = DB::table('operational_notifications')->where('type', 'session_transferred')->first();
    $this->assertDatabaseHas('notification_recipients', ['notification_id' => $handover->id, 'user_id' => $replacement->id]);
    $this->assertDatabaseMissing('notification_recipients', ['notification_id' => $handover->id, 'user_id' => $previous->id]);
    $this->assertDatabaseCount('notification_delivery_attempts', 3);
});

test('uses configured backup coverage and scoped supervisors without broadcasting outlet-wide', function (): void {
    config(['waiter_assignment.allow_backup_waiters' => true]);
    [$session, $participant] = notificationVisit();
    [$primary, $primaryProfile] = notificationWaiter($session, assign: false);
    [$backup, $backupProfile] = notificationWaiter($session, assign: false);
    [$supervisor] = notificationWaiter($session, assign: false);
    [$unrelated] = notificationWaiter($session, assign: false);
    $primary->forceFill(['status' => 'suspended'])->save();
    DB::table('outlet_memberships')->where('user_id', $supervisor->id)->update(['assignment_type' => 'supervisor']);

    foreach (['primary' => $primaryProfile, 'backup' => $backupProfile] as $type => $profile) {
        $assignment = new WaiterTableAssignment;
        $assignment->forceFill([
            'outlet_id' => $session->outlet_id, 'outlet_table_id' => $session->outlet_table_id,
            'waiter_profile_id' => $profile->id, 'assignment_type' => $type, 'status' => 'active', 'assigned_at' => now(),
        ])->save();
    }

    Gate::define('service-requests.escalate', fn (User $user): bool => $user->id === $supervisor->id || $user->id === $unrelated->id);
    $request = notificationRequest($session, $participant);
    $request->histories()->create(['actor_type' => 'system', 'event' => 'request_escalated', 'new_status' => 'pending']);
    $this->artisan('irp:notifications-process', ['--reconcile' => true])->assertSuccessful();
    $created = DB::table('operational_notifications')->where('type', 'request_created')->value('id');
    $escalated = DB::table('operational_notifications')->where('category', 'escalation')->value('id');
    $this->assertDatabaseHas('notification_recipients', ['notification_id' => $created, 'user_id' => $backup->id]);
    $this->assertDatabaseHas('notification_recipients', ['notification_id' => $escalated, 'user_id' => $supervisor->id]);
    $this->assertDatabaseCount('notification_recipients', 2);
});

test('routes preparation events to currently assigned station staff', function (string $source, string $role, string $ticketModel, string $staffContract): void {
    [$session] = notificationVisit();
    [$assigned] = notificationWaiter($session, assign: false);
    [$unassigned] = notificationWaiter($session, assign: false);
    $station = DB::table('outlet_preparation_stations')->insertGetId([
        'hotel_id' => $session->hotel_id, 'outlet_id' => $session->outlet_id,
        'public_id' => (string) Str::ulid(), 'name' => 'Service station', 'code' => 'A1', 'type' => $source, 'status' => 'active',
    ]);
    $profile = DB::table($source.'_station_profiles')->insertGetId([
        'preparation_station_id' => $station, 'public_id' => (string) Str::ulid(), 'status' => 'active', 'operational_status' => 'open',
    ]);
    DB::table($source.'_staff_assignments')->insert([
        $source.'_station_profile_id' => $profile, 'public_id' => (string) Str::ulid(), 'user_id' => $assigned->id,
        'assignment_role' => $role, 'status' => 'active', 'active_slot' => 1, 'assigned_at' => now(),
    ]);
    Gate::define($source.'.tickets.view', fn (User $user): bool => in_array($user->id, [$assigned->id, $unassigned->id], true));
    $eligibility = $this->createMock($staffContract);
    $eligibility->method('isEligible')->willReturnCallback(fn ($hotel, $outlet, $actualStation, $user, $actualRole): bool => $hotel->id === $session->hotel_id && $outlet->id === $session->outlet_id && $actualStation->id === $station
        && $user->id === $assigned->id && $actualRole === $role);
    $this->app->instance($staffContract, $eligibility);
    $ticket = new $ticketModel;
    $ticket->forceFill([
        $source.'_station_profile_id' => $profile, 'order_public_id' => (string) Str::ulid(),
        'preparation_batch_public_id' => (string) Str::ulid(), 'order_number' => 'ORD-1', 'status' => 'pending',
        'received_at' => now(),
    ])->save();

    DB::transaction(function () use ($source, $ticket): void {
        if ($source === 'bar') {
            BarAudit::ticket($ticket, 'ticket_received');

            return;
        }
        $ticket->histories()->create(['actor_type' => 'system', 'event' => 'ticket_received', 'new_status' => 'pending']);
    });
    $this->artisan('irp:notifications-process')->assertSuccessful();

    $this->assertDatabaseHas('operational_notifications', ['category' => $source, 'subject_public_id' => $ticket->public_id]);
    $this->assertDatabaseHas('notification_recipients', ['user_id' => $assigned->id, 'status' => 'accepted']);
    $this->assertDatabaseMissing('notification_recipients', ['user_id' => $unassigned->id]);
})->with([
    'kitchen' => ['kitchen', 'cook', KitchenTicket::class, KitchenStaffEligibilityVerifier::class],
    'bar' => ['bar', 'bartender', BarTicket::class, BarStaffEligibilityVerifier::class],
]);

test('rejects invalid delivery state transitions and preserves failed attempts through an authorized retry', function (): void {
    [$session, $participant] = notificationVisit();
    [$actor] = notificationWaiter($session);
    notificationRequest($session, $participant);
    $entry = DB::table('notification_outbox')->first();
    app()->call([(new ProcessNotification($entry->id, true)), 'handle']);
    $recipient = DB::table('notification_recipients')->first();
    expect(fn () => DB::table('notification_recipients')->where('id', $recipient->id)->update(['status' => 'accepted']))->toThrow(QueryException::class);
    expect(fn () => DB::table('notification_recipients')->insert([
        'notification_id' => $recipient->notification_id, 'user_id' => $recipient->user_id,
    ]))->toThrow(QueryException::class);
    $transport = $this->createMock(NotificationTransport::class);
    $transport->method('channel')->willReturn('broadcast');
    $transport->expects($this->exactly(5))->method('send')->willReturnCallback(function ($channel, $publicId, $sequence): void {
        if ($sequence < 5) {
            throw new RuntimeException('Transport failed');
        }
    });
    $this->app->instance(NotificationTransport::class, $transport);
    foreach ([0, 15, 60, 180] as $delay) {
        $this->travel($delay)->seconds();
        app(NotificationDelivery::class)->deliver($recipient->id);
    }

    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'status' => 'failed', 'due_at' => null]);
    Gate::define('notifications.retry', fn (User $user): bool => $user->id === $actor->id);
    Gate::define('notifications.report', fn (User $user): bool => $user->id === $actor->id);
    $url = notificationEmployeeUrl($session);
    $id = DB::table('operational_notifications')->value('public_id');
    $headers = notificationBearer($actor);
    $this->getJson($url.'/reports/failures', $headers)->assertOk()->assertJsonCount(4, 'data')->assertJsonMissingPath('data.0.recipient_id');
    $this->postJson($url.'/reports/'.$id.'/retry', [], $headers)->assertOk()->assertJsonPath('data.scheduled', 1);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $this->assertDatabaseHas('notification_recipients', ['id' => $recipient->id, 'status' => 'accepted']);
    $this->assertDatabaseCount('notification_delivery_attempts', 5);
});

test('registers notification permissions without granting any roles when the canonical registry is present', function (): void {
    $this->seed(NotificationPermissionSeeder::class);
    $this->seed(NotificationPermissionSeeder::class);
    $this->assertDatabaseCount('permissions', 3);
    $this->assertDatabaseHas('permissions', ['slug' => 'notifications.view']);
    $this->assertDatabaseHas('permissions', ['slug' => 'notifications.report']);
    $this->assertDatabaseHas('permissions', ['slug' => 'notifications.retry']);
    $this->assertDatabaseCount('role_permissions', 0);
});

test('expires actionable notifications and cannot acknowledge them after expiry', function (): void {
    [$session, $participant] = notificationVisit();
    [$employee] = notificationWaiter($session);
    notificationRequest($session, $participant);
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $notice = DB::table('operational_notifications')->first();
    $this->travel(31)->minutes();
    $this->artisan('irp:notifications-process')->assertSuccessful();
    $headers = notificationBearer($employee);
    $url = notificationEmployeeUrl($session);
    $this->getJson($url.'/'.$notice->public_id, $headers)->assertOk()
        ->assertJsonPath('data.delivery_status', 'expired')->assertJsonPath('data.actionable', false);
    $this->postJson($url.'/'.$notice->public_id.'/acknowledge', [], $headers)->assertConflict();
    $this->assertDatabaseHas('notification_histories', ['notification_id' => $notice->id, 'event' => 'expired']);
    $this->assertDatabaseCount('notification_delivery_attempts', 1);
});

test('reconciles supported history rows saved without model events', function (): void {
    [$session] = notificationVisit();
    [$waiter] = notificationWaiter($session);
    $session->forceFill(['status' => 'payment_pending', 'payment_requested_at' => now()])->save();
    DB::table('customer_session_histories')->insert([
        'customer_session_id' => $session->id, 'actor_type' => 'system', 'event' => 'payment_requested',
        'previous_status' => 'active', 'new_status' => 'payment_pending', 'created_at' => now(),
    ]);
    $this->assertDatabaseCount('notification_outbox', 0);
    $this->artisan('irp:notifications-process', ['--reconcile' => true])->assertSuccessful();
    $this->assertDatabaseHas('operational_notifications', ['category' => 'payment_request', 'type' => 'payment_requested']);
    $this->assertDatabaseHas('notification_recipients', ['user_id' => $waiter->id, 'status' => 'accepted']);
    $this->assertDatabaseCount('notification_outbox', 1);
});
