<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['roles', 'permissions', 'user_roles', 'role_permissions'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("Module 01 requires empty RBAC scaffolds. Review existing rows in {$table} before migrating.");
            }
        }

        if (DB::getDriverName() === 'mysql') {
            $statements = [...$this->missingMysqlSchema(), ...$this->missingScopeGuards()];

            foreach ($statements as $statement) {
                DB::unprepared($statement);
            }

            return;
        }

        Schema::table('roles', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('slug', 100);
            $table->text('description');
            $table->enum('scope', ['platform', 'organization', 'hotel']);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->foreignId('hotel_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('hotel_key')->virtualAs('coalesce(hotel_id, 0)');
            $table->unique(['hotel_key', 'slug'], 'role_namespace_slug');
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('slug', 100)->unique();
            $table->string('description');
        });

        Schema::table('user_roles', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable();
            $table->foreignId('hotel_id')->nullable();
            $table->unsignedBigInteger('organization_key')->virtualAs('coalesce(organization_id, 0)');
            $table->unsignedBigInteger('hotel_key')->virtualAs('coalesce(hotel_id, 0)');
            $table->unique(['user_id', 'role_id', 'organization_key', 'hotel_key'], 'unique_scoped_grant');
            $table->foreign(['organization_id', 'user_id'])
                ->references(['organization_id', 'user_id'])->on('organization_memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'hotel_id', 'user_id'])
                ->references(['organization_id', 'hotel_id', 'user_id'])->on('hotel_memberships')->restrictOnDelete();
        });

        Schema::table('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->restrictOnDelete();
            $table->unique(['role_id', 'permission_id'], 'unique_role_permission');
        });

        foreach ($this->missingScopeGuards() as $statement) {
            DB::unprepared($statement);
        }
    }

    /** @return list<string> */
    private function missingMysqlSchema(): array
    {
        $definitions = [
            'roles' => [
                '`public_id` char(26) NOT NULL',
                '`name` varchar(255) NOT NULL',
                '`slug` varchar(100) NOT NULL',
                '`description` text NOT NULL',
                "`scope` enum('platform','organization','hotel') NOT NULL",
                "`status` enum('active','inactive') NOT NULL DEFAULT 'active'",
                '`hotel_id` bigint unsigned DEFAULT NULL',
                '`hotel_key` bigint unsigned GENERATED ALWAYS AS (coalesce(`hotel_id`,0)) VIRTUAL',
                'UNIQUE KEY `roles_public_id_unique` (`public_id`)',
                'UNIQUE KEY `role_namespace_slug` (`hotel_key`,`slug`)',
                'CONSTRAINT `roles_hotel_id_foreign` FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`) ON DELETE RESTRICT',
            ],
            'permissions' => [
                '`slug` varchar(100) NOT NULL',
                '`description` varchar(255) NOT NULL',
                'UNIQUE KEY `permissions_slug_unique` (`slug`)',
            ],
            'user_roles' => [
                '`user_id` bigint unsigned NOT NULL',
                '`role_id` bigint unsigned NOT NULL',
                '`organization_id` bigint unsigned DEFAULT NULL',
                '`hotel_id` bigint unsigned DEFAULT NULL',
                '`organization_key` bigint unsigned GENERATED ALWAYS AS (coalesce(`organization_id`,0)) VIRTUAL',
                '`hotel_key` bigint unsigned GENERATED ALWAYS AS (coalesce(`hotel_id`,0)) VIRTUAL',
                'UNIQUE KEY `unique_scoped_grant` (`user_id`,`role_id`,`organization_key`,`hotel_key`)',
                'CONSTRAINT `user_roles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT',
                'CONSTRAINT `user_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT',
                'CONSTRAINT `user_roles_organization_id_user_id_foreign` FOREIGN KEY (`organization_id`,`user_id`) REFERENCES `organization_memberships` (`organization_id`,`user_id`) ON DELETE RESTRICT',
                'CONSTRAINT `user_roles_organization_id_hotel_id_user_id_foreign` FOREIGN KEY (`organization_id`,`hotel_id`,`user_id`) REFERENCES `hotel_memberships` (`organization_id`,`hotel_id`,`user_id`) ON DELETE RESTRICT',
            ],
            'role_permissions' => [
                '`role_id` bigint unsigned NOT NULL',
                '`permission_id` bigint unsigned NOT NULL',
                'UNIQUE KEY `unique_role_permission` (`role_id`,`permission_id`)',
                'CONSTRAINT `role_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE',
                'CONSTRAINT `role_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE RESTRICT',
            ],
        ];

        $statements = [];
        foreach ($definitions as $table => $expectedDefinitions) {
            $create = DB::selectOne("SHOW CREATE TABLE `{$table}`", [], false)->{'Create Table'};
            $metadata = DB::selectOne(
                'SELECT t.ENGINE AS engine, t.TABLE_COLLATION AS collation, c.CHARACTER_SET_NAME AS charset
                FROM information_schema.TABLES t
                JOIN information_schema.COLLATIONS c ON c.COLLATION_NAME = t.TABLE_COLLATION
                WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = ?',
                [$table],
                false,
            );

            if ($metadata?->engine !== 'InnoDB' || $metadata->collation === null) {
                throw new RuntimeException("Cannot verify MySQL table {$table}. Expected InnoDB and a table collation.");
            }

            $tableEncoding = '(?: CHARACTER SET '.preg_quote($metadata->charset, '/').')? COLLATE '
                .preg_quote($metadata->collation, '/').'\b';
            $existing = [];
            foreach (explode("\n", $create) as $line) {
                $line = rtrim(trim($line), ',');
                $key = $this->mysqlObjectKey($line);
                if ($key !== null) {
                    $existing[$key] = str_starts_with($line, '`')
                        ? preg_replace('/^(`[^`]+` (?:char\(\d+\)|varchar\(\d+\)|text|enum\([^)]*\)))'.$tableEncoding.'/i', '$1', $line)
                        : $line;
                }
            }

            foreach ($expectedDefinitions as $expected) {
                $key = $this->mysqlObjectKey($expected);
                $actual = $existing[$key] ?? null;
                if ($actual === null) {
                    $statements[] = "ALTER TABLE `{$table}` ADD {$expected}";
                } elseif ($this->sqlTokens($actual) !== $this->sqlTokens($expected)) {
                    throw new RuntimeException("Incompatible MySQL {$table} {$key}. Expected {$expected}. Found {$actual}.");
                }
            }
        }

        return $statements;
    }

    private function mysqlObjectKey(string $definition): ?string
    {
        if (! preg_match('/^(?:(CONSTRAINT|(?:(?:UNIQUE|FULLTEXT|SPATIAL) )?KEY) )?`([^`]+)`/i', $definition, $match)) {
            return null;
        }

        $kind = match (strtoupper($match[1])) {
            '' => 'column',
            'CONSTRAINT' => 'constraint',
            default => 'index',
        };

        return "{$kind} ".strtolower($match[2]);
    }

    /** @return list<string> */
    private function sqlTokens(string $sql): array
    {
        preg_match_all("/'(?:''|[^'])*'|`[^`]+`|[a-z0-9_]+|[^\\s]/i", $sql, $matches);

        return array_map(
            fn (string $token): string => str_starts_with($token, "'") ? $token : strtolower(trim($token, '`')),
            $matches[0],
        );
    }

    /** @return list<string> */
    private function missingScopeGuards(): array
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        $assignment = 'NOT EXISTS (SELECT 1 FROM roles WHERE id = NEW.role_id AND (
            (scope = \'platform\' AND hotel_id IS NULL AND NEW.organization_id IS NULL AND NEW.hotel_id IS NULL)
            OR (scope = \'organization\' AND hotel_id IS NULL AND NEW.organization_id IS NOT NULL AND NEW.hotel_id IS NULL)
            OR (scope = \'hotel\' AND NEW.organization_id IS NOT NULL AND NEW.hotel_id IS NOT NULL
                AND (hotel_id IS NULL OR hotel_id = NEW.hotel_id))
        ))';

        // Role ownership and scope are immutable once a role has been defined.
        $roleUpdate = $sqlite
            ? 'OLD.scope <> NEW.scope OR OLD.hotel_id IS NOT NEW.hotel_id'
            : 'OLD.scope <> NEW.scope OR NOT (OLD.hotel_id <=> NEW.hotel_id)';

        $statements = [];
        foreach ([
            ['grant_scope_insert', 'INSERT', 'user_roles', $assignment],
            ['grant_scope_update', 'UPDATE', 'user_roles', $assignment],
            ['role_scope_insert', 'INSERT', 'roles', "NEW.hotel_id IS NOT NULL AND NEW.scope <> 'hotel'"],
            ['role_scope_update', 'UPDATE', 'roles', $roleUpdate],
        ] as [$name, $event, $table, $condition]) {
            $body = $sqlite
                ? "WHEN {$condition} BEGIN SELECT RAISE(ABORT, 'Invalid role scope'); END"
                : "BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid role scope'; END IF; END";
            if (DB::getDriverName() === 'mysql') {
                $trigger = DB::selectOne(
                    'SELECT EVENT_OBJECT_TABLE AS table_name, ACTION_TIMING AS timing,
                        EVENT_MANIPULATION AS event_name, ACTION_STATEMENT AS body
                    FROM information_schema.TRIGGERS
                    WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?',
                    [$name],
                    false,
                );

                if ($trigger !== null) {
                    if ($trigger->table_name !== $table || $trigger->timing !== 'BEFORE'
                        || $trigger->event_name !== $event || $this->sqlTokens($trigger->body) !== $this->sqlTokens($body)) {
                        throw new RuntimeException("Incompatible MySQL trigger {$name}. Expected BEFORE {$event} ON {$table} with the Module 01 role scope guard.");
                    }

                    continue;
                }
            }

            $statements[] = "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW {$body}";
        }

        return $statements;
    }

    public function down(): void
    {
        foreach (['grant_scope_insert', 'grant_scope_update', 'role_scope_insert', 'role_scope_update'] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }

        Schema::table('role_permissions', function (Blueprint $table): void {
            $table->dropForeign(['role_id']);
            $table->dropForeign(['permission_id']);
            $table->dropUnique('unique_role_permission');
            $table->dropColumn(['role_id', 'permission_id']);
        });

        Schema::table('user_roles', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['role_id']);
            $table->dropForeign(['organization_id', 'user_id']);
            $table->dropForeign(['organization_id', 'hotel_id', 'user_id']);
            $table->dropUnique('unique_scoped_grant');
            $table->dropColumn(['organization_key', 'hotel_key']);
            $table->dropColumn(['user_id', 'role_id', 'organization_id', 'hotel_id']);
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'description']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropForeign(['hotel_id']);
            $table->dropUnique(['public_id']);
            $table->dropUnique('role_namespace_slug');
            $table->dropColumn('hotel_key');
            $table->dropColumn(['public_id', 'name', 'slug', 'description', 'scope', 'status', 'hotel_id']);
        });
    }
};
