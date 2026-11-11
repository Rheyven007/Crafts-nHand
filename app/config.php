<?php
declare(strict_types=1);
return (static function(): array {
    $local = is_file(__DIR__.'/config.local.php') ? require __DIR__.'/config.local.php' : [];
    $environment = strtolower(trim((string)(getenv('CNH_ENV') ?: 'production')));
    $feeEnv = getenv('CNH_DELIVERY_FEE_CENTAVOS');
    $zoneEnv = getenv('CNH_DELIVERY_ZONE');
    $config = array_merge([
        'dsn' => getenv('CNH_DB_DSN') ?: 'mysql:host=127.0.0.1;dbname=cnh_prototype;charset=utf8mb4',
        'user' => getenv('CNH_DB_USER') ?: '',
        'password' => getenv('CNH_DB_PASSWORD') ?: '',
        'google_client_id' => getenv('CNH_GOOGLE_CLIENT_ID') ?: '',
        'fee' => null,
        'zone' => '',
        'return_days' => 7,
        'demo' => false,
        'delivery_preview' => false,
    ], $local);

    foreach (['dsn'=>'CNH_DB_DSN','user'=>'CNH_DB_USER','password'=>'CNH_DB_PASSWORD'] as $key=>$env) {
        if (getenv($env) !== false) $config[$key] = (string)getenv($env);
    }
    if ($feeEnv !== false) $config['fee'] = $feeEnv;
    if ($zoneEnv !== false) $config['zone'] = $zoneEnv;

    $feeValue = $config['fee'] ?? null;
    $feeConfigured = filter_var($feeValue, FILTER_VALIDATE_INT) !== false && (int)$feeValue >= 0;
    $zone = trim((string)($config['zone'] ?? ''));
    $config['fee'] = $feeConfigured ? (int)$config['fee'] : 0;
    $config['zone'] = $zone;
    $config['delivery_ready'] = $feeConfigured && $zone !== '';

    $demoRequested = getenv('CNH_DEMO') !== false
        ? filter_var(getenv('CNH_DEMO'), FILTER_VALIDATE_BOOLEAN)
        : filter_var($local['demo'] ?? false, FILTER_VALIDATE_BOOLEAN);
    // Demo shortcuts and simulated data require an explicit development environment.
    $config['environment'] = $environment;
    $config['demo'] = $environment === 'development' && $demoRequested;
    return $config;
})();
