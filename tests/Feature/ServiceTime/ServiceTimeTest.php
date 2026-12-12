<?php

use App\Models\BarTicket;
use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Models\Hotel;
use App\Models\KitchenTicket;
use App\Models\User;
use App\Models\WaiterAssignmentHistory;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use App\Modules\ServiceTime\Events\ServiceTargetBreached;
use App\Modules\ServiceTime\Services\MeasurementQuery;
use App\Modules\ServiceTime\Services\MeasurementRecorder;
use App\Modules\ServiceTime\Services\PerformanceReport;
use App\Modules\ServiceTime\Services\SourceInbox;
use App\Modules\ServiceTime\Services\TargetConfiguration;
use App\Modules\ServiceTime\Services\TargetResolver;
use App\Modules\ServiceTime\Services\Timing;
use Carbon\CarbonImmutable;
use Database\Seeders\ServiceTimePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
        throw new RuntimeException('Service timing tests require isolated in-memory SQLite.');
    }

    DB::purge('sqlite');
    DB::statement('PRAGMA foreign_keys = ON');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->travelTo(CarbonImmutable::parse('2026-12-10 20:00:00', 'UTC'));
});

afterEach(function (): void {
    $this->travelBack();
    DB::purge('sqlite');
});

function serviceTimeOutlet(?int $hotelId = null): object
{
    $hotelId ??= Hotel::factory()->create(['status' => 'active'])->id;
    $id = DB::table('outlets')->insertGetId([
        'hotel_id' => $hotelId, 'public_id' => (string) Str::ulid(), 'name' => 'Restaurant',
        'code' => Str::random(8), 'slug' => Str::random(12), 'type' => 'restaurant', 'status' => 'active',
    ]);

    return DB::table('outlets')->find($id);
}

function serviceTimeVisit(object $outlet): CustomerSession
{
    $table = DB::table('outlet_tables')->insertGetId([
        'hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'public_id' => (string) Str::ulid(),
        'code' => Str::random(6), 'name' => 'One', 'shape' => 'square', 'status' => 'active', 'service_status' => 'available',
    ]);
    $session = new CustomerSession;
    $session->forceFill([
        'hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'outlet_table_id' => $table,
        'status' => 'active', 'requested_at' => now()->subMinutes(10), 'started_at' => now()->subMinutes(9),
    ])->save();

    return $session;
}

function serviceTimeRequest(CustomerSession $session): CustomerServiceRequest
{
    $participant = new CustomerSessionParticipant;
    $participant->forceFill([
        'customer_session_id' => $session->id, 'token_hash' => hash('sha256', Str::random(32)), 'status' => 'active',
        'participant_type' => 'host', 'joined_at' => now()->subMinutes(10), 'expires_at' => now()->addHour(),
    ])->save();
    $request = new CustomerServiceRequest;
    $request->forceFill([
        'customer_session_id' => $session->id, 'customer_session_participant_id' => $participant->id,
        'idempotency_key' => (string) Str::uuid(), 'request_type' => 'call_waiter', 'requested_at' => now()->subMinutes(5),
        'response_due_at' => now()->subMinutes(4), 'status' => 'pending', 'priority' => 'normal',
    ])->save();
    $request->histories()->create(['event' => 'request_created', 'actor_type' => 'customer', 'new_status' => 'pending']);

    return $request;
}

function serviceTimeMeasurement(string $type, ?string $subject = null): ?object
{
    $query = DB::table('service_time_measurements')->where('measurement_type', $type);
    if ($subject !== null) {
        $query->where('subject_public_id', $subject);
    }

    return $query->first();
}

function serviceTimeStation(object $outlet, string $source): object
{
    $id = DB::table('outlet_preparation_stations')->insertGetId([
        'hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'public_id' => (string) Str::ulid(),
        'name' => ucfirst($source), 'code' => Str::random(8), 'type' => $source,
    ]);

    return DB::table('outlet_preparation_stations')->find($id);
}

