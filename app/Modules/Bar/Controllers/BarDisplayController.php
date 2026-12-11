<?php

namespace App\Modules\Bar\Controllers;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarEmployeeDirectory;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Contracts\BarOrderResolutionGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use App\Modules\Bar\Resources\BarStaffAssignmentResource;
use App\Modules\Bar\Resources\BarStationProfileResource;
use App\Modules\Bar\Resources\BarTicketHistoryResource;
use App\Modules\Bar\Resources\BarTicketItemResource;
use App\Modules\Bar\Resources\BarTicketResource;
use App\Modules\Bar\Services\BarCancellationService;
use App\Modules\Bar\Services\BarCollectionService;
use App\Modules\Bar\Services\BarEstimateService;
use App\Modules\Bar\Services\BarItemPreparationService;
use App\Modules\Bar\Services\BarOperationalService;
use App\Modules\Bar\Services\BarProfileService;
use App\Modules\Bar\Services\BarReportingService;
use App\Modules\Bar\Services\BarStaffAssignmentService;
use App\Modules\Bar\Services\BarStaffHandoverService;
use App\Modules\Bar\Services\BarTicketAssignmentService;
use App\Modules\Bar\Services\BarTicketLifecycleService;
use App\Modules\Bar\Services\BarTicketPriorityService;
use App\Modules\Bar\Services\BarTicketRejectionService;
use App\Modules\Bar\Services\BarWasteService;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BarDisplayController
{
    public function profiles(Request $request): AnonymousResourceCollection
    {
        [$hotel, $outlet, $actor] = $this->scope($request);
        Gate::forUser($actor)->authorize('bar.profiles.view', [$hotel, $outlet]);

        return BarStationProfileResource::collection($this->profileQuery($hotel, $outlet)
            ->with('preparationStation')->orderBy('id')->paginate($this->pageSize($request)));
    }

    public function createProfile(Request $request, BarProfileService $service): BarStationProfileResource
    {
        [$hotel, $outlet, $actor] = $this->scope($request);
        Gate::forUser($actor)->authorize('bar.profiles.create', [$hotel, $outlet]);
        $data = $request->validate(['station' => ['required', 'ulid']]);
        $station = $outlet->preparationStations()->where('hotel_id', $hotel->id)->where('public_id', $data['station'])->firstOrFail();

        return new BarStationProfileResource($service->create($hotel, $outlet, $station, $actor, $request->except('station'))
            ->load('preparationStation'));
    }

    public function profile(Request $request): BarStationProfileResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.profiles.view', [$hotel, $outlet]);

        return new BarStationProfileResource($profile->load('preparationStation'));
    }

    public function configureProfile(Request $request, BarProfileService $service): BarStationProfileResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);

        return new BarStationProfileResource($service->update($hotel, $outlet, $profile, $actor, $request->all())->load('preparationStation'));
    }

    public function profileOperation(Request $request, BarProfileService $profiles): BarStationProfileResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        $operation = $request->route('operation');
        if ($operation === 'operations') {
            $status = $request->validate(['status' => ['required', Rule::in(config('bar.operational_statuses'))]])['status'];
            $profile = app(BarOperationalService::class)->change($hotel, $outlet, $profile, $actor, $status);
        } else {
            $profile = $profiles->setActive($hotel, $outlet, $profile, $actor, $operation === 'activate');
        }

        return new BarStationProfileResource($profile->load('preparationStation'));
    }

    public function staff(Request $request): AnonymousResourceCollection
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.staff.view', [$hotel, $outlet]);

        return BarStaffAssignmentResource::collection($profile->staffAssignments()->with('user')->latest('id')->paginate($this->pageSize($request)));
    }

    public function assignStaff(Request $request): BarStaffAssignmentResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.staff.assign', [$hotel, $outlet]);
        $data = $request->validate([
            'employee' => ['required', 'ulid'],
            'role' => ['required', Rule::in(config('bar.staff_roles'))],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless(app()->bound(BarEmployeeDirectory::class), 503);
        $employee = app(BarEmployeeDirectory::class)->find($hotel, $outlet, $data['employee']);
        abort_unless($employee, 404);

        return new BarStaffAssignmentResource(app(BarStaffAssignmentService::class)
            ->assign($hotel, $outlet, $profile, $employee, $actor, $data['role'], $data['reason'] ?? null)->load('user'));
    }

    public function staffOperation(Request $request): BarStaffAssignmentResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.staff.release', [$hotel, $outlet]);
        $assignment = $profile->staffAssignments()->where('public_id', $request->route('assignment'))->firstOrFail();
        $reason = $this->reason($request);
        if ($request->route('operation') === 'handover') {
            $replacementId = $request->validate(['replacement' => ['required', 'ulid']])['replacement'];
            $replacement = $profile->staffAssignments()->where('public_id', $replacementId)->firstOrFail();
            $assignment = app(BarStaffHandoverService::class)->transfer($hotel, $outlet, $profile, $assignment, $replacement, $actor, $reason);
        } else {
            $assignment = app(BarStaffAssignmentService::class)->release($hotel, $outlet, $profile, $assignment, $actor, $reason);
        }

        return new BarStaffAssignmentResource($assignment->load('user'));
    }

    public function tickets(Request $request, BarTicketPriorityService $priority): AnonymousResourceCollection
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        $query = $this->visibleTickets($hotel, $outlet, $actor, $profile);
        $data = $request->validate(['status' => ['sometimes', Rule::in(config('bar.ticket_statuses'))]]);
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        match ($request->route('queue')) {
            'incoming' => $query->where('status', 'pending'),
            'mine' => $query->unresolved()->where('assigned_to', $actor->id),
            'unassigned' => $query->where('status', 'pending')->whereNull('assigned_to'),
            'delayed' => $query->unresolved()->where(fn ($query) => $query->where('original_estimated_ready_at', '<', now())
                ->whereIn('status', ['accepted', 'preparing', 'partially_ready'])
                ->orWhereHas('histories', fn ($histories) => $histories->where('event', 'ticket_delayed'))),
            'awaiting-collection' => $query->unresolved()->whereHas('items', fn ($query) => $query->whereRaw('ready_quantity > collected_quantity + disposed_quantity')),
            default => null,
        };

        return BarTicketResource::collection($priority->orderQueue($query)->with(['items', 'assignedTo', 'barStationProfile.preparationStation'])
            ->paginate($this->pageSize($request)));
    }

    public function ticket(Request $request): BarTicketResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        $ticket = $this->visibleTickets($hotel, $outlet, $actor, $profile)->where('public_id', $request->route('ticket'))->firstOrFail();

        return $this->ticketResource($ticket)->additional([
            'available_actions' => $this->availableActions($ticket, $profile, $hotel, $outlet, $actor),
        ]);
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.tickets.history.view', [$hotel, $outlet]);
        $ticket = $this->visibleTickets($hotel, $outlet, $actor, $profile)->where('public_id', $request->route('ticket'))->firstOrFail();

        return BarTicketHistoryResource::collection($ticket->histories()->with('performedBy')->latest('id')->paginate($this->pageSize($request)));
    }

    public function ticketOperation(Request $request): BarTicketResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        $ticket = $this->findTicket($profile, $request);
        $operation = $request->route('operation');
        $arguments = [$hotel, $outlet, $profile, $ticket, $actor];

        if (in_array($operation, ['accept', 'start', 'estimate', 'cancel'], true)) {
            abort_unless(app()->bound(BarOrderGateway::class), 503);
        }
        if (in_array($operation, ['reject', 'cancel'], true)) {
            abort_unless(app()->bound(BarOrderResolutionGateway::class), 503);
        }

        $ticket = match ($operation) {
            'accept' => app(BarTicketLifecycleService::class)->accept(...[...$arguments,
                $request->filled('minutes') ? $this->minutes($request) : null]),
            'start' => app(BarTicketLifecycleService::class)->start(...$arguments),
            'estimate' => app(BarEstimateService::class)->update(...[...$arguments, $this->minutes($request), $this->reason($request)]),
            'priority' => app(BarTicketPriorityService::class)->update(...[...$arguments,
                $request->validate(['priority' => ['required', Rule::in(config('bar.ticket_priorities'))]])['priority'], $this->reason($request)]),
            'assign', 'transfer', 'balance' => app(BarTicketAssignmentService::class)->assign(...[...$arguments,
                $operation === 'balance' ? null : $profile->staffAssignments()->where('public_id',
                    $request->validate(['assignment' => ['required', 'ulid']])['assignment'])->firstOrFail(),
                $this->reason($request), $operation === 'transfer']),
            'reject' => app(BarTicketRejectionService::class)->reject(...[...$arguments, $this->reason($request)]),
            'cancel' => app(BarCancellationService::class)->cancel(...[...$arguments, $this->operationId($request),
                $this->reason($request), $this->cancellationTargets($request)]),
        };

        return $this->ticketResource($ticket);
    }

    public function itemOperation(Request $request): BarTicketResource|BarTicketItemResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        $ticket = $this->findTicket($profile, $request);
        $item = $ticket->items()->where('public_id', $request->route('item'))->firstOrFail();
        $arguments = [$hotel, $outlet, $profile, $ticket, $item, $actor];
        $operation = $request->route('operation');
        abort_unless(app()->bound(BarOrderGateway::class), 503);

        $ticket = match ($operation) {
            'start' => app(BarTicketLifecycleService::class)->start($hotel, $outlet, $profile, $ticket, $actor, $item),
            'fulfill-stock', 'ready' => app(BarItemPreparationService::class)->markReady(...[...$arguments,
                $this->quantity($request), $operation === 'fulfill-stock']),
            'collect' => app(BarCollectionService::class)->collect(...[...$arguments, $this->quantity($request)]),
            'waste' => app(BarWasteService::class)->record(...[...$arguments, $this->operationId($request),
                $this->quantity($request), $this->reason($request)]),
        };

        return $operation === 'collect' ? new BarTicketItemResource($item->refresh()) : $this->ticketResource($ticket);
    }

    public function collectionItem(Request $request): BarTicketItemResource
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.tickets.collect', [$hotel, $outlet]);
        $ticket = $this->findTicket($profile, $request);
        $item = $ticket->items()->where('public_id', $request->route('item'))->firstOrFail();
        abort_unless(app()->bound(BarOrderGateway::class), 503);
        abort_unless(app(BarOrderGateway::class)->canCollect($actor, $ticket, $item), 403);

        return new BarTicketItemResource($item);
    }

    public function workload(Request $request, BarReportingService $reports): array
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.workload.view', [$hotel, $outlet]);

        return ['data' => $reports->workload($profile)];
    }

    public function performance(Request $request, BarReportingService $reports): array
    {
        [$hotel, $outlet, $actor, $profile] = $this->stationScope($request);
        Gate::forUser($actor)->authorize('bar.reports.view', [$hotel, $outlet]);
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $timezone = app()->bound(HotelSettingsRepository::class) ? app(HotelSettingsService::class)->get($hotel, 'general.timezone') : config('hotel_defaults.general.timezone');
        $from = Carbon::parse($data['from'], $timezone)->startOfDay();
        $to = Carbon::parse($data['to'], $timezone)->endOfDay();
        abort_if($from->diffInDays($to) > 366, 422);

        return ['data' => $reports->performance($profile, $from->utc(), $to->utc())];
    }

    /** @return array{Hotel, Outlet, User} */
    private function scope(Request $request): array
    {
        abort_unless(class_exists(Hotel::class), 503);
        $actor = $request->user()?->fresh();
        abort_unless($actor?->isActive(), 403);
        $hotel = Hotel::query()->where('public_id', $request->route('hotel'))->firstOrFail();
        $outlet = Outlet::query()->where('hotel_id', $hotel->id)->where('public_id', $request->route('outlet'))->firstOrFail();

        return [$hotel, $outlet, $actor];
    }

    /** @return array{Hotel, Outlet, User, BarStationProfile} */
    private function stationScope(Request $request): array
    {
        [$hotel, $outlet, $actor] = $this->scope($request);

        return [$hotel, $outlet, $actor, $this->profileQuery($hotel, $outlet)->where('public_id', $request->route('profile'))->firstOrFail()];
    }

    private function profileQuery(Hotel $hotel, Outlet $outlet): Builder
    {
        return BarStationProfile::query()->forHotel($hotel->id)->forOutlet($outlet->id);
    }

    private function visibleTickets(Hotel $hotel, Outlet $outlet, User $actor, BarStationProfile $profile): Builder
    {
        $authorization = app(BarTicketAuthorization::class);
        $query = BarTicket::query()->where('bar_station_profile_id', $profile->id);
        if (Gate::forUser($actor)->allows('bar.tickets.view-all', [$hotel, $outlet])) {
            $authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.view-all', ['bar_manager']);

            return $query;
        }

        $authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.view', config('bar.staff_roles'));

        return $query->where(function (Builder $query) use ($actor, $hotel, $outlet, $profile): void {
            $query->where('assigned_to', $actor->id);
            if (Gate::forUser($actor)->allows('bar.tickets.accept', [$hotel, $outlet])
                && $profile->staffAssignments()->active()->where('user_id', $actor->id)->whereIn('assignment_role', config('bar.preparation_roles'))->exists()) {
                $query->orWhere(fn (Builder $unassigned) => $unassigned->whereNull('assigned_to')->where('status', 'pending'));
            }
        });
    }

    /** @return list<string> */
    private function availableActions(BarTicket $ticket, BarStationProfile $profile, Hotel $hotel, Outlet $outlet, User $actor): array
    {
        if ($ticket->isTerminal()) {
            return [];
        }

        $role = $profile->staffAssignments()->active()->where('user_id', $actor->id)->value('assignment_role');
        $gate = Gate::forUser($actor);
        $manager = $role === 'bar_manager' && $gate->allows('bar.tickets.view-all', [$hotel, $outlet]);
        $mine = $ticket->assigned_to === $actor->id;
        $prepare = in_array($role, config('bar.preparation_roles'), true);
        $orderSupport = app()->bound(BarOrderGateway::class);
        $resolutionSupport = app()->bound(BarOrderResolutionGateway::class);

        $actions = [
            'accept' => $orderSupport && $prepare && ($mine || $ticket->assigned_to === null) && $ticket->status === 'pending' && $profile->isOpen(),
            'start' => $orderSupport && ($mine || $manager) && $profile->canContinuePreparation()
                && in_array($ticket->status, ['accepted', 'preparing', 'partially_ready'], true),
            'ready' => $orderSupport && (($mine && $prepare) || $manager) && $profile->canContinuePreparation()
                && in_array($ticket->status, ['accepted', 'preparing', 'partially_ready'], true),
            'estimate.update' => $orderSupport && (($mine && $prepare) || $manager)
                && in_array($ticket->status, ['accepted', 'preparing', 'partially_ready'], true),
            'priority.update' => $manager,
            'assign' => $manager && $ticket->assigned_to === null,
            'transfer' => $manager && $ticket->assigned_to !== null,
            'reject' => $manager && $resolutionSupport && $ticket->items->every(fn ($item): bool => $item->effectiveReadyQuantity() === 0),
            'cancel' => $manager && $orderSupport && $resolutionSupport,
        ];

        return array_keys(array_filter($actions, fn (bool $available, string $action): bool => $available
            && $gate->allows('bar.tickets.'.$action, [$hotel, $outlet]), ARRAY_FILTER_USE_BOTH));
    }

    private function findTicket(BarStationProfile $profile, Request $request): BarTicket
    {
        return $profile->tickets()->where('public_id', $request->route('ticket'))->firstOrFail();
    }

    private function ticketResource(BarTicket $ticket): BarTicketResource
    {
        return new BarTicketResource($ticket->load(['items', 'assignedTo', 'barStationProfile.preparationStation']));
    }

    private function pageSize(Request $request): int
    {
        return (int) ($request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']])['per_page'] ?? 25);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
    }

    private function minutes(Request $request): int
    {
        return (int) $request->validate(['minutes' => ['required', 'integer', 'between:1,120']])['minutes'];
    }

    private function quantity(Request $request): int
    {
        return (int) $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:2147483647']])['quantity'];
    }

    private function operationId(Request $request): string
    {
        return $request->validate(['operation_id' => ['required', 'ulid']])['operation_id'];
    }

    /** @return array<string, int>|null */
    private function cancellationTargets(Request $request): ?array
    {
        $data = $request->validate([
            'items' => ['sometimes', 'array', 'list', 'min:1', 'max:200'],
            'items.*.item' => ['required', 'ulid', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        return isset($data['items']) ? collect($data['items'])->mapWithKeys(fn (array $item) => [$item['item'] => (int) $item['quantity']])->all() : null;
    }
}
