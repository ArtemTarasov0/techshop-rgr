# TechShop - вебзастосунок інтернет-магазину електроніки

Розрахунково-графічна робота (РГР) з дисципліни «Організація баз даних».  
Виконав: **Артьом Тарасов**, група **КІ-251**.

## Технології

- **Backend:** PHP 8.3 (процедурний стиль, PDO)
- **СУБД:** MySQL 8.4
- **Інтерфейс:** Bootstrap 5.3.3
- **Середовище:** Docker, Docker Compose
- **Скрипти:** Bash (`mysqldump`, `gzip`, `sha256sum`)

## Базовий функціонал

- **CRUD-модулі** (`categories`, `products`, `customers`, `orders`, `order_items`) із серверною валідацією, контролем залишків на складі в транзакціях і забороною видалення останньої позиції в замовленні.
- **Звіти й аналітика** (`public/reports/`): фільтр за датами та категорією, 4 підсумкові картки (без скасованих замовлень) і 6 таблиць: виручка за категоріями, топ-10 товарів, топ-10 клієнтів, замовлення за статусами, помісячна динаміка продажів і товари з малим залишком (до 10 шт. включно).
- **Безпека:** підготовлені запити PDO (захист від SQL-ін'єкцій), екранування виводу (XSS), CSRF-токени, суворий CSP без інлайн-стилів (смужки на сторінці звітів зроблені через SVG) та окремий користувач БД `techshop_app` з обмеженими правами.

## Реалізовані покращення

1. **Автентифікація і ролі користувачів:** реєстрація (`register.php`), вхід (`login.php`) і вихід (`logout.php`). Роль `admin` має повний доступ до змін, `viewer` працює лише в режимі перегляду.
2. **Експорт звітів у CSV (`public/reports/export.php`):** вивантаження будь-якої таблиці у UTF-8 з BOM і роздільником `;` для Excel із захистом від formula injection.
3. **Автоматизоване резервне копіювання і перевірка відновлення (`scripts/`):**
   - `backup.sh` - знімає консистентний дамп (`--single-transaction --routines --triggers --events --set-gtid-purged=OFF`), стискає у `.sql.gz`, перевіряє архів через `gzip -t`, рахує `SHA-256`, пише лог у `backups/backup.log` і видаляє файли, старші за 14 днів;
   - `verify_backup.sh` - перевіряє `SHA-256` і `gzip`, відновлює дамп у тимчасову БД `techshop_verify`, звіряє `COUNT(*)` по всіх таблицях із робочою БД і після завершення видаляє тимчасову БД.

## ER-діаграма

```mermaid
erDiagram
    categories ||--o{ products : "has"
    customers ||--o{ orders : "places"
    orders ||--|{ order_items : "contains"
    products ||--o{ order_items : "listed_in"

    categories {
        int category_id PK
        varchar name
    }
    products {
        int product_id PK
        int category_id FK
        varchar name
        decimal price
        int stock_quantity
    }
    customers {
        int customer_id PK
        varchar full_name
        varchar email UK
        varchar phone
    }
    orders {
        int order_id PK
        int customer_id FK
        timestamp order_date
        varchar status
    }
    order_items {
        int order_id PK, FK
        int product_id PK, FK
        int quantity
        decimal unit_price
    }
    users {
        int user_id PK
        varchar login UK
        varchar full_name
        varchar email UK
        varchar password_hash
        varchar role
        timestamp created_at
    }
```

## Початковий стан таблиць

| Таблиця | Кількість записів |
| --- | ---: |
| `categories` | 10 |
| `products` | 12 |
| `customers` | 10 |
| `orders` | 10 |
| `order_items` | 11 |
| `users` | 2 |

## Структура проєкту

```text
techshop-rgr/
├── db/
│   └── init/
│       ├── 01_schema.sql
│       ├── 02_data.sql
│       └── 03_app_user.sh
├── docker/
│   └── php.ini
├── docs/
│   └── images/
│       ├── 01-grants-1142.png
│       ├── 02-login-register.png
│       ├── 03-viewer-mode.png
│       ├── 04-reports.png
│       └── 05-backup-verify.png
├── public/
│   ├── categories/        # index.php, create.php, edit.php, delete.php
│   ├── customers/         # index.php, create.php, edit.php, delete.php
│   ├── order_items/       # index.php, create.php, edit.php, delete.php
│   ├── orders/            # index.php, create.php, edit.php, delete.php
│   ├── products/          # index.php, create.php, edit.php, delete.php
│   ├── reports/
│   │   ├── index.php
│   │   └── export.php
│   ├── index.php
│   ├── login.php
│   ├── logout.php
│   └── register.php
├── scripts/
│   ├── backup.sh
│   └── verify_backup.sh
├── src/
│   ├── auth.php
│   ├── db.php
│   ├── footer.php
│   ├── header.php
│   └── helpers.php
├── backups/               # створюється скриптами, ігнорується Git
├── .env.example
├── .gitattributes
├── .gitignore
├── Dockerfile
├── docker-compose.yml
└── README.md
```

## Запуск проєкту

1. Переконайтеся, що запущений Docker Desktop.
2. Скопіюйте файл змінних середовища (за потреби змініть паролі):
   ```powershell
   Copy-Item .env.example .env
   ```
   *(У bash або Linux: `cp .env.example .env`.)*  
   Дані для входу тестових користувачів (`admin` і `viewer`) задаються в `.env` через змінні `ADMIN_LOGIN`, `ADMIN_PASS`, `VIEWER_LOGIN` і `VIEWER_PASS`.
3. Запустіть контейнери (під час першого старту MySQL автоматично виконає скрипти з `db/init/`):
   ```powershell
   docker compose up -d
   docker compose ps
   ```
4. Відкрийте `http://localhost:8080`.
5. Для зупинки без видалення бази даних:
   ```powershell
   docker compose stop
   ```
   *(Не додавайте прапорець `-v` до `docker compose down`, якщо потрібно зберегти дані.)*

## Резервне копіювання

Ручний запуск із PowerShell через Git Bash:

```powershell
& "C:\Program Files\Git\bin\bash.exe" scripts/backup.sh
& "C:\Program Files\Git\bin\bash.exe" scripts/verify_backup.sh
```

Для запуску за розкладом:

- **Windows (Task Scheduler):** щоденна задача, програма `C:\Program Files\Git\bin\bash.exe`, аргументи `scripts/backup.sh`, робоча папка (Start in) - шлях до `techshop-rgr`.
- **Linux / WSL (`cron`):**
  ```cron
  0 3 * * * cd /path/to/techshop-rgr && /usr/bin/bash scripts/backup.sh
  ```

## Скріншоти

### Обмеження прав користувача БД (помилка 1142)
![Обмеження прав користувача БД](docs/images/01-grants-1142.png)

### Вхід і реєстрація
![Вхід і реєстрація](docs/images/02-login-register.png)

### Режим перегляду (`viewer`)
![Режим перегляду](docs/images/03-viewer-mode.png)

### Звіти й аналітика (фільтр `10.12.2026 - 31.12.2026`)
![Звіти й аналітика](docs/images/04-reports.png)

### Створення та перевірка резервної копії
![Перевірка резервної копії](docs/images/05-backup-verify.png)