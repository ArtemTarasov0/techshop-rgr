<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$categories = db()->query('SELECT category_id, name FROM categories ORDER BY name')->fetchAll();
$validCategoryIds = array_map(static fn (array $c): int => (int) $c['category_id'], $categories);

$errors = [];
$old = [
    'name' => '',
    'category_id' => $categories ? (string) $categories[0]['category_id'] : '',
    'price' => '',
    'stock_quantity' => '0',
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
            $stmt = db()->prepare(
                'INSERT INTO products (category_id, name, price, stock_quantity)
                 VALUES (:category_id, :name, :price, :stock_quantity)'
            );
            $stmt->execute([
                ':category_id' => $catId,
                ':name' => $old['name'],
                ':price' => $price,
                ':stock_quantity' => $stock,
            ]);
            flash('success', 'Товар додано.');
            redirect('/products/');
        } catch (PDOException $e) {
            error_log('Product create error: ' . $e->getMessage());
            $errors['form'] = 'Не вдалося зберегти товар.';
        }
    }
}

$pageTitle = 'Новий товар';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Новий товар</h1>

<?php if (!$categories): ?>
    <div class="alert alert-warning">
        Спочатку створіть хоча б одну категорію у розділі <a href="/categories/create.php">Категорії</a>.
    </div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 620px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="/products/create.php" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="name" class="form-label">Назва товару</label>
                <input type="text" id="name" name="name" class="form-control<?= error_cls($errors, 'name') ?>" value="<?= h($old['name']) ?>" maxlength="255" autofocus>
                <?= error_msg($errors, 'name') ?>
            </div>

            <div class="mb-3">
                <label for="category_id" class="form-label">Категорія</label>
                <select id="category_id" name="category_id" class="form-select<?= error_cls($errors, 'category_id') ?>">
                    <option value="">Оберіть категорію</option>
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
                    <input type="text" inputmode="decimal" id="price" name="price" class="form-control<?= error_cls($errors, 'price') ?>" value="<?= h($old['price']) ?>" placeholder="0.00">
                    <?= error_msg($errors, 'price') ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="stock_quantity" class="form-label">Залишок на складі</label>
                    <input type="number" min="0" step="1" id="stock_quantity" name="stock_quantity" class="form-control<?= error_cls($errors, 'stock_quantity') ?>" value="<?= h($old['stock_quantity']) ?>">
                    <?= error_msg($errors, 'stock_quantity') ?>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"<?= !$categories ? ' disabled' : '' ?>>Зберегти</button>
                <a href="/products/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>