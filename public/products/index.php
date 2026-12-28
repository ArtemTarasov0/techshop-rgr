<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_login();

$pdo = db();
$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();

$q = get_str('q');
$categoryId = get_int('category_id');
$sort = get_str('sort');
$sortMap = [
    'id_desc' => 'p.product_id DESC',
    'name_asc' => 'p.name ASC',
    'name_desc' => 'p.name DESC',
    'price_asc' => 'p.price ASC',
    'price_desc' => 'p.price DESC',
    'stock_asc' => 'p.stock_quantity ASC',
    'stock_desc' => 'p.stock_quantity DESC',
];
if (!isset($sortMap[$sort])) {
    $sort = 'id_desc';
}

$where = [];
$params = [];

if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(p.name LIKE :q1 ESCAPE '!' OR c.name LIKE :q2 ESCAPE '!')";
    $params[':q1'] = $like;
    $params[':q2'] = $like;
}

if ($categoryId > 0) {
    $where[] = 'p.category_id = :cat_id';
    $params[':cat_id'] = $categoryId;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM products p
     JOIN categories c ON c.category_id = p.category_id
     {$whereSql}"
);
foreach ($params as $key => $val) {
    $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$countStmt->execute();
$total = (int) $countStmt->fetchColumn();

$perPage = 10;
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min(max(1, get_int('page', 1)), $totalPages);
$offset = ($page - 1) * $perPage;

$dataStmt = $pdo->prepare(
    "SELECT p.product_id, p.name, p.price, p.stock_quantity, c.name AS category_name
     FROM products p
     JOIN categories c ON c.category_id = p.category_id
     {$whereSql}
     ORDER BY {$sortMap[$sort]}
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $key => $val) {
    $dataStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$dataStmt->execute();
$products = $dataStmt->fetchAll();

$pageUrl = static function (int $targetPage) use ($q, $categoryId, $sort): string {
    $query = ['page' => $targetPage];
    if ($q !== '') {
        $query['q'] = $q;
    }
    if ($categoryId > 0) {
        $query['category_id'] = $categoryId;
    }
    if ($sort !== 'id_desc') {
        $query['sort'] = $sort;
    }
    return '/products/?' . http_build_query($query);
};

$pageTitle = 'Товари';
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Товари</h1>
    <?php if (is_admin()): ?>
        <a href="/products/create.php" class="btn btn-primary btn-sm">+ Додати товар</a>
    <?php endif; ?>
</div>

<form method="get" action="/products/" class="row g-2 mb-3">
    <div class="col-md-4">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Пошук за назвою або категорією" value="<?= h($q) ?>">
    </div>
    <div class="col-md-3">
        <select name="category_id" class="form-select form-select-sm">
            <option value="0">Усі категорії</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['category_id'] ?>"<?= $categoryId === (int) $cat['category_id'] ? ' selected' : '' ?>>
                    <?= h($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <select name="sort" class="form-select form-select-sm">
            <option value="id_desc"<?= $sort === 'id_desc' ? ' selected' : '' ?>>Спочатку нові</option>
            <option value="name_asc"<?= $sort === 'name_asc' ? ' selected' : '' ?>>Назва: А - Я</option>
            <option value="name_desc"<?= $sort === 'name_desc' ? ' selected' : '' ?>>Назва: Я - А</option>
            <option value="price_asc"<?= $sort === 'price_asc' ? ' selected' : '' ?>>Ціна: за зростанням</option>
            <option value="price_desc"<?= $sort === 'price_desc' ? ' selected' : '' ?>>Ціна: за спаданням</option>
            <option value="stock_asc"<?= $sort === 'stock_asc' ? ' selected' : '' ?>>Залишок: менший спочатку</option>
            <option value="stock_desc"<?= $sort === 'stock_desc' ? ' selected' : '' ?>>Залишок: більший спочатку</option>
        </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary btn-sm flex-grow-1">Знайти</button>
        <a href="/products/" class="btn btn-outline-secondary btn-sm">Скинути</a>
    </div>
</form>

<p class="text-muted small mb-2">Знайдено товарів: <?= $total ?></p>

<div class="table-responsive bg-white border rounded shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width: 70px;">ID</th>
                <th>Назва</th>
                <th>Категорія</th>
                <th class="text-end" style="width: 140px;">Ціна</th>
                <th class="text-end" style="width: 130px;">Залишок</th>
                <?php if (is_admin()): ?>
                    <th class="text-end" style="width: 210px;">Дії</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php if (!$products): ?>
            <tr>
                <td colspan="<?= is_admin() ? 6 : 5 ?>" class="text-center text-muted py-4">Товарів за вашим запитом не знайдено.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($products as $p): ?>
            <?php $stock = (int) $p['stock_quantity']; ?>
            <tr>
                <td><?= (int) $p['product_id'] ?></td>
                <td><?= h($p['name']) ?></td>
                <td><?= h($p['category_name']) ?></td>
                <td class="text-end text-nowrap"><?= number_format((float) $p['price'], 2, '.', ' ') ?> грн</td>
                <td class="text-end text-nowrap">
                    <?php if ($stock === 0): ?>
                        <span class="badge bg-danger">Немає</span>
                    <?php elseif ($stock < 5): ?>
                        <span class="badge bg-warning text-dark"><?= $stock ?> шт.</span>
                    <?php else: ?>
                        <?= $stock ?> шт.
                    <?php endif; ?>
                </td>
                <?php if (is_admin()): ?>
                    <td class="text-end text-nowrap">
                        <a href="/products/edit.php?id=<?= (int) $p['product_id'] ?>" class="btn btn-outline-secondary btn-sm">Редагувати</a>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delProd<?= (int) $p['product_id'] ?>">Видалити</button>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
    <nav class="mt-3" aria-label="Сторінки товарів">
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                <a class="page-link" href="<?= h($pageUrl($page - 1)) ?>">Назад</a>
            </li>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item<?= $i === $page ? ' active' : '' ?>">
                    <a class="page-link" href="<?= h($pageUrl($i)) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item<?= $page >= $totalPages ? ' disabled' : '' ?>">
                <a class="page-link" href="<?= h($pageUrl($page + 1)) ?>">Далі</a>
            </li>
        </ul>
    </nav>
<?php endif; ?>

<?php if (is_admin()): ?>
    <?php foreach ($products as $p): ?>
        <div class="modal fade" id="delProd<?= (int) $p['product_id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Видалити товар?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрити"></button>
                    </div>
                    <div class="modal-body">
                        Ви дійсно хочете видалити товар <strong><?= h($p['name']) ?></strong>?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Скасувати</button>
                        <form method="post" action="/products/delete.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $p['product_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Видалити</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php require __DIR__ . '/../../src/footer.php'; ?>