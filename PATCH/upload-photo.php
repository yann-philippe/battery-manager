<?php

require_once __DIR__ . '/batt-devices.php';

try {
    battPostOnly();
    $code = battUserCode($_POST['userCode'] ?? '');
    battRequireAuth($code);
    $id = battDeviceId($_POST['deviceId'] ?? null);
    $action = $_POST['action'] ?? 'upload';
    if (!in_array($action, ['upload', 'delete'], true)) {
        throw new BattError('Action photo inconnue.', 400);
    }
    $jpeg = $action === 'upload' ? battPreparePhoto($_FILES['photo'] ?? []) : null;
    $url = null;
    $account = battAccountTransaction($code, function ($account) use ($code, $id, $jpeg, &$url) {
        $account = battExistingAccount($account);
        $index = battDeviceIndex($account['devices'], $id);
        if ($jpeg === null) {
            unset($account['devices'][$index]['photoUrl']);
        } else {
            $url = battSavePhotoBytes($code, $jpeg, 'jpg');
            $account['devices'][$index]['photoUrl'] = $url;
        }
        // Garder les fichiers physiques pour permettre la restauration d’un ancien JSON.
        return $account;
    });
    jsonResponse([
        'success' => true,
        'photoUrl' => $url,
        'data' => battPublicAccount(battAccountView($account)),
    ]);
} catch (Throwable $e) {
    battJsonError($e);
}

function battPreparePhoto(array $file) {
    if (!function_exists('imagecreatetruecolor')) {
        throw new BattError('L’extension PHP GD est indisponible.', 503);
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
        || $file['size'] > 10 * 1024 * 1024) {
        throw new BattError('Image manquante ou trop volumineuse (10 Mo maximum).', 400);
    }
    $path = $file['tmp_name'];
    $info = @getimagesize($path);
    $types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
    if (!$info || !in_array($info[2], $types, true) || $info[0] * $info[1] > 40000000) {
        throw new BattError('Image illisible ou trop grande. Utilise JPG, PNG, GIF ou WebP.', 400);
    }
    $source = @imagecreatefromstring(file_get_contents($path));
    if (!$source) {
        throw new BattError('Impossible de lire cette image.', 400);
    }
    [$width, $height] = $info;
    $size = min($width, $height);
    $canvas = imagecreatetruecolor(500, 500);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagecopyresampled($canvas, $source, 0, 0, intdiv($width - $size, 2), intdiv($height - $size, 2),
        500, 500, $size, $size);
    ob_start();
    try {
        if (!imagejpeg($canvas, null, 85)) {
            throw new BattError('Impossible de préparer la photo.', 503);
        }
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}
