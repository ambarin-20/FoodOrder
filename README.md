# FoodOrder — Online Food Ordering & Delivery Dashboard

**FoodOrder** is a web application built with PHP and MySQL that lets customers browse a restaurant menu, filter dishes, save favourites, place orders with live delivery time estimates, and track every order in real time. Store owners manage orders, dishes, discounts, messages, and customers from a separate dark/light admin dashboard.

![PHP](https://img.shields.io/badge/PHP-8%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![XAMPP](https://img.shields.io/badge/Local_Setup-XAMPP-FB7A24?logo=xampp&logoColor=white)
![Coverage](https://img.shields.io/badge/Delivery-Dhaka%20%7C%20Savar%20%7C%20Narayanganj-ff6a00)

> **Project Status:** Active development. Storefront browsing, advanced filtering, favourites, cart discounts, OTP signup, Dhaka/Savar/Narayanganj checkout with live ETA, live order tracking, and the redesigned admin suite are working locally. A single combined `schema.sql` setup file and live online payment keys are planned next (see [Planned Improvements](#planned-improvements)).

---

## At a Glance

| For Customers | For Store Admins |
|---|---|
| Browse categories, search dishes, and filter by price, rating, or discount | View revenue, active orders, active dishes, and review counts in one dashboard |
| Save favourite foods and manage a live cart with automatic discount savings | Move orders forward in **one click** with instant Undo and cancel protection |
| Choose a delivery area (**Dhaka**, **Savar**, or **Narayanganj**) and see estimated arrival time before ordering | Manage menu items, photos, visibility, and percentage discounts |
| Track orders automatically from kitchen to doorstep without refreshing | Read customer messages, check user accounts, and export orders to Excel-ready CSV |

---

## How an Order Moves

```text
Pending → Confirmed → Preparing → Ready → Out for Delivery → Delivered
   ▲                                                              
   └─────────── Cancelled (can be restored to Pending) ───────────┘
```

- **Cash on Delivery (COD)** orders automatically switch to **Paid** when marked **Delivered** (and revert cleanly if stepped back or cancelled).
- Every stage update is reflected automatically on the customer's tracking screen.

---

## Delivery Coverage & Estimated Times

Delivery zones are managed centrally in `track_lib.php` (`Asia/Dhaka` timezone) and shown directly at checkout and inside live tracking:

| Delivery Area | Estimated Arrival (ETA) |
|---|---|
| Old Dhaka (Wari / Gandaria) | 25–40 min |
| Other Dhaka Area | 40–60 min |
| **Savar** | **60–85 min** |
| **Narayanganj** | **60–85 min** |

*(Any additional Dhaka neighborhoods listed inside `track_lib.php` load automatically in the checkout dropdown.)*

---

## Key Features

### Customer Storefront
- **Home Page (`index.php`):** Hero search bar, category cards with food photos, popular picks (prioritizing items with real images), and a quick 3-step ordering overview.
- **Interactive Menu & Smart Filtering (`foods.php`):**
  - Sticky search bar with rotating dish suggestions and a quick clear button.
  - Shortcut chips (`Filter`, `Sort by`, `Filter by`, `Rating`, `Price range`, `Categories`) that jump directly to the matching section.
  - **Responsive split-pane filter sheet** (centered popup on desktop, slide-up drawer on mobile) with a left navigation rail and ScrollSpy right pane.
  - Sort by **Recommended**, **Popularity** *(auto-enabled when `order_items` exists)*, **Highest Rated** *(optional column)*, **Price: Low to High**, and **Price: High to Low**.
  - Filter by **Discounts**, **Items with Photos only**, **Rating** (`Above 4.5` / `Above 4`), **Price Range** (`Under ৳150`, `৳150 – ৳300`, `৳301 – ৳500`, `Above ৳500`), and multi-select **Categories** with circular thumbnails.
  - Live `Show X items` button inside the filter sheet and removable filter tags above the menu.
- **Saved Favourites (`favorites.php`, `favorite_api.php`):** Heart icon on every dish card, live `Saved` counter in the navigation bar, and one-click removal *(auto-enabled when the `favorites` table exists)*.
- **Ratings, Discount Badges & Mobile Layout (`site_lib.php`):** Automatic discount badges, strike-through original prices, average star ratings with review counts *(auto-detected from `food_reviews` and `foods.rating` / `foods.discount_percent`)*, a compact 2-column mobile grid, stacked quantity controls, and a logout confirmation popup.
- **Live Shopping Cart (`cart.php`, `cart_api.php`):** Add items, change quantities, or remove dishes instantly without reloading the page. Automatically calculates original subtotal, discount savings, and final total.
- **Smart Checkout (`checkout.php`, `checkout_lib.php`):**
  - Validates 11-digit Bangladeshi mobile numbers (`01[3-9]XXXXXXXX`), email format, selected area, and full address.
  - Shows a **live ETA pill** as soon as the customer picks a delivery area (including **Savar** and **Narayanganj**).
  - Reads the active cart (`$_SESSION['cart_map']` with fallback to legacy `$_SESSION['cart']`) and recalculates real prices and discounts from the database to keep totals accurate.
  - Generates a unique transaction ID (`FO...`), saves `delivery_area` and `eta_minutes` when those columns exist, clears the cart after ordering, and redirects to the live tracker.
  - Supports **Cash on Delivery** out of the box, with **SSLCommerz** (online payment) helpers ready in `checkout_lib.php`.
- **Live Order Tracking & History (`order_success.php`, `my_orders.php`, `order_status_api.php`):** Displays a step-by-step live tracker with search, status tabs, and automatic background updates (every **4 seconds** for active orders, every **15 seconds** otherwise).
- **Accounts & OTP Verification (`register.php`, `login.php`, `verify.php`, `otp_lib.php`):** Customer registration with email and phone one-time code (OTP) verification, prefilled checkout details, and a contact form (`contact.php`) that saves messages to `contact_messages`. *(Secrets are read from `config.local.php`, which is not committed. Test codes appear on screen only in local debug mode.)*

### Admin Suite (`admin/`)
A clean floating-shell dashboard built without heavy build tools — just PHP, CSS, and JavaScript:

- **Separate Admin Login & Session (`admin/login.php`, `admin/logout.php`, `admin/admin_lib.php`):** Runs on its own isolated session (`FO_ADMIN_SESS`). You can stay logged in as a **customer** in one browser tab and as an **admin** in another tab of the same browser without either one logging the other out.
- **Navigation Dock & Dark/Light Mode (`admin/admin_lib.php`):** Vertical icon dock with tooltips, notification dots for active orders and messages, a **Dark / Light theme toggle** saved in your browser, logout confirmation popup, and CSRF security tokens on all forms and actions.
- **1-Click Live Order Updates (`admin/order_status_ajax.php`):** Advance orders step by step (`Confirm` → `Start Preparing` → `Mark Ready` → `Dispatch` → `Mark Delivered`) without reloading the page. Includes instant toast notifications, an **Undo** button, a **Restore** button for cancelled orders, and a cancel confirmation popup.
- **Overview Dashboard (`admin/index.php`):** Key metrics at a glance (Paid Revenue, Active Orders, Active Dishes, Customer Reviews), clickable pipeline chips, and a recent orders table with live search.
- **Orders & Bulk Dispatch (`admin/orders.php`):** Search by order code (`FO-00001`), customer name, phone, email, address, or delivery area; filter via live-count status tabs; sort columns (`Order ID`, `Customer`, `Location/ETA`, `Total`, `Payment`, `Status`); select multiple rows for **bulk status updates** or **Excel-safe CSV export**.
- **Single Order Control (`admin/order.php`):** 5-step visual progress tracker, full status dropdown, automatic stage timestamps (`confirmed_at`, `preparing_at`, `ready_at`, `out_for_delivery_at`, `delivered_at`, `status_updated_at`), and automatic COD `Paid` / `paid_at` handling.
- **Foods & Discounts Manager (`admin/foods.php`):** Add or edit dishes, upload photos (`JPG`/`PNG`/`WEBP`, max 5 MB), assign categories, set real `discount_percent` (`0–90%`) and ratings, filter by active/discounted/hidden, and toggle menu visibility.
- **Customer Messages (`admin/messages.php`):** Inbox for contact form submissions with one-click email reply (`mailto:`) and delete options.
- **Customers Directory (`admin/customers.php`):** Searchable list of registered accounts with role filters (`All`, `Customers`, `Admins`), verification badges, order counts, and lifetime spend.

---

## Recent Updates

- **Separate Admin Session (`FO_ADMIN_SESS`):** Added `admin/login.php` and `admin/logout.php` so admins and customers can stay signed in simultaneously in the same browser.
- **Expanded Delivery Zones:** Added **Savar (60–85 min)** and **Narayanganj (60–85 min)** to checkout with a live ETA indicator, safely reading `track_lib.php` without reloading shared libraries.
- **Cart-to-Checkout Fix:** Updated `cart_summary()` in `checkout_lib.php` to read `$_SESSION['cart_map']` (with fallback to `$_SESSION['cart']`), calculate database discount prices accurately, and clear both cart keys when an order is placed.

---

## Tech Stack

| Layer | Technology | What It Does |
|---|---|---|
| Frontend | HTML5, CSS3 (`Poppins`, Font Awesome 6.5, CSS variables), Vanilla JavaScript | Builds responsive pages, Dark/Light themes, live cart/filters, and instant updates |
| Backend | PHP 8+ (PDO prepared statements) | Handles business logic, security, validation, and order processing |
| Database | MySQL / MariaDB (via XAMPP) | Stores users, dishes, categories, orders, reviews, favourites, and messages |
| Payments | Cash on Delivery + SSLCommerz helpers (`checkout_lib.php`) | COD works immediately; online gateway hooks are ready for Sandbox/Live keys |

---

## Project Structure

```text
FoodOrder/
├── index.php                  # Home page with hero search, categories & popular picks
├── foods.php                  # Full menu with split-pane filter sheet
├── favorites.php              # Saved customer favourites page
├── favorite_api.php           # Background endpoint for saving/removing favourites
├── cart.php                   # Shopping cart page with savings summary
├── cart_api.php               # Background endpoint for cart updates
├── checkout.php               # Delivery form with live location ETA
├── checkout_lib.php           # Database config, cart totals & SSLCommerz helpers
├── track_lib.php              # Delivery zones, ETA lookup & tracking helpers
├── order_success.php          # Order confirmation & live progress tracker
├── my_orders.php              # Customer order history with auto-refreshing status
├── order_status_api.php       # Live status polling endpoint (JSON)
├── site_lib.php               # Shared layout, food cards, cart_map & modals
├── contact.php                # Customer contact form (Motijheel, Dhaka)
├── register.php               # Customer registration
├── login.php                  # Customer login
├── verify.php                 # Email & phone OTP verification page
├── otp_lib.php                # Session init, $pdo, escaping & OTP helpers (placeholders)
├── logout.php                 # Customer logout
├── admin/
│   ├── admin_lib.php          # Isolated FO_ADMIN_SESS, Dark/Light dock, CSRF & order helpers
│   ├── login.php              # Dedicated admin sign-in page
│   ├── logout.php             # Admin-only logout (keeps customer tab signed in)
│   ├── index.php              # Overview dashboard, KPIs & recent orders
│   ├── orders.php             # Orders table, tabs, sorting, bulk actions & CSV export
│   ├── order.php              # Single order details & 5-step tracker
│   ├── order_status_ajax.php  # 1-click AJAX status updater for admin buttons
│   ├── foods.php              # Menu, photo upload & discount manager
│   ├── messages.php           # Contact messages inbox
│   └── customers.php          # User accounts & lifetime spend directory
├── includes/
│   ├── db_connect.php         # PDO database connection
│   └── bootstrap.php          # Config, security headers, session, CSRF, database, rate limits
├── css/site.css               # Main storefront stylesheet
├── img/                       # Logos, banners, category & food photos
├── foods_seed.sql             # Optional sample categories and ~50 food items
└── payment_upgrade.sql        # Adds payment columns & unique tran_id index to orders
```

---

## How to Run Locally (Step-by-Step with XAMPP)

1. **Install [XAMPP](https://www.apachefriends.org/)** (local server bundle) and open the **XAMPP Control Panel** to start **Apache** and **MySQL**.
2. **Download or clone the project** into `C:\xampp\htdocs\FoodOrder`:
   ```bash
   git clone [https://github.com/ambarin-20/FoodOrder.git](https://github.com/ambarin-20/FoodOrder.git)
   ```
3. **Create the database in phpMyAdmin** (`http://localhost/phpmyadmin`):
   - Create a database named `my_database` *(if you choose a different name, set `DB_NAME` in `config.local.php`)*.
   - Create the core tables: `users`, `categories`, `foods`, `orders`, `order_items`, `otp_codes`, and `contact_messages`.
4. **Add payment columns (if missing):** Select `my_database`, open the **SQL** tab, and run `payment_upgrade.sql`.
5. **Allow new delivery zones (Savar, Narayanganj, etc.):** If `orders.delivery_area` is currently an `ENUM`, run this once in the **SQL** tab:
   ```sql
   ALTER TABLE orders MODIFY delivery_area VARCHAR(100) NULL DEFAULT NULL;
   ```
6. *(Optional)* **Add sample menu items:** Run `foods_seed.sql` once to add sample categories and dishes. *(Back up first — it removes rows in `foods` where `image_name IS NULL`.)*
7. *(Optional)* **Enable Ratings & Discounts columns:** Run this once in phpMyAdmin to enable rating and discount fields across the storefront and admin panel:
   ```sql
   USE my_database;

   ALTER TABLE foods
     ADD COLUMN IF NOT EXISTS rating DECIMAL(2,1) NOT NULL DEFAULT 4.4,
     ADD COLUMN IF NOT EXISTS discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0;
   ```
   > **Note:** Optional tables and columns — `favorites`, `food_reviews`, `orders.delivery_area`, `orders.eta_minutes`, `orders.paid_at`, and stage timestamp columns (`confirmed_at`, `preparing_at`, `ready_at`, `out_for_delivery_at`, `delivered_at`, `status_updated_at`) — are detected automatically and safely skipped if missing.
8. **Open the website in your browser:**
   - **Customer Storefront:** `http://localhost/FoodOrder/`
   - **Admin Dashboard:** `http://localhost/FoodOrder/admin/login.php`

### Setting Up Admin Access
1. In phpMyAdmin, open the `users` table and change an existing user's `user_type` column to `admin`.
2. Sign in at **`http://localhost/FoodOrder/admin/login.php`**.
3. Because the admin panel uses its own private session (`FO_ADMIN_SESS`), you can browse as a customer in another tab of the same browser without conflicts.

### Configuration and Security Setup
1. Copy `config.local.example.php` to `config.local.php` and fill it in. This file is git-ignored.
2. On your own computer set `'APP_DEBUG' => true` to see test OTP codes. It must be `false` on a public website.
3. Run `security_upgrade.sql` once, and create the limited database user described inside it.
4. A public website needs working Gmail settings (email verification) and HTTPS.
5. The `.htaccess` files protect Apache/XAMPP. Other servers (nginx, `php -S`) ignore them and need equivalent rules.

---

## Troubleshooting

| Issue | Quick Fix |
|---|---|
| **Admin page shows "Access denied"** | Click **Login as Admin** on the Access Denied screen or go directly to `http://localhost/FoodOrder/admin/login.php`. |
| **Checkout sends you back to the Cart page** | Make sure both `site_lib.