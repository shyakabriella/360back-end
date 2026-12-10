<?php

namespace Tests\Feature\WaiterAssignment;

use App\Models\WaiterAssignmentHistory;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class WaiterAssignmentDatabaseTest extends TestCase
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

        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('outlets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('hotel_id')
                ->constrained('hotels');

            $table->unique(['hotel_id', 'id']);
        });

        Schema::create('outlet_tables', function (Blueprint $table) {
            $table->id();

            $table->foreignId('outlet_id')
                ->constrained('outlets');

            $table->unique(['outlet_id', 'id']);
        });

        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('outlet_id')
                ->constrained('outlets');
        });

        Schema::create('customer_service_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_session_id')
                ->constrained('customer_sessions');
        });

        foreach ([
            'waiter_profiles',
            'waiter_table_assignments',
            'waiter_session_assignments',
            'waiter_request_assignments',
            'waiter_assignment_histories',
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

        DB::table('hotels')->insert([
            ['id' => 1],
            ['id' => 2],
        ]);

        DB::table('users')->insert([
            ['id' => 1],
            ['id' => 2],
            ['id' => 3],
        ]);

        DB::table('outlets')->insert([
            ['id' => 1, 'hotel_id' => 1],
            ['id' => 2, 'hotel_id' => 2],
        ]);

        DB::table('outlet_tables')->insert([
            ['id' => 1, 'outlet_id' => 1],
            ['id' => 2, 'outlet_id' => 2],
        ]);

        foreach ([
            [1, 1, 1, 1],
            [2, 1, 1, 2],
            [3, 2, 2, 3],
        ] as [$id, $hotel, $outlet, $user]) {
            DB::table('waiter_profiles')->insert([
                'id' => $id,
                'public_id' => (string) Str::ulid(),
                'hotel_id' => $hotel,
                'outlet_id' => $outlet,
                'user_id' => $user,
            ]);
        }
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    private function persistAssignment(
        array $overrides = []
    ): WaiterTableAssignment {
        $assignment = new WaiterTableAssignment;

        $assignment->forceFill([
            'outlet_id' => 1,
            'outlet_table_id' => 1,
            'waiter_profile_id' => 1,
            'assignment_type' => 'primary',
            'assignment_source' => 'manual',
            'status' => 'active',
            'assigned_at' => now(),
            ...$overrides,
        ])->save();

        return $assignment;
    }

    public function test_both_tables_exist(): void
    {
        $this->assertTrue(
            Schema::hasTable('waiter_profiles')
        );

        $this->assertTrue(
            Schema::hasTable(
                'waiter_table_assignments'
            )
        );
    }

    public function test_waiter_profile_defaults_to_off_duty(): void
    {
        $profile = WaiterProfile::findOrFail(1);

        $this->assertSame(
            'off_duty',
            $profile->availability_status
        );
    }

    public function test_duplicate_outlet_waiter_profile_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('waiter_profiles')->insert([
            'public_id' => (string) Str::ulid(),
            'hotel_id' => 1,
            'outlet_id' => 1,
            'user_id' => 1,
        ]);
    }

    public function test_cross_hotel_profile_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('waiter_profiles')->insert([
            'public_id' => (string) Str::ulid(),
            'hotel_id' => 2,
            'outlet_id' => 1,
            'user_id' => 3,
        ]);
    }

    public function test_primary_assignment_can_be_persisted(): void
    {
        $assignment = $this->persistAssignment();

        $this->assertDatabaseHas(
            'waiter_table_assignments',
            [
                'public_id' => $assignment->public_id,
                'assignment_type' => 'primary',
                'active_slot' => 1,
            ]
        );
    }

    public function test_assignment_generates_public_ulid(): void
    {
        $assignment = $this->persistAssignment();

        $this->assertTrue(
            Str::isUlid($assignment->public_id)
        );
    }

    public function test_second_primary_waiter_is_rejected(): void
    {
        $this->persistAssignment();

        $this->expectException(QueryException::class);

        $this->persistAssignment([
            'waiter_profile_id' => 2,
        ]);
    }

    public function test_primary_and_backup_can_coexist(): void
    {
        $this->persistAssignment();

        $this->persistAssignment([
            'waiter_profile_id' => 2,
            'assignment_type' => 'backup',
        ]);

        $this->assertDatabaseCount(
            'waiter_table_assignments',
            2
        );
    }

    public function test_same_waiter_cannot_be_primary_and_backup(): void
    {
        $this->persistAssignment();

        $this->expectException(QueryException::class);

        $this->persistAssignment([
            'assignment_type' => 'backup',
        ]);
    }

    public function test_cross_outlet_waiter_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persistAssignment([
            'waiter_profile_id' => 3,
        ]);
    }

    public function test_cross_outlet_table_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persistAssignment([
            'outlet_table_id' => 2,
        ]);
    }

    public function test_ended_assignment_releases_active_slot(): void
    {
        $assignment = $this->persistAssignment();

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ])->save();

        $this->assertNull(
            $assignment->fresh()->active_slot
        );

        $this->persistAssignment([
            'waiter_profile_id' => 2,
        ]);

        $this->assertDatabaseCount(
            'waiter_table_assignments',
            2
        );
    }

    public function test_previous_assignment_is_preserved(): void
    {
        $assignment = $this->persistAssignment();

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
            'end_reason' => 'Shift ended',
        ])->save();

        $this->assertDatabaseHas(
            'waiter_table_assignments',
            [
                'id' => $assignment->id,
                'status' => 'ended',
                'end_reason' => 'Shift ended',
            ]
        );
    }

    public function test_migrations_can_roll_back_and_reapply(): void
    {
        foreach (
            array_reverse($this->moduleMigrations) as $migration
        ) {
            $migration->down();
        }

        $this->assertFalse(
            Schema::hasTable('waiter_profiles')
        );

        $this->assertFalse(
            Schema::hasTable(
                'waiter_table_assignments'
            )
        );

        foreach ($this->moduleMigrations as $migration) {
            $migration->up();
        }

        $this->assertTrue(
            Schema::hasTable('waiter_profiles')
        );

        $this->assertTrue(
            Schema::hasTable(
                'waiter_table_assignments'
            )
        );
    }

    private function createSessionFixtures(): void
    {
        DB::table('customer_sessions')->insert([
            ['id' => 1, 'outlet_id' => 1],
            ['id' => 2, 'outlet_id' => 2],
            ['id' => 3, 'outlet_id' => 1],
        ]);

        DB::table('customer_service_requests')->insert([
            ['id' => 1, 'customer_session_id' => 1],
            ['id' => 2, 'customer_session_id' => 2],
            ['id' => 3, 'customer_session_id' => 3],
        ]);
    }

    private function persistSessionAssignment(
        array $overrides = []
    ): WaiterSessionAssignment {
        $assignment = new WaiterSessionAssignment;

        $assignment->forceFill([
            'outlet_id' => 1,
            'customer_session_id' => 1,
            'waiter_profile_id' => 1,
            'assignment_source' => 'primary_table',
            'status' => 'active',
            'assigned_at' => now(),
            ...$overrides,
        ])->save();

        return $assignment;
    }

    private function persistRequestAssignment(
        int $sessionAssignmentId,
        array $overrides = []
    ): WaiterRequestAssignment {
        $assignment = new WaiterRequestAssignment;

        $assignment->forceFill([
            'customer_session_id' => 1,
            'customer_service_request_id' => 1,
            'waiter_session_assignment_id' => $sessionAssignmentId,
            'status' => 'active',
            'assigned_at' => now(),
            ...$overrides,
        ])->save();

        return $assignment;
    }

    public function test_all_five_waiter_tables_exist(): void
    {
        foreach ([
            'waiter_profiles',
            'waiter_table_assignments',
            'waiter_session_assignments',
            'waiter_request_assignments',
            'waiter_assignment_histories',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_session_assignment_can_be_persisted(): void
    {
        $this->createSessionFixtures();

        $assignment = $this->persistSessionAssignment();

        $this->assertDatabaseHas('waiter_session_assignments', [
            'public_id' => $assignment->public_id,
            'active_slot' => 1,
        ]);
    }

    public function test_duplicate_session_assignment_is_rejected(): void
    {
        $this->createSessionFixtures();

        $this->persistSessionAssignment();

        $this->expectException(QueryException::class);

        $this->persistSessionAssignment([
            'waiter_profile_id' => 2,
        ]);
    }

    public function test_cross_outlet_session_assignment_is_rejected(): void
    {
        $this->createSessionFixtures();

        $this->expectException(QueryException::class);

        $this->persistSessionAssignment([
            'customer_session_id' => 2,
        ]);
    }

    public function test_cross_outlet_session_waiter_is_rejected(): void
    {
        $this->createSessionFixtures();

        $this->expectException(QueryException::class);

        $this->persistSessionAssignment([
            'waiter_profile_id' => 3,
        ]);
    }

    public function test_request_assignment_can_be_persisted(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment();

        $request = $this->persistRequestAssignment(
            $session->id
        );

        $this->assertDatabaseHas('waiter_request_assignments', [
            'public_id' => $request->public_id,
            'active_slot' => 1,
        ]);
    }

    public function test_duplicate_request_assignment_is_rejected(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment();

        $this->persistRequestAssignment($session->id);

        $this->expectException(QueryException::class);

        $this->persistRequestAssignment($session->id);
    }

    public function test_request_from_another_session_is_rejected(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment();

        $this->expectException(QueryException::class);

        $this->persistRequestAssignment($session->id, [
            'customer_service_request_id' => 3,
        ]);
    }

    public function test_foreign_session_assignment_reference_is_rejected(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment([
            'customer_session_id' => 3,
        ]);

        $this->expectException(QueryException::class);

        $this->persistRequestAssignment($session->id);
    }

    public function test_ended_session_assignment_releases_slot(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment();

        $session->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ])->save();

        $this->assertNull($session->fresh()->active_slot);

        $this->persistSessionAssignment([
            'waiter_profile_id' => 2,
        ]);

        $this->assertDatabaseCount(
            'waiter_session_assignments',
            2
        );
    }

    public function test_ended_request_assignment_releases_slot(): void
    {
        $this->createSessionFixtures();

        $session = $this->persistSessionAssignment();

        $request = $this->persistRequestAssignment(
            $session->id
        );

        $request->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ])->save();

        $this->assertNull($request->fresh()->active_slot);

        $this->persistRequestAssignment($session->id);

        $this->assertDatabaseCount(
            'waiter_request_assignments',
            2
        );
    }

    public function test_assignment_history_can_be_persisted(): void
    {
        $this->createSessionFixtures();

        $assignment = $this->persistSessionAssignment();

        $history = new WaiterAssignmentHistory;

        $history->forceFill([
            'hotel_id' => 1,
            'outlet_id' => 1,
            'actor_type' => 'system',
            'event' => 'session_assigned',
            'subject_type' => 'session_assignment',
            'subject_public_id' => $assignment->public_id,
            'details' => [
                'source' => 'primary_table',
            ],
        ])->save();

        $this->assertSame(
            'primary_table',
            $history->fresh()->details['source']
        );
    }

    public function test_handover_preserves_previous_assignments(): void
    {
        $this->createSessionFixtures();

        $previous = $this->persistSessionAssignment();

        $request = $this->persistRequestAssignment(
            $previous->id
        );

        DB::transaction(function () use ($previous, $request) {
            $request->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
                'end_reason' => 'Shift handover',
            ])->save();

            $previous->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
                'end_reason' => 'Shift handover',
            ])->save();

            $next = $this->persistSessionAssignment([
                'waiter_profile_id' => 2,
                'assignment_source' => 'handover',
            ]);

            $this->persistRequestAssignment($next->id);
        });

        $this->assertDatabaseCount(
            'waiter_session_assignments',
            2
        );

        $this->assertDatabaseCount(
            'waiter_request_assignments',
            2
        );

        $this->assertSame(
            'ended',
            $previous->fresh()->status
        );

        $this->assertSame(
            'ended',
            $request->fresh()->status
        );

        $this->assertDatabaseHas(
            'waiter_session_assignments',
            [
                'waiter_profile_id' => 2,
                'status' => 'active',
            ]
        );
    }

    public function test_failed_handover_restores_previous_assignments(): void
    {
        $this->createSessionFixtures();

        $previous = $this->persistSessionAssignment();

        $request = $this->persistRequestAssignment(
            $previous->id
        );

        try {
            DB::transaction(function () use ($previous, $request) {
                $request->forceFill([
                    'status' => 'ended',
                    'ended_at' => now(),
                ])->save();

                $previous->forceFill([
                    'status' => 'ended',
                    'ended_at' => now(),
                ])->save();

                $this->persistSessionAssignment([
                    'waiter_profile_id' => 3,
                ]);
            });

            $this->fail('Invalid cross-outlet handover was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame(
                'active',
                $previous->fresh()->status
            );

            $this->assertSame(
                'active',
                $request->fresh()->status
            );
        }

        $this->assertDatabaseCount(
            'waiter_session_assignments',
            1
        );

        $this->assertDatabaseCount(
            'waiter_request_assignments',
            1
        );
    }

    public function test_assignment_history_rejects_cross_hotel_outlet(): void
    {
        $this->expectException(QueryException::class);

        DB::table('waiter_assignment_histories')->insert([
            'hotel_id' => 2,
            'outlet_id' => 1,
            'actor_type' => 'system',
            'event' => 'invalid_assignment',
            'subject_type' => 'session_assignment',
            'subject_public_id' => (string) Str::ulid(),
        ]);
    }
}
