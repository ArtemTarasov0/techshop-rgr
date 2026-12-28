<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

if (!is_post()) {
    redirect('/orders/');
}

csrf_check();

$id = post_int('id');
if ($id === null || $id <= 0) {
    flash('danger', 'Некоректний ідентифікатор замовлення.');
    redirect('/orders/');
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $curStmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :id FOR UPDATE');
    $curStmt->execute([':id' => $id]);
    $order = $curStmt->fetch();

    if (!$order) {
        $pdo->rollBack();
        flash('warning', 'Замовлення не знайдено.');
        redirect('/orders/');
    }

    if ($order['status'] !== 'скасовано') {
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
    }

    $delStmt = $pdo->prepare('DELETE FROM orders WHERE order_id = :id');
    $delStmt->execute([':id' => $id]);

    $pdo->commit();
    flash('success', "Замовлення #{$id} видалено.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order delete error: ' . $e->getMessage());
    flash('danger', 'Помилка під час видалення замовлення.');
}

redirect('/orders/');