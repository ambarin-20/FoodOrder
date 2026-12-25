# FoodOrder: Online Food Ordering Website

FoodOrder is a website for ordering food online. Think of it as a restaurant's menu and order counter on the internet: a customer picks food, gives a delivery address, and pays in cash when it arrives.

> **Project status: in development.** Browsing and the cart are built. The step from cart to checkout has a known bug, so an order cannot be completed yet.

## What a customer can do

- **Browse the menu** by category, such as Burger, Pizza, Biryani, Desserts and Drinks
- **Search and sort** food by name or price
- **Add items to a cart** and change the quantity
- **Create an account** with a verification code (OTP) for email and phone
- **Check out** with Cash on Delivery
- **See past orders** and their status
- **Send a message** through the contact page

## What the restaurant (admin) can do

- View and search customer orders
- Update each order: Pending → Preparing → Out for Delivery → Delivered (or Cancelled)
- A Cash on Delivery order is marked as paid once it is delivered

## How it works

```
Choose food  →  Add to cart  →  Log in  →  Enter address  →  Place order  →  Delivery
```

## Built with

| Part | Technology | In simple words |
|---|---|---|
| Pages and design | HTML, CSS | What you see on screen |
| Interaction | JavaScript | Updates the cart without reloading the page |
| Server | PHP | Handles accounts and orders |
| Storage | MySQL | Keeps users, food and orders |

## Project structure

```
FoodOrder/
├── index.php        Home page
├── foods.php        Menu
├── cart.php         Shopping cart
├── checkout.php     Delivery details and order
├── register.php     Sign up
├── login.php        Log in
├── admin/           Order management
├── includes/        Shared parts
├── css/             Styling
└── img/             Pictures
```

## Run it on your computer

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Copy the `FoodOrder` folder into `C:\xampp\htdocs\`.
3. In phpMyAdmin, create a database named `my_database` and set up its tables.
4. Run `payment_upgrade.sql` if the payment columns are missing.
5. Optionally, run `foods_seed.sql` to add sample food. Back up first, as it removes food items that have no picture.
6. Open `http://localhost/FoodOrder/` in your browser.

**Note:** the full database setup file is not included yet.

**Admin access:** set your account's `user_type` to `admin` in the `users` table, then open `/admin/orders.php`.

## Planned improvements

- Fix the cart-to-checkout bug
- Add the full database setup file
- Build the admin dashboard and food management
- Strengthen security before real-world use
- Add online payment
