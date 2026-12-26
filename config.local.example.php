<?php
/* Copy this file to config.local.php and fill in your own values.
   config.local.php is listed in .gitignore - never commit it.
   Real environment variables with the same names override these values. */
return [
    // true ONLY on your own computer: shows errors and the test OTP codes (to localhost visitors only).
    'APP_DEBUG'      => false,

    'DB_HOST'        => 'localhost',
    'DB_NAME'        => 'my_database',
    'DB_USER'        => 'foodorder_app',   // see security_upgrade.sql
    'DB_PASS'        => '',

    'SMTP_USER'      => '',                // your Gmail address
    'SMTP_PASS'      => '',                // Gmail App Password
    'SMTP_NAME'      => 'Food Order',

    'SSL_STORE_ID'   => '',                // SSLCommerz
    'SSL_STORE_PASS' => '',
    'SSL_SANDBOX'    => true,
];
