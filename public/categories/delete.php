<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

if (!is_post()) {
    redirect('/categories/');
}

csrf_check();

$id = post_int('id');
if ($id === null || $id <= 0) {
    flash('danger', 'Некоректний ідентифікатор категорії.');
    redirect('/categories/');
}

try {
    $stmt = db()->prepare('DELETE FROM categories WHERE category_id = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() === 0) {
        flash('warning', 'Категорію не знайдено.');
    } else {
        flash('success', 'Категорію видалено.');
    }
} catch (PDOException $e) {
    if (db_error_code($e) === 1451) {
        flash('danger', 'Неможливо видалити категорію: до неї прив’язані товари.');
    } else {
        error_log('Category delete error: ' . $e->getMessage());
        flash('danger', 'Помилка під час видалення категорії.');
    }
}

redirect('/categories/');