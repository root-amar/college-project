# Fresh Bite

**Fresh Bite** is a local-first PHP 8 and MySQL food delivery web application built with HTML5, CSS3, Vanilla JavaScript, and strict parameterized `mysqli`.

## Current Capabilities (Phase 3)

- **Fresh Bite Catalog & Guest Cart**: Guests can browse categories (`public/index.php`), search and filter dishes (`public/menu.php`), view dish details (`public/item-details.php`), and manage a session-based shopping cart (`public/cart.php`) without logging in.
- **Customer Registration & Authentication**: Register (`public/register.php`), sign in (`public/login.php`), and sign out securely via CSRF-protected POST (`public/logout.php`) using `password_hash()`, `password_verify()`, and session ID regeneration (`session_regenerate_id(true)`).
- **Checkout Authentication & Guest Cart Preservation**: Proceeding to `public/checkout.php` redirects unauthenticated visitors to `login.php?redirect=checkout.php`, preserves their guest cart during login or registration, returns them to checkout, revalidates availability and server-side prices via `OrderService`, and links new orders to their customer account. Supported payment methods remain `Cash on Delivery` and clearly labeled `Simulated Demo Payment` (no card numbers or CVVs are ever collected).
- **Customer Profile & Order History**: Signed-in customers can view/update their name and phone number or change their password (`public/account.php`), browse their order history (`public/orders.php`), and view itemized order details (`public/order-details.php`) with strict ownership/IDOR checks while keeping existing guest orders isolated and guest confirmation links backward-compatible.
- **Planned for Later Phases**: Admin dashboard/authentication and optional vendor/restaurant management.

---

## Project Structure

```text
.
├── .github/workflows/ci.yml                # PHP lint, MySQL schema & migration verification, and PHPUnit suite
├── config/database.php                     # Environment-backed MySQLi database configuration
├── database/
│   ├── migrations/
│   │   ├── 002_phase2_checkout_orders.sql  # Repeatable Phase 2 order migration
│   │   └── 003_customer_accounts.sql       # Repeatable Phase 3 customers table & orders.customer_id FK
│   ├── schema.sql                          # Normalized MySQL 8.0+ / MariaDB 10.4+ schema
│   └── seed.sql                            # Idempotent sample categories and menu items
├── public/
│   ├── assets/
│   │   ├── css/style.css                   # Unified responsive & accessible rose/slate stylesheet
│   │   └── js/app.js                       # Progressive client confirmation helper
│   ├── index.php                           # Landing page & category directory
│   ├── menu.php                            # Dynamic menu listing, filtering, search, and add-to-cart
│   ├── item-details.php                    # Dish detail view with quantity selection
│   ├── cart.php                            # Session cart management (add, update, remove, clear)
│   ├── login.php                           # Customer sign-in
│   ├── register.php                        # Customer registration
│   ├── logout.php                          # CSRF-protected POST logout
│   ├── account.php                         # Customer profile & password management
│   ├── checkout.php                        # Authenticated transactional checkout
│   ├── order-confirmation.php              # Session-authorized order confirmation receipt
│   ├── orders.php                          # Authenticated customer order history
│   └── order-details.php                   # Authenticated customer order detail view (IDOR-protected)
├── src/                                    # Bootstrap, Env, Database, Security, Validators & Services
├── templates/                              # Shared header and footer templates
└── tests/                                  # PHPUnit unit and integration tests
```

---

## Local Developer Setup

This repository runs completely locally using PHP + MySQL/MariaDB (or XAMPP) with no external cloud hosting required.

### 1. Prerequisites

- **PHP 8.2+** with the `mysqli` extension enabled (included with modern **XAMPP**)
- **MySQL 8.0+** or **MariaDB 10.4+**
- **Composer** (required only for installing/running PHPUnit tests locally)

### 2. Clone & Configure Local Database

1. Clone the repository and enter the project folder:

```bash
git clone https://github.com/root-amar/college-project.git
cd college-project
```

2. Create the database and a dedicated least-privilege MySQL user:

```sql
CREATE DATABASE IF NOT EXISTS foodhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'foodhub_app'@'localhost' IDENTIFIED BY 'your_strong_password';
GRANT SELECT, INSERT, UPDATE, DELETE ON foodhub.* TO 'foodhub_app'@'localhost';
FLUSH PRIVILEGES;
```

3. Import the schema and seed data:
   - **Fresh local install**:
     ```bash
     mysql -u root -p foodhub < database/schema.sql
     mysql -u root -p foodhub < database/seed.sql
     ```
   - **Upgrading an existing Phase 1/2 database (safe to rerun, preserves guest orders)**:
     ```bash
     mysql -u root -p foodhub < database/migrations/002_phase2_checkout_orders.sql
     mysql -u root -p foodhub < database/migrations/003_customer_accounts.sql
     ```
   - Or via **phpMyAdmin**: select the `foodhub` database and import `database/schema.sql` (or migrations) followed by `database/seed.sql`.

4. Configure your untracked local environment file:

```bash
cp .env.example .env
```

Update `DB_USER` (`foodhub_app`) and `DB_PASS` inside `.env` to match your MySQL user. Never commit `.env`.

### 3. Run Fresh Bite Locally

- **Option A — PHP built-in server (fastest for local development)**:
  ```bash
  php -S 127.0.0.1:8000 -t public
  ```
  Open `http://127.0.0.1:8000/`.

- **Option B — XAMPP Apache**:
  Place the folder in `C:\xampp\htdocs\college-project` (ensure `mod_rewrite` and `AllowOverride All` are enabled) and open `http://localhost/college-project/`.

---

## Testing & Verification

Install dev dependencies and run syntax checks and unit/smoke tests locally:

```bash
composer install
composer lint
composer test
```

Run the full MySQL integration and live HTTP end-to-end test suite locally against your populated MySQL database:

```bash
RUN_DB_TESTS=1 DB_HOST=127.0.0.1 DB_NAME=foodhub DB_USER=foodhub_app DB_PASS=your_strong_password vendor/bin/phpunit --testdox
```
