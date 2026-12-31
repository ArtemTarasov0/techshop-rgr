<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$errors = [];
$old = ['name' => ''];

if (is_post()) {
    csrf_check();
    $old['name'] = post_str('name');

    if ($old['name'] === '') {
        $errors['name'] = 'Введіть назву категорії.';
    } elseif (mb_strlen($old['name']) > 255) {
        $errors['name'] = 'Максимальна довжина - 255 символів.';
    }

    if (!$errors) {
        $chk = db()->prepare('SELECT category_id FROM categories WHERE name = :name LIMIT 1');
        $chk->execute([':name' => $old['name']]);
        if ($chk->fetch()) {
            $errors['name'] = 'Категорія з такою назвою вже існує.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare('INSERT INTO categories (name) VALUES (:name)');
        $stmt->execute([':name' => $old['name']]);
        flash('success', 'Категорію додано.');
        redirect('/categories/');
    }
}

$pageTitle = 'Нова категорія';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Нова категорія</h1>

<div class="card shadow-sm card-form">
    <div class="card-body">
        <form method="post" action="/categories/create.php" novalidate>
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