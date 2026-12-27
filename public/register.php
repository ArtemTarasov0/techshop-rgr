<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';

ensure_default_users();

if (is_logged_in()) {
    redirect('/');
}

$errors = [];
$old = [
    'login' => '',
    'full_name' => '',
    'email' => '',
];

if (is_post()) {
    csrf_check();
    $old['login'] = post_str('login');
    $old['full_name'] = post_str('full_name');
    $old['email'] = post_str('email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $passwordConfirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

    if (!v_login($old['login'])) {
        $errors['login'] = 'Від 3 до 50 символів: латинські літери, цифри, _, ., -.';
    }
    if ($old['full_name'] === '' || mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 255) {
        $errors['full_name'] = 'Введіть ім’я та прізвище (від 2 до 255 символів).';
    }
    if (!v_email($old['email'])) {
        $errors['email'] = 'Введіть коректний email.';
    }
    if (mb_strlen($password) < 8 || mb_strlen($password) > 128) {
        $errors['password'] = 'Пароль має містити від 8 до 128 символів.';
    }
    if ($passwordConfirm !== $password) {
        $errors['password_confirm'] = 'Паролі не збігаються.';
    }

    if (!$errors) {
        $pdo = db();

        $check = $pdo->prepare('SELECT login, email FROM users WHERE login = :login OR email = :email');
        $check->execute([':login' => $old['login'], ':email' => $old['email']]);
        foreach ($check->fetchAll() as $row) {
            if (mb_strtolower($row['login']) === mb_strtolower($old['login'])) {
                $errors['login'] = 'Такий логін уже зайнятий.';
            }
            if (mb_strtolower($row['email']) === mb_strtolower($old['email'])) {
                $errors['email'] = 'Користувач із таким email уже існує.';
            }
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (login, full_name, email, password_hash, role)
                 VALUES (:login, :full_name, :email, :password_hash, :role)'
            );
            $stmt->execute([
                ':login' => $old['login'],
                ':full_name' => $old['full_name'],
                ':email' => $old['email'],
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => 'viewer',
            ]);
            flash('success', 'Реєстрацію виконано. Тепер можна увійти.');
            redirect('/login.php');
        } catch (PDOException $e) {
            if (db_error_code($e) === 1062) {
                $errors['form'] = 'Логін або email уже використовуються.';
            } else {
                error_log('Register error: ' . $e->getMessage());
                $errors['form'] = 'Не вдалося створити обліковий запис.';
            }
        }
    }
}

$pageTitle = 'Реєстрація';
require __DIR__ . '/../src/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-2">Реєстрація</h1>
                <p class="text-muted small mb-3">Нові облікові записи отримують права перегляду каталогу, замовлень і звітів.</p>

                <?php if (isset($errors['form'])): ?>
                    <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="/register.php" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="login" class="form-label">Логін</label>
                        <input type="text" id="login" name="login" class="form-control<?= error_cls($errors, 'login') ?>" value="<?= h($old['login']) ?>" autocomplete="username">
                        <?= error_msg($errors, 'login') ?>
                    </div>

                    <div class="mb-3">
                        <label for="full_name" class="form-label">Ім’я та прізвище</label>
                        <input type="text" id="full_name" name="full_name" class="form-control<?= error_cls($errors, 'full_name') ?>" value="<?= h($old['full_name']) ?>" autocomplete="name">
                        <?= error_msg($errors, 'full_name') ?>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email" class="form-control<?= error_cls($errors, 'email') ?>" value="<?= h($old['email']) ?>" autocomplete="email">
                        <?= error_msg($errors, 'email') ?>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Пароль</label>
                        <input type="password" id="password" name="password" class="form-control<?= error_cls($errors, 'password') ?>" autocomplete="new-password">
                        <?= error_msg($errors, 'password') ?>
                    </div>

                    <div class="mb-3">
                        <label for="password_confirm" class="form-label">Повторіть пароль</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-control<?= error_cls($errors, 'password_confirm') ?>" autocomplete="new-password">
                        <?= error_msg($errors, 'password_confirm') ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Створити акаунт</button>
                </form>

                <p class="text-muted small mt-3 mb-0">
                    Уже є акаунт? <a href="/login.php">Увійти</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../src/footer.php'; ?>