# TechShop - вебзастосунок інтернет-магазину електроніки

Розрахунково-графічна робота (РГР) з дисципліни «Організація баз даних».  
Виконав: **Артьом Тарасов**, група **КІ-251**.

## Технології

- **Backend:** PHP 8.3 (процедурний стиль, PDO)
- **СУБД:** MySQL 8.4
- **Інтерфейс:** Bootstrap 5.3.3
- **Середовище:** Docker, Docker Compose
- **Автоматизація:** Bash-скрипти (`mysqldump`, `gzip`, `sha256sum`)

## Що реалізовано

- **CRUD-модулі** (`categories`, `products`, `customers`, `orders`, `order_items`) із серверною валідацією, контролем складських залишків у транзакціях та забороною видалення останньої позиції в замовленні.
- **Автентифікація і ролі:** реєстрація та вхід; роль `admin` має повний доступ до редагування, `viewer` працює в режимі лише для читання.
- **Безпека:** підготовлені запити PDO (захист від SQL-ін'єкцій), екранування виводу (XSS), CSRF-токени, сувора політика CSP без інлайн-стилів (прогрес-бари на сторінці звітів побудовані через SVG) та окремий користувач БД `techshop_app` із мінімально необхідними привілеями.
- **Звіти й аналітика** (`public/reports/`): фільтр за періодом і категорією, 4 підсумкові показники (без скасованих замовлень), 6 аналітичних таблиць (виручка за категоріями, топ-10 товарів, топ-10 клієнтів, замовлення за статусами, помісячна динаміка продажів, товари з малим залишком до 10 шт. включно).
- **Експорт у CSV** (`public/reports/export.php`): вивантаження будь-якого звіту у UTF-8 з BOM і роздільником `;` для Excel, із захистом від formula injection.
- **Резервне копіювання і перевірка відновлення** (`scripts/`):
  - `backup.sh` - знімає консистентний дамп (`--single-transaction --routines --triggers --events --set-gtid-purged=OFF`), стискає у `.sql.gz`, перевіряє цілісність `gzip -t`, записує контрольну суму `SHA-256`, веде `backup.log` і видаляє файли, старші за 14 днів;
  - `verify_backup.sh` - перевіряє `SHA-256` і `gzip`, відновлює дамп у тимчасову БД `techshop_verify`, звіряє `COUNT(*)` по всіх таблицях із робочою БД та завжди видаляє тимчасову БД після завершення.

## Структура проєкту

```text
techshop-rgr/
├── public/
│   ├── categories/
│   ├── customers/
│   ├── order_items/
│   ├── orders/
│   ├── products/
│   └── reports/
│       ├── index.php
│       └── export.php
├── src/
├── scripts/
│   ├── backup.sh
│   └── verify_backup.sh
├── docs/images/
├── backups/            # створюється скриптами, ігнорується Git
├── docker-compose.yml
├── .gitattributes
├── .gitignore
└── README.md
```

## База даних

Початковий стан таблиць після перевірки відновлення:

| Таблиця | Кількість записів |
| --- | ---: |
| `categories` | 10 |
| `products` | 12 |
| `customers` | 10 |
| `orders` | 10 |
| `order_items` | 11 |
| `users` | 2 |

## Запуск проєкту

1. Переконайтеся, що налаштований файл `.env` і запущений Docker Desktop.
2. У корені проєкту запустіть контейнери:
   ```powershell
   docker compose up -d
   docker compose ps
   ```
3. Відкрийте в браузері `http://localhost:8080`.
4. Щоб зупинити роботу без видалення даних БД:
   ```powershell
   docker compose stop
   ```
   *(Не використовуйте `docker compose down -v`, якщо потрібно зберегти volume із базою.)*

## Резервне копіювання

Ручний запуск із PowerShell через Git Bash:

```powershell
& "C:\Program Files\Git\bin\bash.exe" scripts/backup.sh
& "C:\Program Files\Git\bin\bash.exe" scripts/verify_backup.sh
```

Для автоматичного запуску за розкладом:

- **Windows (Планувальник завдань / Task Scheduler):** щоденна задача, програма `C:\Program Files\Git\bin\bash.exe`, аргументи `scripts/backup.sh`, робоча папка (Start in) - шлях до `techshop-rgr`.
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