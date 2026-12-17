<?php

namespace App\Modules\Dashboard\Services;

use App\Models\BusinessProfile;
use App\Models\Hotel;
use App\Models\LoginActivity;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

class DashboardService
{
    public function statistics(): array
    {
        $today = CarbonImmutable::now('Africa/Kigali')
            ->startOfDay();

        $month = $today->startOfMonth();

        $timezone = config('app.timezone', 'UTC');

        $startToday = $today->setTimezone($timezone);
        $startMonth = $month->setTimezone($timezone);

        $totalBusinesses = Organization::count();
        $totalUsers = User::count();

        $activeUsers = User::where(
            'status',
            'active'
        )->count();

        return [
            'businesses' => [
                'total' => $totalBusinesses,

                'active' => Organization::where(
                    'status',
                    'active'
                )->count(),

                'suspended' => Organization::where(
                    'status',
                    'suspended'
                )->count(),

                'new_today' => Organization::where(
                    'created_at',
                    '>=',
                    $startToday
                )->count(),

                'new_this_month' => Organization::where(
                    'created_at',
                    '>=',
                    $startMonth
                )->count(),
            ],

            'locations' => [
                'total' => Hotel::count(),

                'new_this_month' => Hotel::where(
                    'created_at',
                    '>=',
                    $startMonth
                )->count(),
            ],

            'users' => [
                'total' => $totalUsers,

                'active' => $activeUsers,

                'not_active' => $totalUsers - $activeUsers,

                'new_today' => User::where(
                    'created_at',
                    '>=',
                    $startToday
                )->count(),

                'new_this_month' => User::where(
                    'created_at',
                    '>=',
                    $startMonth
                )->count(),
            ],

            'onboarding' => [
                'pending' => BusinessProfile::where(
                    'onboarding_status',
                    'pending'
                )->count(),

                'completed' => BusinessProfile::where(
                    'onboarding_status',
                    'completed'
                )->count(),
            ],

            'generated_at' => now('Africa/Kigali')
                ->toIso8601String(),
        ];
    }

    public function charts(): array
    {
        $months = [];

        $timezone = config('app.timezone', 'UTC');

        $currentMonth = CarbonImmutable::now(
            'Africa/Kigali'
        )->startOfMonth();

        for ($i = 11; $i >= 0; $i--) {
            $month = $currentMonth->subMonths($i);

            $start = $month->setTimezone($timezone);

            $end = $month->addMonth()
                ->setTimezone($timezone);

            $months[] = [
                'month' => $month->format('Y-m'),

                'label' => $month->format('M Y'),

                'businesses' => Organization::where(
                    'created_at', '>=', $start
                )->where(
                    'created_at', '<', $end
                )->count(),

                'locations' => Hotel::where(
                    'created_at', '>=', $start
                )->where(
                    'created_at', '<', $end
                )->count(),

                'users' => User::where(
                    'created_at', '>=', $start
                )->where(
                    'created_at', '<', $end
                )->count(),
            ];
        }

        return [
            'period' => 'last_12_months',
            'timezone' => 'Africa/Kigali',
            'monthly_growth' => $months,
        ];
    }

    public function recentBusinesses(int $limit = 10): array
    {
        return BusinessProfile::query()
            ->select([
                'public_id',
                'business_reference',
                'display_name',
                'business_type',
                'structure',
                'onboarding_status',
                'created_at',
            ])
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public function activities(User $user, int $limit = 10): array
    {
        return LoginActivity::query()
            ->where('user_id', $user->getKey())
            ->select([
                'event',
                'successful',
                'created_at',
            ])
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->toArray();
    }
}
