<?php
$pageTitle = $pageTitle ?? 'TechShop';
$user = current_user();
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$navActive = static function (string $prefix) use ($uriPath): string {
    return str_starts_with($uriPath, $prefix) ? ' active' : '';
};
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> - TechShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/app.css" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="/">TechShop</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Меню">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <?php if ($user !== null): ?>
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link<?= $navActive('/categories') ?>" href="/categories/">Категорії</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/products') ?>" href="/products/">Товари</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/customers') ?>" href="/customers/">Клієнти</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/orders') ?>" href="/orders/">Замовлення</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/order_items') ?>" href="/order_items/">Позиції</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/reports') ?>" href="/reports/">Звіти</a></li>
                </ul>
                <div class="d-flex align-items-center gap-2 text-light">
                    <span class="small">
                        <?= h($user['full_name']) ?>
                        <span class="badge <?= is_admin() ? 'bg-warning text-dark' : 'bg-secondary' ?> ms-1">
                            <?= is_admin() ? 'адмін' : 'перегляд' ?>
                        </span>
                    </span>
                    <form method="post" action="/logout.php" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Вийти</button>
                    </form>
                </div>
            <?php else: ?>
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link<?= $navActive('/login.php') ?>" href="/login.php">Вхід</a></li>
                    <li class="nav-item"><a class="nav-link<?= $navActive('/register.php') ?>" href="/register.php">Реєстрація</a></li>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</nav>
<main class="container py-4 flex-grow-1">
<?php foreach (get_flashes() as $f): ?>
    <div class="alert alert-<?= h($f['type']) ?> alert-dismissible fade show" role="alert">
        <?= h($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрити"></button>
    </div>
<?php endforeach; ?>