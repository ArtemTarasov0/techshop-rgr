<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$allowedTypes = ['categories', 'products', 'customers', 'statuses', 'monthly', 'low_stock'];
$type = get_str('type');
if (!in_array($type, $allowedTypes, true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Невідомий тип звіту.');
}

$parseDate = static function (string $value): ?string {
    if ($value === '') {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($dt === false || $dt->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
};

$rawFrom = get_str('date_from');
$rawTo = get_str('date_to');
$dateFrom = $parseDate($rawFrom);
$dateTo = $parseDate($rawTo);

if (($rawFrom !== '' && $dateFrom === null)
    || ($rawTo !== '' && $dateTo === null)
    || ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo)
) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Некоректний діапазон дат.');
}

$pdo = db();
$categoryId = get_int('category_id');
if ($categoryId < 0) {
    $categoryId = 0;
}

$dateFromBound = $dateFrom !== null ? $dateFrom . ' 00:00:00' : null;
$dateToBound = $dateTo !== null
    ? (new DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d') . ' 00:00:00'
    : null;

$conds = [];
$params = [];
if ($dateFromBound !== null) {
    $conds[] = 'o.order_date >= :d_from';
    $params[':d_from'] = $dateFromBound;
}
if ($dateToBound !== null) {
    $conds[] = 'o.order_date < :d_to';
    $params[':d_to'] = $dateToBound;
}
if ($categoryId > 0 && $type !== 'categories') {
    $conds[] = 'p.category_id = :cat_id';
    $params[':cat_id'] = $categoryId;
}

$whereExtra = $conds ? ' AND ' . implode(' AND ', $conds) : '';
$whereAll = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';

$headers = [];
$rows = [];

if ($type === 'categories') {
    $catWhere = '';
    if ($categoryId > 0) {
        $catWhere = 'WHERE c.category_id = :cat_id';
        $params[':cat_id'] = $categoryId;
    }
    $sql = "SELECT c.name AS category_name,
                   COUNT(DISTINCT o.order_id) AS orders_count,
                   COALESCE(SUM(CASE WHEN o.order_id IS NOT NULL THEN oi.quantity ELSE 0 END), 0) AS units_sold,
                   COALESCE(SUM(CASE WHEN o.order_id IS NOT NULL THEN oi.quantity * oi.unit_price ELSE 0 END), 0) AS revenue
            FROM categories c
            LEFT JOIN products p ON p.category_id = c.category_id
            LEFT JOIN order_items oi ON oi.product_id = p.product_id
            LEFT JOIN orders o
              ON o.order_id = oi.order_id
             AND o.status <> 'скасовано'{$whereExtra}
            {$catWhere}
            GROUP BY c.category_id, c.name
            ORDER BY revenue DESC, c.name ASC";
    $headers = ['Категорія', 'Замовлень', 'Продано (шт.)', 'Виручка (грн)'];
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['category_name'],
            (int) $r['orders_count'],
            (int) $r['units_sold'],
            number_format((float) $r['revenue'], 2, '.', ''),
        ];
    }
} elseif ($type === 'products') {
    $sql = "SELECT p.name AS product_name, c.name AS category_name,
                   p.stock_quantity, SUM(oi.quantity) AS units_sold,
                   SUM(oi.quantity * oi.unit_price) AS revenue
            FROM order_items oi
            JOIN orders o ON o.order_id = oi.order_id
            JOIN products p ON p.product_id = oi.product_id
            JOIN categories c ON c.category_id = p.category_id
            WHERE o.status <> 'скасовано'{$whereExtra}
            GROUP BY p.product_id, p.name, c.name, p.stock_quantity
            ORDER BY revenue DESC, units_sold DESC
            LIMIT 10";
    $headers = ['Товар', 'Категорія', 'Залишок (шт.)', 'Продано (шт.)', 'Виручка (грн)'];
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['product_name'],
            $r['category_name'],
            (int) $r['stock_quantity'],
            (int) $r['units_sold'],
            number_format((float) $r['revenue'], 2, '.', ''),
        ];
    }
} elseif ($type === 'customers') {
    $sql = "SELECT c.full_name, c.email,
                   COUNT(DISTINCT o.order_id) AS orders_count,
                   SUM(oi.quantity) AS units_sold,
                   SUM(oi.quantity * oi.unit_price) AS total_spent,
                   MAX(o.order_date) AS last_order_date
            FROM customers c
            JOIN orders o ON o.customer_id = c.customer_id
            JOIN order_items oi ON oi.order_id = o.order_id
            JOIN products p ON p.product_id = oi.product_id
            WHERE o.status <> 'скасовано'{$whereExtra}
            GROUP BY c.customer_id, c.full_name, c.email
            ORDER BY total_spent DESC, orders_count DESC
            LIMIT 10";
    $headers = ['Клієнт', 'Email', 'Замовлень', 'Одиниць', 'Сума (грн)', 'Останнє замовлення'];
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['full_name'],
            $r['email'],
            (int) $r['orders_count'],
            (int) $r['units_sold'],
            number_format((float) $r['total_spent'], 2, '.', ''),
            date('Y-m-d H:i', strtotime((string) $r['last_order_date'])),
        ];
    }
} elseif ($type === 'statuses') {
    $sql = "SELECT o.status,
                   COUNT(DISTINCT o.order_id) AS orders_count,
                   COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_sum
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.order_id
            JOIN products p ON p.product_id = oi.product_id
            {$whereAll}
            GROUP BY o.status
            ORDER BY orders_count DESC, total_sum DESC";
    $headers = ['Статус', 'Замовлень', 'Сума (грн)'];
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['status'],
            (int) $r['orders_count'],
            number_format((float) $r['total_sum'], 2, '.', ''),
        ];
    }
} elseif ($type === 'monthly') {
    $sql = "SELECT DATE_FORMAT(o.order_date, '%Y-%m') AS month_key,
                   COUNT(DISTINCT o.order_id) AS orders_count,
                   SUM(oi.quantity) AS units_sold,
                   SUM(oi.quantity * oi.unit_price) AS revenue
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.order_id
            JOIN products p ON p.product_id = oi.product_id
            WHERE o.status <> 'скасовано'{$whereExtra}
            GROUP BY DATE_FORMAT(o.order_date, '%Y-%m')
            ORDER BY month_key DESC";
    $headers = ['Місяць', 'Замовлень', 'Одиниць', 'Виручка (грн)'];
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            $r['month_key'],
            (int) $r['orders_count'],
            (int) $r['units_sold'],
            number_format((float) $r['revenue'], 2, '.', ''),
        ];
    }
} else {
    $lsParams = [':ls_limit' => 10];
    $lsWhere = 'WHERE p.stock_quantity <= :ls_limit';
    if ($categoryId > 0) {
        $lsWhere .= ' AND p.category_id = :cat_id';
        $lsParams[':cat_id'] = $categoryId;
    }
    $sql = "SELECT p.product_id, p.name AS product_name, c.name AS category_name,
                   p.price, p.stock_quantity
            FROM products p
            JOIN categories c ON c.category_id = p.category_id
            {$lsWhere}
            ORDER BY p.stock_quantity ASC, p.name ASC";
    $headers = ['ID', 'Товар', 'Категорія', 'Ціна (грн)', 'Залишок (шт.)'];
    $stmt = $pdo->prepare($sql);
    foreach ($lsParams as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            (int) $r['product_id'],
            $r['product_name'],
            $r['category_name'],
            number_format((float) $r['price'], 2, '.', ''),
            (int) $r['stock_quantity'],
        ];
    }
}

$safeCell = static function (mixed $val): string {
    $str = (string) $val;
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
        return "'" . $str;
    }
    return $str;
};

$filename = 'techshop-' . $type . '-' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, array_map($safeCell, $headers), ';', '"', '');
foreach ($rows as $row) {
    fputcsv($out, array_map($safeCell, $row), ';', '"', '');
}
fclose($out);