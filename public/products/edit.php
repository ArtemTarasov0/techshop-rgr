<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$id = get_int('id');
$stmt = $pdo->prepare('SELECT product_id, category_id, name, price, stock_quantity FROM products WHERE product_id = :id');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    $pageTitle = 'Не знайдено';
    require __DIR__ . '/../../src/header.php';
    echo '<div class="alert alert-warning">Товар не знайдено.</div>';
    echo '<a href="/products/" class="btn btn-secondary btn-sm">До списку товарів</a>';
    require __DIR__ . '/../../src/footer.php';
    exit;
}

$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();
$validCategoryIds = array_map(static fn (array $c): int => (int) $c['category_id'], $categories);

$errors = [];
$old = [
    'name' => (string) $row['name'],
    'category_id' => (string) $row['category_id'],
    'price' => (string) $row['price'],
    'stock_quantity' => (string) $row['stock_quantity'],
];

if (is_post()) {
    csrf_check();
    $old['name'] = post_str('name');
    $old['category_id'] = post_str('category_id');
    $old['price'] = post_str('price');
    $old['stock_quantity'] = post_str('stock_quantity');

    $catId = post_int('category_id');
    $priceNormalized = str_replace(',', '.', $old['price']);
    $price = v_amount($priceNormalized);
    $stock = $old['stock_quantity'] === '' ? null : post_int('stock_quantity');

    if ($old['name'] === '') {
        $errors['name'] = 'Введіть назву товару.';
    } elseif (mb_strlen($old['name']) > 255) {
        $errors['name'] = 'Максимальна довжина - 255 символів.';
    }
    if ($catId === null || !in_array($catId, $validCategoryIds, true)) {
        $errors['category_id'] = 'Оберіть наявну категорію.';
    }
    if ($price === null) {
        $errors['price'] = 'Введіть додатну ціну (наприклад, 1499.50).';
    }
    if ($stock === null || $stock < 0 || $stock > 10000000) {
        $errors['stock_quantity'] = 'Введіть ціле число від 0 до 10 000 000.';
    }

    if (!$errors) {
        try {
            $upd = $pdo->prepare(
                'UPDATE products
                 SET category_id = :category_id, name = :name, price = :price, stock_quantity = :stock_quantity
                 WHERE product_id = :id'
            );
            $upd->execute([
                ':category_id' => $catId,
                ':name' => $old['name'],
                ':price' => $price,
                ':stock_quantity' => $stock,
                ':id' => $id,
            ]);
            flash('success', 'Зміни збережено.');
            redirect('/products/');
        } catch (PDOException $e) {
            error_log('Product update error: ' . $e->getMessage());
            $errors['form'] = 'Не вдалося оновити товар.';
        }
    }
}

$pageTitle = 'Редагування товару';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Редагування товару #<?= $id ?></h1>

<div class="card shadow-sm" style="max-width: 620px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="/products/edit.php?id=<?= $id ?>" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="name" class="form-label">Назва товару</label>
                <input type="text" id="name" name="name" class="form-control<?= error_cls($errors, 'name') ?>" value="<?= h($old['name']) ?>" maxlength="255" autofocus>
                <?= error_msg($errors, 'name') ?>
            </div>

            <div class="mb-3">
                <label for="category_id" class="form-label">Категорія</label>
                <select id="category_id" name="category_id" class="form-select<?= error_cls($errors, 'category_id') ?>">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['category_id'] ?>"<?= $old['category_id'] === (string) $cat['category_id'] ? ' selected' : '' ?>>
                            <?= h($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'category_id') ?>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="price" class="form-label">Ціна, грн</label>
                    <input type="text" inputmode="decimal" id="price" name="price" class="form-control<?= error_cls($errors, 'price') ?>" value="<?= h($old['price']) ?>">
                    <?= error_msg($errors, 'price') ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="stock_quantity" class="form-label">Залишок на складі</label>
                    <input type="number" min="0" step="1" id="stock_quantity" name="stock_quantity" class="form-control<?= error_cls($errors, 'stock_quantity') ?>" value="<?= h($old['stock_quantity']) ?>">
                    <?= error_msg($errors, 'stock_quantity') ?>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Зберегти</button>
                <a href="/products/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>