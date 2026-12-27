<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';

ensure_default_users();

$pdo = db();
$counts = [
    'categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
    'products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'customers' => (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
    'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'order_items' => (int) $pdo->query('SELECT COUNT(*) FROM order_items')->fetchColumn(),
];

$user = current_user();
$pageTitle = 'Головна';
require __DIR__ . '/../src/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Магазин електроніки TechShop</h1>
        <p class="text-muted mb-0">Система керування каталогом, клієнтами, замовленнями та звітами.</p>
    </div>
    <?php if ($user !== null): ?>
        <span class="badge <?= is_admin() ? 'bg-warning text-dark' : 'bg-secondary' ?> fs-6">
            <?= is_admin() ? 'Режим адміністратора (повний доступ)' : 'Режим перегляду' ?>
        </span>
    <?php endif; ?>
</div>

<?php if ($user === null): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-body p-4">
            <h2 class="h5 mb-2">Вхід до системи</h2>
            <p class="text-muted mb-3">
                У базі зараз <?= $counts['categories'] ?> категорій, <?= $counts['products'] ?> товарів і <?= $counts['orders'] ?> замовлень.
                Щоб переглядати розділи й звіти, увійдіть або створіть обліковий запис.
            </p>
            <div class="d-flex gap-2">
                <a href="/login.php" class="btn btn-primary">Увійти</a>
                <a href="/register.php" class="btn btn-outline-secondary">Реєстрація</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Категорії</h2>
                    <p class="text-muted small flex-grow-1">Розділи каталогу товарів (зараз: <?= $counts['categories'] ?>).</p>
                    <a href="/categories/" class="btn btn-outline-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Товари</h2>
                    <p class="text-muted small flex-grow-1">Ціни, залишки на складі, пошук і перегляд по сторінках (зараз: <?= $counts['products'] ?>).</p>
                    <a href="/products/" class="btn btn-outline-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Клієнти</h2>
                    <p class="text-muted small flex-grow-1">Контактні дані покупців з унікальним email (зараз: <?= $counts['customers'] ?>).</p>
                    <a href="/customers/" class="btn btn-outline-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Замовлення</h2>
                    <p class="text-muted small flex-grow-1">Оформлення замовлень у транзакції зі списанням зі складу (зараз: <?= $counts['orders'] ?>).</p>
                    <a href="/orders/" class="btn btn-outline-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Позиції замовлень</h2>
                    <p class="text-muted small flex-grow-1">Склад замовлень із фіксацією ціни на момент продажу (зараз: <?= $counts['order_items'] ?>).</p>
                    <a href="/order_items/" class="btn btn-outline-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-primary">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5">Звіти й аналітика</h2>
                    <p class="text-muted small flex-grow-1">Аналітичні SQL-запити з фільтром за датами та категоріями.</p>
                    <a href="/reports/" class="btn btn-primary btn-sm align-self-start">Відкрити</a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../src/footer.php'; ?>