<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

if (!is_post()) {
    redirect('/products/');
}

csrf_check();

$id = post_int('id');
if ($id === null || $id <= 0) {
    flash('danger', 'Некоректний ідентифікатор товару.');
    redirect('/products/');
}

try {
    $stmt = db()->prepare('DELETE FROM products WHERE product_id = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() === 0) {
        flash('warning', 'Товар не знайдено.');
    } else {
        flash('success', 'Товар видалено.');
    }
} catch (PDOException $e) {
    if (db_error_code($e) === 1451) {
        flash('danger', 'Неможливо видалити товар: він є у позиціях замовлень.');
    } else {
        error_log('Product delete error: ' . $e->getMessage());
        flash('danger', 'Помилка під час видалення товару.');
    }
}

redirect('/products/');