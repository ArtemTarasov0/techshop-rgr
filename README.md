# TechShop

РГР з дисципліни «Організація баз даних» - вебзастосунок інтернет-магазину електроніки на PHP, MySQL і Docker.
Виконав: Артьом Тарасов, група КІ-251.

Стек: PHP 8.3 (PDO), MySQL 8.4, Bootstrap 5.3.3, Docker Compose, Bash.

## Що є в проєкті

- CRUD для `categories`, `products`, `customers`, `orders` і `order_items` із серверною валідацією, перевіркою дублікатів (email, логін, назви категорій), перерахунком залишків у транзакціях і забороною видаляти останню позицію в замовленні.
- Сторінка звітів (`public/reports/index.php`): фільтри за періодом і категорією, 4 підсумкові показники (без скасованих замовлень) і 6 таблиць (виручка за категоріями, топ-10 товарів, топ-10 клієнтів, замовлення за статусами, продажі за місяцями, товари з залишком до 10 шт.).
- Базовий захист: prepared statements у PDO, екранування виводу (XSS), CSRF-токени, CSP без інлайн-стилів (стилі винесені в `public/assets/app.css`, смужки на сторінці звітів зроблені через SVG) та окремі користувачі БД (`techshop_app` без прав на зміну схеми і `backup_user` для дампів).

## Реалізовані покращення

1. **Авторизація і ролі:** вхід, реєстрація та вихід (`login.php`, `register.php`, `logout.php`). Користувач `admin` має повний доступ до редагування, `viewer` може лише переглядати дані.
2. **Експорт у CSV (`public/reports/export.php`):** вивантаження будь-якої аналітичної таблиці у UTF-8 з BOM і роздільником `;` для Excel, із захистом від formula injection.
3. **Резервне копіювання (`scripts/`):** `backup.sh` робить дамп під користувачем `backup_user` через `mysqldump --single-transaction` (пароль передається через `MYSQL_PWD`), архівує в `.sql.gz`, перевіряє через `gzip -t`, рахує `SHA-256`, пише лог у `backups/backup.log` і чистить файли, старші за 14 днів. `verify_backup.sh` перевіряє хеш і архів, відновлює копію в тимчасову БД `techshop_verify`, звіряє `COUNT(*)` по таблицях із робочою БД і потім видаляє тимчасову БД.

## База даних

Схема (`db/init/01_schema.sql`) складається з 6 таблиць (InnoDB, `utf8mb4`):

- `categories` (`category_id`, `name`) - 1:N з `products`.
- `products` (`product_id`, `category_id`, `name`, `price`, `stock_quantity`) - `price > 0`, `stock_quantity >= 0`.
- `customers` (`customer_id`, `full_name`, `email`, `phone`) - 1:N з `orders`, унікальний `email`.
- `orders` (`order_id`, `customer_id`, `order_date`, `status`) - `order_date` має тип `TIMESTAMP`, індекси на `status` і `order_date`.
- `order_items` (`order_id`, `product_id`, `quantity`, `unit_price`) - зв'язок M:N, складений ключ `(order_id, product_id)`.
- `users` (`user_id`, `login`, `full_name`, `email`, `password_hash`, `role`, `created_at`) - ролі `admin` і `viewer`.

## Структура проєкту

- `db/init/` - SQL-схема, тестові дані та скрипт створення користувачів БД (`techshop_app`, `backup_user`).
- `docker/` - `php.ini`.
- `public/` - сторінки сайту, CRUD-модулі, вхід/реєстрація, `assets/app.css`, `reports/` (`index.php`, `export.php`).
- `src/` - підключення до БД, авторизація, шапка/підвал, допоміжні функції.
- `scripts/` - `backup.sh` і `verify_backup.sh`.
- `docs/images/` - скріншоти роботи.
- `backups/` - папка для дампів (у `.gitignore`).

## Запуск

1. Скопіювати змінні середовища:
   ```powershell
   Copy-Item .env.example .env
   ```
   У Linux/macOS/Bash:
   ```bash
   cp .env.example .env
   ```

2. Підняти контейнери (схема, дані й користувачі БД створюються автоматично при першому старті):
   ```powershell
   docker compose up -d --build
   docker compose ps
   ```

3. Відкрити `http://localhost:8080`.

   Облікові записи за замовчуванням із `.env.example` (створюються при першому відкритті сайту; перед першим запуском їх можна змінити у `.env`):
   - `admin` / `Admin_2026!` - повний доступ
   - `viewer` / `Viewer_2026!` - лише перегляд

4. Зупинити без втрати даних:
   ```powershell
   docker compose stop
   ```

## Бекапи

Запуск вручну з PowerShell через Git Bash:

```powershell
& "C:\Program Files\Git\bin\bash.exe" scripts/backup.sh
& "C:\Program Files\Git\bin\bash.exe" scripts/verify_backup.sh
```

Для автозапуску підійде Task Scheduler у Windows (програма `C:\Program Files\Git\bin\bash.exe`, аргументи `scripts/backup.sh`, Start in - папка проєкту) або `cron` у Linux/WSL.

## Скріншоти

Обмеження прав `techshop_app` (помилка 1142):
![Обмеження прав](docs/images/01-grants-1142.png)

Вхід і реєстрація:
![Вхід і реєстрація](docs/images/02-login-register.png)

Режим `viewer`:
![Режим viewer](docs/images/03-viewer-mode.png)

Звіти (фільтр `10.12.2026 - 31.12.2026`):
![Звіти](docs/images/04-reports.png)

Бекап і перевірка відновлення:
![Бекап і перевірка](docs/images/05-backup-verify.png)
