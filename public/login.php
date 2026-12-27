<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';

ensure_default_users();

if (is_logged_in()) {
    redirect('/');
}

$errors = [];
$login = '';
$next = safe_next_url(is_post() ? post_str('next') : get_str('next'));

if (is_post()) {
    csrf_check();
    $login = post_str('login');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($login === '') {
        $errors['login'] = 'Введіть логін.';
    }
    if ($password === '') {
        $errors['password'] = 'Введіть пароль.';
    }

    if (!$errors) {
        $stmt = db()->prepare(
            'SELECT user_id, login, full_name, password_hash, role
             FROM users
             WHERE login = :login
             LIMIT 1'
        );
        $stmt->execute([':login' => $login]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors['form'] = 'Невірний логін або пароль.';
        } else {
            login_user($user);
            flash('success', 'Ви увійшли як ' . $user['full_name'] . '.');
            redirect($next);
        }
    }
}

$pageTitle = 'Вхід';
require __DIR__ . '/../src/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Вхід у систему</h1>

                <?php if (get_str('logged_out') === '1'): ?>
                    <div class="alert alert-info py-2">Ви вийшли з облікового запису.</div>
                <?php endif; ?>

                <?php if (isset($errors['form'])): ?>
                    <div class="alert alert-danger py-2"><?= h($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="/login.php" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="next" value="<?= h($next) ?>">

                    <div class="mb-3">
                        <label for="login" class="form-label">Логін</label>
                        <input type="text" id="login" name="login" class="form-control<?= error_cls($errors, 'login') ?>" value="<?= h($login) ?>" autocomplete="username" autofocus>
                        <?= error_msg($errors, 'login') ?>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Пароль</label>
                        <input type="password" id="password" name="password" class="form-control<?= error_cls($errors, 'password') ?>" autocomplete="current-password">
                        <?= error_msg($errors, 'password') ?>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Увійти</button>
                </form>

                <p class="text-muted small mt-3 mb-0">
                    Немає облікового запису? <a href="/register.php">Зареєструватися</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../src/footer.php'; ?>