<?php

namespace App\Modules\ServiceRequest\Events;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerServiceRequestHistory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

abstract class ServiceRequestEvent implements ShouldDispatchAfterCommit
{
    final public function __construct(
        public readonly int $historyId,
        public readonly string $requestPublicId,
        public readonly int $hotelId,
        public readonly int $outletId,
        public readonly int $tableId,
        public readonly string $requestType,
        public readonly string $status,
        public readonly string $priority,
    ) {}

    public static function record(CustomerServiceRequest $request, array $data): void
    {
        /** @var CustomerServiceRequestHistory $history */
        $history = $request->histories()->create($data);
        if (! $history->exists) {
            throw new \RuntimeException('Service request history was not saved.');
        }

        $session = $request->customerSession;
        event(new static(
            $history->id,
            $request->public_id,
            $session->hotel_id,
            $session->outlet_id,
            $session->outlet_table_id,
            $request->request_type,
            $request->status,
            $request->priority,
        ));
    }
}
