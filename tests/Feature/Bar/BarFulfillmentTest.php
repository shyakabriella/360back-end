<?php

namespace Tests\Feature\Bar;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Modules\Bar\Contracts\BarInventoryGateway;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Enums\BeverageFulfillmentMethod;
use App\Modules\Bar\Services\BarTicketRules;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class BarFulfillmentTest extends TestCase
{
    public function test_three_fulfillment_methods_exist(): void
    {
        $this->assertCount(
            3,
            BeverageFulfillmentMethod::cases()
        );
    }

    public function test_direct_stock_does_not_require_mixing(): void
    {
        $this->assertFalse(
            BeverageFulfillmentMethod::DirectStock
                ->requiresPreparation()
        );
    }

    public function test_fresh_beverages_require_preparation(): void
    {
        $this->assertTrue(
            BeverageFulfillmentMethod::FreshPreparation
                ->requiresPreparation()
        );
    }

    public function test_recipe_based_beverages_require_preparation(): void
    {
        $this->assertTrue(
            BeverageFulfillmentMethod::RecipeBased
                ->requiresPreparation()
        );
    }

    public function test_recipe_based_beverages_use_recipes(): void
    {
        $this->assertTrue(
            BeverageFulfillmentMethod::RecipeBased
                ->usesRecipe()
        );
    }

    public function test_direct_stock_does_not_require_recipe(): void
    {
        $this->assertFalse(
            BeverageFulfillmentMethod::DirectStock
                ->usesRecipe()
        );
    }

    public function test_fulfillment_method_can_be_resolved(): void
    {
        $this->assertSame(
            BeverageFulfillmentMethod::DirectStock,
            BeverageFulfillmentMethod::from('direct_stock')
        );
    }

    public function test_unknown_fulfillment_method_is_rejected(): void
    {
        $this->assertNull(
            BeverageFulfillmentMethod::tryFrom('unknown')
        );
    }

    public function test_bar_profile_has_ticket_relationship(): void
    {
        $relationship = (new BarStationProfile)
            ->tickets();

        $this->assertInstanceOf(
            HasMany::class,
            $relationship
        );

        $this->assertInstanceOf(
            BarTicket::class,
            $relationship->getRelated()
        );

        $this->assertSame(
            'bar_station_profile_id',
            $relationship->getForeignKeyName()
        );
    }

    public function test_bar_ticket_has_item_relationship(): void
    {
        $relationship = (new BarTicket)->items();

        $this->assertInstanceOf(
            BarTicketItem::class,
            $relationship->getRelated()
        );
    }

    public function test_inventory_gateway_exists(): void
    {
        $this->assertTrue(
            interface_exists(BarInventoryGateway::class)
        );
    }

    public function test_order_gateway_exists(): void
    {
        $this->assertTrue(
            interface_exists(BarOrderGateway::class)
        );
    }

    public function test_beverage_collection_cannot_exceed_ready_quantity(): void
    {
        $rules = app(BarTicketRules::class);

        $this->assertFalse(
            $rules->validQuantities(5, 2, 3, 0)
        );
    }

    public function test_partial_beverage_collection_is_supported(): void
    {
        $item = new BarTicketItem;

        $item->forceFill([
            'quantity' => 5,
            'ready_quantity' => 4,
            'collected_quantity' => 2,
            'cancelled_quantity' => 0,
            'status' => 'partially_ready',
        ]);

        $this->assertSame(
            2,
            $item->availableCollectionQuantity()
        );

        $this->assertSame(
            1,
            $item->remainingPreparationQuantity()
        );
    }

    public function test_bar_item_ownership_is_guarded(): void
    {
        $item = new BarTicketItem;

        $this->assertFalse(
            $item->isFillable('bar_ticket_id')
        );

        $this->assertFalse(
            $item->isFillable('order_item_public_id')
        );
    }

    public function test_collected_ticket_is_terminal(): void
    {
        $ticket = new BarTicket;

        $ticket->status = 'collected';

        $this->assertTrue($ticket->isTerminal());
    }
}
