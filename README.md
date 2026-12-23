# FoodHub

A PHP and MySQL food delivery web application built with HTML5, CSS3, and strict parameterized `mysqli`.

## Current Status (Phase 1)

Phase 1 delivers the security foundation, unified accessible UI, normalized MySQL schema, dynamic catalog browsing, and automated CI checks:

- **Webroot separation & security core**: Public entry points live under `public/`, while configuration (`config/`), PHP classes (`src/`), layout partials (`templates/`), SQL scripts (`database/`), and tests (`tests/`) sit outside the web root with Apache `.htaccess` deny rules.
- **Unified responsive UI**: Shared templates and a consistent rose/slate theme in `public/assets/css/style.css`, keyboard focus indicators, bound form labels, and semantic landmarks.
- **Dynamic menu catalog**: `public/index.php`, `public/menu.php` (with category filtering and search), and `public/item-details.php` read live data from MySQL using prepared statements and UTF-8 HTML output escaping.
- **Planned for Phase 2**: Session shopping cart, transactional checkout order creation, customer authentication, order history, and admin menu/order management. Checkout currently displays a safe non-card payment method placeholder (`Cash on Delivery`) and does not accept raw card numbers.

---

## Project Structure

```text
.
├── .github/workflows/ci.yml   # Automated PHP lint, MySQL schema load, and PHPUnit suite
├── config/database.php        # Environment-backed database configuration
├── database/
│   ├── schema.sql             # Normalized MySQL 8.0+ / MariaDB 10.4+ schema
│   └── seed.sql               # Idempotent sample categories and menu items
├── public/
│   ├── assets/css/style.css   # Unified responsive & accessible stylesheet
│   ├── index.php              # Landing page & category directory
│   ├── menu.php               # Dynamic menu listing, category filter, and search
│   ├── item-details.php       # Dynamic dish detail view (404 on invalid IDs)
│   └── checkout.php           # Safe checkout layout (order submission in Phase 2)
├── src/                       # Bootstrap, Env loader, Database, Security, MenuRepository
├── templates/                 # Shared header and footer templates
└── tests/                     # PHPUnit unit and integration tests
```

---

## Local Setup

### 1. Prerequisites

- **PHP 8.2+** with the `mysqli` extension enabled (included with modern **XAMPP**)
- **MySQL 8.0+** or **MariaDB 10.4+**
- **Composer** (optional; required only if running PHPUnit tests locally)

### 2. Configure Database & Least-Privilege User

1. Create the database and a dedicated non-root application user in MySQL / phpMyAdmin:

```sql
CREATE DATABASE IF NOT EXISTS foodhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'foodhub_app'@'localhost' IDENTIFIED BY 'your_strong_password';
GRANT SELECT, INSERT, UPDATE, DELETE ON foodhub.* TO 'foodhub_app'@'localhost';
FLUSH PRIVILEGES;
```

2. Import the schema and seed data into `foodhub`:
   - Via CLI:
     ```bash
     mysql -u root -p foodhub < database/schema.sql
     mysql -u root -p foodhub < database/seed.sql
     ```
   - Or via **phpMyAdmin**: select the `foodhub` database, then import `database/schema.sql` followed by `database/seed.sql`.

3. Create your local environment file from the template:

```bash
cp .env.example .env
```

Update `DB_USER` and `DB_PASS` inside `.env` to match your local MySQL user. Never commit `.env` to version control.

### 3. Run the Application

- **Option A — PHP built-in server (recommended for development)**:
  ```bash
  php -S 127.0.0.1:8000 -t public
  ```
  Open `http://127.0.0.1:8000/`.

- **Option B — XAMPP Apache**:
  Place the project directory inside `C:\xampp\htdocs\college-project` (ensure Apache `mod_rewrite` and `.htaccess` `AllowOverride All` are enabled) and open `http://localhost/college-project/`.

---

## Testing & Verification

Install dev dependencies with Composer and run linting and tests:

```bash
composer install
composer lint
composer test
```

To run the full MySQL integration and live HTTP smoke tests locally against a test database:

```bash
RUN_DB_TESTS=1 DB_HOST=127.0.0.1 DB_NAME=foodhub DB_USER=foodhub_app DB_PASS=your_strong_password vendor/bin/phpunit --testdox
```
