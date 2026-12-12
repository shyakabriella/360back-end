<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentWorkspaceController
{
    public function __construct(
        private TenantAccess $access
    ) {}

    public function show(
        Request $request,
        Hotel $hotel
    ): JsonResponse {
        $actor = $request->user();

        abort_unless(
            $actor->isActive()
            && ! $actor->must_change_password
            && $actor->tokenCan('*'),
            403
        );

        $this->access
            ->hotel($actor, $hotel, 'departments.view')
            ->authorize();

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => [
                'nullable',
                Rule::in(['active', 'inactive']),
            ],
            'department' => ['nullable', 'ulid'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'employee_search' => ['nullable', 'string', 'max:100'],
            'employee_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'member_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'manager_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);

        $permissionNames = [
            'departments.view',
            'departments.create',
            'departments.update',
            'departments.activate',
            'departments.deactivate',
            'departments.archive',
            'departments.members.view',
            'departments.members.assign',
            'departments.members.remove',
            'departments.managers.view',
            'departments.managers.assign',
            'departments.managers.remove',
        ];

        $permissions = [];

        foreach ($permissionNames as $permission) {
            $permissions[$permission] = $this->access
                ->hotel($actor, $hotel, $permission)
                ->allowed();
        }

        $permissions['department-templates.view'] =
            $this->access->anyActiveHotel(
                $actor,
                'department-templates.view'
            );

        $base = DB::table('departments')
            ->where('hotel_id', $hotel->id)
            ->whereNull('deleted_at');

        $stats = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)
                ->where('status', 'active')
                ->count(),
            'inactive' => (clone $base)
                ->where('status', 'inactive')
                ->count(),
        ];

        $query = clone $base;

        if (! empty($filters['search'])) {
            $search = $this->escapedSearch($filters['search']);

            $query->where(function ($query) use ($search): void {
                $query->whereRaw(
                    "name LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                )->orWhereRaw(
                    "code LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                );
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $departments = $query
            ->select([
                'id',
                'public_id',
                'parent_id',
                'department_template_id',
                'name',
                'code',
                'description',
                'status',
                'sort_order',
            ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20);

        $parents = (clone $base)
            ->where('status', 'active')
            ->select([
                'id',
                'public_id',
                'parent_id',
                'name',
                'code',
            ])
            ->orderBy('name')
            ->limit(500)
            ->get();

        $templates = $permissions['department-templates.view']
            ? DB::table('department_templates')
                ->where('is_active', true)
                ->select([
                    'id',
                    'name',
                    'code',
                    'category',
                    'description',
                ])
                ->orderBy('sort_order')
                ->get()
            : collect();

        $selected = null;
        $members = null;
        $managers = null;
        $employees = null;

        if (! empty($filters['department'])) {
            $selected = (clone $base)
                ->where('public_id', $filters['department'])
                ->select([
                    'id',
                    'public_id',
                    'parent_id',
                    'department_template_id',
                    'name',
                    'code',
                    'description',
                    'status',
                    'sort_order',
                ])
                ->first();

            abort_if($selected === null, 404);

            if ($permissions['departments.members.view']) {
                $members = DB::table('department_memberships as assignment')
                    ->join('users', 'users.id', '=', 'assignment.user_id')
                    ->where('assignment.department_id', $selected->id)
                    ->select([
                        'assignment.user_id',
                        'assignment.status',
                        'assignment.assigned_at',
                        'assignment.ended_at',
                        'users.name',
                        'users.status as account_status',
                    ])
                    ->orderBy('users.name')
                    ->paginate(20, ['*'], 'member_page');

                $members = $this->page($members);
            }

            if ($permissions['departments.managers.view']) {
                $managers = DB::table('department_managers as assignment')
                    ->join('users', 'users.id', '=', 'assignment.user_id')
                    ->where('assignment.department_id', $selected->id)
                    ->select([
                        'assignment.user_id',
                        'assignment.status',
                        'assignment.assigned_at',
                        'assignment.ended_at',
                        'users.name',
                        'users.status as account_status',
                    ])
                    ->orderBy('users.name')
                    ->paginate(20, ['*'], 'manager_page');

                $managers = $this->page($managers);
            }

            if (
                $permissions['departments.members.assign']
                || $permissions['departments.managers.assign']
            ) {
                $eligible = DB::table('hotel_memberships as membership')
                    ->join('users', 'users.id', '=', 'membership.user_id')
                    ->join('organization_memberships as organization_member', function ($join): void {
                        $join->on(
                            'organization_member.organization_id',
                            '=',
                            'membership.organization_id'
                        )->on(
                            'organization_member.user_id',
                            '=',
                            'membership.user_id'
                        );
                    })
                    ->where('membership.hotel_id', $hotel->id)
                    ->where('membership.status', 'active')
                    ->where('organization_member.status', 'active')
                    ->where('users.status', 'active');

                if (! empty($filters['employee_search'])) {
                    $search = $this->escapedSearch(
                        $filters['employee_search']
                    );

                    $eligible->whereRaw(
                        "users.name LIKE ? ESCAPE '!'",
                        ["%{$search}%"]
                    );
                }

                $eligible->select([
                    'users.id as user_id',
                    'users.name',
                ])->selectRaw(
                    'EXISTS (
                        SELECT 1
                        FROM department_memberships dm
                        WHERE dm.department_id = ?
                        AND dm.user_id = users.id
                        AND dm.status = ?
                    ) AS is_department_member',
                    [$selected->id, 'active']
                )->selectRaw(
                    'EXISTS (
                        SELECT 1
                        FROM department_managers dman
                        WHERE dman.department_id = ?
                        AND dman.user_id = users.id
                        AND dman.status = ?
                    ) AS is_department_manager',
                    [$selected->id, 'active']
                );

                $employees = $this->page(
                    $eligible->orderBy('users.name')
                        ->paginate(20, ['*'], 'employee_page')
                );
            }
        }

        return response()->json([
            'data' => [
                'hotel' => [
                    'id' => $hotel->public_id,
                    'name' => $hotel->name,
                    'status' => $hotel->status,
                ],
                'permissions' => $permissions,
                'stats' => $stats,
                'departments' => $this->page($departments),
                'parents' => $parents,
                'parents_truncated' => (clone $base)
                    ->where('status', 'active')->count() > 500,
                'templates' => $templates,
                'selected' => $selected,
                'members' => $members,
                'managers' => $managers,
                'employees' => $employees,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function escapedSearch(string $value): string
    {
        return str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $value
        );
    }

    private function page($paginator): array
    {
        return [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
