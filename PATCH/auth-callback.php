<?php

require_once __DIR__ . '/calendar-api.php';

$code = null;
try {
    if (!battCalendarAvailable()) {
        throw new BattError('Google Calendar est indisponible sur ce serveur.', 503);
    }
    if (($_GET['action'] ?? '') === 'connect') {
        $code = battUserCode($_GET['user'] ?? '');
        battRequireAuth($code);
        battExistingAccount(battReadAccount($code));
        $state = bin2hex(random_bytes(32));
        $_SESSION['calendar_oauth'] = ['state' => $state, 'code' => $code, 'expires' => time() + 600];
        $params = [
            'state' => $state,
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
            'response_type' => 'code',
            'scope' => BATT_GOOGLE_SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
        ];
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
        exit;
    }

    $flow = $_SESSION['calendar_oauth'] ?? [];
    $state = $_GET['state'] ?? '';
    if (!is_string($state) || !isset($flow['state']) || $flow['expires'] < time() || !hash_equals($flow['state'], $state)) {
        throw new BattError('Autorisation Calendar expirée. Repars du bouton dans l’application.', 400);
    }
    unset($_SESSION['calendar_oauth']);
    $code = $flow['code'];
    battRequireAuth($code);
    battExistingAccount(battReadAccount($code));

    $authorization = $_GET['code'] ?? '';
    if (!is_string($authorization) || $authorization === '') {
        throw new BattError('Autorisation Google annulée ou refusée.', 400);
    }
    $path = getUserTokenFile($code);
    battWithLock($path, function () use ($path, $authorization) {
        [$status, $response] = battOAuthRequest([
            'grant_type' => 'authorization_code',
            'code' => $authorization,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
        ]);
        $token = $status === 200 ? battNewGoogleToken($response) : null;
        if ($token === null || !is_string($token['refresh_token']) || $token['refresh_token'] === '') {
            logError('Google Calendar : autorisation durable indisponible (HTTP ' . $status . ').');
            throw new BattError('Google n’a pas fourni une autorisation durable. Réessaie depuis l’application.', 502);
        }
        battAtomicWrite($path, battJson($token));
    });
    header('Location: ./?user=' . rawurlencode($code) . '&auth=success');
    exit;
} catch (Throwable $e) {
    http_response_code($e instanceof BattError ? $e->getCode() : 500);
    header('Content-Type: text/html; charset=utf-8');
    $message = $e instanceof BattError ? $e->getMessage() : 'Connexion Calendar temporairement indisponible.';
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Google Calendar</title><p>'
        . battHtml($message) . '</p><a href="./">Retour à Batt Manager</a></html>';
}
