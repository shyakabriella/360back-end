<?php

namespace Tests\Feature\Bar;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\OutletTable;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use App\Modules\Bar\Contracts\BarInventoryGateway;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Contracts\BarOrderObligationVerifier;
use App\Modules\Bar\Contracts\BarOrderResolutionGateway;
use App\Modules\Bar\Events\BarTicketChanged;
use App\Modules\Bar\Services\BarCancellationService;
use App\Modules\Bar\Services\BarDelayEscalationService;
use App\Modules\Bar\Services\BarOperationalService;
use App\Modules\Bar\Services\BarProfileService;
use App\Modules\Bar\Services\BarStaffAssignmentService;
use App\Modules\Bar\Services\BarStaffHandoverService;
use App\Modules\Bar\Services\BarTicketReceivingService;
use App\Modules\Bar\Services\BarTicketRejectionService;
use App\Modules\Bar\Services\BarWaiterResponsibility;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use App\Modules\WaiterAssignment\Services\WaiterSessionHandoverService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BarWorkflowTest extends TestCase
{
    private Hotel $hotel;

    private Outlet $outlet;

    private OutletPreparationStation $station;

    private BarStationProfile $profile;

    private User $manager;

    private User $bartender;

    private User $waiter;

    private array $batch;

    private ?int $responsibleWaiter = null;

    private bool $failSynchronization = false;

    private array $scopedUsers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            throw new \RuntimeException('Only isolated SQLite memory is permitted.');
        }

        DB::purge('sqlite');
        $this->travelTo(now()->startOfSecond());
        if (! class_exists(Hotel::class)) {
            class_alias(BarHotelFixture::class, Hotel::class);
        }

        Schema::create('hotels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('status');
        });

        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();

        $membership = $this->createMock(HotelMembershipVerifier::class);
        $membership->method('isActiveMember')->willReturnCallback(fn (Hotel $hotel, User $user): bool => ($this->scopedUsers[$user->id] ?? null) === $hotel->id);
        $this->app->instance(HotelMembershipVerifier::class, $membership);

        foreach (array_keys(config('bar_permissions') + config('bar_additional_permissions')) as $ability) {
            Gate::define($ability, function (User $user, Hotel $hotel, Outlet $outlet) use ($ability): bool {
                if (($this->scopedUsers[$user->id] ?? null) !== $hotel->id || $outlet->hotel_id !== $hotel->id) {
                    return false;
                }

                $type = $outlet->memberships()->where('user_id', $user->id)->where('status', 'active')->value('assignment_type');

                return match ($type) {
                    'manager' => $ability !== 'bar.tickets.collect',
                    'bartender' => in_array($ability, ['bar.tickets.view', 'bar.tickets.accept', 'bar.tickets.start', 'bar.tickets.ready', 'bar.tickets.estimate.update'], true),
                    'waiter' => $ability === 'bar.tickets.collect',
                    default => false,
                };
            });
        }

        $order = $this->createMock(BarOrderGateway::class);
        $order->method('confirmedBatch')->willReturnCallback(fn (): array => $this->batch);
        $order->method('synchronize')->willReturnCallback(function (): void {
            if ($this->failSynchronization) {
                throw new \RuntimeException('Order sync failure');
            }
        });
        $order->method('canCollect')->willReturnCallback(fn (User $user): bool => $user->id === $this->responsibleWaiter);
        $this->app->instance(BarOrderGateway::class, $order);

        $resolution = $this->createMock(BarOrderResolutionGateway::class);
        $this->app->instance(BarOrderResolutionGateway::class, $resolution);

        Route::prefix('api')->middleware('api')->group(base_path('routes/modules/bar.php'));

        $this->hotel = $this->createHotel();
        $this->outlet = $this->createOutlet($this->hotel);
        $this->station = $this->createStation('bar');
        $this->manager = $this->employee('manager');
        $this->bartender = $this->employee('bartender');
        $this->waiter = $this->employee('waiter');
        $this->responsibleWaiter = $this->waiter->id;
        $this->profile = app(BarProfileService::class)->create($this->hotel, $this->outlet, $this->station, $this->manager);
        $this->assign($this->manager, 'bar_manager');
        $this->assign($this->bartender, 'bartender');

        $this->batch = $this->newBatch();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        parent::tearDown();
    }

    public function test_mixed_stock_and_recipe_can_be_collected_independently_and_retried(): void
    {
        $inventory = $this->createMock(BarInventoryGateway::class);
        $inventory->expects($this->exactly(2))->method('ensureAvailable');
        $inventory->expects($this->exactly(2))->method('requestConsumption')->willReturnCallback(function ($item, int $quantity, string $operationId): void {
            $this->assertSame($item->quantity, $quantity);
            $this->assertTrue(Str::isUlid($operationId));
        });
        $this->app->instance(BarInventoryGateway::class, $inventory);
        $this->open();
        $ticket = $this->receive();
        $this->assertSame($ticket->id, $this->receive()->id);
        [$stock, $recipe] = $ticket->items;
        $url = $this->ticketUrl($ticket);

        $this->postJson($url.'/accept', ['minutes' => 5], $this->token($this->bartender))->assertOk();
        $this->postJson($url.'/items/'.$recipe->public_id.'/fulfill-stock', ['quantity' => 1], $this->token($this->bartender))->assertUnprocessable();
        $stockUrl = $url.'/items/'.$stock->public_id;
        $this->postJson($stockUrl.'/fulfill-stock', ['quantity' => 3], $this->token($this->bartender))
            ->assertOk()->assertJsonPath('data.status', 'partially_ready');
        $this->postJson($stockUrl.'/fulfill-stock', ['quantity' => 3], $this->token($this->bartender))->assertOk();
        $this->postJson($stockUrl.'/fulfill-stock', ['quantity' => 2], $this->token($this->bartender))->assertUnprocessable();
        $this->postJson($stockUrl.'/collect', ['quantity' => 2], $this->token($this->bartender))->assertForbidden();

        $this->postJson($stockUrl.'/collect', ['quantity' => 2], $this->token($this->waiter))->assertOk()
            ->assertJsonPath('data.collected_quantity', 2)->assertJsonMissingPath('data.order_number');
        $replacementWaiter = $this->employee('waiter');
        $this->responsibleWaiter = $replacementWaiter->id;
        $this->postJson($stockUrl.'/collect', ['quantity' => 3], $this->token($this->waiter))->assertForbidden();
        $this->postJson($stockUrl.'/collect', ['quantity' => 3], $this->token($replacementWaiter))->assertOk();
        $this->assertSame('partially_ready', $ticket->refresh()->status);

        $recipeUrl = $url.'/items/'.$recipe->public_id;
        $this->postJson($recipeUrl.'/start', [], $this->token($this->bartender))->assertOk();
        $this->postJson($recipeUrl.'/ready', ['quantity' => 2], $this->token($this->bartender))->assertOk()->assertJsonPath('data.status', 'ready');
        $this->postJson($recipeUrl.'/collect', ['quantity' => 2], $this->token($replacementWaiter))->assertOk();
        $this->postJson($recipeUrl.'/collect', ['quantity' => 2], $this->token($replacementWaiter))->assertOk();
        $this->assertSame('collected', $ticket->refresh()->status);
        $this->assertSame(3, $ticket->histories()->where('event', 'item_quantity_collected')->count());
    }

    public function test_staff_handover_preserves_acceptance_and_revokes_the_previous_assignment(): void
    {
        $this->open();
        $ticket = $this->receive();
        $url = $this->ticketUrl($ticket);
        $this->postJson($url.'/accept', ['minutes' => 9], $this->token($this->bartender))->assertOk();
        $originalAssignment = $this->profile->staffAssignments()->where('user_id', $this->bartender->id)->firstOrFail();
        $next = $this->employee('bartender');
        $nextAssignment = $this->assign($next, 'bartender');
        $this->bartender->forceFill(['status' => 'suspended'])->save();

        $handover = app(BarStaffHandoverService::class);
        $handover->transfer($this->hotel, $this->outlet, $this->profile, $originalAssignment, $nextAssignment, $this->manager, 'Suspended account');
        $handover->transfer($this->hotel, $this->outlet, $this->profile, $originalAssignment, $nextAssignment, $this->manager, 'Suspended account');
        $ticket->refresh();
        $this->assertSame($next->id, $ticket->assigned_to);
        $this->assertSame($this->bartender->id, $ticket->accepted_by);
        $this->assertSame(9, $ticket->original_estimate_minutes);
        $this->assertSame(1, $ticket->histories()->where('event', 'ticket_transferred')->count());

        $this->bartender->forceFill(['status' => 'active'])->save();
        $this->getJson($url, $this->token($this->bartender))->assertForbidden();
        $this->postJson($url.'/start', [], $this->token($next))->assertOk();
    }

    public function test_estimate_delay_waste_replacement_and_prepared_cancellation_preserve_original_facts(): void
    {
        $this->open();
        $ticket = $this->receive();
        $url = $this->ticketUrl($ticket);
        $this->postJson($url.'/accept', ['minutes' => 2], $this->token($this->bartender))->assertOk();
        $original = $ticket->refresh()->original_estimated_ready_at;
        $this->travel(3)->minutes();
        $this->postJson($url.'/estimate', ['minutes' => 10, 'reason' => 'Machine restarted'], $this->token($this->bartender))->assertOk();
        $this->assertTrue($ticket->refresh()->original_estimated_ready_at->eq($original));
        $this->assertTrue(app(BarDelayEscalationService::class)->escalate($ticket, true));
        $this->assertSame(0, $ticket->histories()->where('event', 'ticket_delayed')->count());
        $this->assertTrue(app(BarDelayEscalationService::class)->escalate($ticket));
        $this->assertFalse(app(BarDelayEscalationService::class)->escalate($ticket));
        $this->assertSame('high', $ticket->refresh()->priority);

        $stock = $ticket->items->first();
        $stockUrl = $url.'/items/'.$stock->public_id;
        $this->postJson($stockUrl.'/fulfill-stock', ['quantity' => 3], $this->token($this->bartender))->assertOk();
        $payload = ['operation_id' => (string) Str::ulid(), 'quantity' => 1, 'reason' => 'Broken bottle'];
        $this->postJson($stockUrl.'/waste', $payload, $this->token($this->manager))->assertOk();
        $this->postJson($stockUrl.'/waste', $payload, $this->token($this->manager))->assertOk();
        $this->postJson($stockUrl.'/waste', $payload, $this->token($this->bartender))->assertForbidden();
        $this->postJson($stockUrl.'/fulfill-stock', ['quantity' => 4], $this->token($this->bartender))->assertOk();

        $cancel = ['operation_id' => (string) Str::ulid(), 'reason' => 'Approved amendment', 'items' => [['item' => $stock->public_id, 'quantity' => 1]]];
        $this->postJson($url.'/cancel', $cancel, $this->token($this->manager))->assertOk();
        $this->postJson($url.'/cancel', $cancel, $this->token($this->manager))->assertOk();
        $stock->refresh();
        $this->assertSame([3, 4, 2, 1, 2], [$stock->quantity, $stock->ready_quantity, $stock->disposed_quantity,
            $stock->cancelled_quantity, $stock->availableCollectionQuantity()]);
        $this->assertDatabaseHas('bar_ticket_histories', ['event' => 'waste_recorded', 'operation_id' => $payload['operation_id']]);

        app(BarCancellationService::class)->cancel($this->hotel, $this->outlet, $this->profile, $ticket, $this->manager, (string) Str::ulid(), 'Order cancelled');
        $this->assertSame('cancelled', $ticket->refresh()->status);
    }

    public function test_sync_failure_rolls_back_history_and_events_and_retries_emit_once(): void
    {
        $this->open();
        $ticket = $this->receive();
        $events = [];
        Event::listen(BarTicketChanged::class, function (BarTicketChanged $event) use (&$events): void {
            $events[] = $event->type;
        });
        $this->failSynchronization = true;
        $url = $this->ticketUrl($ticket);
        $this->postJson($url.'/accept', ['minutes' => 10], $this->token($this->bartender))->assertInternalServerError();
        $this->assertSame('pending', $ticket->refresh()->status);
        $this->assertSame(1, $ticket->histories()->count());
        $this->assertSame([], $events);

        $this->failSynchronization = false;
        DB::transaction(function () use ($url, &$events): void {
            $this->postJson($url.'/accept', ['minutes' => 10], $this->token($this->bartender))->assertOk();
            $this->assertSame([], $events);
        });
        $this->postJson($url.'/accept', ['minutes' => 10], $this->token($this->bartender))->assertOk();
        $this->assertSame(['ticket_accepted'], $events);
    }

    public function test_station_eligibility_capacity_closure_and_rejection(): void
    {
        $profile = app(BarProfileService::class)->create($this->hotel, $this->outlet, $this->createStation('coffee'), $this->manager);
        $operations = app(BarOperationalService::class);
        try {
            $operations->change($this->hotel, $this->outlet, $profile, $this->manager, 'open');
            $this->fail('Opening an unstaffed station must fail.');
        } catch (ValidationException) {
            $this->assertSame('closed', $profile->refresh()->operational_status);
        }

        app(BarStaffAssignmentService::class)->assign($this->hotel, $this->outlet, $profile, $this->bartender, $this->manager, 'barista');
        $operations->change($this->hotel, $this->outlet, $profile, $this->manager, 'open');
        $this->open();
        app(BarProfileService::class)->update($this->hotel, $this->outlet, $this->profile, $this->manager, ['maximum_concurrent_tickets' => 1]);
        $first = $this->receive();
        $this->batch = $this->newBatch();
        $other = $this->receive();
        $this->postJson($this->ticketUrl($first).'/accept', ['minutes' => 5], $this->token($this->bartender))->assertOk();
        $this->postJson($this->ticketUrl($other).'/accept', ['minutes' => 5], $this->token($this->bartender))->assertUnprocessable();
        $this->postJson($this->ticketUrl($other).'/reject', ['reason' => 'Equipment failed'], $this->token($this->bartender))->assertForbidden();
        app(BarTicketRejectionService::class)->reject($this->hotel, $this->outlet, $this->profile, $other, $this->manager, 'Equipment failed');
        $this->assertSame('rejected', $other->refresh()->status);

        $unimported = $this->createMock(BarOrderObligationVerifier::class);
        $unimported->method('unimportedCount')->willReturn(1);
        $this->app->instance(BarOrderObligationVerifier::class, $unimported);
        $profileUrl = $this->profileUrl($profile);
        $this->postJson($profileUrl.'/operations', ['status' => 'closed'], $this->token($this->manager))->assertUnprocessable();
        $this->assertSame('open', $profile->refresh()->operational_status);
    }

    public function test_http_registration_tenant_isolation_and_public_resources(): void
    {
        $ticket = $this->receive();
        $url = $this->ticketUrl($ticket);
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with($route->getName() ?? '', 'bar.'));
        $this->assertCount(36, $routes);
        $this->getJson($url)->assertUnauthorized();

        $this->getJson($url, $this->token($this->manager))->assertOk()
            ->assertJsonPath('data.public_id', $ticket->public_id)
            ->assertJsonMissingPath('data.id')->assertJsonMissingPath('data.items.0.price')
            ->assertJsonMissingPath('data.items.0.order_item_public_id')->assertJsonMissingPath('data.assigned_to');
        $otherOutlet = $this->createOutlet($this->hotel);
        $this->getJson(str_replace($this->outlet->public_id, $otherOutlet->public_id, $url), $this->token($this->manager))->assertNotFound();
        $otherHotel = $this->createHotel();
        $this->getJson(str_replace($this->hotel->public_id, $otherHotel->public_id, $url), $this->token($this->manager))->assertNotFound();
        $this->getJson($url, $this->token($this->waiter))->assertForbidden();
    }

    public function test_import_conflict_keeps_original_snapshot_and_pending_imports_survive_busy_status(): void
    {
        $this->open();
        app(BarOperationalService::class)->change($this->hotel, $this->outlet, $this->profile, $this->manager, 'busy');
        $ticket = $this->receive();
        $received = $ticket->received_at;
        $this->travel(1)->minutes();
        $this->assertTrue($this->receive()->received_at->eq($received));
        $item = $ticket->items()->firstOrFail();
        $item->forceFill(['fulfillment_method' => null])->save();
        $this->assertSame('direct_stock', $this->receive()->items->first()->fulfillment_method);
        $this->assertSame(1, $ticket->histories()->where('event', 'legacy_items_classified')->count());
        $this->batch['items'][0]['quantity'] = 4;

        try {
            $this->receive();
            $this->fail('Conflicting snapshots must fail.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertSame(3, $ticket->items()->first()->quantity);
        $this->assertDatabaseCount('bar_tickets', 1);
    }

    public function test_balanced_assignment_and_reports_use_scoped_work_and_audit_actors(): void
    {
        $this->open();
        $next = $this->employee('bartender');
        $this->assign($next, 'bartender');
        $first = $this->receive();
        $this->batch = $this->newBatch();
        $second = $this->receive();
        $this->postJson($this->ticketUrl($first).'/balance', ['reason' => 'Allocate queued work'], $this->token($this->manager))->assertOk();
        $this->postJson($this->ticketUrl($second).'/balance', ['reason' => 'Allocate queued work'], $this->token($this->manager))->assertOk();
        $this->assertSame($this->bartender->id, $first->refresh()->assigned_to);
        $this->assertSame($next->id, $second->refresh()->assigned_to);

        $firstUrl = $this->ticketUrl($first);
        $this->postJson($firstUrl.'/accept', ['minutes' => 10], $this->token($next))->assertForbidden();
        $this->postJson($firstUrl.'/accept', ['minutes' => 10], $this->token($this->bartender))->assertOk();
        $stock = $first->items()->first();
        $this->postJson($firstUrl.'/items/'.$stock->public_id.'/ready', ['quantity' => 2], $this->token($this->bartender))->assertOk();

        $profileUrl = $this->profileUrl($this->profile);
        $this->getJson($profileUrl.'/workload', $this->token($this->manager))->assertOk()
            ->assertJsonPath('data.local_unresolved', 2)->assertJsonPath('data.ready_awaiting_collection', 1);
        $this->getJson($profileUrl.'/performance?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString(), $this->token($this->manager))
            ->assertOk()->assertJsonPath('data.received', 2)
            ->assertJsonPath('data.prepared_quantity', 2)
            ->assertJsonPath('data.prepared_above_original_ordered_quantity', 0)
            ->assertJsonPath('data.employee_preparation.0.employee', $this->bartender->name)
            ->assertJsonPath('data.employee_preparation.0.prepared_quantity', 2);
    }

    public function test_session_handover_revokes_the_previous_waiters_responsibility(): void
    {
        $eligibility = $this->createMock(WaiterEligibilityVerifier::class);
        $eligibility->method('isEligible')->willReturnCallback(fn (Hotel $hotel, Outlet $outlet, User $user): bool => ($this->scopedUsers[$user->id] ?? null) === $hotel->id && $outlet->memberships()
            ->where('user_id', $user->id)->where('assignment_type', 'waiter')->where('status', 'active')->exists());
        $this->app->instance(WaiterEligibilityVerifier::class, $eligibility);
        $this->app->instance(HotelQrAccessVerifier::class, $this->createMock(HotelQrAccessVerifier::class));
        $this->app->instance(HotelSettingsRepository::class, $this->createMock(HotelSettingsRepository::class));
        Gate::define('waiter-assignment.sessions.transfer', fn (User $actor): bool => $actor->id === $this->manager->id);

        $table = new OutletTable;
        $table->forceFill(['hotel_id' => $this->hotel->id, 'outlet_id' => $this->outlet->id,
            'name' => 'Table 5', 'code' => 'T005', 'service_status' => 'occupied'])->save();
        $session = new CustomerSession;
        $session->forceFill(['hotel_id' => $this->hotel->id, 'outlet_id' => $this->outlet->id,
            'outlet_table_id' => $table->id, 'status' => 'active', 'requested_at' => now()])->save();

        $next = $this->employee('waiter');
        $profiles = collect([$this->waiter, $next])->map(function (User $waiter): WaiterProfile {
            $profile = new WaiterProfile;
            $profile->forceFill(['hotel_id' => $this->hotel->id, 'outlet_id' => $this->outlet->id, 'user_id' => $waiter->id,
                'status' => 'active', 'availability_status' => 'available'])->save();

            return $profile;
        });
        $assignment = new WaiterSessionAssignment;
        $assignment->forceFill(['outlet_id' => $this->outlet->id, 'customer_session_id' => $session->id,
            'waiter_profile_id' => $profiles[0]->id, 'assignment_source' => 'manual', 'status' => 'active', 'assigned_at' => now()])->save();
        $coverage = new WaiterTableAssignment;
        $coverage->forceFill(['outlet_id' => $this->outlet->id, 'outlet_table_id' => $table->id,
            'waiter_profile_id' => $profiles[1]->id, 'assignment_type' => 'primary', 'status' => 'active', 'assigned_at' => now()])->save();

        $responsibility = app(BarWaiterResponsibility::class);
        $canCollect = fn (User $waiter): bool => DB::transaction(fn (): bool => $responsibility->canCollect($this->hotel, $this->outlet, $session, $waiter));
        $this->assertTrue($canCollect($this->waiter));
        $this->assertFalse($canCollect($next));
        app(WaiterSessionHandoverService::class)->transfer($this->hotel, $this->outlet, $session, $profiles[1], $this->manager, 'Shift change');
        $this->assertFalse($canCollect($this->waiter));
        $this->assertTrue($canCollect($next));
        $next->forceFill(['status' => 'suspended'])->save();
        $this->assertFalse($canCollect($next));
    }

    public function test_receipt_refuses_foreign_scope_and_invalid_classification(): void
    {
        $this->batch['station_public_id'] = (string) Str::ulid();
        try {
            $this->receive();
            $this->fail('An out-of-scope batch should be refused.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('bar_tickets', 0);
        }

        $this->batch = $this->newBatch();
        $this->batch['items'][0]['fulfillment_method'] = 'unverified';
        $this->expectException(ValidationException::class);
        $this->receive();
    }

    public function test_integrity_migration_blocks_raw_writes_after_rollback_and_reapplication(): void
    {
        $migrations = glob(database_path('migrations/*_extend_bar_preparation_tracking.php'));
        $this->assertCount(1, $migrations);
        $migration = require $migrations[0];
        $migration->down();
        $this->assertFalse(Schema::hasTable('bar_operational_histories'));
        $migration->up();
        $ticket = $this->receive();

        foreach ([
            fn () => DB::table('bar_ticket_items')->where('bar_ticket_id', $ticket->id)->update(['ready_quantity' => 100]),
            fn () => DB::table('bar_ticket_items')->where('bar_ticket_id', $ticket->id)->update(['cancelled_quantity' => -1]),
            fn () => DB::table('bar_tickets')->where('id', $ticket->id)->update(['status' => 'served']),
            fn () => DB::table('bar_staff_assignments')->where('bar_station_profile_id', $this->profile->id)->update(['active_slot' => null]),
        ] as $invalidWrite) {
            try {
                $invalidWrite();
                $this->fail('Raw invalid writes must fail.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('Invalid bar record', $exception->getMessage());
            }
        }
    }

    private function newBatch(): array
    {
        return [
            'batch_public_id' => (string) Str::ulid(),
            'hotel_public_id' => $this->hotel->public_id,
            'outlet_public_id' => $this->outlet->public_id,
            'station_public_id' => $this->station->public_id,
            'order_public_id' => (string) Str::ulid(),
            'order_number' => 'RW-23',
            'table_name' => 'T005',
            'items' => [
                ['order_item_public_id' => (string) Str::ulid(), 'product_name' => 'Packaged juice', 'quantity' => 3, 'fulfillment_method' => 'direct_stock'],
                ['order_item_public_id' => (string) Str::ulid(), 'product_name' => 'Cold coffee', 'quantity' => 2, 'fulfillment_method' => 'recipe_based'],
            ],
        ];
    }

    private function createHotel(): Hotel
    {
        $id = DB::table('hotels')->insertGetId(['public_id' => (string) Str::ulid(), 'status' => 'active']);

        return Hotel::query()->findOrFail($id);
    }

    private function createOutlet(Hotel $hotel): Outlet
    {
        $code = (string) Str::random(16);
        $outlet = new Outlet;
        $outlet->forceFill(['hotel_id' => $hotel->id, 'name' => 'Lounge', 'slug' => strtolower($code), 'code' => $code, 'type' => 'bar'])->save();

        return $outlet->refresh();
    }

    private function createStation(string $type): OutletPreparationStation
    {
        $station = new OutletPreparationStation;
        $station->forceFill(['hotel_id' => $this->hotel->id, 'outlet_id' => $this->outlet->id,
            'name' => ucfirst($type), 'type' => $type, 'code' => (string) Str::random(10)])->save();

        return $station->refresh();
    }

    private function employee(string $type): User
    {
        $user = User::factory()->create();
        $this->scopedUsers[$user->id] = $this->hotel->id;
        $this->outlet->memberships()->create(['user_id' => $user->id, 'assignment_type' => $type, 'status' => 'active', 'assigned_at' => now()]);

        return $user;
    }

    private function assign(User $employee, string $role): BarStaffAssignment
    {
        return app(BarStaffAssignmentService::class)->assign($this->hotel, $this->outlet, $this->profile, $employee, $this->manager, $role);
    }

    private function open(): void
    {
        app(BarOperationalService::class)->change($this->hotel, $this->outlet, $this->profile, $this->manager, 'open');
    }

    private function receive(): BarTicket
    {
        return app(BarTicketReceivingService::class)->receive($this->hotel, $this->outlet, $this->profile, $this->batch['batch_public_id']);
    }

    private function profileUrl(BarStationProfile $profile): string
    {
        return '/api/v1/hotels/'.$this->hotel->public_id.'/outlets/'.$this->outlet->public_id.'/bar/profiles/'.$profile->public_id;
    }

    private function ticketUrl(BarTicket $ticket): string
    {
        return $this->profileUrl($this->profile).'/tickets/'.$ticket->public_id;
    }

    private function token(User $actor): array
    {
        auth()->forgetGuards();

        return ['Authorization' => 'Bearer '.$actor->createToken('bar-test')->plainTextToken];
    }
}

class BarHotelFixture extends Model
{
    protected $table = 'hotels';

    public $timestamps = false;

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