function serviceTimeAuth(User $user, object $outlet, array $permissions): array
{
    $hotel = DB::table('hotels')->find($outlet->hotel_id);
    $access = Mockery::mock(ServiceTimeAccess::class);
    $access->shouldReceive('hotel')->andReturnUsing(function (User $actor, string $publicId, string $permission) use ($user, $hotel, $permissions): int {
        abort_unless($actor->id === $user->id && $publicId === $hotel->public_id, 404);
        abort_unless(in_array($permission, $permissions, true), 403);

        return $hotel->id;
    });
    app()->instance(ServiceTimeAccess::class, $access);
    DB::table('outlet_memberships')->insert(['outlet_id' => $outlet->id, 'user_id' => $user->id, 'status' => 'active']);

    return ['/api/v1/hotels/'.$hotel->public_id.'/outlets/'.$outlet->public_id.'/service-time',
        '/api/v1/hotels/'.$hotel->public_id.'/service-time',
        ['Authorization' => 'Bearer '.$user->createToken('service-time-test')->plainTextToken]];
}

test('captures committed histories, handles a reversed replay and resolves a service request breach once', function (): void {
    Event::fake([ServiceTargetBreached::class]);
    $visit = serviceTimeVisit(serviceTimeOutlet());
    DB::beginTransaction();
    serviceTimeRequest($visit);
    $this->assertDatabaseCount('service_time_source_events', 1);
    DB::rollBack();
    $this->assertDatabaseCount('service_time_source_events', 0);

    $request = serviceTimeRequest($visit);
    $this->artisan('irp:service-time-monitor', ['--limit' => 1])->assertSuccessful();
    $first = serviceTimeMeasurement('request_response');
    expect($first->status)->toBe('running')->and($first->target_seconds)->toBe(60);
    $this->assertDatabaseHas('service_time_breaches', [
        'measurement_id' => $first->id, 'occurred_at' => now()->subMinutes(4)->toDateTimeString(),
        'detected_at' => now()->toDateTimeString(), 'delay_seconds' => 240,
    ]);
    $request->forceFill([
        'status' => 'completed', 'acknowledged_at' => now()->subMinutes(3),
        'started_at' => now()->subMinutes(2), 'completed_at' => now()->subMinute(),
        'escalated_at' => now()->subMinutes(4),
    ])->save();
    $complete = $request->histories()->create(['event' => 'request_completed', 'actor_type' => 'staff', 'new_status' => 'completed']);
    $inbox = app(SourceInbox::class);
    DB::transaction(fn () => $inbox->project('service_request', $complete->id));
    DB::transaction(fn () => $inbox->project('service_request', $complete->id - 1));
    $this->artisan('irp:service-time-monitor')->assertSuccessful();

    expect(serviceTimeMeasurement('request_response')->net_seconds)->toBe(120)
        ->and(serviceTimeMeasurement('request_escalation')->net_seconds)->toBe(60)
        ->and(serviceTimeMeasurement('request_resolution')->net_seconds)->toBe(240);
    $this->assertDatabaseCount('service_time_breaches', 1);
    $this->assertDatabaseHas('service_time_breaches', [
        'measurement_id' => $first->id, 'delay_seconds' => 60, 'resolved_at' => now()->subMinutes(3)->toDateTimeString(),
    ]);
    Event::assertNotDispatched(ServiceTargetBreached::class);
});

test('reconciliation is dry-run safe and replayed timers suppress historical alerts', function (): void {
    Event::fake([ServiceTargetBreached::class]);
    $outlet = serviceTimeOutlet();
    $session = serviceTimeVisit($outlet);
    $user = User::factory()->create();
    $this->travel(-20)->minutes();
    app(TargetConfiguration::class)->append($outlet->hotel_id, $user->id, ['measurement_type' => 'session_duration', 'duration_seconds' => 10]);
    $this->travel(20)->minutes();
    DB::table('customer_session_histories')->insert([
        'customer_session_id' => $session->id, 'event' => 'session_approved', 'actor_type' => 'staff',
        'new_status' => 'active', 'created_at' => $session->started_at,
    ]);
    $options = ['source' => 'customer_session', '--hotel' => $outlet->hotel_id, '--outlet' => $outlet->id, '--limit' => 1];
    $this->artisan('irp:service-time-reconcile', $options + ['--dry-run' => true])->assertSuccessful();
    $this->assertDatabaseCount('service_time_measurements', 0);
    $this->artisan('irp:service-time-reconcile', $options)->assertSuccessful();
    $this->artisan('irp:service-time-reconcile', $options)->assertSuccessful();
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    expect(serviceTimeMeasurement('session_duration')->target_seconds)->toBe(10);
    $this->assertDatabaseCount('service_time_breaches', 1);
    Event::assertNotDispatched(ServiceTargetBreached::class);
});

