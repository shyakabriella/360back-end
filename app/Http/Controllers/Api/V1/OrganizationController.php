<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantAccess;
use App\Domain\HotelManagement\TenantManagement;
use App\Http\Requests\HotelManagement\IndexRequest;
use App\Http\Requests\HotelManagement\ProfileRequest;
use App\Http\Resources\HotelManagement\OrganizationResource;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrganizationController
{
    public function __construct(private TenantManagement $management) {}

    public function index(IndexRequest $request, TenantAccess $access): AnonymousResourceCollection
    {
        $query = $access->visibleOrganizations(Organization::query(), $request->user());

        return OrganizationResource::collection($request->filter($query, ['status', 'type'])
            ->paginate($request->integer('per_page', 20))->appends($request->validated()));
    }

    public function store(ProfileRequest $request): OrganizationResource
    {
        return new OrganizationResource($this->management->registerOrganization($request->user(), $request->validated()));
    }

    public function show(Organization $organization): OrganizationResource
    {
        Gate::authorize('manage', [$organization, 'organizations.view']);

        return new OrganizationResource($organization);
    }

    public function update(ProfileRequest $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->management->updateOrganization($request->user(), $organization, 'update', $request->validated()));
    }

    public function activate(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->management->updateOrganization($request->user(), $organization, 'activate'));
    }

    public function suspend(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->management->updateOrganization($request->user(), $organization, 'suspend'));
    }
}
