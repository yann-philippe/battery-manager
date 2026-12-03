<?php

require_once __DIR__ . '/batt-store.php';

$code = $_SESSION['userCode'] ?? '';
if ($code && ($_SESSION['authenticated_' . $code] ?? false) === true) {
    try {
        battAccountTransaction($code, function ($account) {
            if ($account !== null) {
                unset($account['rememberToken'], $account['rememberExpires'], $account['rememberCreated']);
            }
            return $account;
        }, 'session');
    } catch (Throwable $e) {
        logError('Déconnexion : ' . $e->getMessage());
    }
}
$_SESSION = [];
session_destroy();

header('Location: ./login.html?logout=1');
exit;
