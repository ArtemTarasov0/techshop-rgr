<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

if (!is_post()) {
    redirect('/order_items/');
}

csrf_check();

$orderId = post_int('order_id');
$productId = post_int('product_id');
$filterOrderId = post_int('filter_order_id');
$redirectUrl = ($filterOrderId !== null && $filterOrderId > 0)
    ? '/order_items/?order_id=' . $filterOrderId
    : '/order_items/';

if ($orderId === null || $orderId <= 0 || $productId === null || $productId <= 0) {
    flash('danger', 'Некоректні ідентифікатори позиції.');
    redirect($redirectUrl);
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $ordStmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :oid FOR UPDATE');
    $ordStmt->execute([':oid' => $orderId]);
    $order = $ordStmt->fetch();

    if (!$order) {
        $pdo->rollBack();
        flash('warning', 'Замовлення не знайдено.');
        redirect($redirectUrl);
    }

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = :oid');
    $cntStmt->execute([':oid' => $orderId]);
    if ((int) $cntStmt->fetchColumn() <= 1) {
        $pdo->rollBack();
        flash('danger', 'Неможливо видалити останню позицію із замовлення. За потреби видаліть або скасуйте саме замовлення.');
        redirect($redirectUrl);
    }

    $itemStmt = $pdo->prepare(
        'SELECT quantity FROM order_items WHERE order_id = :oid AND product_id = :pid FOR UPDATE'
    );
    $itemStmt->execute([':oid' => $orderId, ':pid' => $productId]);
    $item = $itemStmt->fetch();

    if (!$item) {
        $pdo->rollBack();
        flash('warning', 'Позицію не знайдено.');
        redirect($redirectUrl);
    }

    $delStmt = $pdo->prepare(
        'DELETE FROM order_items WHERE order_id = :oid AND product_id = :pid'
    );
    $delStmt->execute([':oid' => $orderId, ':pid' => $productId]);

    if ($order['status'] !== 'скасовано') {
        $restoreStmt = $pdo->prepare(
            'UPDATE products SET stock_quantity = stock_quantity + :qty WHERE product_id = :pid'
        );
        $restoreStmt->execute([
            ':qty' => (int) $item['quantity'],
            ':pid' => $productId,
        ]);
    }

    $pdo->commit();
    flash('success', 'Позицію видалено.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order item delete error: ' . $e->getMessage());
    flash('danger', 'Помилка під час видалення позиції.');
}

redirect($redirectUrl);