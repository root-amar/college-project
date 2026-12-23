# Fresh Bite

**Fresh Bite** is a PHP 8 and MySQL food delivery web application built with HTML5, CSS3, Vanilla JavaScript, and strict parameterized `mysqli`.

## Current Capabilities (Phase 2)

- **Fresh Bite Catalog & Search**: Browse categories (`public/index.php`), filter and search dishes (`public/menu.php`), and inspect dish details (`public/item-details.php`) powered by MySQLi prepared statements.
- **Session-Based Shopping Cart**: Add items, update quantities (1–20), remove dishes, or clear the cart (`public/cart.php`) with server-authoritative MySQL pricing, availability checks, and CSRF protection.
- **Transactional Checkout**: Collect validated customer delivery details and safe payment selection (`Cash on Delivery` or clearly labeled `Simulated Demo Payment` — never raw card numbers or CVVs) on `public/checkout.php`, persisting `orders` and historical `order_items` price snapshots atomically inside a MySQL transaction with duplicate-submission protection.
- **Protected Order Confirmation**: View itemized confirmation details (`public/order-confirmation.php`) using high-entropy unique order references (`FB-...`) bound to a cryptographic token in the placing browser session.
- **Planned for Later Phases**: Customer registration/login, customer order history, admin menu/order management, and optional restaurant management.

---

## Project Structure

```text
.
├── .github/workflows/ci.yml               # PHP lint, MySQL schema & migration verification, and PHPUnit suite
├── config/database.php                    # Environment-backed MySQLi database configuration
├── database/
│   ├── migrations/
│   │   └── 002_phase2_checkout_orders.sql # Repeatable Phase 2 upgrade migration preserving existing data
│   ├── schema.sql                         # Normalized MySQL 8.0+ / MariaDB 10.4+ schema
│   └── seed.sql                           # Idempotent sample categories and menu items
├── public/
│   ├── assets/
│   │   ├── css/style.css                  # Unified responsive & accessible rose/slate stylesheet
│   │   └── js/app.js                      # Progressive client confirmation helper
│   ├── index.php                          # Fresh Bite landing page & category directory
│   ├── menu.php                           # Dynamic menu listing, filtering, search, and quick add-to-cart
│   ├── item-details.php                   # Dish detail view with quantity selection
│   ├── cart.php                           # Session cart management (add, update, remove, clear)
│   ├── checkout.php                       # Validated transactional checkout
│   └── order-confirmation.php             # Session-authorized order confirmation receipt
├── src/                                   # Bootstrap, Env, Database, Security, Repositories & Services
├── templates/                             # Shared header and footer templates
└── tests/                                 # PHPUnit unit and integration tests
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
   - Fresh install via CLI:
     ```bash
     mysql -u root -p foodhub < database/schema.sql
     mysql -u root -p foodhub < database/seed.sql
     ```
   - Upgrading an existing Phase 1 database without losing data:
     ```bash
     mysql -u root -p foodhub < database/migrations/002_phase2_checkout_orders.sql
     ```
   - Or via **phpMyAdmin**: select the `foodhub` database and import `database/schema.sql` (or the migration script) followed by `database/seed.sql`.

3. Create your local `.env` file from the template:

```bash
cp .env.example .env
```

Update `DB_USER` and `DB_PASS` inside `.env` to match your local MySQL user. Never commit `.env` to version control.

### 3. Run Fresh Bite Locally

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

To run the full MySQL integration and live HTTP end-to-end tests locally against a populated test database:

```bash
RUN_DB_TESTS=1 DB_HOST=127.0.0.1 DB_NAME=foodhub DB_USER=foodhub_app DB_PASS=your_strong_password vendor/bin/phpunit --testdox
```
