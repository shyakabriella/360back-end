<?php

namespace Tests\Feature\ServiceRequest;

use App\Models\CustomerServiceRequest;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServiceRequestDatabaseTest extends TestCase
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

        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->id();
        });

        Schema::create(
            'customer_session_participants',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('customer_session_id')
                    ->constrained('customer_sessions');
            }
        );

        foreach ([
            'customer_service_requests',
            'customer_service_request_histories',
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
            'id' => 1,
        ]);

        DB::table('customer_sessions')->insert([
            ['id' => 1],
            ['id' => 2],
        ]);

        DB::table('customer_session_participants')->insert([
            [
                'id' => 1,
                'customer_session_id' => 1,
            ],
            [
                'id' => 2,
                'customer_session_id' => 2,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    private function requestData(): array
    {
        return [
            'customer_session_id' => 1,
            'customer_session_participant_id' => 1,
            'request_type' => 'call_waiter',
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'pending',
            'priority' => 'normal',
            'requested_at' => now(),
            'response_due_at' => now()->addMinute(),
        ];
    }

    private function persist(
        array $overrides = []
    ): CustomerServiceRequest {
        $request = new CustomerServiceRequest;

        $request->forceFill([
            ...$this->requestData(),
            ...$overrides,
        ])->save();

        return $request;
    }

    public function test_service_request_tables_exist(): void
    {
        $this->assertTrue(
            Schema::hasTable(
                'customer_service_requests'
            )
        );

        $this->assertTrue(
            Schema::hasTable(
                'customer_service_request_histories'
            )
        );
    }

    public function test_request_can_be_persisted(): void
    {
        $request = $this->persist();

        $this->assertDatabaseHas(
            'customer_service_requests',
            [
                'public_id' => $request->public_id,
                'status' => 'pending',
                'active_slot' => 1,
            ]
        );
    }

    public function test_request_generates_ulid(): void
    {
        $request = $this->persist();

        $this->assertTrue(
            Str::isUlid($request->public_id)
        );
    }

    public function test_duplicate_active_request_is_rejected(): void
    {
        $this->persist();

        $this->expectException(QueryException::class);

        $this->persist();
    }

    public function test_duplicate_idempotency_key_is_rejected(): void
    {
        $request = $this->persist();

        $this->expectException(QueryException::class);

        $this->persist([
            'request_type' => 'request_payment',
            'idempotency_key' => $request->idempotency_key,
        ]);
    }

    public function test_different_request_types_can_coexist(): void
    {
        $this->persist();

        $this->persist([
            'request_type' => 'request_payment',
        ]);

        $this->assertDatabaseCount(
            'customer_service_requests',
            2
        );
    }

    public function test_completed_request_releases_active_slot(): void
    {
        $request = $this->persist();

        $request->forceFill([
            'status' => 'completed',
        ])->save();

        $this->assertNull(
            $request->fresh()->active_slot
        );

        $this->persist();

        $this->assertDatabaseCount(
            'customer_service_requests',
            2
        );
    }

    public function test_foreign_session_participant_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persist([
            'customer_session_id' => 1,
            'customer_session_participant_id' => 2,
        ]);
    }

    public function test_unknown_session_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        $this->persist([
            'customer_session_id' => 999,
        ]);
    }

    public function test_request_history_can_be_persisted(): void
    {
        $request = $this->persist();

        $request->histories()->create([
            'customer_session_participant_id' => 1,
            'actor_type' => 'customer',
            'event' => 'request_created',
            'new_status' => 'pending',
        ]);

        $this->assertDatabaseHas(
            'customer_service_request_histories',
            [
                'customer_service_request_id' => $request->id,
                'event' => 'request_created',
            ]
        );
    }

    public function test_request_and_history_roll_back_together(): void
    {
        try {
            DB::transaction(function () {
                $request = $this->persist();

                $request->histories()->create([
                    'actor_type' => 'customer',
                    'event' => 'request_created',
                    'new_status' => 'pending',
                ]);

                throw new \RuntimeException(
                    'Simulated transaction failure'
                );
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated transaction failure',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount(
            'customer_service_requests',
            0
        );

        $this->assertDatabaseCount(
            'customer_service_request_histories',
            0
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
            Schema::hasTable('customer_service_requests')
        );

        $this->assertFalse(
            Schema::hasTable(
                'customer_service_request_histories'
            )
        );

        foreach ($this->moduleMigrations as $migration) {
            $migration->up();
        }

        $this->assertTrue(
            Schema::hasTable('customer_service_requests')
        );
    }
}
