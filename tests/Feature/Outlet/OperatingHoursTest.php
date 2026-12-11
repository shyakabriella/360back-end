<?php

namespace Tests\Feature\Outlet;

use App\Modules\Outlet\Services\OperatingHoursService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OperatingHoursTest extends TestCase
{
    private function service(): OperatingHoursService
    {
        return app(OperatingHoursService::class);
    }

    private function schedule(
        string $opens = '06:00',
        string $closes = '22:00'
    ): array {
        return array_map(
            fn ($day) => [
                'day_of_week' => $day,
                'is_closed' => false,
                'is_open_24_hours' => false,
                'opens_at' => $opens,
                'closes_at' => $closes,
            ],
            range(1, 7)
        );
    }

    private function time(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $date,
            'Africa/Kigali'
        );
    }

    public function test_ten_outlet_types_exist(): void
    {
        $this->assertCount(10, config('outlets.types'));
    }

    public function test_twenty_one_permissions_exist(): void
    {
        $this->assertCount(
            21,
            config('outlet_permissions')
        );
    }

    public function test_valid_weekly_schedule(): void
    {
        $schedule = $this->service()
            ->validateSchedule($this->schedule());

        $this->assertCount(7, $schedule);
    }

    public function test_restaurant_is_open_during_hours(): void
    {
        $this->assertTrue(
            $this->service()->isOpen(
                $this->schedule(),
                $this->time('2026-12-10 13:00:00')
            )
        );
    }

    public function test_restaurant_is_closed_before_opening(): void
    {
        $this->assertFalse(
            $this->service()->isOpen(
                $this->schedule(),
                $this->time('2026-12-10 05:59:00')
            )
        );
    }

    public function test_restaurant_is_open_at_opening_time(): void
    {
        $this->assertTrue(
            $this->service()->isOpen(
                $this->schedule(),
                $this->time('2026-12-10 06:00:00')
            )
        );
    }

    public function test_restaurant_is_closed_at_closing_time(): void
    {
        $this->assertFalse(
            $this->service()->isOpen(
                $this->schedule(),
                $this->time('2026-12-10 22:00:00')
            )
        );
    }

    public function test_bar_is_open_after_midnight(): void
    {
        $this->assertTrue(
            $this->service()->isOpen(
                $this->schedule('16:00', '02:00'),
                $this->time('2026-12-10 01:00:00')
            )
        );
    }

    public function test_bar_is_closed_after_overnight_hours(): void
    {
        $this->assertFalse(
            $this->service()->isOpen(
                $this->schedule('16:00', '02:00'),
                $this->time('2026-12-10 03:00:00')
            )
        );
    }

    public function test_overnight_hours_continue_into_monday(): void
    {
        $this->assertTrue(
            $this->service()->isOpen(
                $this->schedule('16:00', '02:00'),
                $this->time('2026-12-07 01:00:00')
            )
        );
    }

    public function test_closed_day(): void
    {
        $schedule = $this->schedule();

        $schedule[3]['is_closed'] = true;

        $schedule = $this->service()
            ->validateSchedule($schedule);

        $this->assertFalse(
            $this->service()->isOpen(
                $schedule,
                $this->time('2026-12-10 13:00:00')
            )
        );
    }

    public function test_twenty_four_hour_operation(): void
    {
        $schedule = $this->schedule();

        $schedule[3]['is_open_24_hours'] = true;

        $schedule = $this->service()
            ->validateSchedule($schedule);

        $this->assertTrue(
            $this->service()->isOpen(
                $schedule,
                $this->time('2026-12-10 03:00:00')
            )
        );
    }

    public function test_duplicate_days_are_rejected(): void
    {
        $schedule = $this->schedule();

        $schedule[1]['day_of_week'] = 1;

        $this->expectException(
            ValidationException::class
        );

        $this->service()->validateSchedule($schedule);
    }

    public function test_missing_days_are_rejected(): void
    {
        $schedule = $this->schedule();

        array_pop($schedule);

        $this->expectException(
            ValidationException::class
        );

        $this->service()->validateSchedule($schedule);
    }

    public function test_conflicting_schedule_flags_are_rejected(): void
    {
        $schedule = $this->schedule();

        $schedule[0]['is_closed'] = true;

        $schedule[0]['is_open_24_hours'] = true;

        $this->expectException(
            ValidationException::class
        );

        $this->service()->validateSchedule($schedule);
    }

    public function test_equal_opening_and_closing_times_are_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        $this->service()->validateSchedule(
            $this->schedule('06:00', '06:00')
        );
    }

    public function test_invalid_time_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        $this->service()->validateSchedule(
            $this->schedule('25:00', '22:00')
        );
    }
}
