<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$errors = [];
$old = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
];

if (is_post()) {
    csrf_check();
    $old['full_name'] = post_str('full_name');
    $old['email'] = post_str('email');
    $old['phone'] = post_str('phone');

    if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 255) {
        $errors['full_name'] = 'Введіть ім’я та прізвище (від 2 до 255 символів).';
    }
    if (!v_email($old['email'])) {
        $errors['email'] = 'Введіть коректний email.';
    }
    if ($old['phone'] !== '' && preg_match('/^[0-9+\-\s()]{5,50}$/', $old['phone']) !== 1) {
        $errors['phone'] = 'Дозволені цифри, +, -, пробіли та дужки (від 5 до 50 символів).';
    }

    if (!$errors) {
        $chk = db()->prepare('SELECT customer_id FROM customers WHERE email = :email LIMIT 1');
        $chk->execute([':email' => $old['email']]);
        if ($chk->fetch()) {
            $errors['email'] = 'Клієнт із таким email уже існує.';
        }
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare(
                'INSERT INTO customers (full_name, email, phone)
                 VALUES (:full_name, :email, :phone)'
            );
            $stmt->execute([
                ':full_name' => $old['full_name'],
                ':email' => $old['email'],
                ':phone' => $old['phone'] === '' ? null : $old['phone'],
            ]);
            flash('success', 'Клієнта додано.');
            redirect('/customers/');
        } catch (PDOException $e) {
            if (db_error_code($e) === 1062) {
                $errors['email'] = 'Клієнт із таким email уже існує.';
            } else {
                error_log('Customer create error: ' . $e->getMessage());
                $errors['form'] = 'Не вдалося додати клієнта.';
            }
        }
    }
}

$pageTitle = 'Новий клієнт';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Новий клієнт</h1>

<div class="card shadow-sm" style="max-width: 600px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="/customers/create.php" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="full_name" class="form-label">Ім’я та прізвище</label>
                <input type="text" id="full_name" name="full_name" class="form-control<?= error_cls($errors, 'full_name') ?>" value="<?= h($old['full_name']) ?>" maxlength="255" autofocus>
                <?= error_msg($errors, 'full_name') ?>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" class="form-control<?= error_cls($errors, 'email') ?>" value="<?= h($old['email']) ?>" maxlength="254">
                <?= error_msg($errors, 'email') ?>
            </div>

            <div class="mb-3">
                <label for="phone" class="form-label">Телефон (необов’язково)</label>
                <input type="text" id="phone" name="phone" class="form-control<?= error_cls($errors, 'phone') ?>" value="<?= h($old['phone']) ?>" maxlength="50" placeholder="+380...">
                <?= error_msg($errors, 'phone') ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Зберегти</button>
                <a href="/customers/" class="btn btn-outline-secondary">Скасувати</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../src/footer.php'; ?>