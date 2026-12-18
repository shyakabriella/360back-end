<?php

namespace App\Modules\ApartmentMaintenance\Controllers;

use App\Models\Hotel;
use App\Modules\ApartmentMaintenance\Requests\TicketRequest;
use App\Modules\ApartmentMaintenance\Requests\TransitionRequest;
use App\Modules\ApartmentMaintenance\Resources\TicketResource;
use App\Modules\ApartmentMaintenance\Services\MaintenanceService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MaintenanceController
{
    public function __construct(private MaintenanceService $service) {}

    public function index(Hotel $hotel, ApartmentUnitService $units): JsonResponse
    {
        return response()->json(['data' => TicketResource::collection($this->service->tickets($hotel)->with(MaintenanceService::RELATIONS)->latest('id')->get()),
            'units' => $units->query()->orderBy('unit_number')->get(['public_id', 'unit_number']),
            'staff' => $this->service->staff($hotel)->get()->map(fn ($staff) => ['public_id' => $staff->public_id, 'name' => $staff->user->name])]);
    }

    public function show(Hotel $hotel, string $subject): TicketResource
    {
        return new TicketResource($this->service->tickets($hotel)->with(MaintenanceService::RELATIONS)->where('public_id', $subject)->firstOrFail());
    }

    public function save(TicketRequest $request, Hotel $hotel, ?string $subject = null): JsonResponse
    {
        return response()->json($this->service->save($hotel, $request->user(), $request->validated(), $subject), $subject ? 200 : 201);
    }

    public function transition(TransitionRequest $request, Hotel $hotel, string $subject): JsonResponse
    {
        return response()->json(['data' => $this->service->transition($hotel, $request->user(), $subject, $request->validated())]);
    }

    public function entry(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        $data = $request->validate(['note' => 'nullable|required_without:file|string|max:5000', 'kind' => 'required_with:file|in:before,after,attachment',
            'file' => ['nullable', 'required_without:note', 'file', 'max:4096', $request->input('kind') === 'attachment' ? 'mimes:pdf,jpg,jpeg,png,webp,txt' : 'image', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf,text/plain']]);

        return response()->json(['data' => $this->service->entry($hotel, $request->user(), $subject, $data['note'] ?? null, $request->file('file'), $data['kind'] ?? null)]);
    }

    public function download(Hotel $hotel, string $subject, string $file): Response
    {
        $row = $this->service->tickets($hotel)->where('public_id', $subject)->firstOrFail()->files()->where('public_id', $file)->firstOrFail();

        return response(base64_decode($row->content), 200, ['Content-Type' => $row->mime, 'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'attachment', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function history(Hotel $hotel, string $subject): JsonResponse
    {
        $rows = $this->service->tickets($hotel)->where('public_id', $subject)->firstOrFail()->histories()->with('user')->latest('id')->get();

        return response()->json(['data' => $rows->map(fn ($row) => $row->only(['action', 'note', 'before', 'after', 'created_at']) + ['actor' => $row->user?->name])]);
    }
}
