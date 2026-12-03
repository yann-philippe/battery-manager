<?php

function battToday() {
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d');
}

function battDate($value) {
    if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)) {
        return null;
    }
    // L’UTC sert uniquement à compter des dates civiles, indépendamment des changements d’heure.
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
    return $date && $date->format('Y-m-d') === $value && $date->format('Y') !== '0000' ? $date : null;
}

function battCycle($value) {
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $cycle = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
    return $cycle === false ? null : $cycle;
}

function battSchedule(array $device, $today) {
    $last = battDate($device['lastCharge'] ?? null);
    $cycle = battCycle($device['cycle'] ?? null);
    $now = battDate($today);
    $next = $last && $cycle ? $last->modify('+' . $cycle . ' days') : null;
    if ($next && !battDate($next->format('Y-m-d'))) {
        $next = null;
    }
    $device['nextCharge'] = $next ? $next->format('Y-m-d') : null;
    $device['daysSince'] = $last ? (int) $last->diff($now)->format('%r%a') : null;
    $device['daysUntil'] = $next ? (int) $now->diff($next)->format('%r%a') : null;
    $days = $device['daysUntil'];
    $device['status'] = $days === null ? 'UNSCHEDULED' : ($days < 0 ? 'OVERDUE' : ($days <= 7 ? 'WARNING' : 'OK'));
    return $device;
}

function battAccountView(array $data) {
    $today = battToday();
    $data['devices'] = array_map(fn($device) => battSchedule($device, $today), $data['devices']);
    $counts = array_count_values(array_column($data['devices'], 'status'));
    $data['totalDevices'] = count($data['devices']);
    $data['overdueCount'] = $counts['OVERDUE'] ?? 0;
    $data['warningCount'] = $counts['WARNING'] ?? 0;
    return $data;
}
