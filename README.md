# FoodOrder — Online Food Ordering Website

FoodOrder is a PHP and MySQL web application for browsing a restaurant menu, searching and filtering dishes, saving favourites, managing a shopping cart, registering with OTP verification, and running store operations through a dark/light admin dashboard.

> **Project status: in active development.** Menu browsing, advanced filtering, mobile-responsive cards, favourites, cart discount calculation, OTP signup flow, and the redesigned admin suite (dashboard, bulk order dispatch, CSV export, foods/discounts CRUD, messages, and customers) are implemented. The base `schema.sql` file is not included yet, and checkout session/discount parity should be verified before production use.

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
- **Saved Favourites (`favorites.php`, `favorite_api.php`):** Heart toggle on every food card with live navbar counter badge (`Saved`) and instant removal on the favourites page *(auto-enabled when the `favorites` table exists)*.
- **Ratings & Discount Badges (`site_lib.php`):** Food cards display discount percentage badges, strike-through original prices, and average customer ratings with review counts *(auto-detected from `food_reviews` and `foods.rating` / `foods.discount_percent`)*.
- **Mobile-Responsive Food Cards & Navigation (`site_lib.php`):** 2-column compact grid on small screens, stacked quantity controls, role-aware `Admin Panel` pill for logged-in admins, and a logout confirmation modal.
- **Shopping Cart (`cart.php`, `cart_api.php`):** Add items, update quantities, and remove dishes dynamically via Fetch API (no full page reload). `cart_details()` computes original subtotals, discount savings, and final totals.
- **Accounts & OTP Verification (`register.php`, `login.php`, `verify.php`, `otp_lib.php`):** Registration with email and phone OTP verification flow, plus automatic redirect to `admin/index.php` for admin accounts on login. SMTP credentials in the committed version use placeholders, and SMS test-log file writing is commented out.
- **Checkout & Orders (`checkout.php`, `my_orders.php`, `order_success.php`):** Order form with validation, Cash on Delivery flow, SSLCommerz sandbox scaffolding, and customer order history.
- **Contact Page (`contact.php`):** Saves customer messages to the `contact_messages` table.

### Admin Panel (`admin/`)
A floating-shell dashboard inspired by a modern dispatch console, built with PHP, CSS variables, and Vanilla JS (no Node/build step required):
- **Navigation Dock & Theme Switcher (`admin/admin_lib.php`):** Left vertical icon dock with active indicator and tooltips, top workspace bar, persistent **Dark / Light mode toggle** (`localStorage`), notification dots for active orders and messages, logout confirmation modal, and CSRF token protection on all POST actions.
- **Overview Dashboard (`admin/index.php`):** KPI strip (Paid Revenue, Active Orders, Active Dishes, Customer Reviews), clickable order pipeline status chips, and recent orders table with quick status tabs and live search.
- **Orders & Bulk Dispatch (`admin/orders.php`):**
  - Search by order ID/code (`FO-00001`), customer name, phone, email, address, or delivery area.
  - Segmented status filter tabs with live counts (`All`, `Active`, `Pending`, `Confirmed`, `Preparing`, `Ready`, `On the way`, `Delivered`, `Cancelled`).
  - Client-side sortable columns (`Order ID`, `Customer`, `Location/ETA`, `Total`, `Payment`, `Status`).
  - Multi-row checkbox selection bar for **bulk status updates** and **formula-safe CSV export**.
- **Single Order Management (`admin/order.php`):**
  - 5-step progress tracker (`Confirmed` → `Preparing` → `Ready` → `Out for Delivery` → `Delivered`) with one-click **Move to next stage** button.
  - Full status dropdown (`Pending`, `Confirmed`, `Preparing`, `Ready`, `Out for Delivery`, `Delivered`, `Cancelled`) with stage timestamps when timestamp columns exist.
  - Automatically marks **Cash on Delivery** orders as `Paid` when set to `Delivered` (and reverts payment status if rolled back or cancelled).
