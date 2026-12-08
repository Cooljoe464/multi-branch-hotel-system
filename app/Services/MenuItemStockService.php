<?php

namespace App\Services;

use App\Events\MenuItemStockToggled;
use App\Exceptions\AvailabilityException;
use App\Models\MenuItem;

class MenuItemStockService
{
    /**
     * Consume sellable portions of a menu item. Throws instead of
     * driving the count negative, and flips availability when the
     * item runs out mid-order.
     */
    public function decrement(MenuItem $menuItem, int $quantity): MenuItem
    {
        if ($quantity < 1) {
            return $menuItem;
        }

        $locked = MenuItem::where('id', $menuItem->id)->lockForUpdate()->firstOrFail();

        if (! $locked->canFulfill($quantity)) {
            throw new AvailabilityException(
                'MENU_ITEM_STOCK_OUT',
                "Insufficient quantity remaining for {$locked->name}.",
            );
        }

        $remaining = $locked->quantity - $quantity;
        $isAvailable = $remaining > 0;

        $locked->update([
            'quantity' => max(0, $remaining),
            'is_available' => $isAvailable,
        ]);

        if ($isAvailable !== (bool) $locked->getOriginal('is_available')) {
            event(new MenuItemStockToggled($locked->fresh() ?? $locked, $isAvailable));
        }

        return $locked->fresh() ?? $locked;
    }

    /**
     * Add sellable portions back (kitchen restock / manual count).
     */
    public function restock(MenuItem $menuItem, int $quantity): MenuItem
    {
        if ($quantity < 1) {
            return $menuItem;
        }

        $locked = MenuItem::where('id', $menuItem->id)->lockForUpdate()->firstOrFail();

        $locked->update(['quantity' => $locked->quantity + $quantity]);

        if (! $locked->is_available) {
            $locked->update(['is_available' => true]);

            event(new MenuItemStockToggled($locked->fresh() ?? $locked, true));
        }

        return $locked->fresh() ?? $locked;
    }

    /**
     * Set an absolute sellable count (kitchen manual count) and keep
     * availability in sync with it.
     */
    public function setQuantity(MenuItem $menuItem, int $quantity): MenuItem
    {
        $locked = MenuItem::where('id', $menuItem->id)->lockForUpdate()->firstOrFail();

        $wasAvailable = (bool) $locked->getOriginal('is_available');
        $isAvailable = $quantity > 0;

        $locked->update([
            'quantity' => max(0, $quantity),
            'is_available' => $isAvailable,
        ]);

        if ($isAvailable !== $wasAvailable) {
            event(new MenuItemStockToggled($locked->fresh() ?? $locked, $isAvailable));
        }

        return $locked->fresh() ?? $locked;
    }
}
