<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantManagement;
use App\Http\Requests\HotelManagement\IndexRequest;
use App\Http\Requests\HotelManagement\MembershipRequest;
use App\Http\Resources\HotelManagement\MembershipResource;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class MembershipController
{
    public function __construct(private TenantManagement $management) {}

    public function index(IndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $hotel = $tenant instanceof Hotel ? $tenant : null;
        Gate::authorize('manage', [$tenant, $hotel ? 'hotels.members.view' : 'organizations.members.view']);

        $query = $tenant->members()->with('user')->getQuery();
        if (($search = $request->validated('search')) !== null) {
            $query->whereHas('user', function (Builder $user) use ($search): void {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                $user->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }
        if ($status = $request->validated('status')) {
            $query->where('status', $status);
        }

        $members = $query->orderBy('id')->paginate($request->integer('per_page', 20));
        $this->loadGrants($tenant, $members->getCollection());

        return MembershipResource::collection($members->appends($request->validated()));
    }

    public function store(MembershipRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $member = $this->management->changeMembership($request->user(), $tenant, 'assign', $request->validated());
        $this->loadGrants($tenant, collect([$member]));

        return (new MembershipResource($member))->response()->setStatusCode(201);
    }

    public function update(MembershipRequest $request): MembershipResource
    {
        $tenant = $this->tenant($request);
        $member = $this->management->changeMembership($request->user(), $tenant, 'assign', $request->validated(), $request->route('member'));
        $this->loadGrants($tenant, collect([$member]));

        return new MembershipResource($member);
    }

    public function destroy(Request $request): Response
    {
        $this->management->changeMembership($request->user(), $this->tenant($request), 'remove', memberId: $request->route('member'));

        return response()->noContent();
    }

    private function tenant(Request $request): Hotel|Organization
    {
        if ($tenant = $request->attributes->get('module01.tenant')) {
            return $tenant;
        }
        if ($hotel = $request->route('hotel')) {
            return Hotel::query()->where('public_id', $hotel)->firstOrFail();
        }

        return Organization::query()->where('public_id', $request->route('organization'))->firstOrFail();
    }

    private function loadGrants(Hotel|Organization $tenant, Collection $members): void
    {
        $hotel = $tenant instanceof Hotel ? $tenant : null;
        $organizationId = $hotel?->organization_id ?? $tenant->getKey();
        $grants = UserRole::query()->where('organization_id', $organizationId)->where('hotel_id', $hotel?->getKey())
            ->whereIn('user_id', $members->pluck('user_id'))->with('role')->get()->groupBy('user_id');

        foreach ($members as $member) {
            $member->setRelation('grants', $grants->get($member->user_id, collect()));
        }
    }
}
