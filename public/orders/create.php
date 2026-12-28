<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$customers = $pdo->query('SELECT customer_id, full_name, email FROM customers ORDER BY full_name')->fetchAll();
$products = $pdo->query('SELECT product_id, name, price, stock_quantity FROM products ORDER BY name')->fetchAll();
$allowedStatuses = ['нове', 'в обробці', 'відправлено', 'виконано'];

$validCustomerIds = array_map(static fn (array $c): int => (int) $c['customer_id'], $customers);
$validProductIds = array_map(static fn (array $p): int => (int) $p['product_id'], $products);

$errors = [];
$old = [
    'customer_id' => $customers ? (string) $customers[0]['customer_id'] : '',
    'status' => 'нове',
    'product_id' => '',
    'quantity' => '1',
];

if (is_post()) {
    csrf_check();
    $old['customer_id'] = post_str('customer_id');
    $old['status'] = post_str('status');
    $old['product_id'] = post_str('product_id');
    $old['quantity'] = post_str('quantity');

    $customerId = post_int('customer_id');
    $productId = post_int('product_id');
    $quantity = $old['quantity'] === '' ? null : post_int('quantity');

    if ($customerId === null || !in_array($customerId, $validCustomerIds, true)) {
        $errors['customer_id'] = 'Оберіть клієнта.';
    }
    if (!in_array($old['status'], $allowedStatuses, true)) {
        $errors['status'] = 'Оберіть допустимий статус.';
    }
    if ($productId === null || !in_array($productId, $validProductIds, true)) {
        $errors['product_id'] = 'Оберіть товар для замовлення.';
    }
    if ($quantity === null || $quantity <= 0 || $quantity > 100000) {
        $errors['quantity'] = 'Введіть цілу кількість від 1 до 100 000.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $prodStmt = $pdo->prepare(
                'SELECT product_id, name, price, stock_quantity
                 FROM products
                 WHERE product_id = :pid
                 FOR UPDATE'
            );
            $prodStmt->execute([':pid' => $productId]);
            $product = $prodStmt->fetch();

            if (!$product) {
                $pdo->rollBack();
                $errors['product_id'] = 'Товар не знайдено.';
            } elseif ((int) $product['stock_quantity'] < $quantity) {
                $pdo->rollBack();
                $errors['quantity'] = 'Недостатньо на складі (доступно: ' . (int) $product['stock_quantity'] . ' шт.).';
            } else {
                $ordStmt = $pdo->prepare(
                    'INSERT INTO orders (customer_id, status) VALUES (:cid, :status)'
                );
                $ordStmt->execute([
                    ':cid' => $customerId,
                    ':status' => $old['status'],
                ]);
                $orderId = (int) $pdo->lastInsertId();

                $itemStmt = $pdo->prepare(
                    'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                     VALUES (:oid, :pid, :qty, :price)'
                );
                $itemStmt->execute([
                    ':oid' => $orderId,
                    ':pid' => $productId,
                    ':qty' => $quantity,
                    ':price' => $product['price'],
                ]);

                $stockStmt = $pdo->prepare(
                    'UPDATE products SET stock_quantity = stock_quantity - :qty WHERE product_id = :pid'
                );
                $stockStmt->execute([
                    ':qty' => $quantity,
                    ':pid' => $productId,
                ]);

                $pdo->commit();
                flash('success', "Замовлення #{$orderId} оформлено. Залишок товару оновлено.");
                redirect('/order_items/?order_id=' . $orderId);
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Order create error: ' . $e->getMessage());
            $errors['form'] = 'Не вдалося оформити замовлення.';
        }
    }
}

$canCreate = (bool) $customers && (bool) $products;
$pageTitle = 'Оформлення замовлення';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Оформлення замовлення</h1>

<?php if (!$customers): ?>
    <div class="alert alert-warning">Спочатку додайте клієнта у розділі <a href="/customers/create.php">Клієнти</a>.</div>
<?php endif; ?>
<?php if (!$products): ?>
    <div class="alert alert-warning">Спочатку додайте товар у розділі <a href="/products/create.php">Товари</a>.</div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 680px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <p class="text-muted small">
            Замовлення створюється разом із першою позицією в транзакції: ціна фіксується автоматично з каталогу, а кількість списується зі складу.
        </p>

        <form method="post" action="/orders/create.php" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="customer_id" class="form-label">Клієнт</label>
                <select id="customer_id" name="customer_id" class="form-select<?= error_cls($errors, 'customer_id') ?>">
                    <option value="">Оберіть клієнта</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['customer_id'] ?>"<?= $old['customer_id'] === (string) $c['customer_id'] ? ' selected' : '' ?>>
                            <?= h($c['full_name']) ?> (<?= h($c['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'customer_id') ?>
            </div>

            <div class="mb-3">
                <label for="status" class="form-label">Статус</label>
                <select id="status" name="status" class="form-select<?= error_cls($errors, 'status') ?>">
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?= h($st) ?>"<?= $old['status'] === $st ? ' selected' : '' ?>><?= h($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'status') ?>
            </div>

            <hr>
            <h2 class="h6 mb-3">Перша позиція</h2>

            <div class="mb-3">
                <label for="product_id" class="form-label">Товар</label>
                <select id="product_id" name="product_id" class="form-select<?= error_cls($errors, 'product_id') ?>">
                    <option value="">Оберіть товар</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['product_id'] ?>"<?= $old['product_id'] === (string) $p['product_id'] ? ' selected' : '' ?>>
                            <?= h($p['name']) ?> - <?= number_format((float) $p['price'], 2, '.', ' ') ?> грн (залишок: <?= (int) $p['stock_quantity'] ?> шт.)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'product_id') ?>
            </div>

            <div class="mb-3" style="max-width: 220px;">
                <label for="quantity" class="form-label">Кількість</label>
                <input type="number" min="1" step="1" id="quantity" name="quantity" class="form-control<?= error_cls($errors, 'quantity') ?>" value="<?= h($old['quantity']) ?>">
                <?= error_msg($errors, 'quantity') ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"<?= !$canCreate ? ' disabled' : '' ?>>Оформити замовлення</button>
                <a href="/orders/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>