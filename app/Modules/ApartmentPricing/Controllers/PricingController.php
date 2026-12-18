<?php

namespace App\Modules\ApartmentPricing\Controllers;

use App\Models\ApartmentRateHistory;
use App\Models\Hotel;
use App\Modules\ApartmentPricing\Requests\QuoteRequest;
use App\Modules\ApartmentPricing\Requests\RateRequest;
use App\Modules\ApartmentPricing\Resources\RateResource;
use App\Modules\ApartmentPricing\Services\PriceCalculator;
use App\Modules\ApartmentPricing\Services\PricingService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricingController
{
    public function __construct(private PricingService $pricing) {}

    public function index(Hotel $hotel, ApartmentUnitService $units): JsonResponse
    {
        return response()->json(['data' => RateResource::collection($this->pricing->rates($hotel)->with(['category', 'unit'])->latest('id')->get()),
            'categories' => $this->pricing->categories($hotel)->orderBy('name')->get(['public_id', 'name']),
            'units' => $units->query()->with('category')->orderBy('unit_number')->get()->map(fn ($unit) => ['public_id' => $unit->public_id, 'name' => $unit->unit_number, 'category' => $unit->category?->public_id])]);
    }

    public function store(RateRequest $request, Hotel $hotel): RateResource
    {
        return new RateResource($this->pricing->save($hotel, $request->user(), 'create', null, $request->validated()));
    }

    public function update(RateRequest $request, Hotel $hotel, string $rate): RateResource
    {
        return new RateResource($this->pricing->save($hotel, $request->user(), 'update', $rate, $request->validated()));
    }

    public function activate(Request $request, Hotel $hotel, string $rate): RateResource
    {
        return new RateResource($this->pricing->save($hotel, $request->user(), 'activate', $rate));
    }

    public function deactivate(Request $request, Hotel $hotel, string $rate): RateResource
    {
        return new RateResource($this->pricing->save($hotel, $request->user(), 'deactivate', $rate));
    }

    public function calculate(QuoteRequest $request, Hotel $hotel, PriceCalculator $calculator): JsonResponse
    {
        return response()->json(['data' => $calculator->quote($hotel, $request->validated())]);
    }

    public function history(Hotel $hotel, string $rate): JsonResponse
    {
        $id = $this->pricing->rates($hotel)->where('public_id', $rate)->firstOrFail()->id;

        return response()->json(['data' => ApartmentRateHistory::where('apartment_rate_id', $id)->with('user')->latest('id')->get()->map(fn ($item) => $item->only(['action', 'before', 'after', 'created_at']) + ['actor' => $item->user?->name])]);
    }
}
