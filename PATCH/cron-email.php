<?php
/**
 * cron-email.php - Vérification quotidienne et email backup
 * À lancer via cron : 0 12 * * * php /path/to/cron-email.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/batt-store.php';
require_once __DIR__ . '/batt-dates.php';
require_once __DIR__ . '/email-helper.php';

echo "🔍 Vérification quotidienne des batteries\n";
echo str_repeat("=", 60) . "\n";

$usersPath = USERS_PATH;
$files = glob($usersPath . '/*.json');

if (empty($files)) {
    echo "Aucun utilisateur trouvé.\n";
    exit(0);
}

echo "Utilisateurs trouvés : " . count($files) . "\n\n";

foreach ($files as $file) {
    try {
        $data = battReadAccount(basename($file, '.json'));
    } catch (BattError $e) {
        logError('Rapport batteries ignoré pour ' . basename($file) . ' : ' . $e->getMessage());
        continue;
    }
    
    if (!$data || empty($data['devices'])) {
        continue;
    }
    
    $userCode = $data['userCode'];
    $email = $data['email'] ?? '';
    
    echo "👤 Utilisateur : $userCode\n";
    
    if (empty($email)) {
        echo "   ⚠️  Pas d'email configuré - skip\n\n";
        continue;
    }
    
    echo "   📧 Email : $email\n";
    
    $today = battToday();
    $overdueDevices = [];
    $upcomingDevices = [];
    foreach ($data['devices'] as $device) {
        $device = battSchedule($device, $today);
        $daysUntil = $device['daysUntil'];
        if ($daysUntil === null) {
            continue;
        }
        if ($daysUntil < 0) {
            $overdueDevices[] = $device;
        } elseif ($daysUntil <= 3) {
            $upcomingDevices[] = $device;
        }
    }

    echo "   En retard : " . count($overdueDevices) . "\n";
    echo "   Bientôt (3j) : " . count($upcomingDevices) . "\n";
    
    // Envoyer email UNIQUEMENT si appareils en retard
    if (!empty($overdueDevices)) {
        echo "   📧 Envoi email...\n";
        
        $subject = '⚠️ ' . count($overdueDevices) . ' batterie' . (count($overdueDevices) > 1 ? 's' : '') . ' à vérifier';
        $message = buildEmailMessage($overdueDevices, $upcomingDevices, $userCode);
        
        $sent = sendEmail($email, $subject, $message);
        
        if ($sent) {
            echo "   ✅ Email envoyé à $email\n";
        } else {
            echo "   ❌ Échec envoi email\n";
        }
    } else {
        echo "   ✅ RAS - pas de batterie en retard\n";
    }
    
    echo "\n";
}

echo str_repeat("=", 60) . "\n";
echo "✅ Vérification terminée\n";

/**
 * Construire le contenu de l'email
 */
function buildEmailMessage($overdueDevices, $upcomingDevices, $userCode) {
    $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; }
        .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 10px 10px; }
        .device { background: white; padding: 15px; margin: 10px 0; border-radius: 8px; border-left: 4px solid #ff4757; }
        .device.upcoming { border-left-color: #ffa502; }
        .device-name { font-size: 18px; font-weight: bold; margin-bottom: 5px; }
        .device-info { font-size: 14px; color: #666; }
        .button { display: inline-block; background: #667eea; color: white; padding: 12px 30px; text-decoration: none; border-radius: 8px; margin: 20px 0; }
        .footer { text-align: center; padding: 20px; color: #999; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔋 Batteries à vérifier</h1>
        </div>
        <div class="content">';
    
    if (!empty($overdueDevices)) {
        $html .= '<h2 style="color: #ff4757;">🔴 URGENT - En retard</h2>';
        foreach ($overdueDevices as $device) {
            $days = abs($device['daysUntil']);
            $html .= '<div class="device">
                <div class="device-name">' . htmlspecialchars($device['name']) . '</div>
                <div class="device-info">
                    Type : ' . htmlspecialchars($device['type']) . '<br>
                    En retard de ' . $days . ' jour' . ($days > 1 ? 's' : '') . '<br>
                    Dernière vérif : ' . date('d/m/Y', strtotime($device['lastCharge'])) . '
                </div>
            </div>';
        }
    }
    
    if (!empty($upcomingDevices)) {
        $html .= '<h2 style="color: #ffa502;">🟡 Prochainement (dans 3 jours)</h2>';
        foreach ($upcomingDevices as $device) {
            $html .= '<div class="device upcoming">
                <div class="device-name">' . htmlspecialchars($device['name']) . '</div>
                <div class="device-info">
                    Type : ' . htmlspecialchars($device['type']) . '<br>
                    ' . ($device['daysUntil'] === 0 ? 'Aujourd’hui' : 'Dans ' . $device['daysUntil'] . ' jour' . ($device['daysUntil'] > 1 ? 's' : '')) . '<br>
                    Prochaine vérif : ' . date('d/m/Y', strtotime($device['nextCharge'])) . '
                </div>
            </div>';
        }
    }
    
    $appUrl = BASE_URL . '/?user=' . urlencode($userCode);
    
    $html .= '
            <div style="text-align: center;">
                <a href="' . $appUrl . '" class="button">Ouvrir l\'application</a>
            </div>
        </div>
        <div class="footer">
            Gestionnaire de Batteries<br>
            Tu reçois cet email car des batteries nécessitent attention.
        </div>
    </div>
</body>
</html>';
    
    return $html;
}
