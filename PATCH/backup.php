<?php

require_once __DIR__ . '/batt-devices.php';

try {
    $code = battUserCode($_POST['userCode'] ?? $_GET['userCode'] ?? '');
    battRequireAuth($code);
    if (!class_exists('ZipArchive')) {
        throw new BattError('L’extension PHP ZIP est indisponible.', 503);
    }
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    if ($action === 'export') {
        battExportBackup($code);
    }
    if ($action !== 'import') {
        throw new BattError('Action inconnue.', 400);
    }
    battPostOnly();
    battImportBackup($code);
} catch (Throwable $e) {
    battJsonError($e);
}

function battExportBackup($code) {
    $account = battPublicAccount(battAccountView(battExistingAccount(battReadAccount($code))));
    $path = tempnam(sys_get_temp_dir(), 'batt-export-');
    if (!$path) {
        throw new BattError('Impossible de préparer le ZIP.', 503);
    }
    try {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new BattError('Impossible de créer le ZIP.', 503);
        }
        if (!$zip->addFromString($code . '.json', battJson($account))) {
            throw new BattError('Impossible d’ajouter l’inventaire au ZIP.', 503);
        }
        foreach (array_unique(array_column($account['devices'], 'photoUrl')) as $url) {
            $name = battPhotoFilename($url, $code);
            if ($name && is_file(BASE_PATH . '/' . $url)) {
                if (!$zip->addFile(BASE_PATH . '/' . $url, 'photos/' . $name)) {
                    throw new BattError('Impossible d’ajouter les photos au ZIP.', 503);
                }
            }
        }
        if (!$zip->close()) {
            throw new BattError('Impossible de finaliser le ZIP.', 503);
        }
        $filename = 'battery_backup_' . $code . '_' . date('Y-m-d_H-i-s') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    } finally {
        @unlink($path);
    }
    exit;
}

function battReadBackup(ZipArchive $zip) {
    $jsonEntry = null;
    $photos = [];
    $size = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->statIndex($i);
        if (!$entry) {
            throw new BattError('Archive ZIP endommagée.', 400);
        }
        $name = $entry['name'];
        if (preg_match('/\A[a-z0-9_-]+\.json\z/i', $name)) {
            if ($jsonEntry !== null || $entry['size'] > 5 * 1024 * 1024) {
                throw new BattError('Le ZIP doit contenir un inventaire JSON unique.', 400);
            }
            $jsonEntry = $i;
        } elseif (preg_match('~\Aphotos/([a-z0-9_-]+\.(?:jpe?g|png|gif|webp))\z~i', $name, $matches)) {
            $size += $entry['size'];
            if ($entry['size'] > 10 * 1024 * 1024 || $size > 100 * 1024 * 1024 || isset($photos[$matches[1]])) {
                throw new BattError('Photos trop volumineuses ou fichiers en double dans le ZIP.', 400);
            }
            $photos[$matches[1]] = $i;
        }
    }
    $raw = $jsonEntry === null ? false : $zip->getFromIndex($jsonEntry, 5 * 1024 * 1024);
    $data = $raw === false ? null : json_decode($raw, true);
    if (!is_array($data) || !isset($data['devices']) || !is_array($data['devices'])
        || array_values($data['devices']) !== $data['devices']) {
        throw new BattError('Inventaire JSON manquant ou invalide.', 400);
    }

    $seen = [];
    foreach ($data['devices'] as &$device) {
        if (!is_array($device)) {
            throw new BattError('Fiche appareil invalide dans le backup.', 400);
        }
        $id = battDeviceId($device['id'] ?? null);
        if (isset($seen[$id])) {
            throw new BattError('Identifiant d’appareil en double dans le backup.', 400);
        }
        $seen[$id] = true;
        $device = array_replace($device, battDeviceFields($device));
    }
    unset($device);
    return [$data, $photos];
}

function battImportBackup($code) {
    $file = $_FILES['backup'] ?? [];
    $mode = $_POST['importMode'] ?? 'replace';
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
        || !in_array($mode, ['merge', 'replace'], true)) {
        throw new BattError('Fichier ZIP ou mode d’import invalide.', 400);
    }
    $zip = new ZipArchive();
    if ($zip->open($file['tmp_name'], ZipArchive::RDONLY) !== true) {
        throw new BattError('Impossible de lire le ZIP.', 400);
    }

    $imported = 0;
    $photosImported = 0;
    try {
        [$backup, $photos] = battReadBackup($zip);
        battAccountTransaction($code, function ($account) use ($code, $mode, $zip, $backup, $photos, &$imported, &$photosImported) {
            $account = battExistingAccount($account);
            $old = array_column($account['devices'], null, 'id');
            $new = $mode === 'merge' ? $account['devices'] : [];
            $kept = [];
            $imageTypes = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
            foreach ($backup['devices'] as $device) {
                $id = (string) $device['id'];
                if ($mode === 'merge' && isset($old[$id])) {
                    continue;
                }
                $previous = $old[$id] ?? [];
                $url = $device['photoUrl'] ?? null;
                $name = battPhotoFilename($url);
                unset($device['calendarEventId'], $device['calendarSyncPending'], $device['photoUrl']);
                if ($name && isset($photos[$name])) {
                    $bytes = $zip->getFromIndex($photos[$name], 10 * 1024 * 1024);
                    $image = $bytes === false ? false : @getimagesizefromstring($bytes);
                    if (!$image || !isset($imageTypes[$image[2]])) {
                        throw new BattError('Une photo du backup est illisible.', 400);
                    }
                    $device['photoUrl'] = battSavePhotoBytes($code, $bytes, $imageTypes[$image[2]]);
                    $photosImported++;
                } elseif (battPhotoFilename($url, $code) && is_file(BASE_PATH . '/' . $url)) {
                    $device['photoUrl'] = $url;
                }
                if (!empty($previous['calendarEventId'])) {
                    $device['calendarEventId'] = $previous['calendarEventId'];
                    $device['calendarSyncPending'] = true;
                }
                $kept[$id] = true;
                $new[] = battSchedule($device, battToday());
                $imported++;
            }

            if ($mode === 'replace') {
                foreach (array_diff_key($old, $kept) as $removed) {
                    if (!empty($removed['calendarEventId'])) {
                        $account['calendarDeletes'][] = $removed['calendarEventId'];
                    }
                }
                if (is_bool($backup['preferences']['hide18plus'] ?? null)) {
                    $account['preferences']['hide18plus'] = $backup['preferences']['hide18plus'];
                }
            }
            $email = $backup['email'] ?? '';
            if (($mode === 'replace' || empty($account['email']))
                && is_string($email) && ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $account['email'] = $email;
            }
            $account['devices'] = $new;
            $account['lastUpdate'] = date('c');
            return $account;
        });
    } finally {
        $zip->close();
    }
    jsonResponse(['success' => true, 'mode' => $mode, 'devicesImported' => $imported, 'photosImported' => $photosImported]);
}
