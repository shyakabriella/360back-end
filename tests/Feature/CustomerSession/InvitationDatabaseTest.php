<?php

namespace Tests\Feature\CustomerSession;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvitationDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException(
                'Invitation tests require isolated SQLite memory.'
            );
        }

        DB::purge('sqlite');

        DB::statement('PRAGMA foreign_keys = ON');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });

        Schema::create(
            'customer_sessions',
            function (Blueprint $table) {
                $table->id();
            }
        );

        $files = glob(
            database_path(
                'migrations/*_create_customer_session_invitations_table.php'
            )
        );

        $this->assertCount(1, $files);

        $migration = require $files[0];

        $migration->up();

        DB::table('users')->insert(['id' => 1]);

        DB::table('customer_sessions')->insert([
            'id' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    private function data(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'customer_session_id' => 1,
            'created_by' => 1,
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function test_invitation_can_be_persisted(): void
    {
        $data = $this->data();

        DB::table('customer_session_invitations')
            ->insert($data);

        $this->assertDatabaseHas(
            'customer_session_invitations',
            [
                'public_id' => $data['public_id'],
                'token_hash' => $data['token_hash'],
            ]
        );
    }

    public function test_duplicate_invitation_hash_is_rejected(): void
    {
        $data = $this->data();

        DB::table('customer_session_invitations')
            ->insert($data);

        $data['public_id'] =
            (string) Str::ulid();

        $this->expectException(QueryException::class);

        DB::table('customer_session_invitations')
            ->insert($data);
    }

    public function test_unknown_session_is_rejected(): void
    {
        $data = $this->data();

        $data['customer_session_id'] = 999;

        $this->expectException(QueryException::class);

        DB::table('customer_session_invitations')
            ->insert($data);
    }
}
