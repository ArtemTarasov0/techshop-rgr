<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

if (!is_post()) {
    redirect('/customers/');
}

csrf_check();

$id = post_int('id');
if ($id === null || $id <= 0) {
    flash('danger', 'Некоректний ідентифікатор клієнта.');
    redirect('/customers/');
}

try {
    $stmt = db()->prepare('DELETE FROM customers WHERE customer_id = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() === 0) {
        flash('warning', 'Клієнта не знайдено.');
    } else {
        flash('success', 'Клієнта видалено.');
    }
} catch (PDOException $e) {
    if (db_error_code($e) === 1451) {
        flash('danger', 'Неможливо видалити клієнта: у нього є замовлення.');
    } else {
        error_log('Customer delete error: ' . $e->getMessage());
        flash('danger', 'Помилка під час видалення клієнта.');
    }
}

redirect('/customers/');