<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_admin();

$pdo = db();
$id = get_int('id');
$stmt = $pdo->prepare('SELECT customer_id, full_name, email, phone FROM customers WHERE customer_id = :id');
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    $pageTitle = 'Не знайдено';
    require __DIR__ . '/../../src/header.php';
    echo '<div class="alert alert-warning">Клієнта не знайдено.</div>';
    echo '<a href="/customers/" class="btn btn-secondary btn-sm">До списку клієнтів</a>';
    require __DIR__ . '/../../src/footer.php';
    exit;
}

$errors = [];
$old = [
    'full_name' => (string) $row['full_name'],
    'email' => (string) $row['email'],
    'phone' => (string) ($row['phone'] ?? ''),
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
        $chk = $pdo->prepare('SELECT customer_id FROM customers WHERE email = :email AND customer_id <> :id LIMIT 1');
        $chk->execute([':email' => $old['email'], ':id' => $id]);
        if ($chk->fetch()) {
            $errors['email'] = 'Інший клієнт уже використовує цей email.';
        }
    }

    if (!$errors) {
        try {
            $upd = $pdo->prepare(
                'UPDATE customers
                 SET full_name = :full_name, email = :email, phone = :phone
                 WHERE customer_id = :id'
            );
            $upd->execute([
                ':full_name' => $old['full_name'],
                ':email' => $old['email'],
                ':phone' => $old['phone'] === '' ? null : $old['phone'],
                ':id' => $id,
            ]);
            flash('success', 'Зміни збережено.');
            redirect('/customers/');
        } catch (PDOException $e) {
            if (db_error_code($e) === 1062) {
                $errors['email'] = 'Інший клієнт уже використовує цей email.';
            } else {
                error_log('Customer update error: ' . $e->getMessage());
                $errors['form'] = 'Не вдалося оновити дані клієнта.';
            }
        }
    }
}

$pageTitle = 'Редагування клієнта';
require __DIR__ . '/../../src/header.php';
?>
<h1 class="h3 mb-3">Редагування клієнта #<?= $id ?></h1>

<div class="card shadow-sm" style="max-width: 600px;">
    <div class="card-body">
        <?php if (isset($errors['form'])): ?>
            <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="/customers/edit.php?id=<?= $id ?>" novalidate>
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
                <input type="text" id="phone" name="phone" class="form-control<?= error_cls($errors, 'phone') ?>" value="<?= h($old['phone']) ?>" maxlength="50">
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