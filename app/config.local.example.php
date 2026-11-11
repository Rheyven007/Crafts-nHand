<?php
// Copy to config.local.php for private local overrides; never serve or commit it.
// Production should use environment variables and a least-privilege database account.
return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=crafts_n_hand;charset=utf8mb4',
    'user' => 'cnh_runtime',
    'password' => 'REPLACE_WITH_A_LONG_RANDOM_DATABASE_PASSWORD',
    'fee' => null, // Set an approved delivery fee in centavos before accepting orders.
    'zone' => '',  // Set the actual supported delivery zone before accepting orders.
    'return_days' => 7, // Confirm this policy before launch.
    'demo' => false,
];
