<?php
declare(strict_types=1);

namespace FoodHub;

use InvalidArgumentException;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;
use Throwable;

/**
 * Transactional order creation, customer order history, and authorized retrieval using mysqli.
 */
final class OrderService
{
    public function __construct(
        private readonly mysqli $conn,
        private readonly MenuRepository $menuRepository
    ) {
    }

    /**
     * Create an order atomically inside a MySQL transaction using authoritative DB prices.
     *
     * @param array{customer_name:string,customer_email:string,phone:string,delivery_address:string,payment_method:string} $customerData
     * @param array<int,int> $rawCart
     * @param null|callable(int,string,mysqli):void $beforeCommitHook Optional hook invoked prior to COMMIT (for rollback testing).
     * @return array{
     *   order_id:int,
     *   order_reference:string,
     *   customer_id:?int,
     *   confirmation_token:string,
     *   confirmation_token_hash:string,
     *   total_amount:string,
     *   total_cents:int,
     *   items:list<array{menu_item_id:int,name:string,unit_price:string,quantity:int,line_total:string}>
     * }
     */
    public function createOrder(
        array $customerData,
        array $rawCart,
        string $idempotencyKey,
        ?callable $beforeCommitHook = null,
        ?int $customerId = null
    ): array {
        if ($rawCart === []) {
            throw new InvalidArgumentException('Cannot place an order with an empty cart.');
        }

        $normalizedCart = [];
        foreach ($rawCart as $itemId => $qty) {
            $id = (int) $itemId;
            $quantity = (int) $qty;
            if ($id <= 0 || $quantity <= 0 || $quantity > CartService::MAX_ITEM_QUANTITY) {
                throw new InvalidArgumentException('Cart contains an invalid item or quantity.');
            }
            $normalizedCart[$id] = $quantity;
        }

        $cleanIdempotencyKey = trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;
        $cleanCustomerId = ($customerId !== null && $customerId > 0) ? $customerId : null;

        $this->conn->begin_transaction();

        try {
            $dbItems = $this->menuRepository->getMenuItemsByIds(array_keys($normalizedCart), false, true);

            $preparedItems = [];
            $totalCents = 0;

            foreach ($normalizedCart as $menuItemId => $quantity) {
                if (!isset($dbItems[$menuItemId]) || !$dbItems[$menuItemId]['is_available']) {
                    throw new RuntimeException('One or more items in your cart are no longer available.');
                }

                $dbItem = $dbItems[$menuItemId];
                $unitCents = MenuRepository::toCents($dbItem['price']);
                $lineCents = $unitCents * $quantity;
                $totalCents += $lineCents;

                $preparedItems[] = [
                    'menu_item_id' => $menuItemId,
                    'name' => $dbItem['name'],
                    'unit_price' => number_format($unitCents / 100, 2, '.', ''),
                    'quantity' => $quantity,
                    'line_total' => number_format($lineCents / 100, 2, '.', ''),
                ];
            }

            $totalAmount = number_format($totalCents / 100, 2, '.', '');
            $orderReference = 'FB-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $confirmationToken = bin2hex(random_bytes(32));
            $confirmationTokenHash = hash('sha256', $confirmationToken);
            $status = 'pending';

            $orderSql = 'INSERT INTO orders (
                            order_reference, user_id, customer_id, customer_name, customer_email,
                            delivery_address, phone, payment_method, status,
                            total_amount, confirmation_token_hash, idempotency_key
                        ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

            $orderStmt = $this->conn->prepare($orderSql);
            $orderStmt->bind_param(
                'sisssssssss',
                $orderReference,
                $cleanCustomerId,
                $customerData['customer_name'],
                $customerData['customer_email'],
                $customerData['delivery_address'],
                $customerData['phone'],
                $customerData['payment_method'],
                $status,
                $totalAmount,
                $confirmationTokenHash,
                $cleanIdempotencyKey
            );
            $orderStmt->execute();
            $orderId = (int) $this->conn->insert_id;
            $orderStmt->close();

            $itemSql = 'INSERT INTO order_items (
                            order_id, menu_item_id, item_name_snapshot,
                            unit_price, quantity, line_total
                        ) VALUES (?, ?, ?, ?, ?, ?)';
            $itemStmt = $this->conn->prepare($itemSql);

            foreach ($preparedItems as $item) {
                $menuItemId = $item['menu_item_id'];
                $itemName = $item['name'];
                $unitPrice = $item['unit_price'];
                $quantity = $item['quantity'];
                $lineTotal = $item['line_total'];

                $itemStmt->bind_param(
                    'iissis',
                    $orderId,
                    $menuItemId,
                    $itemName,
                    $unitPrice,
                    $quantity,
                    $lineTotal
                );
                $itemStmt->execute();
            }
            $itemStmt->close();

            if ($beforeCommitHook !== null) {
                $beforeCommitHook($orderId, $orderReference, $this->conn);
            }

            $this->conn->commit();

            return [
                'order_id' => $orderId,
                'order_reference' => $orderReference,
                'customer_id' => $cleanCustomerId,
                'confirmation_token' => $confirmationToken,
                'confirmation_token_hash' => $confirmationTokenHash,
                'total_amount' => $totalAmount,
                'total_cents' => $totalCents,
                'items' => $preparedItems,
            ];
        } catch (mysqli_sql_exception $e) {
            $this->conn->rollback();

            if ($e->getCode() === 1062 && str_contains($e->getMessage(), 'idempotency')) {
                throw new DuplicateOrderException('This order has already been submitted.', 0, $e);
            }

            error_log('[Fresh Bite Order Error] ' . $e->getMessage());
            throw new RuntimeException('Unable to save your order right now.', 0, $e);
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Retrieve order details when the caller holds the matching confirmation token hash.
     * For orders owned by a customer, rejects access if a different customer is currently logged in.
     *
     * @return array{
     *   order_reference:string,
     *   customer_id:?int,
     *   customer_name:string,
     *   customer_email:string,
     *   delivery_address:string,
     *   phone:string,
     *   payment_method:string,
     *   status:string,
     *   total_amount:string,
     *   created_at:string,
     *   items:list<array{item_name_snapshot:string,unit_price:string,quantity:int,line_total:string}>
     * }|null
     */
    public function getAuthorizedOrder(
        string $orderReference,
        string $expectedTokenHash,
        ?int $authenticatedCustomerId = null
    ): ?array {
        $cleanRef = trim($orderReference);
        if ($cleanRef === '' || strlen($expectedTokenHash) !== 64) {
            return null;
        }

        $orderSql = 'SELECT id, order_reference, customer_id, customer_name, customer_email, delivery_address,
                            phone, payment_method, status, total_amount, confirmation_token_hash, created_at
                     FROM orders
                     WHERE order_reference = ?
                     LIMIT 1';

        $stmt = $this->conn->prepare($orderSql);
        $stmt->bind_param('s', $cleanRef);
        $stmt->execute();
        $result = $stmt->get_result();
        $orderRow = $result->fetch_assoc();
        $stmt->close();

        if (!is_array($orderRow)) {
            return null;
        }

        $orderOwnerId = $orderRow['customer_id'] !== null ? (int) $orderRow['customer_id'] : null;
        if ($orderOwnerId !== null && $authenticatedCustomerId !== null && $orderOwnerId !== $authenticatedCustomerId) {
            return null;
        }

        $storedHash = (string) ($orderRow['confirmation_token_hash'] ?? '');
        if (strlen($storedHash) !== 64 || !hash_equals($storedHash, $expectedTokenHash)) {
            return null;
        }

        return $this->hydrateOrderWithItems($orderRow);
    }

    /**
     * List orders owned strictly by the authenticated customer (guest orders with NULL customer_id are excluded).
     *
     * @return list<array{order_reference:string,total_amount:string,payment_method:string,status:string,created_at:string}>
     */
    public function getOrdersForCustomer(int $customerId): array
    {
        if ($customerId <= 0) {
            return [];
        }

        $sql = 'SELECT order_reference, total_amount, payment_method, status, created_at
                FROM orders
                WHERE customer_id = ?
                ORDER BY created_at DESC, id DESC';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $customerId);
        $stmt->execute();
        $result = $stmt->get_result();

        $orders = [];
        while ($row = $result->fetch_assoc()) {
            $orders[] = [
                'order_reference' => (string) $row['order_reference'],
                'total_amount' => number_format((float) $row['total_amount'], 2, '.', ''),
                'payment_method' => (string) $row['payment_method'],
                'status' => (string) $row['status'],
                'created_at' => (string) $row['created_at'],
            ];
        }
        $stmt->close();

        return $orders;
    }

    /**
     * Fetch a single order only when strictly owned by $customerId (enforces IDOR protection).
     *
     * @return array{
     *   order_reference:string,
     *   customer_id:?int,
     *   customer_name:string,
     *   customer_email:string,
     *   delivery_address:string,
     *   phone:string,
     *   payment_method:string,
     *   status:string,
     *   total_amount:string,
     *   created_at:string,
     *   items:list<array{item_name_snapshot:string,unit_price:string,quantity:int,line_total:string}>
     * }|null
     */
    public function getCustomerOrderByReference(int $customerId, string $orderReference): ?array
    {
        $cleanRef = trim($orderReference);
        if ($customerId <= 0 || $cleanRef === '') {
            return null;
        }

        $sql = 'SELECT id, order_reference, customer_id, customer_name, customer_email, delivery_address,
                       phone, payment_method, status, total_amount, created_at
                FROM orders
                WHERE order_reference = ? AND customer_id = ?
                LIMIT 1';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('si', $cleanRef, $customerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $orderRow = $result->fetch_assoc();
        $stmt->close();

        if (!is_array($orderRow)) {
            return null;
        }

        return $this->hydrateOrderWithItems($orderRow);
    }

    /**
     * @param array<string,mixed> $orderRow
     * @return array{
     *   order_reference:string,
     *   customer_id:?int,
     *   customer_name:string,
     *   customer_email:string,
     *   delivery_address:string,
     *   phone:string,
     *   payment_method:string,
     *   status:string,
     *   total_amount:string,
     *   created_at:string,
     *   items:list<array{item_name_snapshot:string,unit_price:string,quantity:int,line_total:string}>
     * }
     */
    private function hydrateOrderWithItems(array $orderRow): array
    {
        $orderId = (int) $orderRow['id'];
        $itemsSql = 'SELECT item_name_snapshot, unit_price, quantity, line_total
                     FROM order_items
                     WHERE order_id = ?
                     ORDER BY id ASC';
        $itemsStmt = $this->conn->prepare($itemsSql);
        $itemsStmt->bind_param('i', $orderId);
        $itemsStmt->execute();
        $itemsResult = $itemsStmt->get_result();

        $items = [];
        while ($itemRow = $itemsResult->fetch_assoc()) {
            $items[] = [
                'item_name_snapshot' => (string) $itemRow['item_name_snapshot'],
                'unit_price' => number_format((float) $itemRow['unit_price'], 2, '.', ''),
                'quantity' => (int) $itemRow['quantity'],
                'line_total' => number_format((float) $itemRow['line_total'], 2, '.', ''),
            ];
        }
        $itemsStmt->close();

        return [
            'order_reference' => (string) $orderRow['order_reference'],
            'customer_id' => $orderRow['customer_id'] !== null ? (int) $orderRow['customer_id'] : null,
            'customer_name' => (string) $orderRow['customer_name'],
            'customer_email' => (string) $orderRow['customer_email'],
            'delivery_address' => (string) $orderRow['delivery_address'],
            'phone' => (string) $orderRow['phone'],
            'payment_method' => (string) $orderRow['payment_method'],
            'status' => (string) $orderRow['status'],
            'total_amount' => number_format((float) $orderRow['total_amount'], 2, '.', ''),
            'created_at' => (string) $orderRow['created_at'],
            'items' => $items,
        ];
    }
}
