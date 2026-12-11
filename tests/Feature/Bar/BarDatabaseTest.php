<?php

namespace Tests\Feature\Bar;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BarDatabaseTest extends TestCase
{
    private array $moduleMigrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' ||
            config('database.connections.sqlite.url')
        ) {
            throw new \RuntimeException(
                'Only isolated SQLite memory is permitted.'
            );
        }

        DB::purge('sqlite');

        DB::statement('PRAGMA foreign_keys = ON');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });

        Schema::create(
            'outlet_preparation_stations',
            function (Blueprint $table) {
                $table->id();
            }
        );

        foreach ([
            'bar_station_profiles',
            'bar_staff_assignments',
            'bar_tickets',
            'bar_ticket_items',
            'bar_ticket_histories',
        ] as $table) {
            $files = glob(
                database_path(
                    "migrations/*_create_{$table}_table.php"
                )
            );

            $this->assertCount(1, $files);

            $migration = require $files[0];

            $migration->up();

            $this->moduleMigrations[] = $migration;
        }

        DB::table('users')->insert([
            ['id' => 1],
            ['id' => 2],
            ['id' => 3],
        ]);

        DB::table('outlet_preparation_stations')->insert([
            ['id' => 1],
            ['id' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    private function persistProfile(
        array $overrides = []
    ): BarStationProfile {
        $profile = new BarStationProfile;

        $profile->forceFill([
            'preparation_station_id' => 1,
            'status' => 'active',
            'operational_status' => 'closed',
            ...$overrides,
        ])->save();

        return $profile->fresh();
    }

    private function persistAssignment(
        int $profileId,
        array $overrides = []
    ): BarStaffAssignment {
        $assignment = new BarStaffAssignment;

        $assignment->forceFill([
            'bar_station_profile_id' => $profileId,
            'user_id' => 1,
            'assignment_role' => 'bartender',
            'status' => 'active',
            'assigned_at' => now(),
            ...$overrides,
        ])->save();

        return $assignment;
    }

    public function test_both_bar_tables_exist(): void
    {
        $this->assertTrue(
            Schema::hasTable('bar_station_profiles')
        );

        $this->assertTrue(
            Schema::hasTable('bar_staff_assignments')
        );
    }

    public function test_profile_can_be_persisted(): void
    {
        $profile = $this->persistProfile();

        $this->assertDatabaseHas('bar_station_profiles', [
            'public_id' => $profile->public_id,
            'preparation_station_id' => 1,
        ]);
    }

    public function test_profile_generates_public_ulid(): void
    {
        $profile = $this->persistProfile();

        $this->assertTrue(
            Str::isUlid($profile->public_id)
        );
    }

    public function test_profile_defaults_to_closed(): void
    {
        $profile = $this->persistProfile();

        $this->assertSame(
            'closed',
            $profile->operational_status
        );
    }

    public function test_default_capacity_is_fifteen(): void
    {
        $this->assertSame(
            15,
            $this->persistProfile()
                ->maximum_concurrent_tickets
        );
    }

    public function test_default_preparation_is_ten_minutes(): void
    {
        $this->assertSame(
            10,
            $this->persistProfile()
                ->default_preparation_minutes
        );
    }

    public function test_duplicate_station_profile_is_rejected(): void
    {
        $this->persistProfile();

        $this->expectException(QueryException::class);

        $this->persistProfile();
    }

    public function test_unknown_station_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persistProfile([
            'preparation_station_id' => 999,
        ]);
    }

    public function test_separate_bar_stations_can_coexist(): void
    {
        $this->persistProfile();

        $this->persistProfile([
            'preparation_station_id' => 2,
        ]);

        $this->assertDatabaseCount(
            'bar_station_profiles',
            2
        );
    }

    public function test_staff_assignment_can_be_persisted(): void
    {
        $profile = $this->persistProfile();

        $assignment = $this->persistAssignment(
            $profile->id
        );

        $this->assertDatabaseHas('bar_staff_assignments', [
            'public_id' => $assignment->public_id,
            'assignment_role' => 'bartender',
            'active_slot' => 1,
        ]);
    }

    public function test_staff_generates_public_ulid(): void
    {
        $profile = $this->persistProfile();

        $assignment = $this->persistAssignment(
            $profile->id
        );

        $this->assertTrue(
            Str::isUlid($assignment->public_id)
        );
    }

    public function test_duplicate_active_staff_is_rejected(): void
    {
        $profile = $this->persistProfile();

        $this->persistAssignment($profile->id);

        $this->expectException(QueryException::class);

        $this->persistAssignment($profile->id);
    }

    public function test_employee_cannot_hold_two_active_station_roles(): void
    {
        $profile = $this->persistProfile();

        $this->persistAssignment($profile->id);

        $this->expectException(QueryException::class);

        $this->persistAssignment($profile->id, [
            'assignment_role' => 'bar_manager',
        ]);
    }

    public function test_multiple_bartenders_can_join_station(): void
    {
        $profile = $this->persistProfile();

        $this->persistAssignment($profile->id);

        $this->persistAssignment($profile->id, [
            'user_id' => 2,
        ]);

        $this->assertDatabaseCount(
            'bar_staff_assignments',
            2
        );
    }

    public function test_unknown_employee_is_rejected(): void
    {
        $profile = $this->persistProfile();

        $this->expectException(QueryException::class);

        $this->persistAssignment($profile->id, [
            'user_id' => 999,
        ]);
    }

    public function test_unknown_profile_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persistAssignment(999);
    }

    public function test_ended_assignment_releases_active_slot(): void
    {
        $profile = $this->persistProfile();

        $assignment = $this->persistAssignment(
            $profile->id
        );

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
            'end_reason' => 'Shift ended',
        ])->save();

        $this->assertNull(
            $assignment->fresh()->active_slot
        );

        $this->persistAssignment($profile->id);

        $this->assertDatabaseCount(
            'bar_staff_assignments',
            2
        );
    }

    public function test_previous_assignment_is_preserved(): void
    {
        $profile = $this->persistProfile();

        $assignment = $this->persistAssignment(
            $profile->id
        );

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
            'end_reason' => 'Transferred to another station',
        ])->save();

        $this->assertDatabaseHas(
            'bar_staff_assignments',
            [
                'id' => $assignment->id,
                'status' => 'ended',
                'end_reason' => 'Transferred to another station',
            ]
        );
    }

    public function test_profile_with_staff_cannot_be_deleted(): void
    {
        $profile = $this->persistProfile();

        $this->persistAssignment($profile->id);

        $this->expectException(QueryException::class);

        $profile->delete();
    }

    public function test_failed_assignment_rolls_back(): void
    {
        try {
            DB::transaction(function () {
                $profile = $this->persistProfile();

                $this->persistAssignment($profile->id, [
                    'user_id' => 999,
                ]);
            });

            $this->fail('Invalid assignment was accepted.');

        } catch (QueryException $exception) {
            $this->assertDatabaseCount(
                'bar_station_profiles',
                0
            );

            $this->assertDatabaseCount(
                'bar_staff_assignments',
                0
            );
        }
    }

    public function test_migrations_can_roll_back_and_reapply(): void
    {
        foreach (
            array_reverse($this->moduleMigrations) as $migration
        ) {
            $migration->down();
        }

        $this->assertFalse(
            Schema::hasTable('bar_station_profiles')
        );

        $this->assertFalse(
            Schema::hasTable('bar_staff_assignments')
        );

        foreach ($this->moduleMigrations as $migration) {
            $migration->up();
        }

        $this->assertTrue(
            Schema::hasTable('bar_station_profiles')
        );

        $this->assertTrue(
            Schema::hasTable('bar_staff_assignments')
        );
    }

    private function persistTicket(
        array $overrides = []
    ): BarTicket {
        $profile = $this->persistProfile();

        $ticket = new BarTicket;

        $ticket->forceFill([
            'bar_station_profile_id' => $profile->id,
            'order_public_id' => (string) Str::ulid(),
            'preparation_batch_public_id' => (string) Str::ulid(),
            'order_number' => 'ORD-TEST-000001',
            'status' => 'pending',
            'received_at' => now(),
            ...$overrides,
        ])->save();

        return $ticket;
    }

    private function persistTicketItem(
        int $ticketId,
        array $overrides = []
    ): BarTicketItem {
        $item = new BarTicketItem;

        $item->forceFill([
            'bar_ticket_id' => $ticketId,
            'order_item_public_id' => (string) Str::ulid(),
            'product_name_snapshot' => 'Fresh Passion Juice',
            'quantity' => 5,
            'status' => 'pending',
            ...$overrides,
        ])->save();

        return $item;
    }

    public function test_all_five_bar_tables_exist(): void
    {
        foreach ([
            'bar_station_profiles',
            'bar_staff_assignments',
            'bar_tickets',
            'bar_ticket_items',
            'bar_ticket_histories',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_bar_ticket_can_be_persisted(): void
    {
        $ticket = $this->persistTicket();

        $this->assertDatabaseHas('bar_tickets', [
            'public_id' => $ticket->public_id,
            'status' => 'pending',
        ]);
    }

    public function test_duplicate_preparation_batch_is_rejected(): void
    {
        $ticket = $this->persistTicket();

        $duplicate = new BarTicket;

        $duplicate->forceFill([
            'bar_station_profile_id' => $ticket->bar_station_profile_id,
            'order_public_id' => $ticket->order_public_id,
            'preparation_batch_public_id' => $ticket->preparation_batch_public_id,
            'order_number' => $ticket->order_number,
            'status' => 'pending',
            'received_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        $duplicate->save();
    }

    public function test_bar_item_can_be_persisted(): void
    {
        $ticket = $this->persistTicket();

        $item = $this->persistTicketItem($ticket->id);

        $this->assertDatabaseHas('bar_ticket_items', [
            'public_id' => $item->public_id,
            'quantity' => 5,
            'ready_quantity' => 0,
            'collected_quantity' => 0,
        ]);
    }

    public function test_duplicate_order_item_is_rejected(): void
    {
        $ticket = $this->persistTicket();

        $item = $this->persistTicketItem($ticket->id);

        $this->expectException(QueryException::class);

        $this->persistTicketItem($ticket->id, [
            'order_item_public_id' => $item->order_item_public_id,
        ]);
    }

    public function test_unknown_bar_ticket_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persistTicketItem(999);
    }

    public function test_ticket_history_is_preserved(): void
    {
        $ticket = $this->persistTicket();

        $ticket->histories()->create([
            'actor_type' => 'system',
            'event' => 'ticket_received',
            'new_status' => 'pending',
            'details' => ['source' => 'order_gateway'],
        ]);

        $this->assertSame(
            'order_gateway',
            $ticket->histories()->firstOrFail()
                ->details['source']
        );
    }

    public function test_ticket_with_items_cannot_be_deleted(): void
    {
        $ticket = $this->persistTicket();

        $this->persistTicketItem($ticket->id);

        $this->expectException(QueryException::class);

        $ticket->delete();
    }

    public function test_active_preparation_excludes_pending_tickets(): void
    {
        $ticket = $this->persistTicket();

        $this->assertSame(
            0,
            BarTicket::query()
                ->activePreparation()
                ->count()
        );

        $ticket->forceFill([
            'status' => 'preparing',
        ])->save();

        $this->assertSame(
            1,
            BarTicket::query()
                ->activePreparation()
                ->count()
        );
    }

    public function test_ticket_transaction_rolls_back_with_items(): void
    {
        try {
            DB::transaction(function () {
                $ticket = $this->persistTicket();

                $item = $this->persistTicketItem($ticket->id);

                $this->persistTicketItem($ticket->id, [
                    'order_item_public_id' => $item->order_item_public_id,
                ]);
            });

            $this->fail('Duplicate item was accepted.');
        } catch (QueryException $exception) {
            $this->assertDatabaseCount('bar_tickets', 0);
            $this->assertDatabaseCount('bar_ticket_items', 0);
        }
    }

    public function test_all_bar_migrations_roll_back(): void
    {
        foreach (
            array_reverse($this->moduleMigrations) as $migration
        ) {
            $migration->down();
        }

        foreach ([
            'bar_station_profiles',
            'bar_staff_assignments',
            'bar_tickets',
            'bar_ticket_items',
            'bar_ticket_histories',
        ] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }

        foreach ($this->moduleMigrations as $migration) {
            $migration->up();
        }

        $this->assertTrue(
            Schema::hasTable('bar_ticket_histories')
        );
    }
}
