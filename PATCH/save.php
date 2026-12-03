<?php

require_once __DIR__ . '/batt-devices.php';
require_once __DIR__ . '/calendar-api.php';

try {
    battPostOnly();
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        throw new BattError('Requête JSON invalide.', 400);
    }

    $code = battUserCode($input['userCode'] ?? '');
    battRequireAuth($code);
    $action = $input['action'] ?? '';
    $id = null;
    $message = '';
    $account = battAccountTransaction($code, function ($account) use ($input, $action, &$id, &$message) {
        $account = battExistingAccount($account);
        $devices = &$account['devices'];
        $now = battToday();
        switch ($action) {
            case 'add':
                if (!is_array($input['device'] ?? null)) {
                    throw new BattError('Fiche appareil manquante.', 400);
                }
                $id = battDeviceId($input['device']['id'] ?? null);
                if (in_array($id, array_map('strval', array_column($devices, 'id')), true)) {
                    $message = 'Appareil déjà enregistré.';
                    return $account;
                }
                $device = battDeviceFields($input['device']) + ['id' => $input['device']['id'], 'createdAt' => date('c')];
                $device['calendarSyncPending'] = true;
                $devices[] = battSchedule($device, $now);
                $message = 'Appareil ajouté.';
                break;
            case 'update':
            case 'complete':
            case 'delete':
                $id = battDeviceId($input['deviceId'] ?? null);
                $index = battDeviceIndex($devices, $id);
                $device = $devices[$index];
                if ($action === 'delete') {
                    if (!empty($device['calendarEventId'])) {
                        $account['calendarDeletes'][] = $device['calendarEventId'];
                    } elseif (!empty($device['calendarSyncPending'])) {
                        $schedule = battSchedule($device, $now);
                        if ($schedule['nextCharge'] !== null) {
                            $account['calendarDeletes'][] = battCalendarEventId($account['userCode'] ?? $input['userCode'], $schedule);
                        }
                    }
                    array_splice($devices, $index, 1);
                    $message = 'Appareil supprimé.';
                    break;
                }
                if ($action === 'update') {
                    if (!is_array($input['device'] ?? null)) {
                        throw new BattError('Fiche appareil manquante.', 400);
                    }
                    $device = array_replace($device, battDeviceFields($input['device']));
                    $message = 'Appareil mis à jour.';
                } else {
                    if (!battCycle($device['cycle'] ?? null)) {
                        throw new BattError('Renseigne un cycle avant de réarmer l’appareil.', 400);
                    }
                    $device['lastCharge'] = $now;
                    $message = 'Vérification enregistrée.';
                }
                $device['calendarSyncPending'] = true;
                $devices[$index] = battSchedule($device, $now);
                break;
            case 'update_email':
                $email = $input['email'] ?? '';
                if (!is_string($email) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                    throw new BattError('Adresse e-mail invalide.', 400);
                }
                $account['email'] = $email;
                $message = 'E-mail mis à jour.';
                break;
            case 'update_preferences':
                $hide = $input['preferences']['hide18plus'] ?? null;
                if (!is_bool($hide)) {
                    throw new BattError('Préférence invalide.', 400);
                }
                $account['preferences']['hide18plus'] = $hide;
                $message = 'Préférences mises à jour.';
                break;
            case 'sync_calendar':
                return $account;
            default:
                throw new BattError('Action inconnue. Recharge la page avant de réessayer.', 400);
        }
        $account['lastUpdate'] = date('c');
        return $account;
    });

    $sync = null;
    if ($id !== null || $action === 'sync_calendar') {
        try {
            [$account, $sync] = battSyncCalendar($code, $id);
        } catch (Throwable $e) {
            logError('Synchronisation Calendar différée : ' . get_class($e));
            $sync = 'temporary_error';
        }
        if ($action === 'sync_calendar') {
            $message = $sync === 'connected' ? 'Rappels synchronisés.' : 'Synchronisation des rappels en attente.';
        } elseif ($sync !== 'connected' && $sync !== 'disconnected') {
            $message .= ' Synchronisation Calendar en attente.';
        }
    }

    jsonResponse([
        'success' => true,
        'message' => $message,
        'calendarStatus' => $sync,
        'data' => battPublicAccount(battAccountView($account)),
    ]);
} catch (Throwable $e) {
    battJsonError($e);
}
