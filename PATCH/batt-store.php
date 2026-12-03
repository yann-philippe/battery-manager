<?php

require_once __DIR__ . '/config.php';

class BattError extends RuntimeException {}

function battUserCode($code) {
    if (!is_string($code) || !preg_match('/\A[a-z0-9_-]{1,80}\z/i', $code)) {
        throw new BattError('Code utilisateur invalide.', 400);
    }
    return $code;
}

function battRequireAuth($code) {
    battUserCode($code);
    if (($_SESSION['authenticated_' . $code] ?? false) !== true) {
        throw new BattError('Session expirée. Reconnecte-toi.', 401);
    }
}

function battJsonError(Throwable $error) {
    if ($error instanceof BattError) {
        jsonResponse(['success' => false, 'error' => $error->getMessage()], $error->getCode() ?: 500);
    }
    logError('Batt Manager : ' . get_class($error) . ' — ' . $error->getMessage());
    jsonResponse(['success' => false, 'error' => 'Erreur serveur. Les données enregistrées sont conservées.'], 500);
}

function battPostOnly() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new BattError('Méthode non autorisée.', 405);
    }
}

function battJson($data) {
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function battReadJson($path, $account = false) {
    clearstatcache(true, $path);
    if (!file_exists($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    $decoded = $raw === false ? null : json_decode($raw);
    if (!is_object($decoded)) {
        throw new BattError('Fichier de données vide, illisible ou invalide. Restaure une sauvegarde avant de continuer.', 503);
    }
    if ($account && !is_array($decoded->devices ?? null)) {
        throw new BattError('Structure du compte invalide. Restaure une sauvegarde avant de continuer.', 503);
    }
    return json_decode($raw, true);
}

function battReadAccount($code) {
    $data = battReadJson(getUserDataFile(battUserCode($code)), true);
    if ($data !== null && ((isset($data['userCode']) && $data['userCode'] !== $code)
        || (isset($data['preferences']) && !is_array($data['preferences']))
        || (isset($data['calendarDeletes']) && !is_array($data['calendarDeletes'])))) {
        throw new BattError('Structure du compte invalide. Restaure une sauvegarde avant de continuer.', 503);
    }
    foreach ($data['devices'] ?? [] as $device) {
        if (!is_array($device)) {
            throw new BattError('Inventaire invalide. Restaure une sauvegarde avant de continuer.', 503);
        }
    }
    return $data;
}

function battAtomicWrite($path, $bytes) {
    $folder = dirname($path);
    $tmp = @tempnam($folder, '.batt-');
    if ($tmp === false) {
        throw new BattError('Impossible de préparer la sauvegarde sur le serveur.', 503);
    }
    try {
        $handle = dirname($tmp) === realpath($folder) ? @fopen($tmp, 'wb') : false;
        if (!$handle) {
            throw new BattError('Impossible de préparer le fichier de sauvegarde.', 503);
        }
        try {
            $written = @fwrite($handle, $bytes) === strlen($bytes) && @fflush($handle)
                && (!function_exists('fsync') || @fsync($handle));
        } finally {
            fclose($handle);
        }
        if (!$written || !@rename($tmp, $path)) {
            throw new BattError('Sauvegarde impossible. Vérifie l’espace disque et les droits du dossier.', 503);
        }
    } finally {
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    }
}

function battWithLock($path, callable $callback) {
    $lock = @fopen($path . '.lock', 'c');
    if (!$lock) {
        throw new BattError('Stockage temporairement indisponible.', 503);
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new BattError('Impossible de verrouiller le stockage.', 503);
        }
        return $callback();
    } finally {
        fclose($lock);
    }
}

function battSnapshot($code, array $data, $kind) {
    $path = USERS_PATH . '/.snapshots';
    if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
        throw new BattError('Impossible de créer le dossier de sauvegardes.', 503);
    }
    $prefix = $path . '/' . $code . '.' . $kind . '.';
    $stamp = sprintf('%020.6f', microtime(true));
    battAtomicWrite($prefix . $stamp . '-' . bin2hex(random_bytes(4)) . '.json', battJson($data));
    $files = glob($prefix . '*.json') ?: [];
    rsort($files, SORT_STRING);
    foreach (array_slice($files, 10) as $file) {
        @unlink($file);
    }
}

function battAccountTransaction($code, callable $mutate, $snapshot = 'inventory') {
    $path = getUserDataFile(battUserCode($code));
    return battWithLock($path, function () use ($code, $path, $mutate, $snapshot) {
        $before = battReadAccount($code);
        $after = $mutate($before);
        if ($before === $after) {
            return $after;
        }
        $bytes = battJson($after);
        // Les changements de session et de synchronisation ont leur propre rotation.
        if ($before !== null) {
            battSnapshot($code, $before, $snapshot);
        }
        battAtomicWrite($path, $bytes);
        return $after;
    });
}

function battExistingAccount($data) {
    if ($data === null) {
        throw new BattError('Compte introuvable.', 404);
    }
    return $data;
}

function battPublicAccount(array $data) {
    unset($data['passwordHash'], $data['passwordSetAt'], $data['rememberToken'],
        $data['rememberExpires'], $data['rememberCreated'], $data['calendarDeletes']);
    return $data;
}

function battHtml($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
