<?php

require_once __DIR__ . '/batt-store.php';
require_once __DIR__ . '/batt-dates.php';

function battDeviceId($value) {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[a-z0-9_-]{1,80}\z/i', (string) $value)) {
        throw new BattError('Identifiant d’appareil invalide.', 400);
    }
    return (string) $value;
}

function battDeviceIndex(array $devices, $id) {
    foreach ($devices as $key => $device) {
        if (is_scalar($device['id'] ?? null) && (string) $device['id'] === $id) {
            return $key;
        }
    }
    throw new BattError('Appareil introuvable. Actualise la page.', 404);
}

function battDeviceFields(array $input) {
    $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
    $type = is_string($input['type'] ?? null) ? trim($input['type']) : '';
    $last = $input['lastCharge'] ?? null;
    $cycle = $input['cycle'] ?? null;
    if ($name === '' || strlen($name) > 500 || $type === '' || strlen($type) > 120
        || ($last !== null && !battDate($last)) || ($cycle !== null && battCycle($cycle) === null)) {
        throw new BattError('Nom, type, date ou cycle invalide.', 400);
    }
    return ['name' => $name, 'type' => $type, 'lastCharge' => $last, 'cycle' => battCycle($cycle)];
}

function battPhotoFilename($url, $userCode = null) {
    if (!is_string($url) || !preg_match('~\Aphotos/([a-z0-9_-]+)/([a-z0-9_-]+\.(?:jpe?g|png|gif|webp))\z~i', $url, $m)) {
        return null;
    }
    return $userCode === null || $m[1] === $userCode ? $m[2] : null;
}

function battSavePhotoBytes($code, $bytes, $ext) {
    $dir = BASE_PATH . '/photos/' . $code;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new BattError('Dossier de photos indisponible.', 503);
    }
    $name = hash('sha256', $bytes) . '.' . $ext;
    if (!is_file($dir . '/' . $name)) {
        battAtomicWrite($dir . '/' . $name, $bytes);
        // Les photos sont servies comme fichiers statiques par le serveur web.
        @chmod($dir . '/' . $name, 0644);
    }
    return 'photos/' . $code . '/' . $name;
}
