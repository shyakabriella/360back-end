<?php

namespace App\Modules\Outlet\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OperatingHoursService
{
    public function validateSchedule(array $schedule): array
    {
        $data = Validator::make([
            'schedule' => $schedule,
        ], [
            'schedule' => ['required', 'array', 'size:7'],

            'schedule.*' => [
                'required',
                'array:day_of_week,is_closed,is_open_24_hours,opens_at,closes_at',
            ],

            'schedule.*.day_of_week' => [
                'required', 'integer', 'between:1,7', 'distinct',
            ],

            'schedule.*.is_closed' => ['required', 'boolean'],

            'schedule.*.is_open_24_hours' => [
                'required', 'boolean',
            ],

            'schedule.*.opens_at' => [
                'nullable', 'date_format:H:i',
            ],

            'schedule.*.closes_at' => [
                'nullable', 'date_format:H:i',
            ],
        ])->validate()['schedule'];

        $result = [];

        foreach ($data as $day) {
            $day['day_of_week'] = (int) $day['day_of_week'];

            $day['is_closed'] = (bool) $day['is_closed'];

            $day['is_open_24_hours'] =
                (bool) $day['is_open_24_hours'];

            if ($day['is_closed'] && $day['is_open_24_hours']) {
                throw ValidationException::withMessages([
                    'schedule' => 'A day cannot be closed and open 24 hours.',
                ]);
            }

            if ($day['is_closed'] || $day['is_open_24_hours']) {
                $day['opens_at'] = null;
                $day['closes_at'] = null;
            } else {
                if (
                    empty($day['opens_at']) ||
                    empty($day['closes_at'])
                ) {
                    throw ValidationException::withMessages([
                        'schedule' => 'Opening and closing times are required.',
                    ]);
                }

                if ($day['opens_at'] === $day['closes_at']) {
                    throw ValidationException::withMessages([
                        'schedule' => 'Use the 24-hour option for continuous opening.',
                    ]);
                }
            }

            $result[$day['day_of_week']] = $day;
        }

        ksort($result);

        return array_values($result);
    }

    public function isOpen(
        array $schedule,
        CarbonInterface $localTime
    ): bool {
        $schedule = array_column(
            $schedule,
            null,
            'day_of_week'
        );

        $day = $localTime->dayOfWeekIso;

        $previousDay = $day === 1 ? 7 : $day - 1;

        $time = $localTime->format('H:i:s');

        $today = $schedule[$day] ?? null;

        $previous = $schedule[$previousDay] ?? null;

        if ($today && ! $today['is_closed']) {
            if ($today['is_open_24_hours']) {
                return true;
            }

            $opens = $this->normalizeTime($today['opens_at']);

            $closes = $this->normalizeTime($today['closes_at']);

            if ($opens < $closes) {
                if ($time >= $opens && $time < $closes) {
                    return true;
                }
            } elseif ($opens > $closes && $time >= $opens) {
                return true;
            }
        }

        if (
            $previous &&
            ! $previous['is_closed'] &&
            ! $previous['is_open_24_hours']
        ) {
            $opens = $this->normalizeTime($previous['opens_at']);

            $closes = $this->normalizeTime($previous['closes_at']);

            if ($opens > $closes && $time < $closes) {
                return true;
            }
        }

        return false;
    }

    private function normalizeTime(string $time): string
    {
        return strlen($time) === 5
            ? $time.':00'
            : $time;
    }
}
