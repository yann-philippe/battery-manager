<?php

require_once __DIR__ . '/batt-devices.php';

const BATT_GOOGLE_SCOPE = 'https://www.googleapis.com/auth/calendar.events';
const BATT_GOOGLE_EVENTS = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

function battCalendarAvailable() {
    return function_exists('curl_init') && defined('GOOGLE_CLIENT_ID')
        && defined('GOOGLE_CLIENT_SECRET') && defined('GOOGLE_REDIRECT_URI')
        && GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}

function battGoogleRequest($method, $url, $body = null, $token = null) {
    $curl = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = $token === null ? 'Content-Type: application/x-www-form-urlencoded' : 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, $token === null ? http_build_query($body) : battJson($body));
    }
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 7,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($response === false) {
        return [0, []];
    }
    $data = json_decode($response, true);
    return [$status, is_array($data) ? $data : []];
}

function battOAuthRequest(array $params) {
    return battGoogleRequest('POST', 'https://oauth2.googleapis.com/token', $params + [
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
    ]);
}

function battValidAccessToken($value) {
    return is_string($value) && $value !== '' && !preg_match('/[\r\n]/', $value);
}

function battNewGoogleToken(array $token, $refresh = null) {
    if (!battValidAccessToken($token['access_token'] ?? null) || (int) ($token['expires_in'] ?? 0) <= 0) {
        return null;
    }
    $token['created'] = time();
    $token['refresh_token'] = $token['refresh_token'] ?? $refresh;
    return $token;
}

function battCalendarConnection($code, $forceRefresh = false) {
    if (!battCalendarAvailable()) {
        return ['unavailable', null];
    }
    $path = getUserTokenFile(battUserCode($code));
    if (!is_file($path)) {
        return ['disconnected', null];
    }
    return battWithLock($path, function () use ($path, $forceRefresh) {
        try {
            $token = battReadJson($path) ?? [];
        } catch (BattError $e) {
            return ['reconnect', null];
        }
        $access = $token['access_token'] ?? null;
        if (!$forceRefresh && battValidAccessToken($access)
            && (int) ($token['created'] ?? 0) + (int) ($token['expires_in'] ?? 0) > time() + 60) {
            return ['connected', $access];
        }
        $refresh = $token['refresh_token'] ?? null;
        if (!is_string($refresh) || $refresh === '') {
            return ['reconnect', null];
        }
        [$status, $response] = battOAuthRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        if (($response['error'] ?? '') === 'invalid_grant') {
            return ['reconnect', null];
        }
        $new = $status === 200 ? battNewGoogleToken($response, $refresh) : null;
        if ($new === null) {
            logError('Google Calendar : échec du rafraîchissement OAuth (HTTP ' . $status . ').');
            return ['temporary_error', null];
        }
        battAtomicWrite($path, battJson($new));
        return ['connected', $new['access_token']];
    });
}

function battCalendarRequest($code, &$token, $method, $path = '', $body = null) {
    [$status, $data] = battGoogleRequest($method, BATT_GOOGLE_EVENTS . $path, $body, $token);
    if ($status === 401) {
        [$connection, $new] = battCalendarConnection($code, true);
        if ($connection === 'connected') {
            $token = $new;
            return battGoogleRequest($method, BATT_GOOGLE_EVENTS . $path, $body, $token);
        }
    }
    return [$status, $data];
}

function battCalendarEventId($code, array $device) {
    return 'batt' . hash('sha256', $code . '/' . $device['id'] . '/' . $device['nextCharge']);
}