test('the monitor detects a live breach only after the exact deadline and publishes it once', function (): void {
    Event::fake([ServiceTargetBreached::class]);
    $outlet = serviceTimeOutlet();
    $user = User::factory()->create();
    $session = serviceTimeVisit($outlet);
    $this->travelTo($session->started_at);
    app(TargetConfiguration::class)->append($outlet->hotel_id, $user->id, ['measurement_type' => 'session_duration', 'duration_seconds' => 60]);
    $session->histories()->create(['event' => 'session_approved', 'actor_type' => 'staff', 'new_status' => 'active']);
    $this->travel(60)->seconds();
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $this->assertDatabaseCount('service_time_breaches', 0);
    $this->travel(1)->second();
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $this->assertDatabaseCount('service_time_breaches', 1);
    Event::assertDispatchedTimes(ServiceTargetBreached::class, 1);
});

test('reports samples, duration distributions and compliance independently by measurement type', function (): void {
    $outlet = serviceTimeOutlet();
    $recorder = app(MeasurementRecorder::class);
    $start = Timing::instant(now()->subMinutes(3));
    foreach ([0, 10, 20, 30, 60, 90] as $index => $seconds) {
        DB::transaction(fn () => $recorder->record(
            ['hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'station_id' => null, 'department_id' => null],
            'service_request', 1, (string) Str::ulid(), 'call_waiter', 'request_response', $start, $start->addSeconds($seconds),
            null, null, null, $index < 5 ? $start->addSeconds(30) : null, null, true,
        ));
    }
    $report = app(PerformanceReport::class)->summarize(DB::table('service_time_measurements'), 'UTC', 'summary')[0];
    expect($report)->toMatchArray([
        'sample_size' => 6, 'target_sample_size' => 5, 'on_time' => 4, 'late' => 1,
        'average_seconds' => 35.0, 'p90_seconds' => 90, 'compliance_percent' => 80.0,
        'unconfigured' => 1, 'max_delay_seconds' => 30,
    ]);
    expect($report['median_seconds'])->toEqual(25);
    expect(Timing::elapsed(Timing::instant('2026-03-08T01:59:59-05:00'), Timing::instant('2026-03-08T03:00:00-04:00')))->toBe(1);
    expect(Timing::elapsed($start, $start->subSecond()))->toBeNull();
});

test('tenant foreign keys and measurement identities survive a migration rollback and reapplication', function (): void {
    $migration = require database_path('migrations/2026_12_11_120000_create_service_time_tables.php');
    $migration->down();
    expect(Schema::hasTable('service_time_measurements'))->toBeFalse();
    $migration->up();
    $outlet = serviceTimeOutlet();
    $foreign = serviceTimeOutlet();
    $sameHotel = serviceTimeOutlet($outlet->hotel_id);
    $station = serviceTimeStation($sameHotel, 'bar');
    $record = [
        'public_id' => (string) Str::ulid(), 'hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id,
        'source' => 'bar', 'subject_public_id' => (string) Str::ulid(),
        'measurement_type' => 'ticket_acceptance', 'category' => 'bar', 'status' => 'running', 'data_quality' => 'verified',
    ];
    expect(fn () => DB::table('service_time_measurements')->insert(array_replace($record, ['outlet_id' => $foreign->id])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('service_time_measurements')->insert($record + ['station_id' => $station->id]))
        ->toThrow(QueryException::class);
    $manager = User::factory()->create();
    $foreignTarget = app(TargetConfiguration::class)->append($foreign->hotel_id, $manager->id, [
        'measurement_type' => 'ticket_acceptance', 'duration_seconds' => 30,
    ]);
    expect(fn () => DB::table('service_time_measurements')->insert($record + ['target_id' => $foreignTarget->id, 'target_seconds' => 30]))
        ->toThrow(QueryException::class);
    DB::table('service_time_measurements')->insert($record);
    expect(fn () => DB::table('service_time_measurements')->insert(array_replace($record, ['public_id' => (string) Str::ulid()])))
        ->toThrow(QueryException::class);
});

test('staff routes enforce credentials, scope, permission and target validation', function (): void {
    $outlet = serviceTimeOutlet();
    $request = serviceTimeRequest(serviceTimeVisit($outlet));
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $measurement = serviceTimeMeasurement('request_response', $request->public_id);
    $user = User::factory()->create();
    [$url, $hotelUrl, $token] = serviceTimeAuth($user, $outlet, [
        'service-time.view', 'service-time.report', 'service-time.target-history', 'service-time.manage-targets',
    ]);
    $this->getJson($url.'/measurements')->assertUnauthorized();
    $this->getJson($url.'/measurements', ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
    auth()->forgetGuards();
    $this->getJson($url.'/measurements/active?per_page=1', $token)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson($hotelUrl.'/measurements/overdue', $token)->assertOk()->assertJsonPath('data.0.id', $measurement->public_id);
    $this->getJson($url.'/measurements/'.$measurement->public_id, $token)->assertOk()
        ->assertJsonPath('data.target_seconds', 60)->assertJsonMissingPath('data.employee_id')->assertJsonMissingPath('data.source_history_id');
    $this->getJson($url.'/reports/employee', $token)->assertForbidden();
    $this->postJson($url.'/measurements/'.$measurement->public_id.'/invalidate', ['reason' => 'Check evidence'], $token)->assertForbidden();
    $wrongOutlet = serviceTimeOutlet($outlet->hotel_id);
    $this->getJson(str_replace($outlet->public_id, $wrongOutlet->public_id, $url).'/measurements', $token)->assertForbidden();
    $foreign = serviceTimeOutlet();
    $this->getJson(str_replace($outlet->public_id, $foreign->public_id, $url).'/measurements', $token)->assertNotFound();
    $this->postJson($hotelUrl.'/targets', ['measurement_type' => 'request_resolution', 'duration_seconds' => 0], $token)->assertUnprocessable();
    $this->postJson($hotelUrl.'/targets', ['measurement_type' => 'request_response', 'duration_seconds' => 50], $token)->assertUnprocessable();
    $this->postJson($hotelUrl.'/targets', [
        'measurement_type' => 'request_resolution', 'duration_seconds' => 300, 'outlet' => $outlet->public_id,
    ], $token)->assertCreated()->assertJsonPath('data.outlet', $outlet->public_id);
    $this->getJson($hotelUrl.'/targets', $token)->assertOk()->assertJsonPath('data.0.duration_seconds', 300);
});

test('preparation histories measure partial readiness, collection and direct stock independently', function (string $source): void {
    $outlet = serviceTimeOutlet();
    $station = serviceTimeStation($outlet, $source);
    $profile = DB::table($source.'_station_profiles')->insertGetId([
        'public_id' => (string) Str::ulid(), 'preparation_station_id' => $station->id,
    ]);
    $model = $source === 'bar' ? BarTicket::class : KitchenTicket::class;
    $ticket = new $model;
    $ticket->forceFill([
        $source.'_station_profile_id' => $profile, 'preparation_batch_public_id' => (string) Str::ulid(),
        'order_public_id' => (string) Str::ulid(), 'order_number' => 'Test', 'status' => 'partially_ready',
        'received_at' => now()->subMinutes(9), 'accepted_at' => now()->subMinutes(8),
        'preparation_started_at' => now()->subMinutes(7), 'estimated_ready_at' => now()->subMinutes(2),
    ])->save();
    $item = $ticket->items()->getRelated()->newInstance();
    $item->forceFill([
        $source.'_ticket_id' => $ticket->id, 'order_item_public_id' => (string) Str::ulid(),
        'product_name_snapshot' => 'Sample', 'quantity' => 2, 'ready_quantity' => 1, 'status' => 'partially_ready',
    ] + ($source === 'bar' ? ['fulfillment_method' => 'direct_stock'] : ['preparation_started_at' => now()->subMinutes(7)]))->save();
    $ticket->histories()->create([
        'event' => 'item_quantity_ready', 'new_status' => 'partially_ready', 'actor_type' => 'staff',
        'created_at' => now()->subMinutes(4), 'details' => ['item_public_id' => $item->public_id, 'additional_ready_quantity' => 1],
    ]);
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    expect(serviceTimeMeasurement('ticket_acceptance')->gross_seconds)->toBe(60)
        ->and(serviceTimeMeasurement('ticket_queue')->gross_seconds)->toBe(60)
        ->and(serviceTimeMeasurement('ticket_readiness')->status)->toBe('running');
    if ($source === 'bar') {
        expect(serviceTimeMeasurement('item_preparation'))->toBeNull();
    }
    $item->forceFill(['ready_quantity' => 2, 'ready_at' => now()->subMinutes(2), 'collected_quantity' => 2, 'collected_at' => now(), 'status' => 'collected'])->save();
    $ticket->forceFill(['status' => 'collected', 'ready_at' => now()->subMinutes(2), 'collected_at' => now()])->save();
    $ticket->histories()->create(['event' => 'item_quantity_collected', 'new_status' => 'collected', 'actor_type' => 'staff']);
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    expect(serviceTimeMeasurement('ticket_collection')->gross_seconds)->toBe(120)
        ->and(serviceTimeMeasurement('ticket_accepted_to_ready')->estimate_seconds)->toBe(360)
        ->and(serviceTimeMeasurement('item_collection')->gross_seconds)->toBe(120);
})->with(['kitchen', 'bar']);

test('target lookup uses scope, category, effective date and immutable measurement snapshots', function (): void {
    $outlet = serviceTimeOutlet();
    $other = serviceTimeOutlet();
    $station = serviceTimeStation($outlet, 'kitchen');
    $user = User::factory()->create();
    $targets = app(TargetConfiguration::class);
    $resolver = app(TargetResolver::class);
    $type = ['measurement_type' => 'ticket_preparation'];
    $targets->append(null, $user->id, $type + ['duration_seconds' => 90]);
    $targets->append($outlet->hotel_id, $user->id, $type + ['duration_seconds' => 80]);
    $targets->append($other->hotel_id, $user->id, $type + ['duration_seconds' => 20]);
    $targets->append($outlet->hotel_id, $user->id, $type + ['duration_seconds' => 70, 'outlet' => $outlet->public_id]);
    $targets->append($outlet->hotel_id, $user->id, $type + [
        'duration_seconds' => 60, 'station' => $station->public_id, 'category' => 'kitchen', 'effective_at' => now()->addMinute(),
    ]);
    $scope = ['hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'department_id' => null, 'station_id' => $station->id];
    $first = Timing::instant(now());
    expect($resolver->resolve($scope, 'ticket_preparation', 'kitchen', $first)->duration_seconds)->toBe(70)
        ->and($resolver->resolve($scope, 'ticket_preparation', 'kitchen', $first->addMinute())->duration_seconds)->toBe(60)
        ->and($resolver->resolve($scope, 'ticket_preparation', 'fresh_preparation', $first->addMinute())->duration_seconds)->toBe(70)
        ->and($resolver->resolve($scope, 'ticket_readiness', 'kitchen', $first))->toBeNull();

    $recorder = app(MeasurementRecorder::class);
    $subject = (string) Str::ulid();
    DB::transaction(fn () => $recorder->record($scope, 'kitchen', 1, $subject, 'kitchen', 'ticket_preparation',
        $first, null, null, null, null, null, null, false));
    $this->travel(71)->seconds();
    DB::transaction(fn () => $recorder->record($scope, 'kitchen', 2, $subject, 'kitchen', 'ticket_preparation',
        $first, Timing::instant(now()), null, null, null, null, null, false));
    expect(serviceTimeMeasurement('ticket_preparation')->target_seconds)->toBe(70)
        ->and(serviceTimeMeasurement('ticket_preparation')->delay_seconds)->toBe(1);
    $targets->append($outlet->hotel_id, $user->id, $type + [
        'duration_seconds' => 60, 'station' => $station->public_id, 'category' => 'kitchen', 'active' => false,
    ]);
    expect($resolver->resolve($scope, 'ticket_preparation', 'kitchen', Timing::instant(now()))->duration_seconds)->toBe(70);
});

test('waiter handover preserves request and session coverage and attributes historical acknowledgment', function (): void {
    $outlet = serviceTimeOutlet();
    $visit = serviceTimeVisit($outlet);
    $request = serviceTimeRequest($visit);
    $firstWaiter = User::factory()->create();
    $secondWaiter = User::factory()->create();
    $history = function (string $type, string $event, string $id) use ($outlet): void {
        (new WaiterAssignmentHistory)->forceFill([
            'hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'actor_type' => 'system',
            'subject_type' => $type, 'subject_public_id' => $id, 'event' => $event,
        ])->save();
    };
    $assignment = function (User $user, int $minutes, bool $ended) use ($outlet, $visit, $request): array {
        $profile = new WaiterProfile;
        $profile->forceFill(['hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'user_id' => $user->id, 'status' => 'active'])->save();
        $fields = [
            'customer_session_id' => $visit->id, 'assigned_at' => now()->subMinutes($minutes),
            'status' => $ended ? 'ended' : 'active', 'ended_at' => $ended ? now()->subMinute() : null,
        ];
        $sessionAssignment = new WaiterSessionAssignment;
        $sessionAssignment->forceFill($fields + [
            'outlet_id' => $outlet->id, 'waiter_profile_id' => $profile->id, 'assignment_source' => 'manual',
        ])->save();
        $requestAssignment = new WaiterRequestAssignment;
        $requestAssignment->forceFill($fields + [
            'customer_service_request_id' => $request->id, 'waiter_session_assignment_id' => $sessionAssignment->id,
        ])->save();

        return [$sessionAssignment, $requestAssignment];
    };
    [$firstSession, $firstRequest] = $assignment($firstWaiter, 4, true);
    [$secondSession, $secondRequest] = $assignment($secondWaiter, 1, false);
    $request->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()->subMinutes(2), 'acknowledged_by' => $firstWaiter->id])->save();
    $history('request_assignment', 'request_transferred', $secondRequest->public_id);
    $history('session_assignment', 'session_transferred', $secondSession->public_id);
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    expect(serviceTimeMeasurement('request_response')->employee_id)->toBe($firstWaiter->id)
        ->and(serviceTimeMeasurement('request_wait')->employee_id)->toBe($secondWaiter->id)
        ->and(serviceTimeMeasurement('request_assignment_wait')->gross_seconds)->toBe(60)
        ->and(serviceTimeMeasurement('waiter_request_coverage', $firstRequest->public_id)->gross_seconds)->toBe(180)
        ->and(serviceTimeMeasurement('waiter_session_coverage', $firstSession->public_id)->status)->toBe('completed');
});

test('records missing and reversed timestamps without counting them as successful performance', function (): void {
    $outlet = serviceTimeOutlet();
    $scope = ['hotel_id' => $outlet->hotel_id, 'outlet_id' => $outlet->id, 'department_id' => null, 'station_id' => null];
    $start = Timing::instant(now()->subMinute());
    $recorder = app(MeasurementRecorder::class);
    foreach ([null, $start] as $index => $instant) {
        DB::transaction(fn () => $recorder->record($scope, 'customer_session', $index + 1, (string) Str::ulid(),
            'session', 'session_activation', $instant, $start->subSecond(), null, null, null, null, null, false));
    }
    $summary = app(PerformanceReport::class)->summarize(DB::table('service_time_measurements'), 'UTC', 'summary')[0];
    expect($summary)->toMatchArray(['total' => 2, 'incomplete' => 2, 'sample_size' => 0, 'compliance_percent' => null]);
    $this->assertDatabaseHas('service_time_measurements', ['data_quality' => 'missing_start', 'gross_seconds' => null]);
    $this->assertDatabaseHas('service_time_measurements', ['data_quality' => 'invalid_timestamp', 'gross_seconds' => null]);
});

test('an authorized invalidation preserves the original duration and cannot be reopened by replay', function (): void {
    $outlet = serviceTimeOutlet();
    $request = serviceTimeRequest(serviceTimeVisit($outlet));
    $request->forceFill(['status' => 'acknowledged', 'acknowledged_at' => now()->subMinute()])->save();
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $row = serviceTimeMeasurement('request_response');
    $user = User::factory()->create();
    [$url, , $token] = serviceTimeAuth($user, $outlet, ['service-time.view', 'service-time.classify', 'service-time.correct']);
    $path = $url.'/measurements/'.$row->public_id;
    $this->postJson($path.'/classify', ['reason' => 'Staff coverage interruption'], $token)->assertOk();
    $this->postJson($path.'/invalidate', ['reason' => 'Clock was misconfigured'], $token)->assertOk()
        ->assertJsonPath('data.status', 'invalid')->assertJsonPath('data.gross_seconds', $row->gross_seconds);
    $this->postJson($path.'/invalidate', ['reason' => 'Another reason'], $token)->assertConflict();
    $this->artisan('irp:service-time-reconcile', ['source' => 'service_request'])->assertSuccessful();
    expect(serviceTimeMeasurement('request_response')->status)->toBe('invalid');
    $this->assertDatabaseHas('service_time_histories', ['measurement_id' => $row->id, 'event' => 'invalidated', 'actor_id' => $user->id]);
});

test('an overnight operating period includes next-day measurements through the configured closing time', function (): void {
    $outlet = serviceTimeOutlet();
    DB::table('outlet_operating_hours')->insert([
        'outlet_id' => $outlet->id, 'day_of_week' => 4, 'opens_at' => '20:00:00', 'closes_at' => '03:00:00',
    ]);
    $query = app(MeasurementQuery::class);
    $bounds = $query->bounds(['operating_date' => '2026-12-10'], 'Africa/Kigali', $outlet->public_id);
    expect($bounds[0]->toIso8601String())->toBe('2026-12-10T18:00:00+00:00')
        ->and($bounds[1]->toIso8601String())->toBe('2026-12-11T01:00:00+00:00')
        ->and(Timing::elapsed(...$bounds))->toBe(25200);
});

test('permissions register idempotently in the canonical permission column layout', function (): void {
    $this->seed(ServiceTimePermissionSeeder::class);
    $this->seed(ServiceTimePermissionSeeder::class);
    $this->assertDatabaseCount('permissions', count(config('service_time.permissions')));
    $this->assertDatabaseCount('role_permissions', 0);
});

test('waiter ownership and station membership are rechecked when reading operational timers', function (): void {
    $outlet = serviceTimeOutlet();
    $request = serviceTimeRequest(serviceTimeVisit($outlet));
    $station = serviceTimeStation($outlet, 'kitchen');
    $profile = DB::table('kitchen_station_profiles')->insertGetId([
        'public_id' => (string) Str::ulid(), 'preparation_station_id' => $station->id,
    ]);
    $ticket = new KitchenTicket;
    $ticket->forceFill([
        'kitchen_station_profile_id' => $profile, 'order_public_id' => (string) Str::ulid(),
        'preparation_batch_public_id' => (string) Str::ulid(), 'order_number' => 'One', 'received_at' => now(),
    ])->save();
    $ticket->histories()->create(['event' => 'ticket_received', 'actor_type' => 'system', 'new_status' => 'pending']);
    $this->artisan('irp:service-time-monitor')->assertSuccessful();

    $user = User::factory()->create();
    [$url, , $token] = serviceTimeAuth($user, $outlet, ['service-time.view-assigned', 'service-time.view-own']);
    DB::table('service_time_measurements')->where('subject_public_id', $request->public_id)->update(['employee_id' => $user->id]);
    $this->getJson($url.'/measurements/own-active', $token)->assertOk()->assertJsonCount(0, 'data');
    $stationUrl = $url.'/measurements/stations/'.$station->public_id;
    $this->getJson($stationUrl, $token)->assertNotFound();
    DB::table('kitchen_staff_assignments')->insert([
        'public_id' => (string) Str::ulid(), 'kitchen_station_profile_id' => $profile,
        'user_id' => $user->id, 'assigned_at' => now(), 'status' => 'active', 'active_slot' => 1, 'assignment_role' => 'cook',
    ]);
    $this->getJson($stationUrl, $token)->assertOk()->assertJsonPath('data.0.subject_id', $ticket->public_id);
    DB::table('kitchen_staff_assignments')->update(['status' => 'ended', 'ended_at' => now(), 'active_slot' => null]);
    $this->getJson($stationUrl, $token)->assertNotFound();
});

test('cancelled requests retain elapsed delay and stay outside completed compliance', function (): void {
    $request = serviceTimeRequest(serviceTimeVisit(serviceTimeOutlet()));
    $request->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
    $request->histories()->create(['event' => 'request_cancelled', 'actor_type' => 'customer', 'new_status' => 'cancelled']);
    $this->artisan('irp:service-time-monitor')->assertSuccessful();
    $measurement = serviceTimeMeasurement('request_response');
    expect($measurement->status)->toBe('cancelled')->and($measurement->delay_seconds)->toBe(240);
    $summary = app(PerformanceReport::class)->summarize(DB::table('service_time_measurements')
        ->where('measurement_type', 'request_response'), 'UTC', 'summary')[0];
    expect($summary)->toMatchArray(['cancelled' => 1, 'completed' => 0, 'max_delay_seconds' => 240, 'compliance_percent' => null]);
});
