<?php

require_once __DIR__ . '/batt-store.php';

const BATT_REMEMBER_SECONDS = 180 * 86400;

try {
    battPostOnly();
    $code = battUserCode($_POST['userCode'] ?? '');
    $action = $_POST['action'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['rememberMe']);

    if ($action === 'check') {
        $data = battReadAccount($code);
        if ($data === null) {
            battGuardLegacyAccount($code);
        } elseif (empty($data['passwordHash'])) {
            throw new BattError('Ce compte doit être restauré avec un mot de passe par l’administrateur.', 409);
        }
        jsonResponse(['success' => true, 'hasPassword' => $data !== null, 'isNew' => $data === null]);
    }

    $cookieToken = null;
    battAccountTransaction($code, function ($account) use ($code, $action, $password, $remember, &$cookieToken) {
        if ($action === 'set_password') {
            if ($account !== null) {
                throw new BattError('Ce code appartient déjà à un compte.', 409);
            }
            battGuardLegacyAccount($code);
            battValidatePassword($password);
            $account = [
                'userCode' => $code,
                'devices' => [],
                'email' => '',
                'preferences' => ['hide18plus' => false],
                'createdAt' => date('c'),
            ];
            battSetPassword($account, $password);
        } else {
            $account = battExistingAccount($account);
            switch ($action) {
                case 'login':
                case 'change_password':
                    if ($action === 'change_password') {
                        battRequireAuth($code);
                    }
                    if (!is_string($password) || empty($account['passwordHash'])
                        || !password_verify($password, $account['passwordHash'])) {
                        throw new BattError('Mot de passe incorrect.', 401);
                    }
                    if ($action === 'change_password') {
                        $new = $_POST['newPassword'] ?? '';
                        battValidatePassword($new);
                        battSetPassword($account, $new);
                    }
                    break;
                case 'verify_token':
                    $token = $_POST['token'] ?? '';
                    if (!is_string($token) || $token === '' || empty($account['rememberToken'])
                        || ($account['rememberExpires'] ?? 0) < time()
                        || !hash_equals($account['rememberToken'], $token)) {
                        throw new BattError('Connexion mémorisée invalide ou expirée.', 401);
                    }
                    $cookieToken = $token;
                    // Éviter une réécriture toutes les heures.
                    if ($account['rememberExpires'] - time() < BATT_REMEMBER_SECONDS - 86400) {
                        $account['rememberExpires'] = time() + BATT_REMEMBER_SECONDS;
                    }
                    return $account;
                case 'logout':
                    battRequireAuth($code);
                    battForgetRemember($account);
                    return $account;
                default:
                    throw new BattError('Action inconnue.', 400);
            }
        }

        if ($remember && in_array($action, ['login', 'set_password'], true)) {
            $cookieToken = bin2hex(random_bytes(32));
            $account['rememberToken'] = $cookieToken;
            $account['rememberExpires'] = time() + BATT_REMEMBER_SECONDS;
            $account['rememberCreated'] = time();
        }
        return $account;
    }, 'session');

    if ($action === 'logout') {
        unset($_SESSION['authenticated_' . $code], $_SESSION['auth_time_' . $code], $_SESSION['calendar_oauth']);
        if (($_SESSION['userCode'] ?? null) === $code) {
            unset($_SESSION['userCode']);
        }
    } else {
        if (($_SESSION['authenticated_' . $code] ?? false) !== true || $action === 'change_password') {
            session_regenerate_id(true);
        }
        $_SESSION['authenticated_' . $code] = true;
        $_SESSION['auth_time_' . $code] = time();
        $_SESSION['userCode'] = $code;
    }
    jsonResponse(['success' => true, 'rememberToken' => $cookieToken]);
} catch (Throwable $e) {
    battJsonError($e);
}

function battGuardLegacyAccount($code) {
    if (file_exists(getUserTokenFile($code))
        || (glob(USERS_PATH . '/.snapshots/' . $code . '.*.json') ?: [])
        || (glob(BASE_PATH . '/photos/' . $code . '/*') ?: [])) {
        throw new BattError('Des fichiers existent pour ce compte. Restaure son JSON avant de continuer.', 409);
    }
}

function battValidatePassword($password) {
    if (!is_string($password) || strlen($password) < 6 || strlen($password) > 72 || strpos($password, "\0") !== false) {
        throw new BattError('Choisis un mot de passe de 6 à 72 octets.', 400);
    }
}

function battSetPassword(array &$account, $password) {
    $account['passwordHash'] = password_hash($password, PASSWORD_DEFAULT);
    $account['passwordSetAt'] = date('c');
    battForgetRemember($account);
}

function battForgetRemember(array &$account) {
    unset($account['rememberToken'], $account['rememberExpires'], $account['rememberCreated']);
}
