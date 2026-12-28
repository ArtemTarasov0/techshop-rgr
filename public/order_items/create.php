<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$orders = $pdo->query(
    "SELECT o.order_id, o.status, c.full_name
     FROM orders o
     JOIN customers c ON c.customer_id = o.customer_id
     WHERE o.status <> 'скасовано'
     ORDER BY o.order_id DESC"
)->fetchAll();
$products = $pdo->query(
    'SELECT product_id, name, price, stock_quantity FROM products ORDER BY name'
)->fetchAll();

$validOrderIds = array_map(static fn (array $o): int => (int) $o['order_id'], $orders);
$validProductIds = array_map(static fn (array $p): int => (int) $p['product_id'], $products);

$prefillOrderId = get_int('order_id');
$errors = [];
$old = [
    'order_id' => $prefillOrderId > 0 && in_array($prefillOrderId, $validOrderIds, true)
        ? (string) $prefillOrderId
        : ($orders ? (string) $orders[0]['order_id'] : ''),
    'product_id' => '',
    'quantity' => '1',
];

if (is_post()) {
    csrf_check();
    $old['order_id'] = post_str('order_id');
    $old['product_id'] = post_str('product_id');
    $old['quantity'] = post_str('quantity');

    $orderId = post_int('order_id');
    $productId = post_int('product_id');
    $quantity = $old['quantity'] === '' ? null : post_int('quantity');

    if ($orderId === null || !in_array($orderId, $validOrderIds, true)) {
        $errors['order_id'] = 'Оберіть активне замовлення.';
    }
    if ($productId === null || !in_array($productId, $validProductIds, true)) {
        $errors['product_id'] = 'Оберіть товар.';
    }
    if ($quantity === null || $quantity <= 0 || $quantity > 100000) {
        $errors['quantity'] = 'Введіть цілу кількість від 1 до 100 000.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $ordStmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :oid FOR UPDATE');
            $ordStmt->execute([':oid' => $orderId]);
            $order = $ordStmt->fetch();

            if (!$order || $order['status'] === 'скасовано') {
                $pdo->rollBack();
                $errors['order_id'] = 'Не можна додавати товари до скасованого замовлення.';
            } else {
                $dupStmt = $pdo->prepare(
                    'SELECT 1 FROM order_items WHERE order_id = :oid AND product_id = :pid LIMIT 1'
                );
                $dupStmt->execute([':oid' => $orderId, ':pid' => $productId]);
                if ($dupStmt->fetch()) {
                    $pdo->rollBack();
                    $errors['product_id'] = 'Цей товар уже є в замовленні. Змініть кількість через редагування.';
                } else {
                    $prodStmt = $pdo->prepare(
                        'SELECT price, stock_quantity FROM products WHERE product_id = :pid FOR UPDATE'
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
                        $ins = $pdo->prepare(
                            'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                             VALUES (:oid, :pid, :qty, :price)'
                        );
                        $ins->execute([
                            ':oid' => $orderId,
                            ':pid' => $productId,
                            ':qty' => $quantity,
                            ':price' => $product['price'],
                        ]);

                        $upd = $pdo->prepare(
                            'UPDATE products SET stock_quantity = stock_quantity - :qty WHERE product_id = :pid'
                        );
                        $upd->execute([':qty' => $quantity, ':pid' => $productId]);

                        $pdo->commit();
                        flash('success', 'Позицію додано. Залишок товару оновлено.');
                        redirect('/order_items/?order_id=' . $orderId);
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (db_error_code($e) === 1062) {
                $errors['product_id'] = 'Цей товар уже є в замовленні.';
            } else {
                error_log('Order item create error: ' . $e->getMessage());
                $errors['form'] = 'Не вдалося додати позицію.';
            }
        }
    }
}

$canCreate = (bool) $orders && (bool) $products;
$backUrl = $prefillOrderId > 0 ? '/order_items/?order_id=' . $prefillOrderId : '/order_items/';
$pageTitle = 'Додати позицію';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Додати позицію до замовлення</h1>

<?php if (!$orders): ?>
    <div class="alert alert-warning">Немає активних замовлень. Спочатку створіть замовлення у розділі <a href="/orders/create.php">Замовлення</a>.</div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 650px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="/order_items/create.php" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="order_id" class="form-label">Замовлення</label>
                <select id="order_id" name="order_id" class="form-select<?= error_cls($errors, 'order_id') ?>">
                    <option value="">Оберіть замовлення</option>
                    <?php foreach ($orders as $ord): ?>
                        <option value="<?= (int) $ord['order_id'] ?>"<?= $old['order_id'] === (string) $ord['order_id'] ? ' selected' : '' ?>>
                            Замовлення #<?= (int) $ord['order_id'] ?> - <?= h($ord['full_name']) ?> (<?= h($ord['status']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'order_id') ?>
            </div>

            <div class="mb-3">
                <label for="product_id" class="form-label">Товар</label>
                <select id="product_id" name="product_id" class="form-select<?= error_cls($errors, 'product_id') ?>">
                    <option value="">Оберіть товар</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['product_id'] ?>"<?= $old['product_id'] === (string) $p['product_id'] ? ' selected' : '' ?>>
                            <?= h($p['name']) ?> - <?= number_format((float) $p['price'], 2, '.', ' ') ?> грн (на складі: <?= (int) $p['stock_quantity'] ?> шт.)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Ціна за одиницю підтягнеться автоматично з каталогу на момент додавання.</div>
                <?= error_msg($errors, 'product_id') ?>
            </div>

            <div class="mb-3" style="max-width: 220px;">
                <label for="quantity" class="form-label">Кількість</label>
                <input type="number" min="1" step="1" id="quantity" name="quantity" class="form-control<?= error_cls($errors, 'quantity') ?>" value="<?= h($old['quantity']) ?>">
                <?= error_msg($errors, 'quantity') ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary"<?= !$canCreate ? ' disabled' : '' ?>>Додати</button>
                <a href="<?= h($backUrl) ?>" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>