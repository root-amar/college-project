<?php
declare(strict_types=1);

namespace FoodHub;

use mysqli;

/**
 * Parameterized MySQL repository for FoodHub categories and menu items.
 */
final class MenuRepository
{
    public function __construct(private readonly mysqli $conn)
    {
    }

    /**
     * @return list<array{id:int,name:string,slug:string,description:?string,sort_order:int}>
     */
    public function getCategories(): array
    {
        $sql = 'SELECT id, name, slug, description, sort_order
                FROM categories
                ORDER BY sort_order ASC, name ASC';

        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();

        $categories = [];
        while ($row = $result->fetch_assoc()) {
            $categories[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'sort_order' => (int) $row['sort_order'],
            ];
        }

        $stmt->close();
        return $categories;
    }

    /**
     * @return list<array{id:int,category_id:int,category_name:string,category_slug:string,name:string,slug:string,description:string,price:string,image_url:?string}>
     */
    public function getMenuItems(?string $categorySlug = null, ?string $search = null): array
    {
        $conditions = ['m.is_available = 1'];
        $types = '';
        $params = [];

        $normalizedCategory = trim((string) $categorySlug);
        if ($normalizedCategory !== '') {
            $conditions[] = 'c.slug = ?';
            $types .= 's';
            $params[] = $normalizedCategory;
        }

        $normalizedSearch = trim((string) $search);
        if ($normalizedSearch !== '') {
            $cappedSearch = mb_substr($normalizedSearch, 0, 100);
            $escapedLike = '%' . addcslashes($cappedSearch, '\\%_') . '%';
            $conditions[] = '(m.name LIKE ? OR m.description LIKE ?)';
            $types .= 'ss';
            $params[] = $escapedLike;
            $params[] = $escapedLike;
        }

        $sql = 'SELECT m.id, m.category_id, c.name AS category_name, c.slug AS category_slug,
                       m.name, m.slug, m.description, m.price, m.image_url
                FROM menu_items m
                INNER JOIN categories c ON c.id = m.category_id
                WHERE ' . implode(' AND ', $conditions) . '
                ORDER BY c.sort_order ASC, m.name ASC';

        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $this->hydrateMenuItem($row);
        }

        $stmt->close();
        return $items;
    }

    /**
     * @return array{id:int,category_id:int,category_name:string,category_slug:string,name:string,slug:string,description:string,price:string,image_url:?string}|null
     */
    public function getMenuItemById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = 'SELECT m.id, m.category_id, c.name AS category_name, c.slug AS category_slug,
                       m.name, m.slug, m.description, m.price, m.image_url
                FROM menu_items m
                INNER JOIN categories c ON c.id = m.category_id
                WHERE m.id = ? AND m.is_available = 1
                LIMIT 1';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        return is_array($row) ? $this->hydrateMenuItem($row) : null;
    }

    public static function formatPrice(string|float|int $price): string
    {
        return '$' . number_format((float) $price, 2, '.', '');
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,category_id:int,category_name:string,category_slug:string,name:string,slug:string,description:string,price:string,image_url:?string}
     */
    private function hydrateMenuItem(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'category_id' => (int) $row['category_id'],
            'category_name' => (string) $row['category_name'],
            'category_slug' => (string) $row['category_slug'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'description' => (string) $row['description'],
            'price' => number_format((float) $row['price'], 2, '.', ''),
            'image_url' => $row['image_url'] !== null ? (string) $row['image_url'] : null,
        ];
    }
}
