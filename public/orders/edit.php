<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$id = get_int('id');
$stmt = $pdo->prepare(
    'SELECT order_id, customer_id, order_date, status FROM orders WHERE order_id = :id'
);
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    $pageTitle = 'Не знайдено';
    require __DIR__ . '/../../src/header.php';
    echo '<div class="alert alert-warning">Замовлення не знайдено.</div>';
    echo '<a href="/orders/" class="btn btn-secondary btn-sm">До списку замовлень</a>';
    require __DIR__ . '/../../src/footer.php';
    exit;
}

$customers = $pdo->query('SELECT customer_id, full_name, email FROM customers ORDER BY full_name')->fetchAll();
$validCustomerIds = array_map(static fn (array $c): int => (int) $c['customer_id'], $customers);
$statuses = ['нове', 'в обробці', 'відправлено', 'виконано', 'скасовано'];

$errors = [];
$old = [
    'customer_id' => (string) $row['customer_id'],
    'status' => (string) $row['status'],
];

if (is_post()) {
    csrf_check();
    $old['customer_id'] = post_str('customer_id');
    $old['status'] = post_str('status');

    $customerId = post_int('customer_id');
    if ($customerId === null || !in_array($customerId, $validCustomerIds, true)) {
        $errors['customer_id'] = 'Оберіть наявного клієнта.';
    }
    if (!in_array($old['status'], $statuses, true)) {
        $errors['status'] = 'Оберіть допустимий статус.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $curStmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :id FOR UPDATE');
            $curStmt->execute([':id' => $id]);
            $cur = $curStmt->fetch();

            if (!$cur) {
                $pdo->rollBack();
                flash('warning', 'Замовлення не знайдено.');
                redirect('/orders/');
            }

            $oldStatus = (string) $cur['status'];
            $newStatus = $old['status'];
            $stockNote = '';

            if ($oldStatus !== 'скасовано' && $newStatus === 'скасовано') {
                $itemsStmt = $pdo->prepare(
                    'SELECT product_id, quantity FROM order_items WHERE order_id = :id ORDER BY product_id'
                );
                $itemsStmt->execute([':id' => $id]);
                $restoreStmt = $pdo->prepare(
                    'UPDATE products SET stock_quantity = stock_quantity + :qty WHERE product_id = :pid'
                );
                foreach ($itemsStmt->fetchAll() as $item) {
                    $restoreStmt->execute([
                        ':qty' => (int) $item['quantity'],
                        ':pid' => (int) $item['product_id'],
                    ]);
                }
                $stockNote = ' Товари повернуто на склад.';
            } elseif ($oldStatus === 'скасовано' && $newStatus !== 'скасовано') {
                $itemsStmt = $pdo->prepare(
                    'SELECT product_id, quantity FROM order_items WHERE order_id = :id ORDER BY product_id'
                );
                $itemsStmt->execute([':id' => $id]);
                $lockProd = $pdo->prepare(
                    'SELECT name, stock_quantity FROM products WHERE product_id = :pid FOR UPDATE'
                );
                $deductStmt = $pdo->prepare(
                    'UPDATE products SET stock_quantity = stock_quantity - :qty WHERE product_id = :pid'
                );
                foreach ($itemsStmt->fetchAll() as $item) {
                    $lockProd->execute([':pid' => (int) $item['product_id']]);
                    $prod = $lockProd->fetch();
                    if (!$prod || (int) $prod['stock_quantity'] < (int) $item['quantity']) {
                        $pdo->rollBack();
                        $name = $prod ? $prod['name'] : ('#' . (int) $item['product_id']);
                        $errors['status'] = "Недостатньо на складі товару «{$name}» для відновлення замовлення.";
                        break;
                    }
                    $deductStmt->execute([
                        ':qty' => (int) $item['quantity'],
                        ':pid' => (int) $item['product_id'],
                    ]);
                }
                if (!$errors) {
                    $stockNote = ' Товари повторно списано зі складу.';
                }
            }

            if (!$errors) {
                $upd = $pdo->prepare(
                    'UPDATE orders SET customer_id = :cid, status = :status WHERE order_id = :id'
                );
                $upd->execute([
                    ':cid' => $customerId,
                    ':status' => $newStatus,
                    ':id' => $id,
                ]);
                $pdo->commit();
                flash('success', 'Замовлення оновлено.' . $stockNote);
                redirect('/orders/');
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Order update error: ' . $e->getMessage());
            $errors['form'] = 'Не вдалося оновити замовлення.';
        }
    }
}

$pageTitle = "Редагування замовлення #{$id}";
require __DIR__ . '/../../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Редагування замовлення #<?= $id ?></h1>
    <a href="/order_items/?order_id=<?= $id ?>" class="btn btn-outline-primary btn-sm">Позиції замовлення</a>
</div>

<div class="card shadow-sm" style="max-width: 600px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <p class="text-muted small">
            Дата створення: <?= h(date('d.m.Y H:i', strtotime((string) $row['order_date']))) ?>.
            При зміні статусу на «скасовано» товари повертаються на склад.
        </p>

        <form method="post" action="/orders/edit.php?id=<?= $id ?>" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="customer_id" class="form-label">Клієнт</label>
                <select id="customer_id" name="customer_id" class="form-select<?= error_cls($errors, 'customer_id') ?>">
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
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= h($st) ?>"<?= $old['status'] === $st ? ' selected' : '' ?>><?= h($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= error_msg($errors, 'status') ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Зберегти</button>
                <a href="/orders/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>