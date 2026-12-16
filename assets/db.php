<?php
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/d1_client.php';

if (!isset($con) || !($con instanceof D1Client)) {
    $con = new D1Client(
        envValue('CLOUDFLARE_ACCOUNT_ID'),
        envValue('CLOUDFLARE_API_TOKEN'),
        envValue('D1_DATABASE_ID'),
        envValue('D1_API_URL'),
        envValue('D1_API_SECRET')
    );
}

// Compute base URL dynamically if BASE_URL is not explicitly configured
$configuredBase = rtrim(envValue('BASE_URL'), '/');
if ($configuredBase !== '') {
    $base_path = $configuredBase;
} elseif (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $scheme = $_SERVER['HTTP_X_FORWARDED_PROTO'];
    }
    $base_path = $scheme . '://' . $_SERVER['HTTP_HOST'];
} else {
    $base_path = 'http://localhost:8080';
}

// Make logged-in user details available across authenticated pages
$user = [
    'id' => 0,
    'email' => '',
    'name' => 'Admin',
    'pic' => 'fk.jpg',
    'number' => '',
    'date' => '',
];

if (isset($_SESSION['userId']) && (int)$_SESSION['userId'] > 0) {
    $array = $con->query('SELECT * FROM users WHERE id = ?', [(int)$_SESSION['userId']]);
    if ($array instanceof D1Result && ($fetchedUser = $array->fetch_assoc())) {
        $user = $fetchedUser;
    }
}
