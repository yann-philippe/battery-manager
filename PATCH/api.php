<?php

require_once __DIR__ . '/batt-store.php';
require_once __DIR__ . '/batt-dates.php';

try {
    $code = battUserCode($_GET['user'] ?? '');
    battRequireAuth($code);
    header('Cache-Control: no-store');
    jsonResponse(battPublicAccount(battAccountView(battExistingAccount(battReadAccount($code)))));
} catch (Throwable $e) {
    battJsonError($e);
}