function battSyncCalendarEvent($code, array $device, &$token) {
    $eventId = $device['calendarEventId'] ?? null;
    $date = new DateTimeImmutable($device['nextCharge'] . ' 10:00', new DateTimeZone('Europe/Paris'));
    $event = [
        'summary' => '🔋 Vérifier batterie : ' . $device['name'],
        'description' => sprintf("Type : %s\nCycle : %d jours\nDernière vérif : %s\n\nVérifier la charge de la batterie.\nSi < 30 %% : recharger à ~50–60 %%.\n\n%s/?user=%s",
            $device['type'], $device['cycle'], $device['lastCharge'], BASE_URL, rawurlencode($code)),
        'start' => ['dateTime' => $date->format('c'), 'timeZone' => 'Europe/Paris'],
        'end' => ['dateTime' => $date->modify('+30 minutes')->format('c'), 'timeZone' => 'Europe/Paris'],
        'reminders' => ['useDefault' => false, 'overrides' => [
            ['method' => 'popup', 'minutes' => 60], ['method' => 'popup', 'minutes' => 1440],
        ]],
        'colorId' => '9',
    ];
    if (is_string($eventId) && $eventId !== '') {
        [$status, $data] = battCalendarRequest($code, $token, 'PATCH', '/' . rawurlencode($eventId), $event);
        if ($status === 200 && ($data['status'] ?? '') !== 'cancelled') {
            return $eventId;
        }
        if (!in_array($status, [200, 404, 410], true)) {
            return null;
        }
    }

    $newId = battCalendarEventId($code, $device);
    [$status, $data] = battCalendarRequest($code, $token, 'POST', '', $event + ['id' => $newId]);
    if ($status === 409) {
        // Une requête précédente a pu créer l’événement avant une coupure.
        [$status, $data] = battCalendarRequest($code, $token, 'PATCH', '/' . $newId, $event);
    }
    return in_array($status, [200, 201], true) && ($data['status'] ?? '') !== 'cancelled' ? $newId : null;
}

function battSyncCalendar($code, $deviceId) {
    $state = 'connected';
    $data = battAccountTransaction($code, function ($account) use ($code, $deviceId, &$state) {
        $account = battExistingAccount($account);
        if ($deviceId !== null && !is_file(getUserTokenFile($code))) {
            $state = 'disconnected';
            return $account;
        }
        [$state, $token] = battCalendarConnection($code);
        if ($state !== 'connected') {
            return $account;
        }

        $deadline = microtime(true) + 4;
        $today = battToday();
        $failures = false;
        $remaining = [];
        foreach (array_unique($account['calendarDeletes'] ?? []) as $id) {
            if (microtime(true) >= $deadline || $failures) {
                $remaining[] = $id;
                continue;
            }
            [$status] = battCalendarRequest($code, $token, 'DELETE', '/' . rawurlencode($id));
            if (!in_array($status, [200, 204, 404, 410], true)) {
                $remaining[] = $id;
                $failures = true;
            }
        }
        if (isset($account['calendarDeletes'])) {
            $account['calendarDeletes'] = $remaining;
        }

        foreach ($account['devices'] as &$device) {
            if ($deviceId !== null && (string) ($device['id'] ?? '') !== $deviceId) {
                continue;
            }
            $schedule = battSchedule($device, $today);
            $needsSync = !empty($device['calendarSyncPending'])
                || (empty($device['calendarEventId']) && $schedule['daysUntil'] !== null && $schedule['daysUntil'] >= 0);
            if (!$needsSync) {
                continue;
            }
            if ($deviceId === null && empty($device['calendarEventId'])
                && $schedule['daysUntil'] !== null && $schedule['daysUntil'] < 0) {
                continue;
            }
            if (microtime(true) >= $deadline || $failures) {
                $state = 'pending';
                break;
            }
            if ($schedule['nextCharge'] === null) {
                if (!empty($device['calendarEventId'])) {
                    [$status] = battCalendarRequest($code, $token, 'DELETE', '/' . rawurlencode($device['calendarEventId']));
                    if (!in_array($status, [200, 204, 404, 410], true)) {
                        $failures = true;
                        break;
                    }
                    unset($device['calendarEventId']);
                }
                unset($device['calendarSyncPending']);
                continue;
            }
            $id = battSyncCalendarEvent($code, $schedule, $token);
            if ($id === null) {
                $failures = true;
                break;
            }
            $device['calendarEventId'] = $id;
            unset($device['calendarSyncPending']);
        }
        unset($device);
        if ($failures || $remaining) {
            $state = 'pending';
        }
        return $account;
    }, 'calendar');
    return [$data, $state];
}
