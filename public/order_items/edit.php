<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$orderId = get_int('order_id');
$productId = get_int('product_id');

$stmt = $pdo->prepare(
    'SELECT oi.order_id, oi.product_id, oi.quantity, oi.unit_price,
            p.name AS product_name, p.stock_quantity,
            c.full_name AS customer_name, o.status AS order_status
     FROM order_items oi
     JOIN orders o ON o.order_id = oi.order_id
     JOIN customers c ON c.customer_id = o.customer_id
     JOIN products p ON p.product_id = oi.product_id
     WHERE oi.order_id = :oid AND oi.product_id = :pid'
);
$stmt->execute([':oid' => $orderId, ':pid' => $productId]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    $pageTitle = 'Не знайдено';
    require __DIR__ . '/../../src/header.php';
    echo '<div class="alert alert-warning">Позицію замовлення не знайдено.</div>';
    echo '<a href="/order_items/" class="btn btn-secondary btn-sm">До позицій замовлень</a>';
    require __DIR__ . '/../../src/footer.php';
    exit;
}

$errors = [];
$old = [
    'quantity' => (string) $row['quantity'],
    'unit_price' => (string) $row['unit_price'],
];

if (is_post()) {
    csrf_check();
    $old['quantity'] = post_str('quantity');
    $old['unit_price'] = post_str('unit_price');

    $newQty = $old['quantity'] === '' ? null : post_int('quantity');
    $priceNormalized = str_replace(',', '.', $old['unit_price']);
    $newPrice = v_amount($priceNormalized);

    if ($newQty === null || $newQty <= 0 || $newQty > 100000) {
        $errors['quantity'] = 'Введіть цілу кількість від 1 до 100 000.';
    }
    if ($newPrice === null) {
        $errors['unit_price'] = 'Введіть додатну ціну (наприклад, 1499.50).';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $ordStmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :oid FOR UPDATE');
            $ordStmt->execute([':oid' => $orderId]);
            $order = $ordStmt->fetch();

            $itemStmt = $pdo->prepare(
                'SELECT quantity FROM order_items WHERE order_id = :oid AND product_id = :pid FOR UPDATE'
            );
            $itemStmt->execute([':oid' => $orderId, ':pid' => $productId]);
            $curItem = $itemStmt->fetch();

            if (!$order || !$curItem) {
                $pdo->rollBack();
                flash('warning', 'Позицію не знайдено.');
                redirect('/order_items/?order_id=' . $orderId);
            }

            $oldQty = (int) $curItem['quantity'];
            $diff = $newQty - $oldQty;

            if ($order['status'] !== 'скасовано' && $diff !== 0) {
                $prodStmt = $pdo->prepare(
                    'SELECT stock_quantity FROM products WHERE product_id = :pid FOR UPDATE'
                );
                $prodStmt->execute([':pid' => $productId]);
                $stock = (int) $prodStmt->fetchColumn();

                if ($diff > 0 && $stock < $diff) {
                    $pdo->rollBack();
                    $maxQty = $oldQty + $stock;
                    $errors['quantity'] = "Недостатньо на складі (доступно ще {$stock} шт., максимум для позиції: {$maxQty} шт.).";
                } elseif ($diff > 0) {
                    $updStock = $pdo->prepare(
                        'UPDATE products SET stock_quantity = stock_quantity - :d WHERE product_id = :pid'
                    );
                    $updStock->execute([':d' => $diff, ':pid' => $productId]);
                } else {
                    $updStock = $pdo->prepare(
                        'UPDATE products SET stock_quantity = stock_quantity + :d WHERE product_id = :pid'
                    );
                    $updStock->execute([':d' => abs($diff), ':pid' => $productId]);
                }
            }

            if (!$errors) {
                $updItem = $pdo->prepare(
                    'UPDATE order_items
                     SET quantity = :qty, unit_price = :price
                     WHERE order_id = :oid AND product_id = :pid'
                );
                $updItem->execute([
                    ':qty' => $newQty,
                    ':price' => $newPrice,
                    ':oid' => $orderId,
                    ':pid' => $productId,
                ]);
                $pdo->commit();
                flash('success', 'Позицію оновлено.');
                redirect('/order_items/?order_id=' . $orderId);
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Order item update error: ' . $e->getMessage());
            $errors['form'] = 'Не вдалося оновити позицію.';
        }
    }
}

$pageTitle = 'Редагування позиції';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Редагування позиції замовлення #<?= $orderId ?></h1>

<div class="card shadow-sm" style="max-width: 600px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <dl class="row small mb-3">
            <dt class="col-sm-4 text-muted">Клієнт</dt>
            <dd class="col-sm-8"><?= h($row['customer_name']) ?></dd>
            <dt class="col-sm-4 text-muted">Товар</dt>
            <dd class="col-sm-8"><?= h($row['product_name']) ?></dd>
            <dt class="col-sm-4 text-muted">Статус замовлення</dt>
            <dd class="col-sm-8"><?= h($row['order_status']) ?></dd>
            <dt class="col-sm-4 text-muted">Вільний залишок</dt>
            <dd class="col-sm-8"><?= (int) $row['stock_quantity'] ?> шт.</dd>
        </dl>

        <form method="post" action="/order_items/edit.php?order_id=<?= $orderId ?>&product_id=<?= $productId ?>" novalidate>
            <?= csrf_field() ?>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="quantity" class="form-label">Кількість, шт.</label>
                    <input type="number" min="1" step="1" id="quantity" name="quantity" class="form-control<?= error_cls($errors, 'quantity') ?>" value="<?= h($old['quantity']) ?>" autofocus>
                    <?= error_msg($errors, 'quantity') ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="unit_price" class="form-label">Ціна за од., грн</label>
                    <input type="text" inputmode="decimal" id="unit_price" name="unit_price" class="form-control<?= error_cls($errors, 'unit_price') ?>" value="<?= h($old['unit_price']) ?>">
                    <?= error_msg($errors, 'unit_price') ?>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Зберегти</button>
                <a href="/order_items/?order_id=<?= $orderId ?>" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>