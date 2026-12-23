<?php
declare(strict_types=1);

namespace FoodHub;

/**
 * PHP session-backed shopping cart storing only item IDs and quantities.
 * All item metadata and authoritative prices are fetched from MySQL.
 */
final class CartService
{
    public const MAX_ITEM_QUANTITY = 20;
    private const SESSION_KEY = '_foodhub_cart';

    public function __construct(private readonly MenuRepository $menuRepository)
    {
    }

    public static function sessionItemCount(): int
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            return 0;
        }

        $total = 0;
        foreach ($_SESSION[self::SESSION_KEY] as $qty) {
            $intQty = (int) $qty;
            if ($intQty > 0) {
                $total += $intQty;
            }
        }

        return $total;
    }

    /**
     * @return array{ok:bool,message:string,item_name?:string}
     */
    public function addItem(int $menuItemId, int $quantity = 1): array
    {
        if ($menuItemId <= 0) {
            return ['ok' => false, 'message' => 'Invalid menu item selected.'];
        }

        if ($quantity <= 0) {
            return ['ok' => false, 'message' => 'Quantity must be at least 1.'];
        }

        if ($quantity > self::MAX_ITEM_QUANTITY) {
            return [
                'ok' => false,
                'message' => 'Maximum quantity per item is ' . self::MAX_ITEM_QUANTITY . '.',
            ];
        }

        $item = $this->menuRepository->getMenuItemById($menuItemId);
        if ($item === null) {
            return ['ok' => false, 'message' => 'Selected menu item is not available.'];
        }

        $cart = $this->getRawItems();
        $newQuantity = ($cart[$menuItemId] ?? 0) + $quantity;

        if ($newQuantity > self::MAX_ITEM_QUANTITY) {
            return [
                'ok' => false,
                'message' => 'You can order at most ' . self::MAX_ITEM_QUANTITY . ' of ' . $item['name'] . '.',
            ];
        }

        $cart[$menuItemId] = $newQuantity;
        $this->saveRawItems($cart);

        return [
            'ok' => true,
            'message' => 'Added ' . $item['name'] . ' to your Fresh Bite cart.',
            'item_name' => $item['name'],
        ];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function updateItem(int $menuItemId, int $quantity): array
    {
        $cart = $this->getRawItems();
        if ($menuItemId <= 0 || !array_key_exists($menuItemId, $cart)) {
            return ['ok' => false, 'message' => 'Item not found in your cart.'];
        }

        if ($quantity <= 0) {
            return ['ok' => false, 'message' => 'Quantity must be at least 1. Use Remove to delete an item.'];
        }

        if ($quantity > self::MAX_ITEM_QUANTITY) {
            return [
                'ok' => false,
                'message' => 'Maximum quantity per item is ' . self::MAX_ITEM_QUANTITY . '.',
            ];
        }

        $item = $this->menuRepository->getMenuItemById($menuItemId);
        if ($item === null) {
            return ['ok' => false, 'message' => 'This item is no longer available.'];
        }

        $cart[$menuItemId] = $quantity;
        $this->saveRawItems($cart);

        return ['ok' => true, 'message' => 'Updated quantity for ' . $item['name'] . '.'];
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function removeItem(int $menuItemId): array
    {
        $cart = $this->getRawItems();
        if ($menuItemId <= 0 || !array_key_exists($menuItemId, $cart)) {
            return ['ok' => false, 'message' => 'Item not found in your cart.'];
        }

        unset($cart[$menuItemId]);
        $this->saveRawItems($cart);

        return ['ok' => true, 'message' => 'Removed item from your cart.'];
    }

    public function clear(): void
    {
        $this->saveRawItems([]);
    }

    /**
     * @return array<int,int>
     */
    public function getRawItems(): array
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            return [];
        }

        $clean = [];
        foreach ($_SESSION[self::SESSION_KEY] as $itemId => $quantity) {
            $id = (int) $itemId;
            $qty = (int) $quantity;
            if ($id > 0 && $qty > 0) {
                $clean[$id] = min($qty, self::MAX_ITEM_QUANTITY);
            }
        }

        return $clean;
    }

    public function getItemCount(): int
    {
        return array_sum($this->getRawItems());
    }

    /**
     * Resolve authoritative DB prices and subtotals for every item in the session cart.
     *
     * @return array{
     *   items:list<array{id:int,name:string,category_name:string,category_slug:string,quantity:int,unit_price:string,unit_price_cents:int,unit_price_formatted:string,line_total_cents:int,line_total_formatted:string,is_available:bool}>,
     *   unavailable_ids:list<int>,
     *   has_unavailable:bool,
     *   item_count:int,
     *   total_cents:int,
     *   total_formatted:string
     * }
     */
    public function getSummary(): array
    {
        $rawItems = $this->getRawItems();
        if ($rawItems === []) {
            return [
                'items' => [],
                'unavailable_ids' => [],
                'has_unavailable' => false,
                'item_count' => 0,
                'total_cents' => 0,
                'total_formatted' => MenuRepository::formatCents(0),
            ];
        }

        $dbItems = $this->menuRepository->getMenuItemsByIds(array_keys($rawItems), false, false);

        $items = [];
        $unavailableIds = [];
        $totalCents = 0;
        $itemCount = 0;

        foreach ($rawItems as $menuItemId => $quantity) {
            if (!isset($dbItems[$menuItemId]) || !$dbItems[$menuItemId]['is_available']) {
                $unavailableIds[] = $menuItemId;
                continue;
            }

            $dbItem = $dbItems[$menuItemId];
            $unitCents = MenuRepository::toCents($dbItem['price']);
            $lineTotalCents = $unitCents * $quantity;

            $totalCents += $lineTotalCents;
            $itemCount += $quantity;

            $items[] = [
                'id' => $dbItem['id'],
                'name' => $dbItem['name'],
                'category_name' => $dbItem['category_name'],
                'category_slug' => $dbItem['category_slug'],
                'quantity' => $quantity,
                'unit_price' => $dbItem['price'],
                'unit_price_cents' => $unitCents,
                'unit_price_formatted' => MenuRepository::formatCents($unitCents),
                'line_total_cents' => $lineTotalCents,
                'line_total_formatted' => MenuRepository::formatCents($lineTotalCents),
                'is_available' => true,
            ];
        }

        return [
            'items' => $items,
            'unavailable_ids' => $unavailableIds,
            'has_unavailable' => $unavailableIds !== [],
            'item_count' => $itemCount,
            'total_cents' => $totalCents,
            'total_formatted' => MenuRepository::formatCents($totalCents),
        ];
    }

    /**
     * @param array<int,int> $cart
     */
    private function saveRawItems(array $cart): void
    {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }

        $_SESSION[self::SESSION_KEY] = $cart;
    }
}