- **Foods & Discounts Manager (`admin/foods.php`):** Add and edit dishes, upload photos (`JPG`/`PNG`/`WEBP`, max 5 MB), assign categories, set real `discount_percent` (`0–90%`) and base ratings, filter by active/discounted/hidden, and toggle menu visibility.
- **Customer Messages (`admin/messages.php`):** Inbox for `contact_messages` submissions with `mailto:` reply links and delete action.
- **Customers (`admin/customers.php`):** Registered user directory with role tabs (`All`, `Customers`, `Admins`), search, verification badges, order count, and lifetime spend.

## Tech Stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3 (`Poppins`, Font Awesome 6.5, CSS custom properties for Dark/Light theme), Vanilla JavaScript (Fetch API) |
| Backend | PHP (PDO prepared statements; a few legacy pages still use `mysqli`) |
| Database | MySQL / MariaDB (XAMPP) |

## Project Structure

```text
FoodOrder/
├── index.php             Home page
├── foods.php             Menu page with split-pane filter sheet
├── favorites.php         Saved customer favourites page
├── favorite_api.php      JSON endpoint for toggling favourites
├── site_lib.php          Shared layout, food cards, discount cart helpers, admin pill & logout modal
├── cart.php              Shopping cart UI
├── cart_api.php          JSON endpoint for cart updates
├── checkout.php          Delivery details and order placement
├── checkout_lib.php      Checkout helpers and SSLCommerz sandbox config
├── my_orders.php         Customer order history
├── order_success.php     Order confirmation page
├── contact.php           Contact form
├── register.php          User signup
├── login.php             User login (redirects admins to admin/index.php)
├── verify.php            Email & phone OTP verification
├── otp_lib.php           OTP and SMTP helper (placeholders committed)
├── logout.php            Session logout
├── admin/
│   ├── admin_lib.php     Dark/light dock layout, status updater, auth & CSRF helpers
│   ├── index.php         Overview dashboard, KPIs & recent orders
│   ├── orders.php        Orders console, tabs, sorting, bulk update & CSV export
│   ├── order.php         Single order details, 5-step tracker & dispatch control
│   ├── foods.php         Menu, pricing, photo upload & discount manager
│   ├── messages.php      Contact messages inbox
│   └── customers.php     User accounts, verification & lifetime spend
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
6. *(Optional)* Enable **Rating** and **Discount** fields across `foods.php`, `site_lib.php`, and `admin/foods.php` by running this SQL snippet once in phpMyAdmin:
   ```sql
   USE my_database;

   ALTER TABLE foods
     ADD COLUMN IF NOT EXISTS rating DECIMAL(2,1) NOT NULL DEFAULT 4.4,
     ADD COLUMN IF NOT EXISTS discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0;
   ```
   Optional features such as **Favourites** (`favorites` table), **Reviews** (`food_reviews` table), **Order delivery area/ETA** (`delivery_area`, `eta_minutes`), and **Stage timestamps** (`confirmed_at`, `preparing_at`, `ready_at`, `out_for_delivery_at`, `delivered_at`, `status_updated_at`, `paid_at`) are auto-detected and gracefully skipped if the table or column is not present yet.
7. Open `http://localhost/FoodOrder/` in your browser.

### Admin Access
Set an existing user's `user_type` column to `admin` in the `users` table, then log in at `http://localhost/FoodOrder/login.php`. You will be redirected automatically to `http://localhost/FoodOrder/admin/index.php`, and an **Admin Panel** button will appear in the storefront navigation bar.

### Local Credentials Safety
- Keep dummy placeholders in `otp_lib.php` on GitHub. Before adding a real Gmail address and App Password for local testing, protect the file from accidental commits:
  ```bash
  git update-index --skip-worktree otp_lib.php
  ```

## Known Issues & Planned Improvements

- Verify and unify the cart-to-checkout session key (`site_lib.php` uses `$_SESSION['cart_map']`; ensure `checkout.php` reads the same key and uses `cart_details()` so discounts match cart totals).
- Add a complete `schema.sql` file covering base tables plus `favorites`, `food_reviews`, and order tracking timestamp columns for one-step database setup.
- Add category management (add/edit/delete categories) and food deletion directly inside `admin/foods.php`.
- Unify legacy `mysqli` pages (`login.php`, `payment.php`, `payment-history.php`) onto PDO prepared statements and tighten security before deployment.
- Clean up unused legacy files and duplicate image assets.
- Complete live SSLCommerz online payment integration.