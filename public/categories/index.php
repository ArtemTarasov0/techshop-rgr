<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$rows = db()->query(
    'SELECT c.category_id, c.name, COUNT(p.product_id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.category_id
     GROUP BY c.category_id, c.name
     ORDER BY c.category_id'
)->fetchAll();

$pageTitle = 'Категорії';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Категорії</h1>
    <?php if (is_admin()): ?>
        <a href="/categories/create.php" class="btn btn-primary btn-sm">+ Додати категорію</a>
    <?php endif; ?>
</div>

<div class="table-responsive bg-white border rounded shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 80px;">ID</th>
                <th>Назва</th>
                <th style="width: 120px;">Товарів</th>
                <?php if (is_admin()): ?>
                    <th class="text-end" style="width: 210px;">Дії</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr>
                <td colspan="<?= is_admin() ? 4 : 3 ?>" class="text-center text-muted py-4">Категорій ще немає.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['category_id'] ?></td>
                <td><?= h($row['name']) ?></td>
                <td>
                    <a href="/products/?category_id=<?= (int) $row['category_id'] ?>" class="text-decoration-none">
                        <?= (int) $row['product_count'] ?>
                    </a>
                </td>
                <?php if (is_admin()): ?>
                    <td class="text-end text-nowrap">
                        <a href="/categories/edit.php?id=<?= (int) $row['category_id'] ?>" class="btn btn-outline-secondary btn-sm">Редагувати</a>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delCat<?= (int) $row['category_id'] ?>">Видалити</button>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (is_admin()): ?>
    <?php foreach ($rows as $row): ?>
        <div class="modal fade" id="delCat<?= (int) $row['category_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Видалити категорію?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрити"></button>
                    </div>
                    <div class="modal-body">
                        Ви дійсно хочете видалити категорію <strong><?= h($row['name']) ?></strong>?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Скасувати</button>
                        <form method="post" action="/categories/delete.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $row['category_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../src/footer.php'; ?>