<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$pdo = db();
$orderId = get_int('order_id');

$ordersList = $pdo->query(
    'SELECT o.order_id, o.status, c.full_name
     FROM orders o
     JOIN customers c ON c.customer_id = o.customer_id
     ORDER BY o.order_id DESC'
)->fetchAll();

$selectedOrder = null;
if ($orderId > 0) {
    $ordStmt = $pdo->prepare(
        'SELECT o.order_id, o.status, o.order_date, c.full_name
         FROM orders o
         JOIN customers c ON c.customer_id = o.customer_id
         WHERE o.order_id = :oid'
    );
    $ordStmt->execute([':oid' => $orderId]);
    $selectedOrder = $ordStmt->fetch() ?: null;
}

$whereSql = '';
$params = [];
if ($orderId > 0) {
    $whereSql = 'WHERE oi.order_id = :oid';
    $params[':oid'] = $orderId;
}

$stmt = $pdo->prepare(
    "SELECT oi.order_id, oi.product_id, oi.quantity, oi.unit_price,
            (oi.quantity * oi.unit_price) AS line_total,
            p.name AS product_name,
            c.full_name AS customer_name,
            o.status AS order_status
     FROM order_items oi
     JOIN orders o ON o.order_id = oi.order_id
     JOIN customers c ON c.customer_id = o.customer_id
     JOIN products p ON p.product_id = oi.product_id
     {$whereSql}
     ORDER BY oi.order_id DESC, p.name ASC"
);
$stmt->execute($params);
$items = $stmt->fetchAll();

$grandTotal = 0.0;
foreach ($items as $it) {
    $grandTotal += (float) $it['line_total'];
}

$addUrl = $orderId > 0 && $selectedOrder ? '/order_items/create.php?order_id=' . $orderId : '/order_items/create.php';
$pageTitle = 'Позиції замовлень';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">
        <?= $selectedOrder ? 'Позиції замовлення #' . (int) $selectedOrder['order_id'] : 'Позиції замовлень' ?>
    </h1>
    <div class="d-flex gap-2">
        <?php if ($selectedOrder): ?>
            <a href="/orders/" class="btn btn-outline-secondary btn-sm">До замовлень</a>
        <?php endif; ?>
        <?php if (is_admin() && (!$selectedOrder || $selectedOrder['status'] !== 'скасовано')): ?>
            <a href="<?= h($addUrl) ?>" class="btn btn-primary btn-sm">+ Додати позицію</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedOrder): ?>
    <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 mb-3">
        <div>
            <strong>Клієнт:</strong> <?= h($selectedOrder['full_name']) ?>
            <span class="mx-2">|</span>
            <strong>Статус:</strong> <?= h($selectedOrder['status']) ?>
            <span class="mx-2">|</span>
            <strong>Дата:</strong> <?= h(date('d.m.Y H:i', strtotime((string) $selectedOrder['order_date']))) ?>
        </div>
        <?php if (is_admin()): ?>
            <a href="/orders/edit.php?id=<?= (int) $selectedOrder['order_id'] ?>" class="btn btn-outline-secondary btn-sm">Змінити статус</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="get" action="/order_items/" class="row g-2 mb-3">
    <div class="col-md-5">
        <select name="order_id" class="form-select form-select-sm">
            <option value="0">Усі замовлення</option>
            <?php foreach ($ordersList as $ord): ?>
                <option value="<?= (int) $ord['order_id'] ?>"<?= $orderId === (int) $ord['order_id'] ? ' selected' : '' ?>>
                    Замовлення #<?= (int) $ord['order_id'] ?> - <?= h($ord['full_name']) ?> (<?= h($ord['status']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary btn-sm">Показати</button>
        <a href="/order_items/" class="btn btn-outline-secondary btn-sm">Скинути</a>
    </div>
</form>

<div class="table-responsive bg-white border rounded shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 100px;">Замовлення</th>
                <th>Клієнт</th>
                <th>Товар</th>
                <th class="text-end" style="width: 100px;">К-сть</th>
                <th class="text-end" style="width: 140px;">Ціна за од.</th>
                <th class="text-end" style="width: 145px;">Сума</th>
                <?php if (is_admin()): ?>
                    <th class="text-end" style="width: 210px;">Дії</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$items): ?>
            <tr>
                <td colspan="<?= is_admin() ? 7 : 6 ?>" class="text-center text-muted py-4">Позицій не знайдено.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($items as $it): ?>
            <tr>
                <td>
                    <a href="/order_items/?order_id=<?= (int) $it['order_id'] ?>" class="text-decoration-none">
                        #<?= (int) $it['order_id'] ?>
                    </a>
                </td>
                <td><?= h($it['customer_name']) ?></td>
                <td><?= h($it['product_name']) ?></td>
                <td class="text-end"><?= (int) $it['quantity'] ?> шт.</td>
                <td class="text-end text-nowrap"><?= number_format((float) $it['unit_price'], 2, '.', ' ') ?> грн</td>
                <td class="text-end text-nowrap fw-semibold"><?= number_format((float) $it['line_total'], 2, '.', ' ') ?> грн</td>
                <?php if (is_admin()): ?>
                    <td class="text-end text-nowrap">
                        <a href="/order_items/edit.php?order_id=<?= (int) $it['order_id'] ?>&product_id=<?= (int) $it['product_id'] ?>" class="btn btn-outline-secondary btn-sm">Редагувати</a>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delItem<?= (int) $it['order_id'] ?>_<?= (int) $it['product_id'] ?>">Видалити</button>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <?php if ($items): ?>
            <tfoot class="table-light">
                <tr>
                    <td colspan="5" class="text-end fw-semibold">Разом:</td>
                    <td class="text-end text-nowrap fw-bold"><?= number_format($grandTotal, 2, '.', ' ') ?> грн</td>
                    <?php if (is_admin()): ?>
                        <td></td>
                    <?php endif; ?>
                </tr>
            </tfoot>
        <?php endif; ?>
    </table>
</div>

<?php if (is_admin()): ?>
    <?php foreach ($items as $it): ?>
        <div class="modal fade" id="delItem<?= (int) $it['order_id'] ?>_<?= (int) $it['product_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Видалити позицію?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрити"></button>
                    </div>
                    <div class="modal-body">
                        Видалити <strong><?= h($it['product_name']) ?></strong> із замовлення <strong>#<?= (int) $it['order_id'] ?></strong>?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Скасувати</button>
                        <form method="post" action="/order_items/delete.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= (int) $it['order_id'] ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $it['product_id'] ?>">
                            <input type="hidden" name="filter_order_id" value="<?= $orderId > 0 ? $orderId : '' ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../src/footer.php'; ?>