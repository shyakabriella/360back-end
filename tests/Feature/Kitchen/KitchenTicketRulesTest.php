<?php

namespace Tests\Feature\Kitchen;

use App\Models\KitchenTicket;
use App\Models\KitchenTicketHistory;
use App\Models\KitchenTicketItem;
use App\Modules\Kitchen\Services\KitchenTicketRules;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class KitchenTicketRulesTest extends TestCase
{
    private function rules(): KitchenTicketRules
    {
        return app(KitchenTicketRules::class);
    }

    private function item(
        int $quantity = 5,
        int $ready = 0,
        int $collected = 0,
        int $cancelled = 0,
        string $status = 'preparing'
    ): KitchenTicketItem {
        $item = new KitchenTicketItem;

        $item->forceFill([
            'quantity' => $quantity,
            'ready_quantity' => $ready,
            'collected_quantity' => $collected,
            'cancelled_quantity' => $cancelled,
            'status' => $status,
        ]);

        return $item;
    }

    public function test_pending_ticket_can_be_accepted(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'pending', 'accepted'
            )
        );
    }

    public function test_pending_ticket_cannot_skip_to_ready(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'pending', 'ready'
            )
        );
    }

    public function test_accepted_ticket_can_start_preparation(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'accepted', 'preparing'
            )
        );
    }

    public function test_preparing_ticket_can_be_partially_ready(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'preparing', 'partially_ready'
            )
        );
    }

    public function test_ready_ticket_can_be_collected(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'ready', 'collected'
            )
        );
    }

    public function test_terminal_tickets_cannot_reopen(): void
    {
        foreach ([
            'collected', 'cancelled', 'rejected',
        ] as $status) {
            $this->assertFalse(
                $this->rules()->canTransition(
                    $status, 'preparing'
                )
            );
        }
    }

    public function test_valid_quantities_are_accepted(): void
    {
        $this->assertTrue(
            $this->rules()->validQuantities(5, 3, 2, 1)
        );
    }

    public function test_zero_order_quantity_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validQuantities(0, 0, 0, 0)
        );
    }

    public function test_negative_quantity_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validQuantities(5, -1, 0, 0)
        );
    }

    public function test_ready_quantity_cannot_exceed_order(): void
    {
        $this->assertFalse(
            $this->rules()->validQuantities(5, 6, 0, 0)
        );
    }

    public function test_collection_cannot_exceed_readiness(): void
    {
        $this->assertFalse(
            $this->rules()->validQuantities(5, 2, 3, 0)
        );
    }

    public function test_cancelled_quantity_reduces_required_food(): void
    {
        $this->assertSame(
            2,
            $this->item(5, 2, 0, 1)
                ->remainingPreparationQuantity()
        );
    }

    public function test_ready_and_cancelled_cannot_exceed_order(): void
    {
        $this->assertFalse(
            $this->rules()->validQuantities(5, 4, 0, 2)
        );
    }

    public function test_food_can_be_partially_prepared(): void
    {
        $this->assertTrue(
            $this->rules()->canMarkReady(
                $this->item(), 2
            )
        );
    }

    public function test_excessive_ready_increment_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->canMarkReady(
                $this->item(5, 4, 0, 0, 'partially_ready'),
                2
            )
        );
    }

    public function test_negative_ready_increment_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->canMarkReady(
                $this->item(), -1
            )
        );
    }

    public function test_pending_item_cannot_be_marked_ready(): void
    {
        $this->assertFalse(
            $this->rules()->canMarkReady(
                $this->item(5, 0, 0, 0, 'pending'),
                1
            )
        );
    }

    public function test_ready_food_can_be_partially_collected(): void
    {
        $this->assertTrue(
            $this->rules()->canCollect(
                $this->item(5, 3, 0, 0, 'partially_ready'),
                2
            )
        );
    }

    public function test_unprepared_food_cannot_be_collected(): void
    {
        $this->assertFalse(
            $this->rules()->canCollect(
                $this->item(), 1
            )
        );
    }

    public function test_available_collection_quantity(): void
    {
        $this->assertSame(
            2,
            $this->item(5, 4, 2)
                ->availableCollectionQuantity()
        );
    }

    public function test_partial_readiness_is_derived(): void
    {
        $this->assertSame(
            'partially_ready',
            $this->rules()->itemStatus(
                $this->item(5, 2)
            )
        );
    }

    public function test_full_readiness_is_derived(): void
    {
        $this->assertSame(
            'ready',
            $this->rules()->itemStatus(
                $this->item(5, 5)
            )
        );
    }

    public function test_full_collection_is_derived(): void
    {
        $this->assertSame(
            'collected',
            $this->rules()->itemStatus(
                $this->item(5, 5, 5)
            )
        );
    }

    public function test_fully_cancelled_item_status_is_derived(): void
    {
        $this->assertSame(
            'cancelled',
            $this->rules()->itemStatus(
                $this->item(5, 0, 0, 5)
            )
        );
    }

    public function test_invalid_item_quantities_throw_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->itemStatus(
            $this->item(5, 6)
        );
    }

    public function test_mixed_preparation_is_partially_ready(): void
    {
        $this->assertSame(
            'partially_ready',
            $this->rules()->aggregateStatus(collect([
                $this->item(3, 3),
                $this->item(2, 0),
            ]))
        );
    }

    public function test_all_items_ready_produce_ready_ticket(): void
    {
        $this->assertSame(
            'ready',
            $this->rules()->aggregateStatus(collect([
                $this->item(3, 3),
                $this->item(2, 2),
            ]))
        );
    }

    public function test_all_items_collected_produce_collected_ticket(): void
    {
        $this->assertSame(
            'collected',
            $this->rules()->aggregateStatus(collect([
                $this->item(3, 3, 3),
                $this->item(2, 2, 2),
            ]))
        );
    }

    public function test_empty_ticket_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->aggregateStatus(collect());
    }

    public function test_ticket_delay_is_detected(): void
    {
        $ticket = new KitchenTicket;

        $ticket->forceFill([
            'status' => 'preparing',
            'estimated_ready_at' => now()->subMinute(),
        ]);

        $this->assertTrue($ticket->isDelayed());
    }

    public function test_ready_ticket_is_not_delayed(): void
    {
        $ticket = new KitchenTicket;

        $ticket->forceFill([
            'status' => 'ready',
            'estimated_ready_at' => now()->subMinute(),
        ]);

        $this->assertFalse($ticket->isDelayed());
    }

    public function test_ticket_history_details_are_cast_to_array(): void
    {
        $history = new KitchenTicketHistory;

        $history->details = [
            'ready_quantity' => 3,
        ];

        $this->assertSame(
            3,
            $history->details['ready_quantity']
        );
    }

    public function test_ticket_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new KitchenTicket)->getRouteKeyName()
        );
    }

    public function test_ticket_item_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new KitchenTicketItem)->getRouteKeyName()
        );
    }
}
