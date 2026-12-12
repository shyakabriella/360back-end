<?php

namespace App\Modules\ServiceTime\Policies;

use App\Models\User;
use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MeasurementScope
{
    public function __construct(private ServiceTimeAccess $access) {}

    public function query(User $user, string $hotel, ?string $outlet, string $permission): Builder
    {
        $hotelId = $this->access->hotel($user, $hotel, $permission);
        $query = DB::table('service_time_measurements')->where('hotel_id', $hotelId);
        if ($outlet === null) {
            return $query;
        }

        $outletId = DB::table('outlets')->where('hotel_id', $hotelId)->where('public_id', $outlet)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        abort_if($outletId === null, 404);
        abort_unless(DB::table('outlet_memberships')->where('outlet_id', $outletId)->where('user_id', $user->id)
            ->where('status', 'active')->whereNull('ended_at')->exists(), 403);

        return $query->where('outlet_id', $outletId);
    }

    public function own(Builder $query, User $user): Builder
    {
        return $query->where('employee_id', $user->id)->where(function (Builder $visible) use ($user): void {
            $visible->where('status', '!=', 'running')->orWhereExists(function (Builder $assigned) use ($user): void {
                $assigned->selectRaw('1')->from('waiter_session_assignments as shift')
                    ->join('waiter_profiles as profile', 'profile.id', '=', 'shift.waiter_profile_id')
                    ->where('profile.user_id', $user->id)->where('profile.status', 'active')
                    ->whereColumn('profile.hotel_id', 'service_time_measurements.hotel_id')
                    ->whereColumn('shift.outlet_id', 'service_time_measurements.outlet_id')
                    ->whereColumn('profile.outlet_id', 'shift.outlet_id')
                    ->where('shift.status', 'active')->whereNull('shift.ended_at')
                    ->where(function (Builder $subject): void {
                        $subject->whereColumn('shift.public_id', 'service_time_measurements.subject_public_id')
                            ->orWhereExists(function (Builder $request): void {
                                $request->selectRaw('1')->from('waiter_request_assignments as assignment')
                                    ->join('customer_service_requests as service_request', 'service_request.id', '=', 'assignment.customer_service_request_id')
                                    ->whereColumn('assignment.waiter_session_assignment_id', 'shift.id')
                                    ->where('assignment.status', 'active')->whereNull('assignment.ended_at')
                                    ->where(function (Builder $identity): void {
                                        $identity->whereColumn('service_request.public_id', 'service_time_measurements.subject_public_id')
                                            ->orWhereColumn('assignment.public_id', 'service_time_measurements.subject_public_id');
                                    });
                            });
                    });
            });
        });
    }

    public function assignedStation(Builder $measurements, User $user, string $publicId, string $outlet): Builder
    {
        $station = DB::table('outlet_preparation_stations')->where('public_id', $publicId)
            ->whereIn('outlet_id', DB::table('outlets')->where('public_id', $outlet)->select('id'))
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($station && in_array($station->type, ['kitchen', 'bar'], true), 404);
        $source = $station->type;
        $assigned = DB::table($source.'_staff_assignments as assignment')
            ->join($source.'_station_profiles as profile', 'profile.id', '=', 'assignment.'.$source.'_station_profile_id')
            ->where('profile.preparation_station_id', $station->id)->where('profile.status', 'active')
            ->where('assignment.user_id', $user->id)->where('assignment.status', 'active')
            ->whereNull('assignment.ended_at')->exists();
        abort_unless($assigned, 404);

        return $measurements->where('station_id', $station->id)->where('source', $source)->where('status', 'running');
    }
}
