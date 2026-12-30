<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$pdo = db();

$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();
$validCategoryIds = array_map(static fn (array $c): int => (int) $c['category_id'], $categories);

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

$categoryId = get_int('category_id');
if ($categoryId < 0 || ($categoryId > 0 && !in_array($categoryId, $validCategoryIds, true))) {
    $categoryId = 0;
}

$filterError = '';
if ($rawFrom !== '' && $dateFrom === null) {
    $filterError = 'Некоректна початкова дата. Використовуйте формат РРРР-ММ-ДД.';
} elseif ($rawTo !== '' && $dateTo === null) {
    $filterError = 'Некоректна кінцева дата. Використовуйте формат РРРР-ММ-ДД.';
} elseif ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
    $filterError = 'Початкова дата не може бути пізнішою за кінцеву.';
    $dateFrom = null;
    $dateTo = null;
}

$dateFromBound = $dateFrom !== null ? $dateFrom . ' 00:00:00' : null;
$dateToBound = $dateTo !== null
    ? (new DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d') . ' 00:00:00'
    : null;

$buildFilters = static function (string $prefix, bool $includeCategory = true) use ($dateFromBound, $dateToBound, $categoryId): array {
    $conds = [];
    $params = [];
    if ($dateFromBound !== null) {
        $conds[] = "o.order_date >= :{$prefix}_from";
        $params[":{$prefix}_from"] = $dateFromBound;
    }
    if ($dateToBound !== null) {
        $conds[] = "o.order_date < :{$prefix}_to";
        $params[":{$prefix}_to"] = $dateToBound;
    }
    if ($includeCategory && $categoryId > 0) {
        $conds[] = "p.category_id = :{$prefix}_cat";
        $params[":{$prefix}_cat"] = $categoryId;
    }
    return [$conds, $params];
};

$runQuery = static function (PDO $pdo, string $sql, array $params): array {
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll();
};

// 1. Загальні показники (без скасованих)
[$kpiConds, $kpiParams] = $buildFilters('kpi');
$kpiExtra = $kpiConds ? ' AND ' . implode(' AND ', $kpiConds) : '';
$kpiRows = $runQuery(
    $pdo,
    "SELECT COUNT(DISTINCT o.order_id) AS orders_count,
            COALESCE(SUM(oi.quantity), 0) AS units_sold,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS revenue
     FROM orders o
     JOIN order_items oi ON oi.order_id = o.order_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.status <> 'скасовано'{$kpiExtra}",
    $kpiParams
);
$kpi = $kpiRows[0] ?? ['orders_count' => 0, 'units_sold' => 0, 'revenue' => 0];
$ordersCount = (int) $kpi['orders_count'];
$unitsSold = (int) $kpi['units_sold'];
$revenue = (float) $kpi['revenue'];
$avgCheck = $ordersCount > 0 ? $revenue / $ordersCount : 0.0;

// 2. Виручка за категоріями
[$catDateConds, $catParams] = $buildFilters('cat', false);
$catJoinExtra = $catDateConds ? ' AND ' . implode(' AND ', $catDateConds) : '';
$catWhere = '';
if ($categoryId > 0) {
    $catWhere = 'WHERE c.category_id = :cat_id';
    $catParams[':cat_id'] = $categoryId;
}
$byCategory = $runQuery(
    $pdo,
    "SELECT c.category_id, c.name AS category_name,
            COALESCE(SUM(CASE WHEN o.order_id IS NOT NULL THEN oi.quantity ELSE 0 END), 0) AS units_sold,
            COALESCE(SUM(CASE WHEN o.order_id IS NOT NULL THEN oi.quantity * oi.unit_price ELSE 0 END), 0) AS revenue,
            COUNT(DISTINCT o.order_id) AS orders_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.category_id
     LEFT JOIN order_items oi ON oi.product_id = p.product_id
     LEFT JOIN orders o
       ON o.order_id = oi.order_id
      AND o.status <> 'скасовано'{$catJoinExtra}
     {$catWhere}
     GROUP BY c.category_id, c.name
     ORDER BY revenue DESC, c.name ASC",
    $catParams
);

// 3. Топ-10 товарів за виручкою
[$prodConds, $prodParams] = $buildFilters('prod');
$prodExtra = $prodConds ? ' AND ' . implode(' AND ', $prodConds) : '';
$topProducts = $runQuery(
    $pdo,
    "SELECT p.product_id, p.name AS product_name, c.name AS category_name,
            p.stock_quantity,
            SUM(oi.quantity) AS units_sold,
            SUM(oi.quantity * oi.unit_price) AS revenue
     FROM order_items oi
     JOIN orders o ON o.order_id = oi.order_id
     JOIN products p ON p.product_id = oi.product_id
     JOIN categories c ON c.category_id = p.category_id
     WHERE o.status <> 'скасовано'{$prodExtra}
     GROUP BY p.product_id, p.name, c.name, p.stock_quantity
     ORDER BY revenue DESC, units_sold DESC
     LIMIT 10",
    $prodParams
);

// 4. Топ-10 клієнтів за сумою покупок
[$custConds, $custParams] = $buildFilters('cust');
$custExtra = $custConds ? ' AND ' . implode(' AND ', $custConds) : '';
$topCustomers = $runQuery(
    $pdo,
    "SELECT c.customer_id, c.full_name, c.email,
            COUNT(DISTINCT o.order_id) AS orders_count,
            SUM(oi.quantity) AS units_sold,
            SUM(oi.quantity * oi.unit_price) AS total_spent,
            MAX(o.order_date) AS last_order_date
     FROM customers c
     JOIN orders o ON o.customer_id = c.customer_id
     JOIN order_items oi ON oi.order_id = o.order_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.status <> 'скасовано'{$custExtra}
     GROUP BY c.customer_id, c.full_name, c.email
     ORDER BY total_spent DESC, orders_count DESC
     LIMIT 10",
    $custParams
);

// 5. Замовлення за статусами (включно зі скасованими)
[$stConds, $stParams] = $buildFilters('st');
$stWhere = $stConds ? 'WHERE ' . implode(' AND ', $stConds) : '';
$byStatus = $runQuery(
    $pdo,
    "SELECT o.status,
            COUNT(DISTINCT o.order_id) AS orders_count,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_sum
     FROM orders o
     JOIN order_items oi ON oi.order_id = o.order_id
     JOIN products p ON p.product_id = oi.product_id
     {$stWhere}
     GROUP BY o.status
     ORDER BY orders_count DESC, total_sum DESC",
    $stParams
);

// 6. Помісячна динаміка продажів
[$monConds, $monParams] = $buildFilters('mon');
$monExtra = $monConds ? ' AND ' . implode(' AND ', $monConds) : '';
$byMonth = $runQuery(
    $pdo,
    "SELECT DATE_FORMAT(o.order_date, '%Y-%m') AS month_key,
            COUNT(DISTINCT o.order_id) AS orders_count,
            SUM(oi.quantity) AS units_sold,
            SUM(oi.quantity * oi.unit_price) AS revenue
     FROM orders o
     JOIN order_items oi ON oi.order_id = o.order_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.status <> 'скасовано'{$monExtra}
     GROUP BY DATE_FORMAT(o.order_date, '%Y-%m')
     ORDER BY month_key DESC",
    $monParams
);

// 7. Товари з малим залишком (не залежить від дат)
$lowStockThreshold = 10;
$lsParams = [':ls_limit' => $lowStockThreshold];
$lsWhere = 'WHERE p.stock_quantity <= :ls_limit';
if ($categoryId > 0) {
    $lsWhere .= ' AND p.category_id = :ls_cat';
    $lsParams[':ls_cat'] = $categoryId;
}
$lowStock = $runQuery(
    $pdo,
    "SELECT p.product_id, p.name AS product_name, c.name AS category_name,
            p.price, p.stock_quantity
     FROM products p
     JOIN categories c ON c.category_id = p.category_id
     {$lsWhere}
     ORDER BY p.stock_quantity ASC, p.name ASC",
    $lsParams
);

$exportUrl = static function (string $type) use ($dateFrom, $dateTo, $categoryId): string {
    $query = ['type' => $type];
    if ($dateFrom !== null) {
        $query['date_from'] = $dateFrom;
    }
    if ($dateTo !== null) {
        $query['date_to'] = $dateTo;
    }
    if ($categoryId > 0) {
        $query['category_id'] = $categoryId;
    }
    return '/reports/export.php?' . http_build_query($query);
};

$statusBadge = static fn (string $s): string => match ($s) {
    'нове' => 'bg-primary',
    'в обробці' => 'bg-info text-dark',
    'відправлено' => 'bg-warning text-dark',
    'виконано' => 'bg-success',
    'скасовано' => 'bg-secondary',
    default => 'bg-light text-dark',
};

$maxMonthRevenue = 0.0;
foreach ($byMonth as $m) {
    if ((float) $m['revenue'] > $maxMonthRevenue) {
        $maxMonthRevenue = (float) $m['revenue'];
    }
}

$pageTitle = 'Звіти й аналітика';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Звіти й аналітика</h1>
        <p class="text-muted small mb-0">Скасовані замовлення не враховуються у виручці, середньому чеку й топах.</p>
    </div>
</div>

<?php if ($filterError !== ''): ?>
    <div class="alert alert-warning py-2"><?= h($filterError) ?></div>
<?php endif; ?>

<form method="get" action="/reports/" class="card shadow-sm mb-4">
    <div class="card-body py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label for="date_from" class="form-label small mb-1">Дата від</label>
                <input type="date" id="date_from" name="date_from" class="form-control form-control-sm" value="<?= h($dateFrom ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label for="date_to" class="form-label small mb-1">Дата до</label>
                <input type="date" id="date_to" name="date_to" class="form-control form-control-sm" value="<?= h($dateTo ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label for="category_id" class="form-label small mb-1">Категорія</label>
                <select id="category_id" name="category_id" class="form-select form-select-sm">
                    <option value="0">Усі категорії</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['category_id'] ?>"<?= $categoryId === (int) $cat['category_id'] ? ' selected' : '' ?>>
                            <?= h($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Застосувати</button>
                <a href="/reports/" class="btn btn-outline-secondary btn-sm">Скинути</a>
            </div>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Виручка</div>
                <div class="fs-5 fw-bold mt-1"><?= number_format($revenue, 2, '.', ' ') ?> грн</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Замовлень</div>
                <div class="fs-5 fw-bold mt-1"><?= $ordersCount ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Середній чек</div>
                <div class="fs-5 fw-bold mt-1"><?= number_format($avgCheck, 2, '.', ' ') ?> грн</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Продано одиниць</div>
                <div class="fs-5 fw-bold mt-1"><?= $unitsSold ?> шт.</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0">Виручка за категоріями</h2>
        <a href="<?= h($exportUrl('categories')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Категорія</th>
                    <th class="text-end text-nowrap">Замовлень</th>
                    <th class="text-end text-nowrap">Продано</th>
                    <th class="text-end text-nowrap">Виручка</th>
                    <th class="w-25">Частка</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$byCategory): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">Немає даних.</td></tr>
            <?php endif; ?>
            <?php foreach ($byCategory as $row): ?>
                <?php
                $rowRev = (float) $row['revenue'];
                $share = $revenue > 0 ? ($rowRev / $revenue) * 100 : 0.0;
                $barWidth = max(0, min(100, (int) round($share)));
                ?>
                <tr>
                    <td><?= h($row['category_name']) ?></td>
                    <td class="text-end"><?= (int) $row['orders_count'] ?></td>
                    <td class="text-end text-nowrap"><?= (int) $row['units_sold'] ?> шт.</td>
                    <td class="text-end text-nowrap"><?= number_format($rowRev, 2, '.', ' ') ?> грн</td>
                    <td>
                        <div class="row g-2 align-items-center flex-nowrap">
                            <div class="col-9">
                                <svg class="d-block w-100" height="8" role="progressbar" aria-valuenow="<?= $barWidth ?>" aria-valuemin="0" aria-valuemax="100">
                                    <rect width="100%" height="8" rx="4" fill="#e9ecef"></rect>
                                    <?php if ($barWidth > 0): ?>
                                        <rect width="<?= $barWidth ?>%" height="8" rx="4" fill="#0d6efd"></rect>
                                    <?php endif; ?>
                                </svg>
                            </div>
                            <div class="col-3 text-end small text-muted text-nowrap"><?= number_format($share, 1, '.', '') ?>%</div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Топ-10 товарів за виручкою</h2>
                <a href="<?= h($exportUrl('products')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Товар</th>
                            <th class="text-end text-nowrap">Продано</th>
                            <th class="text-end text-nowrap">Виручка</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$topProducts): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">За обраними фільтрами продажів немає.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($topProducts as $row): ?>
                        <tr>
                            <td>
                                <div><?= h($row['product_name']) ?></div>
                                <div class="text-muted"><?= h($row['category_name']) ?> (залишок: <?= (int) $row['stock_quantity'] ?> шт.)</div>
                            </td>
                            <td class="text-end text-nowrap"><?= (int) $row['units_sold'] ?> шт.</td>
                            <td class="text-end text-nowrap fw-semibold"><?= number_format((float) $row['revenue'], 2, '.', ' ') ?> грн</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Топ-10 клієнтів за сумою покупок</h2>
                <a href="<?= h($exportUrl('customers')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Клієнт</th>
                            <th class="text-end text-nowrap">Замовл.</th>
                            <th class="text-end text-nowrap">Сума</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$topCustomers): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">За обраними фільтрами даних немає.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($topCustomers as $row): ?>
                        <tr>
                            <td>
                                <div><?= h($row['full_name']) ?></div>
                                <div class="text-muted"><?= h($row['email']) ?></div>
                            </td>
                            <td class="text-end"><?= (int) $row['orders_count'] ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?= number_format((float) $row['total_spent'], 2, '.', ' ') ?> грн</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Замовлення за статусами</h2>
                <a href="<?= h($exportUrl('statuses')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Статус</th>
                            <th class="text-end text-nowrap">Кількість</th>
                            <th class="text-end text-nowrap">Сума</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$byStatus): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">Замовлень немає.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($byStatus as $row): ?>
                        <tr>
                            <td><span class="badge <?= $statusBadge((string) $row['status']) ?>"><?= h($row['status']) ?></span></td>
                            <td class="text-end"><?= (int) $row['orders_count'] ?></td>
                            <td class="text-end text-nowrap"><?= number_format((float) $row['total_sum'], 2, '.', ' ') ?> грн</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">Динаміка продажів за місяцями</h2>
                <a href="<?= h($exportUrl('monthly')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th class="text-nowrap">Місяць</th>
                            <th class="text-end text-nowrap">Замовл.</th>
                            <th class="text-end text-nowrap">Одиниць</th>
                            <th class="text-end text-nowrap">Виручка</th>
                            <th class="w-25">Графік</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$byMonth): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Немає даних за обраний період.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($byMonth as $row): ?>
                        <?php
                        $mRev = (float) $row['revenue'];
                        $mWidth = $maxMonthRevenue > 0 ? max(0, min(100, (int) round(($mRev / $maxMonthRevenue) * 100))) : 0;
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= h($row['month_key']) ?></td>
                            <td class="text-end"><?= (int) $row['orders_count'] ?></td>
                            <td class="text-end text-nowrap"><?= (int) $row['units_sold'] ?> шт.</td>
                            <td class="text-end text-nowrap"><?= number_format($mRev, 2, '.', ' ') ?> грн</td>
                            <td>
                                <svg class="d-block w-100" height="8" role="progressbar" aria-valuenow="<?= $mWidth ?>" aria-valuemin="0" aria-valuemax="100">
                                    <rect width="100%" height="8" rx="4" fill="#e9ecef"></rect>
                                    <?php if ($mWidth > 0): ?>
                                        <rect width="<?= $mWidth ?>%" height="8" rx="4" fill="#198754"></rect>
                                    <?php endif; ?>
                                </svg>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0">Товари з малим залишком (до <?= $lowStockThreshold ?> шт. включно)</h2>
        <a href="<?= h($exportUrl('low_stock')) ?>" class="btn btn-outline-secondary btn-sm">CSV</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th class="text-nowrap">ID</th>
                    <th>Товар</th>
                    <th>Категорія</th>
                    <th class="text-end text-nowrap">Ціна</th>
                    <th class="text-end text-nowrap">Залишок</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$lowStock): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">Усі товари мають достатній залишок.</td></tr>
            <?php endif; ?>
            <?php foreach ($lowStock as $row): ?>
                <?php $stock = (int) $row['stock_quantity']; ?>
                <tr>
                    <td><?= (int) $row['product_id'] ?></td>
                    <td><?= h($row['product_name']) ?></td>
                    <td><?= h($row['category_name']) ?></td>
                    <td class="text-end text-nowrap"><?= number_format((float) $row['price'], 2, '.', ' ') ?> грн</td>
                    <td class="text-end text-nowrap">
                        <?php if ($stock === 0): ?>
                            <span class="badge bg-danger">Немає</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark"><?= $stock ?> шт.</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>