<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$statuses = ['нове', 'в обробці', 'відправлено', 'виконано', 'скасовано'];
$statusBadge = static fn (string $s): string => match ($s) {
    'нове' => 'bg-primary',
    'в обробці' => 'bg-info text-dark',
    'відправлено' => 'bg-warning text-dark',
    'виконано' => 'bg-success',
    'скасовано' => 'bg-secondary',
    default => 'bg-light text-dark',
};

$statusFilter = get_str('status');
if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}
$q = get_str('q');

$where = [];
$params = [];

if ($statusFilter !== '') {
    $where[] = 'o.status = :status';
    $params[':status'] = $statusFilter;
}

if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    if (preg_match('/^#?(\d+)$/', $q, $m) === 1) {
        $where[] = "(o.order_id = :oid OR c.full_name LIKE :q1 ESCAPE '!' OR c.email LIKE :q2 ESCAPE '!')";
        $params[':oid'] = (int) $m[1];
        $params[':q1'] = $like;
        $params[':q2'] = $like;
    } else {
        $where[] = "(c.full_name LIKE :q1 ESCAPE '!' OR c.email LIKE :q2 ESCAPE '!')";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
    }
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare(
    "SELECT o.order_id, o.customer_id, c.full_name AS customer_name, o.order_date, o.status,
            COUNT(oi.product_id) AS items_count,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) AS total_sum
     FROM orders o
     JOIN customers c ON c.customer_id = o.customer_id
     LEFT JOIN order_items oi ON oi.order_id = o.order_id
     {$whereSql}
     GROUP BY o.order_id, o.customer_id, c.full_name, o.order_date, o.status
     ORDER BY o.order_id DESC"
);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$orders = $stmt->fetchAll();

$pageTitle = 'Замовлення';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Замовлення</h1>
    <?php if (is_admin()): ?>
        <a href="/orders/create.php" class="btn btn-primary btn-sm">+ Оформити замовлення</a>
    <?php endif; ?>
</div>

<form method="get" action="/orders/" class="row g-2 mb-3">
    <div class="col-md-4">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Пошук за #ID, ім’ям або email клієнта" value="<?= h($q) ?>">
    </div>
    <div class="col-md-3">
        <select name="status" class="form-select form-select-sm">
            <option value="">Усі статуси</option>
            <?php foreach ($statuses as $st): ?>
                <option value="<?= h($st) ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= h($st) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary btn-sm">Фільтрувати</button>
        <a href="/orders/" class="btn btn-outline-secondary btn-sm">Скинути</a>
    </div>
</form>

<div class="table-responsive bg-white border rounded shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 75px;">ID</th>
                <th>Клієнт</th>
                <th style="width: 165px;">Дата</th>
                <th style="width: 130px;">Статус</th>
                <th class="text-end" style="width: 90px;">Позицій</th>
                <th class="text-end" style="width: 145px;">Сума</th>
                <th class="text-end" style="width: <?= is_admin() ? '280px' : '105px' ?>;">Дії</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$orders): ?>
            <tr>
                <td colspan="7" class="text-center text-muted py-4">Замовлень не знайдено.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($orders as $o): ?>
            <tr>
                <td>#<?= (int) $o['order_id'] ?></td>
                <td><?= h($o['customer_name']) ?></td>
                <td class="text-nowrap small"><?= h(date('d.m.Y H:i', strtotime((string) $o['order_date']))) ?></td>
                <td>
                    <span class="badge <?= $statusBadge((string) $o['status']) ?>"><?= h($o['status']) ?></span>
                </td>
                <td class="text-end"><?= (int) $o['items_count'] ?></td>
                <td class="text-end text-nowrap"><?= number_format((float) $o['total_sum'], 2, '.', ' ') ?> грн</td>
                <td class="text-end text-nowrap">
                    <a href="/order_items/?order_id=<?= (int) $o['order_id'] ?>" class="btn btn-outline-primary btn-sm">Позиції</a>
                    <?php if (is_admin()): ?>
                        <a href="/orders/edit.php?id=<?= (int) $o['order_id'] ?>" class="btn btn-outline-secondary btn-sm">Редагувати</a>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delOrd<?= (int) $o['order_id'] ?>">Видалити</button>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (is_admin()): ?>
    <?php foreach ($orders as $o): ?>
        <div class="modal fade" id="delOrd<?= (int) $o['order_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Видалити замовлення?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрити"></button>
                    </div>
                    <div class="modal-body">
                        Видалити замовлення <strong>#<?= (int) $o['order_id'] ?></strong> (<?= h($o['customer_name']) ?>) разом з усіма його позиціями?
                        <?php if ($o['status'] !== 'скасовано'): ?>
                            <div class="text-muted small mt-2">Товари з позицій повернуться на склад.</div>
                        <?php endif; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Скасувати</button>
                        <form method="post" action="/orders/delete.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $o['order_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../src/footer.php'; ?>