<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private const STATION_IS_SCOPED = <<<'SQL'
        EXISTS (
            SELECT 1 FROM outlet_preparation_stations station
            WHERE station.id = NEW.preparation_station_id
                AND station.hotel_id = NEW.hotel_id
                AND station.outlet_id = NEW.outlet_id
        )
        SQL;

    private const OPTION_IS_SCOPED = <<<'SQL'
        (
            NEW.option_type = 'variant'
            AND NEW.menu_modifier_id IS NULL
            AND EXISTS (
                SELECT 1 FROM menu_item_variants variant
                JOIN menu_items item ON item.id = variant.menu_item_id
                WHERE variant.id = NEW.menu_item_variant_id AND item.menu_id = NEW.menu_id
            )
        ) OR (
            NEW.option_type = 'modifier'
            AND NEW.menu_item_variant_id IS NULL
            AND EXISTS (
                SELECT 1 FROM menu_modifiers modifier
                JOIN menu_modifier_groups modifier_group ON modifier_group.id = modifier.menu_modifier_group_id
                WHERE modifier.id = NEW.menu_modifier_id AND modifier_group.menu_id = NEW.menu_id
            )
        )
        SQL;

    private const IMMUTABLE_OWNERS = [
        'outlet_preparation_stations' => ['hotel_id', 'outlet_id'],
        'menu_items' => ['menu_id'],
        'menu_item_variants' => ['menu_item_id'],
        'menu_modifier_groups' => ['menu_id'],
        'menu_modifiers' => ['menu_modifier_group_id'],
    ];

    public function up(): void
    {
        foreach ([
            'menu_items' => self::STATION_IS_SCOPED,
            'menu_option_price_histories' => self::OPTION_IS_SCOPED,
        ] as $table => $condition) {
            if (DB::table($table, 'record')
                ->whereRaw('NOT ('.str_replace('NEW.', 'record.', $condition).')')
                ->exists()) {
                throw new RuntimeException("Invalid menu ownership exists in {$table}.");
            }
        }

        foreach (self::IMMUTABLE_OWNERS as $table => $columns) {
            $unchanged = implode(' AND ', array_map(
                fn (string $column): string => "NEW.{$column} = OLD.{$column}",
                $columns
            ));

            $condition = $table === 'menu_items'
                ? $unchanged.' AND '.self::STATION_IS_SCOPED
                : $unchanged;

            $this->guard($table, 'UPDATE', $condition);
        }

        $this->guard('menu_items', 'INSERT', self::STATION_IS_SCOPED);
        $this->guard('menu_option_price_histories', 'INSERT', self::OPTION_IS_SCOPED);
        $this->guard('menu_option_price_histories', 'UPDATE', self::OPTION_IS_SCOPED);
    }

    public function down(): void
    {
        foreach (array_keys(self::IMMUTABLE_OWNERS) as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_scope_update");
        }

        DB::unprepared('DROP TRIGGER IF EXISTS menu_items_scope_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS menu_option_price_histories_scope_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS menu_option_price_histories_scope_update');
    }

    private function guard(string $table, string $event, string $condition): void
    {
        $name = $table.'_scope_'.strtolower($event);
        $message = 'Invalid menu record ownership';

        $body = match (DB::getDriverName()) {
            'sqlite' => "WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            'mysql', 'mariadb' => "FOR EACH ROW BEGIN IF NOT ({$condition}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END",
            default => throw new RuntimeException('Unsupported database driver for menu ownership constraints.'),
        };

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} {$body}");
    }
};
