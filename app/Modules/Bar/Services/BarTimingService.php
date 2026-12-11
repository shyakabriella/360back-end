<?php

namespace App\Modules\Bar\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class BarTimingService
{
    public function __construct(
        private BarOperationalRules $rules
    ) {}

    public function estimatedReadyAt(
        CarbonInterface $acceptedAt,
        int $minutes
    ): CarbonImmutable {
        if (! $this->rules->validPreparationMinutes(
            $minutes
        )) {
            throw ValidationException::withMessages([
                'preparation_minutes' => 'Invalid beverage preparation duration.',
            ]);
        }

        return CarbonImmutable::instance($acceptedAt)
            ->addMinutes($minutes);
    }

    public function elapsedSeconds(
        CarbonInterface $start,
        CarbonInterface $end
    ): ?int {
        if ($end->lessThan($start)) {
            return null;
        }

        return (int) $start->diffInSeconds($end);
    }

    public function isDelayed(
        CarbonInterface $estimatedReadyAt,
        CarbonInterface $currentTime,
        bool $alreadyReady = false
    ): bool {
        return ! $alreadyReady
            && $currentTime->greaterThan(
                $estimatedReadyAt
            );
    }

    public function delaySeconds(
        CarbonInterface $estimatedReadyAt,
        CarbonInterface $currentTime
    ): int {
        return max(
            0,
            (int) $estimatedReadyAt->diffInSeconds(
                $currentTime,
                false
            )
        );
    }
}
