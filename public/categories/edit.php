<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$id = get_int('id');
$stmt = db()->prepare('SELECT category_id, name FROM categories WHERE category_id = :id');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    $pageTitle = 'Не знайдено';
    require __DIR__ . '/../../src/header.php';
    echo '<div class="alert alert-warning">Категорію не знайдено.</div>';
    echo '<a href="/categories/" class="btn btn-secondary btn-sm">До списку категорій</a>';
    require __DIR__ . '/../../src/footer.php';
    exit;
}

$errors = [];
$old = ['name' => (string) $row['name']];

if (is_post()) {
    csrf_check();
    $old['name'] = post_str('name');

    if ($old['name'] === '') {
        $errors['name'] = 'Введіть назву категорії.';
    } elseif (mb_strlen($old['name']) > 255) {
        $errors['name'] = 'Максимальна довжина - 255 символів.';
    }

    if (!$errors) {
        $chk = db()->prepare('SELECT category_id FROM categories WHERE name = :name AND category_id <> :id LIMIT 1');
        $chk->execute([':name' => $old['name'], ':id' => $id]);
        if ($chk->fetch()) {
            $errors['name'] = 'Інша категорія вже має таку назву.';
        }
    }

    if (!$errors) {
        $upd = db()->prepare('UPDATE categories SET name = :name WHERE category_id = :id');
        $upd->execute([':name' => $old['name'], ':id' => $id]);
        flash('success', 'Зміни збережено.');
        redirect('/categories/');
    }
}

$pageTitle = 'Редагування категорії';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Редагування категорії #<?= $id ?></h1>

<div class="card shadow-sm card-form">
    <div class="card-body">
        <form method="post" action="/categories/edit.php?id=<?= $id ?>" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="name" class="form-label">Назва</label>
                <input type="text" id="name" name="name" class="form-control<?= error_cls($errors, 'name') ?>" value="<?= h($old['name']) ?>" maxlength="255" autofocus>
                <?= error_msg($errors, 'name') ?>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Зберегти</button>
                <a href="/categories/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>