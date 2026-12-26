# FoodOrder — Online Food Ordering Website

FoodOrder is a PHP and MySQL web application for browsing a restaurant menu, searching and filtering dishes, managing a shopping cart, registering with OTP verification, and handling customer orders through an admin panel.

> **Project status: in active development.** Menu browsing, advanced filtering, mobile-responsive cards, cart management, OTP signup flow, and admin order management are implemented. The cart-to-checkout step currently has a known session-key mismatch (`$_SESSION['cart_map']` vs `$_SESSION['cart']`), and the base database schema file is not included yet.

## Features

### Customer Side
- **Home Page (`index.php`):** Hero search bar, category cards with food thumbnails, featured popular picks, and quick ordering overview.
- **Interactive Menu & Filtering (`foods.php`):**
  - Sticky search bar with rotating dish placeholders and clear button.
  - Quick-filter chips (`Filter`, `Sort by`, `Filter by`, `Rating`, `Price range`, `Categories`) that jump directly to the matching section.
  - **Responsive split-pane filter sheet** (centered modal on desktop, slide-up bottom sheet on mobile) with a left navigation rail and ScrollSpy right pane.
  - Sort by Recommended, Popularity *(auto-enabled when `order_items` is present)*, Highest Rated *(optional column)*, Price: Low to High, and Price: High to Low.
  - Filter by Discounts *(optional column)*, Items with Photos only, Rating (`Above 4.5` / `Above 4`), Price Range (`Under ৳150`, `৳150 – ৳300`, `৳301 – ৳500`, `Above ৳500`), and multi-select Categories with circular thumbnails.
  - Live `Show X items` button inside the filter sheet and removable active filter tags above the menu.
- **Mobile-Responsive Food Cards (`site_lib.php`):** 2-column compact grid on small screens with stacked quantity controls and clean `+ Add` buttons.
- **Shopping Cart (`cart.php`, `cart_api.php`):** Add items, update quantities, and remove dishes dynamically using Fetch API (no full page reload).
- **Accounts & OTP Verification (`register.php`, `login.php`, `verify.php`, `otp_lib.php`):** Registration with email and phone OTP verification flow. SMTP credentials in the committed version use placeholders, and SMS test-log file writing is commented out.
- **Checkout & Orders (`checkout.php`, `my_orders.php`, `order_success.php`):** Order form with validation, Cash on Delivery flow, SSLCommerz sandbox scaffolding, and customer order history.
- **Contact Page (`contact.php`):** Saves customer messages to the `contact_messages` table.

### Admin Panel (`admin/`)
- View, search (by name, phone, or order ID), and filter customer orders by status (`admin/orders.php`).
- Update order status: `Pending` → `Preparing` → `Out for Delivery` → `Delivered` (or `Cancelled`) (`admin/order.php`).
- Automatically marks Cash on Delivery orders as `Paid` when set to `Delivered`.
- CSRF token protection on status-change actions (`admin/admin_lib.php`).

## Tech Stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3 (`Poppins`, Font Awesome 6.5), Vanilla JavaScript (Fetch API) |
| Backend | PHP (PDO prepared statements; a few legacy pages still use `mysqli`) |
| Database | MySQL / MariaDB (XAMPP) |

## Project Structure

```text
FoodOrder/
├── index.php             Home page
├── foods.php             Menu page with split-pane filter sheet
├── site_lib.php          Shared layout, food cards, responsive CSS, and cart helpers
├── cart.php              Shopping cart UI
├── cart_api.php          JSON endpoint for cart updates
├── checkout.php          Delivery details and order placement
├── checkout_lib.php      Checkout helpers and SSLCommerz sandbox config
├── my_orders.php         Customer order history
├── order_success.php     Order confirmation page
├── contact.php           Contact form
├── register.php          User signup
├── login.php             User login
├── verify.php            Email & phone OTP verification
├── otp_lib.php           OTP and SMTP helper (placeholders committed)
├── logout.php            Session logout
├── admin/
│   ├── admin_lib.php     Admin auth and CSRF helpers
│   ├── orders.php        Order list, search, and status tabs
│   └── order.php         Single order details and status update
├── includes/
│   ├── db_connect.php    PDO database connection
│   ├── header.php        Legacy header include
│   └── footer.php        Legacy footer include
├── css/site.css          Main storefront styles
├── img/                  Logo, backgrounds, category and food images
├── foods_seed.sql        Optional sample categories and ~50 food items
└── payment_upgrade.sql   Adds payment columns and unique tran_id index to orders
```

## Run Locally (XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Clone or copy this repository into `C:\xampp\htdocs\FoodOrder`:
   ```bash
   git clone [https://github.com/ambarin-20/FoodOrder.git](https://github.com/ambarin-20/FoodOrder.git)
   ```
3. In **phpMyAdmin**, create a database named `my_database` (or update `includes/db_connect.php` to match your database name) and create the base tables (`users`, `categories`, `foods`, `orders`, `order_items`, `otp_codes`, `contact_messages`).
4. Select your database and run `payment_upgrade.sql` in the **SQL** tab if the payment columns are missing from `orders`.
5. *(Optional)* Run `foods_seed.sql` once to populate additional categories and sample food items. Back up first, as it removes rows in `foods` where `image_name IS NULL`.
6. *(Optional)* Enable **Rating** and **Discount** filters/badges on `foods.php` by selecting your database and running this SQL snippet once in phpMyAdmin:
   ```sql
   USE my_database;

   ALTER TABLE foods
     ADD COLUMN IF NOT EXISTS rating DECIMAL(2,1) NOT NULL DEFAULT 4.4,
     ADD COLUMN IF NOT EXISTS discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0;
   ```
   `foods.php` detects these columns automatically, so the menu works with or without this upgrade. *(Note: `discount_percent` currently displays as a badge and filter tag on the menu page; checkout still charges `foods.price`.)*
7. Open `http://localhost/FoodOrder/` in your browser.

### Admin Access
Set an existing user's `user_type` column to `admin` in the `users` table, log in, and visit `http://localhost/FoodOrder/admin/orders.php`.

### Local Credentials Safety
- Keep dummy placeholders in `otp_lib.php` on GitHub. Before adding a real Gmail address and App Password for local testing, protect the file from accidental commits:
  ```bash
  git update-index --skip-worktree otp_lib.php
  ```

## Known Issues & Planned Improvements

- Fix the cart-to-checkout session mismatch (`cart_map` vs `cart`) so checkout reads the active cart seamlessly.
- Add a complete `schema.sql` file for one-step database setup.
- Apply `discount_percent` calculation directly inside the cart and checkout totals.
- Complete the admin dashboard with full CRUD management for foods, categories, ratings, and discounts.
- Unify legacy `mysqli` pages (`login.php`, `payment.php`, `payment-history.php`) onto PDO prepared statements and tighten security before deployment.
- Clean up unused legacy files and duplicate image assets.
- Complete live SSLCommerz online payment integration.