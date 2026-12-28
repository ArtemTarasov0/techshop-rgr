<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$q = get_str('q');
$whereSql = '';
$params = [];

if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $whereSql = "WHERE c.full_name LIKE :q1 ESCAPE '!' OR c.email LIKE :q2 ESCAPE '!' OR c.phone LIKE :q3 ESCAPE '!'";
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like];
}

$stmt = db()->prepare(
    "SELECT c.customer_id, c.full_name, c.email, c.phone, COUNT(o.order_id) AS order_count
     FROM customers c
     LEFT JOIN orders o ON o.customer_id = c.customer_id
     {$whereSql}
     GROUP BY c.customer_id, c.full_name, c.email, c.phone
     ORDER BY c.customer_id DESC"
);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Клієнти';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Клієнти</h1>
    <?php if (is_admin()): ?>
        <a href="/customers/create.php" class="btn btn-primary btn-sm">+ Додати клієнта</a>
    <?php endif; ?>
</div>

<form method="get" action="/customers/" class="row g-2 mb-3">
    <div class="col-md-6">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Пошук за ім’ям, email або телефоном" value="<?= h($q) ?>">
    </div>
    <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary btn-sm">Знайти</button>
        <a href="/customers/" class="btn btn-outline-secondary btn-sm">Скинути</a>
    </div>
</form>

<div class="table-responsive bg-white border rounded shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 70px;">ID</th>
                <th>Ім’я та прізвище</th>
                <th>Email</th>
                <th>Телефон</th>
                <th style="width: 110px;">Замовлень</th>
                <?php if (is_admin()): ?>
                    <th class="text-end" style="width: 210px;">Дії</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$customers): ?>
            <tr>
                <td colspan="<?= is_admin() ? 6 : 5 ?>" class="text-center text-muted py-4">Клієнтів не знайдено.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($customers as $c): ?>
            <tr>
                <td><?= (int) $c['customer_id'] ?></td>
                <td><?= h($c['full_name']) ?></td>
                <td><?= h($c['email']) ?></td>
                <td><?= h($c['phone'] ?: '-') ?></td>
                <td><?= (int) $c['order_count'] ?></td>
                <?php if (is_admin()): ?>
                    <td class="text-end text-nowrap">
                        <a href="/customers/edit.php?id=<?= (int) $c['customer_id'] ?>" class="btn btn-outline-secondary btn-sm">Редагувати</a>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delCust<?= (int) $c['customer_id'] ?>">Видалити</button>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (is_admin()): ?>
    <?php foreach ($customers as $c): ?>
        <div class="modal fade" id="delCust<?= (int) $c['customer_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Видалити клієнта?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрити"></button>
                    </div>
                    <div class="modal-body">
                        Ви дійсно хочете видалити клієнта <strong><?= h($c['full_name']) ?></strong>?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Скасувати</button>
                        <form method="post" action="/customers/delete.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $c['customer_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../src/footer.php'; ?>