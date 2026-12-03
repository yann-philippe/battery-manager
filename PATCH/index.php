<?php
/**
 * index.php - Application principale Gestionnaire de Batteries
 * VERSION V5 - Menu paramètres + Backup/Restore + Hide18+ + Meilleure persistance
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/calendar-api.php';

$userCode = $_GET['user'] ?? $_SESSION['userCode'] ?? '';
if ($userCode === '') {
    include __DIR__ . '/login.html';
    exit;
}

try {
    $userCode = battUserCode($userCode);
    battRequireAuth($userCode);
    $userData = battExistingAccount(battReadAccount($userCode));
} catch (BattError $e) {
    if (in_array($e->getCode(), [401, 404], true)) {
        header('Location: ./login.html');
        exit;
    }
    http_response_code($e->getCode());
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Batt Manager</title><p>'
        . battHtml($e->getMessage()) . '</p><a href="./login.html">Retour à la connexion</a></html>';
    exit;
}

header('Cache-Control: no-store');
$_SESSION['userCode'] = $userCode;
$devices = $userData['devices'];
$userEmail = $userData['email'] ?? '';
$userPreferences = ($userData['preferences'] ?? []) + ['hide18plus' => false];

try {
    [$calendarStatus] = battCalendarConnection($userCode);
} catch (Throwable $e) {
    $calendarStatus = 'temporary_error';
}
$calendarConnected = $calendarStatus === 'connected';
$authSuccess = $calendarConnected && ($_GET['auth'] ?? '') === 'success';

function battScript($value) {
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Batteries">
    <meta name="theme-color" content="#667eea">
    <link rel="apple-touch-icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' rx='20' fill='%23667eea'/%3E%3Ctext x='50' y='70' font-size='60' text-anchor='middle' fill='white'%3E🔋%3C/text%3E%3C/svg%3E">
    <link rel="manifest" href="manifest.json">
    <title>Gestionnaire de Batteries V5</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        #cancelDeviceEdit[hidden] { display: none; }
        #cancelDeviceEdit { margin-top: 10px; }
        .calendar-status { gap: 12px; flex-wrap: wrap; }
    </style>
</head>

<body>
    <div class="container">
        <header>
            <div class="header-top">
                <div class="user-info">
                    &#x1F464; <?= htmlspecialchars($userCode) ?>
                </div>
                <div class="header-actions">
                    <button class="settings-btn" onclick="openSettings()" title="Paramètres">
                        &#x2699;&#xFE0F;
                    </button>
                    <button class="logout-btn" onclick="logout()">Déconnexion</button>
                </div>
            </div>
            
            <h1>&#x1F50B; Gestionnaire de Batteries</h1>
            <p class="subtitle">Maintenez vos batteries lithium-ion en parfait état</p>
            
            <div class="calendar-status <?= $calendarConnected ? 'connected' : '' ?>">
                <div>
                    <?php if ($calendarConnected): ?>
                        <strong>Google Calendar connecté</strong><br>
                        <small>Les rappels sont créés à 10 h, heure de Paris.</small>
                    <?php elseif ($calendarStatus === 'temporary_error'): ?>
                        <strong>Google Calendar temporairement indisponible</strong><br>
                        <small>Le lien est conservé. Réessaie la synchronisation plus tard.</small>
                    <?php elseif ($calendarStatus === 'unavailable'): ?>
                        <strong>Google Calendar indisponible sur ce serveur</strong>
                    <?php elseif ($calendarStatus === 'reconnect'): ?>
                        <strong>Autorisation Google Calendar à renouveler</strong>
                    <?php else: ?>
                        <strong>Google Calendar non connecté</strong>
                    <?php endif; ?>
                </div>
                <?php if ($calendarConnected || $calendarStatus === 'temporary_error'): ?>
                    <button class="calendar-btn" type="button" onclick="syncCalendar(this)">Synchroniser les rappels</button>
                <?php elseif ($calendarStatus !== 'unavailable'): ?>
                    <button class="calendar-btn" type="button" onclick="connectCalendar()">
                        <?= $calendarStatus === 'reconnect' ? 'Reconnecter Calendar' : 'Connecter Calendar' ?>
                    </button>
                <?php endif; ?>
            </div>
        </header>
        
        <?php if ($authSuccess): ?>
        <div class="alert success">
            &#x2705; Google Calendar connecté avec succès ! Les événements seront créés automatiquement.
        </div>
        <?php endif; ?>
        
        <div class="card" id="deviceForm">
            <h2 id="deviceFormTitle" style="margin-bottom: 20px;">Ajouter un appareil</h2>
            
            <div class="form-group">
                <label>Nom de l'appareil</label>
                <input type="text" id="deviceName" placeholder="ex: Sony A7 III">
            </div>
            
            <div class="form-group">
                <label>Type d'appareil</label>
                <select id="deviceType">
                    <option value="Appareil photo">&#x1F4F7; Appareil photo</option>
                    <option value="Batterie">&#x1F50B; Batterie amovible</option>
                    <option value="Drone">&#x1F681; Drone</option>
                    <option value="Stabilisateur">&#x1F3A5; Stabilisateur</option>
                    <option value="Microphone">&#x1F3A4; Microphone</option>
                    <option value="Eclairage">&#x1F4A1; Eclairage</option>
                    <option value="Ordinateur">&#x1F4BB; Ordinateur</option>
                    <option value="Tablette">&#x1F4F1; Tablette</option>
                    <option value="Smartphone">&#x1F4F1; Smartphone</option>
                    <option value="Ecouteurs">&#x1F3A7; Ecouteurs</option>
                    <option value="Casque audio">&#x1F3A7; Casque audio</option>
                    <option value="Enceinte portable">&#x1F50A; Enceinte portable</option>
                    <option value="Brosse a dents">&#x1FAA5; Brosse à dents électrique</option>
                    <option value="Tondeuse">&#x1FA92; Tondeuse / Rasoir</option>
                    <option value="Montre">&#x231A; Montre</option>
                    <option value="Console">&#x1F3AE; Console</option>
                    <option value="Manette">&#x1F3AE; Manette</option>
                    <option value="Clavier">&#x2328;&#xFE0F; Clavier</option>
                    <option value="Mobilite">&#x1F6F4; Mobilité</option>
                    <option value="Aspirateur">&#x1F9F9; Aspirateur</option>
                    <option value="Sextoy">&#x1F346; Sextoy</option>
                    <option value="Autre">&#x1F50C; Autre</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Dernière vérification</label>
                <input type="date" id="lastCharge">
            </div>
            
            <div class="form-group">
                <label>Cycle de vérification</label>
                <select id="cycle">
                    <option value="">Cycle à renseigner</option>
                    <option value="1">24h - TEST EMAIL</option>
                    <option value="60">2 mois - Usage hebdomadaire</option>
                    <option value="90" selected>3 mois - Usage mensuel</option>
                    <option value="120">4 mois - Usage occasionnel</option>
                    <option value="180">6 mois - Stockage</option>
                    <option value="270">9 mois - Stockage longue durée</option>
                    <option value="365">12 mois - Archivage</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Photo de l'appareil (optionnel)</label>
                <input type="file" id="devicePhoto" accept="image/jpeg,image/jpg,image/png,image/gif,image/webp" onchange="previewPhoto(this)">
                <div class="help-text">JPG, PNG, GIF ou WebP - Sera redimensionné en carré automatiquement</div>
                <div id="photoPreview" style="display: none; margin-top: 10px;">
                    <img id="previewImg" style="width: 100px; height: 100px; object-fit: cover; border-radius: 8px; border: 2px solid #e0e0e0;">
                </div>
            </div>
            
            <button class="primary" id="saveDeviceButton" onclick="saveDevice()">Ajouter l’appareil</button>
            <button class="settings-button secondary" id="cancelDeviceEdit" type="button" onclick="resetDeviceForm()" hidden>Annuler la modification</button>
        </div>
        
        <div id="devicesList"></div>
        
        <div id="emptyState" class="empty-state" style="display: none;">
            <div class="empty-icon">&#x1F50C;</div>
            <div>Aucun appareil enregistré.<br>Ajoutez votre premier appareil ci-dessus.</div>
        </div>
    </div>
    
    <!-- POPUP PARAMETRES V5 -->
    <div class="settings-overlay" id="settingsOverlay">
        <div class="settings-popup">
            <div class="settings-header">
                <h2>⚙️ Paramètres</h2>
                <button class="close-settings" onclick="closeSettings()">×</button>
            </div>
            
            <!-- Email -->
            <div class="settings-section">
                <h3>📧 Email de notification</h3>
                <?php if ($userEmail): ?>
                    <div class="email-display">
                        <strong>Email actuel :</strong> <?= htmlspecialchars($userEmail) ?>
                    </div>
                    <button class="settings-button" onclick="editEmail()">
                        ✏️ Modifier l'email
                    </button>
                <?php else: ?>
                    <button class="settings-button" onclick="editEmail()">
                        ➕ Ajouter un email
                    </button>
                <?php endif; ?>
            </div>
            
            <!-- Préférences affichage -->
            <div class="settings-section">
                <h3>👁️ Affichage</h3>
                <div class="settings-option">
                    <input type="checkbox" id="hide18plusCheckbox" <?= $userPreferences['hide18plus'] ? 'checked' : '' ?> onchange="toggleHide18Plus()">
                    <label for="hide18plusCheckbox">🔞 Masquer la catégorie sensible</label>
                </div>
            </div>
            
            <div class="settings-section">
                <h3>Mot de passe</h3>
                <form onsubmit="changePassword(event)">
                    <div class="form-group">
                        <label for="oldPassword">Mot de passe actuel</label>
                        <input type="password" id="oldPassword" autocomplete="current-password" required>
                    </div>
                    <div class="form-group">
                        <label for="newPassword">Nouveau mot de passe</label>
                        <input type="password" id="newPassword" autocomplete="new-password" minlength="6" required>
                    </div>
                    <button class="settings-button" type="submit">Modifier le mot de passe</button>
                </form>
            </div>

            <!-- Backup / Restore -->
            <div class="settings-section">
                <h3>💾 Sauvegarde et restauration</h3>
                
                <button class="settings-button secondary" onclick="exportBackup()">
                    ⬇️ Télécharger mon backup (.zip)
                </button>
                
                <div style="margin-top: 12px;">
                    <input type="file" id="backupFileInput" accept=".zip" class="hidden-file-input" onchange="handleBackupUpload(this)">
                    <button class="settings-button" onclick="document.getElementById('backupFileInput').click()">
                        ⬆️ Restaurer depuis un backup
                    </button>
                </div>
                
                <div class="backup-loading" id="backupLoading">
                    <div class="spinner"></div>
                    <p id="backupLoadingText">Traitement en cours...</p>
                </div>
            </div>
        </div>
    </div>
    
    <script src="batt-dates.js?v=6"></script>
    <script>
        const userCode = <?= battScript($userCode) ?>;
        const calendarConnected = <?= $calendarConnected ? 'true' : 'false' ?>;
        let devices = <?= battScript($devices) ?>;
        let userEmail = <?= battScript($userEmail) ?>;
        let userPreferences = <?= battScript($userPreferences) ?>;
        let editingId = null;
        let renderedDay = null;
        let draftId = null;

        async function requestSave(action, data = {}) {
            const response = await fetch('./save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ userCode, action, ...data })
            });
            const result = await response.json();
            if (!result.success) throw new Error(result.error);
            devices = result.data.devices;
            return result;
        }

        // V5 : Auto-refresh du token Remember Me toutes les heures
        setInterval(refreshAuthToken, 60 * 60 * 1000); // 1 heure
        
        async function refreshAuthToken() {
            const savedUserCode = localStorage.getItem('batteryUserCode');
            const savedToken = localStorage.getItem('batteryRememberToken');
            
            if (savedUserCode && savedToken && savedUserCode === userCode) {
                try {
                    const response = await fetch('./auth.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=verify_token&userCode=' + encodeURIComponent(savedUserCode) + '&token=' + encodeURIComponent(savedToken)
                    });
                    
                    const result = await response.json();
                    
                    if (result.success && result.rememberToken) {
                        localStorage.setItem('batteryRememberToken', result.rememberToken);
                        console.log('✅ Token rafraîchi automatiquement');
                    }
                } catch (err) {
                    console.error('Erreur refresh token:', err);
                }
            }
        }
        
        window.addEventListener('load', () => { setTodayDate(); renderDevices(); });
        document.addEventListener('visibilitychange', refreshDisplayedDate);
        window.addEventListener('pageshow', refreshDisplayedDate);
        setInterval(refreshDisplayedDate, 60 * 1000);

        function refreshDisplayedDate() {
            if (renderedDay === null || renderedDay === BattDates.today()) return;
            const input = document.getElementById('lastCharge');
            if (editingId === null && input.value === renderedDay) setTodayDate();
            renderDevices();
        }

        function setTodayDate() {
            document.getElementById('lastCharge').value = BattDates.today();
        }

        function previewPhoto(input) {
            const preview = document.getElementById('photoPreview');
            const previewImg = document.getElementById('previewImg');
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = e => { previewImg.src = e.target.result; preview.style.display = 'block'; };
                reader.readAsDataURL(input.files[0]);
            } else { preview.style.display = 'none'; }
        }
        
        function connectCalendar() {
            window.location.href = './auth-callback.php?action=connect&user=' + encodeURIComponent(userCode);
        }

        async function syncCalendar(button) {
            button.disabled = true;
            try {
                const result = await requestSave('sync_calendar');
                renderDevices();
                alert(result.message);
                if (['reconnect', 'disconnected', 'unavailable'].includes(result.calendarStatus) || !calendarConnected) {
                    location.href = './?user=' + encodeURIComponent(userCode);
                }
            } catch (err) {
                alert(err.message);
            } finally {
                button.disabled = false;
            }
        }

        async function changePassword(event) {
            event.preventDefault();
            const form = event.currentTarget;
            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            try {
                const response = await fetch('./auth.php', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'change_password', userCode,
                        password: document.getElementById('oldPassword').value,
                        newPassword: document.getElementById('newPassword').value
                    })
                });
                const result = await response.json();
                if (!result.success) throw new Error(result.error);
                localStorage.removeItem('batteryRememberToken');
                localStorage.removeItem('batteryUserCode');
                form.reset();
                alert('Mot de passe modifié.');
            } catch (err) {
                alert(err.message);
            } finally {
                button.disabled = false;
            }
        }
        
        // ===== MENU PARAMETRES V5 =====
        
        function openSettings() {
            document.getElementById('settingsOverlay').classList.add('show');
        }
        
        function closeSettings() {
            document.getElementById('settingsOverlay').classList.remove('show');
        }
        
        // Fermer en cliquant sur le fond
        document.getElementById('settingsOverlay').addEventListener('click', (e) => {
            if (e.target.id === 'settingsOverlay') {
                closeSettings();
            }
        });
        
        async function editEmail() {
            const email = prompt('Entrez votre adresse e-mail pour les notifications.', userEmail);
            if (email === null) return;
            if (email === '' && !confirm('Supprimer l’adresse e-mail de notification ?')) return;
            try {
                await requestSave('update_email', { email: email.trim() });
                location.reload();
            } catch (err) {
                alert(err.message);
            }
        }

        async function toggleHide18Plus() {
            const checkbox = document.getElementById('hide18plusCheckbox');
            checkbox.disabled = true;
            try {
                const result = await requestSave('update_preferences', { preferences: { hide18plus: checkbox.checked } });
                userPreferences = result.data.preferences;
                renderDevices();
            } catch (err) {
                checkbox.checked = userPreferences.hide18plus;
                alert(err.message);
            } finally {
                checkbox.disabled = false;
            }
        }

        async function exportBackup() {
            const loading = document.getElementById('backupLoading');
            document.getElementById('backupLoadingText').textContent = 'Création du backup…';
            loading.classList.add('show');
            try {
                const response = await fetch('./backup.php?action=export&userCode=' + encodeURIComponent(userCode));
                if (!response.ok) throw new Error((await response.json()).error);
                const filename = response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1]
                    || 'batt-backup.zip';
                const url = URL.createObjectURL(await response.blob());
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 30000);
            } catch (err) {
                alert(err.message);
            } finally {
                loading.classList.remove('show');
            }
        }

        async function handleBackupUpload(input) {
            if (!input.files || !input.files[0]) return;
            
            const file = input.files[0];
            
            // Demander le mode
            const mode = confirm(
                '🤔 Comment souhaitez-vous restaurer ce backup ?\n\n' +
                '✅ OK = FUSIONNER (ajouter aux données existantes)\n' +
                '❌ ANNULER = REMPLACER (écraser toutes les données)'
            ) ? 'merge' : 'replace';
            
            if (!confirm(
                mode === 'merge' 
                    ? '✅ Confirmer la FUSION ?\n\nVos données actuelles seront conservées et les nouvelles données du backup seront ajoutées.'
                    : '⚠️ Confirmer le REMPLACEMENT ?\n\nTOUTES vos données actuelles seront supprimées et remplacées par celles du backup !'
            )) {
                input.value = '';
                return;
            }
            
            const loadingDiv = document.getElementById('backupLoading');
            const loadingText = document.getElementById('backupLoadingText');
            
            loadingText.textContent = mode === 'merge' ? 'Fusion en cours...' : 'Remplacement en cours...';
            loadingDiv.classList.add('show');
            
            try {
                const formData = new FormData();
                formData.append('backup', file);
                formData.append('userCode', userCode);
                formData.append('importMode', mode);
                formData.append('action', 'import');
                
                const response = await fetch('./backup.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert(
                        '✅ Backup restauré avec succès !\n\n' +
                        'Mode : ' + (result.mode === 'merge' ? 'FUSION' : 'REMPLACEMENT') + '\n' +
                        'Appareils : ' + result.devicesImported + '\n' +
                        'Photos : ' + result.photosImported
                    );
                    location.reload();
                } else {
                    alert('❌ Erreur : ' + result.error);
                }
            } catch (err) {
                alert('❌ Erreur : ' + err.message);
            } finally {
                loadingDiv.classList.remove('show');
                input.value = '';
            }
        }
        
        function fillSelect(id, value) {
            const field = document.getElementById(id);
            field.querySelector('[data-legacy]')?.remove();
            if (![...field.options].some(option => option.value === String(value))) {
                const option = new Option(value, value);
                option.dataset.legacy = 'true';
                field.add(option);
            }
            field.value = value;
        }

        function editDevice(id) {
            const device = devices.find(item => String(item.id) === id);
            if (!device) return;
            editingId = id;
            document.getElementById('deviceFormTitle').textContent = 'Modifier un appareil';
            document.getElementById('saveDeviceButton').textContent = 'Enregistrer les modifications';
            document.getElementById('cancelDeviceEdit').hidden = false;
            document.getElementById('deviceName').value = device.name || '';
            document.getElementById('lastCharge').value = device.lastCharge || '';
            document.getElementById('devicePhoto').value = '';
            document.getElementById('photoPreview').style.display = 'none';
            fillSelect('deviceType', device.type || 'Autre');
            fillSelect('cycle', device.cycle ?? '');
            document.getElementById('deviceForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
            document.getElementById('deviceName').focus({ preventScroll: true });
        }

        function resetDeviceForm() {
            editingId = null;
            draftId = null;
            document.getElementById('deviceFormTitle').textContent = 'Ajouter un appareil';
            document.getElementById('saveDeviceButton').textContent = 'Ajouter l’appareil';
            document.getElementById('cancelDeviceEdit').hidden = true;
            document.getElementById('deviceName').value = '';
            document.getElementById('devicePhoto').value = '';
            document.getElementById('photoPreview').style.display = 'none';
            fillSelect('deviceType', 'Appareil photo');
            fillSelect('cycle', '90');
            setTodayDate();
        }

        async function saveDevice() {
            const button = document.getElementById('saveDeviceButton');
            const id = editingId;
            if (id === null && draftId === null) draftId = globalThis.crypto?.randomUUID?.() || String(Date.now());
            const device = {
                id: id ?? draftId,
                name: document.getElementById('deviceName').value.trim(),
                type: document.getElementById('deviceType').value,
                lastCharge: document.getElementById('lastCharge').value || null,
                cycle: Number(document.getElementById('cycle').value) || null
            };
            if (!device.name) { alert('Entre un nom d’appareil.'); return; }

            const photo = document.getElementById('devicePhoto').files[0];
            button.disabled = true;
            let result;
            try {
                result = await requestSave(id === null ? 'add' : 'update', { deviceId: id, device });
                if (photo) await sendPhoto(device.id, 'upload', photo);
                resetDeviceForm();
                renderDevices();
                alert(result.message);
            } catch (err) {
                if (result) {
                    resetDeviceForm();
                    renderDevices();
                }
                alert(result ? 'Fiche enregistrée. Erreur photo — ' + err.message : err.message);
            } finally {
                button.disabled = false;
            }
        }

        async function sendPhoto(deviceId, action, file = null) {
            const form = new FormData();
            form.append('userCode', userCode);
            form.append('deviceId', deviceId);
            form.append('action', action);
            if (file) form.append('photo', file);

            const response = await fetch('./upload-photo.php', { method: 'POST', body: form });
            const result = await response.json();
            if (!result.success) throw new Error(result.error);
            devices = result.data.devices;
        }

        function changePhoto(deviceId) {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/jpeg,image/png,image/gif,image/webp';
            input.onchange = async () => {
                if (!input.files[0]) return;
                try {
                    await sendPhoto(deviceId, 'upload', input.files[0]);
                    renderDevices();
                } catch (err) {
                    alert(err.message);
                }
            };
            input.click();
        }

        async function deletePhoto(deviceId) {
            if (!confirm('Supprimer la photo de cette fiche ?')) return;
            try {
                await sendPhoto(deviceId, 'delete');
                renderDevices();
            } catch (err) {
                alert(err.message);
            }
        }

        async function completeDevice(id) {
            const isMobile = window.innerWidth <= 768;
            if (isMobile) { if (!await showSlideToUnlock()) return; }
            else { if (!await showHoldToConfirm()) return; }

            try {
                const result = await requestSave('complete', { deviceId: id });
                renderDevices();
                alert(result.message);
            } catch (err) {
                alert(err.message);
            }
        }

        function showSlideToUnlock() {
            return new Promise((resolve) => {
                const overlay = document.createElement('div');
                overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.8);z-index:10000;display:flex;align-items:center;justify-content:center;padding:20px;';
                const container = document.createElement('div');
                container.style.cssText = 'background:white;border-radius:20px;padding:30px;width:100%;max-width:400px;';
                container.innerHTML = '<h2 style="margin-bottom:20px;text-align:center;">Réarmer la batterie ?</h2><div style="background:#4caf50;border-radius:50px;padding:20px;position:relative;overflow:hidden;touch-action:none;" id="slideContainer"><div style="position:absolute;left:0;top:0;height:100%;background:rgba(255,255,255,0.3);width:0%;transition:width 0.1s;" id="slideProgress"></div><div style="position:relative;text-align:center;color:white;font-weight:bold;font-size:18px;user-select:none;">Glisser pour confirmer</div></div><button id="cancelBtn" style="width:100%;margin-top:20px;padding:15px;background:#f5f5f5;border:none;border-radius:10px;font-size:16px;font-weight:600;cursor:pointer;">Annuler</button>';
                overlay.appendChild(container);
                document.body.appendChild(overlay);
                
                const slideContainer = document.getElementById('slideContainer');
                const slideProgress = document.getElementById('slideProgress');
                let startX = 0, isDragging = false;
                
                const handleStart = (e) => { isDragging = true; startX = e.touches ? e.touches[0].clientX : e.clientX; };
                const handleMove = (e) => {
                    if (!isDragging) return;
                    const currentX = e.touches ? e.touches[0].clientX : e.clientX;
                    const percent = Math.max(0, Math.min(100, ((currentX - startX) / slideContainer.offsetWidth) * 100));
                    slideProgress.style.width = percent + '%';
                    if (percent >= 100) { document.body.removeChild(overlay); resolve(true); }
                };
                const handleEnd = () => { isDragging = false; slideProgress.style.width = '0%'; };
                
                slideContainer.addEventListener('touchstart', handleStart);
                slideContainer.addEventListener('touchmove', handleMove);
                slideContainer.addEventListener('touchend', handleEnd);
                slideContainer.addEventListener('mousedown', handleStart);
                document.addEventListener('mousemove', handleMove);
                document.addEventListener('mouseup', handleEnd);
                document.getElementById('cancelBtn').onclick = () => { document.body.removeChild(overlay); resolve(false); };
            });
        }
        
        function showHoldToConfirm() {
            return new Promise((resolve) => {
                const overlay = document.createElement('div');
                overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.8);z-index:10000;display:flex;align-items:center;justify-content:center;padding:20px;';
                const container = document.createElement('div');
                container.style.cssText = 'background:white;border-radius:20px;padding:40px;width:100%;max-width:500px;';
                container.innerHTML = '<h2 style="margin-bottom:20px;text-align:center;">Réarmer la batterie ?</h2><button id="holdBtn" style="width:100%;padding:60px 20px;background:#4caf50;color:white;border:none;border-radius:12px;font-size:20px;font-weight:bold;cursor:pointer;position:relative;overflow:hidden;"><div style="position:absolute;left:0;top:0;height:100%;background:rgba(255,255,255,0.3);width:0%;" id="holdProgress"></div><div style="position:relative;z-index:1;">Maintenir 3 secondes</div></button><button id="cancelBtn" style="width:100%;margin-top:20px;padding:15px;background:#f5f5f5;border:none;border-radius:10px;font-size:16px;font-weight:600;cursor:pointer;">Annuler</button>';
                overlay.appendChild(container);
                document.body.appendChild(overlay);
                
                const holdBtn = document.getElementById('holdBtn');
                const holdProgress = document.getElementById('holdProgress');
                let startTime = 0, animationFrame = null;
                
                const animate = () => {
                    const percent = Math.min(100, ((Date.now() - startTime) / 3000) * 100);
                    holdProgress.style.width = percent + '%';
                    if (percent >= 100) { document.body.removeChild(overlay); resolve(true); }
                    else { animationFrame = requestAnimationFrame(animate); }
                };
                
                holdBtn.onmousedown = () => { startTime = Date.now(); animate(); };
                holdBtn.onmouseup = holdBtn.onmouseleave = () => { if (animationFrame) { cancelAnimationFrame(animationFrame); animationFrame = null; } holdProgress.style.width = '0%'; };
                document.getElementById('cancelBtn').onclick = () => { if (animationFrame) cancelAnimationFrame(animationFrame); document.body.removeChild(overlay); resolve(false); };
            });
        }
        
        async function deleteDevice(id) {
            if (!confirm('Supprimer cet appareil ?')) return;
            try {
                const result = await requestSave('delete', { deviceId: id });
                if (editingId === id) resetDeviceForm();
                renderDevices();
                alert(result.message);
            } catch (err) {
                alert(err.message);
            }
        }

        function escapeHtml(value = '') {
            const chars = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
            return String(value).replace(/[&<>"']/g, char => chars[char]);
        }

        function dayLabel(days) {
            return days + (days === 1 ? ' jour' : ' jours');
        }

        function renderDevices() {
            const list = document.getElementById('devicesList');
            const empty = document.getElementById('emptyState');
            renderedDay = BattDates.today();
            if (!devices.length) {
                list.innerHTML = '';
                empty.style.display = 'block';
                return;
            }
            empty.style.display = 'none';

            const sorted = devices.map(device => BattDates.schedule(device, renderedDay))
                .sort((a, b) => (a.daysUntil ?? Infinity) - (b.daysUntil ?? Infinity));
            list.innerHTML = '<div class="devices-grid">' + sorted.map(device => {
                const id = escapeHtml(JSON.stringify(String(device.id)));
                const name = escapeHtml(device.name);
                const type = escapeHtml(device.type);
                const hidden = device.type === 'Sextoy' && userPreferences.hide18plus ? ' hidden-18plus' : '';
                const { status, daysUntil, daysSince } = device;
                const overdue = status === 'OVERDUE';
                const unscheduled = status === 'UNSCHEDULED';
                const warning = status === 'WARNING' || unscheduled;
                const card = overdue ? 'overdue' : warning ? 'warning' : '';
                const badge = overdue ? 'status-urgent' : warning ? 'status-warning' : 'status-ok';
                const statusText = unscheduled ? 'Échéance à renseigner' : overdue
                    ? '⚠️ En retard de ' + dayLabel(-daysUntil)
                    : daysUntil === 0 ? '🔔 Aujourd’hui' : 'Dans ' + dayLabel(daysUntil);
                const lastText = daysSince === null ? 'À renseigner' : daysSince < 0
                    ? 'Dans ' + dayLabel(-daysSince) : daysSince === 0 ? 'Aujourd’hui' : dayLabel(daysSince);
                const linked = device.calendarEventId && calendarConnected;
                const calendar = device.calendarSyncPending && (linked || calendarConnected)
                    ? '<span class="calendar-badge">Rappel à synchroniser</span>'
                    : linked ? '<span class="calendar-badge">📅 Calendar</span>' : '';
                const photo = typeof device.photoUrl === 'string'
                    && /^photos\/[a-z0-9_-]+\/[a-z0-9_-]+\.(?:jpe?g|png|gif|webp)$/i.test(device.photoUrl)
                    && device.photoUrl.split('/')[1] === userCode ? escapeHtml(device.photoUrl) : '';
                const photoHtml = photo ? `
                    <div>
                        <img src="${photo}" class="device-photo" alt="${name}">
                        <div class="photo-actions">
                            <button class="photo-btn change" onclick="changePhoto(${id})" aria-label="Changer la photo">✏️</button>
                            <button class="photo-btn delete" onclick="deletePhoto(${id})" aria-label="Supprimer la photo">🗑️</button>
                        </div>
                    </div>` : '';

                return `
                    <div class="device-card ${card}${hidden}">
                        ${photo ? '<div class="device-with-photo">' : ''}
                        ${photoHtml}
                        <div class="${photo ? 'device-content' : ''}">
                            <div class="device-header">
                                <div>
                                    <div class="device-name">${name} ${calendar}</div>
                                    <div class="device-type">${type}</div>
                                </div>
                                <button class="delete-btn" onclick="deleteDevice(${id})" aria-label="Supprimer l’appareil">&times;</button>
                            </div>
                            <div class="device-info">
                                <div class="info-item"><span class="info-label">Dernière vérif.</span><span class="info-value">${BattDates.format(device.lastCharge)}</span></div>
                                <div class="info-item"><span class="info-label">Il y a</span><span class="info-value">${lastText}</span></div>
                                <div class="info-item"><span class="info-label">Prochaine vérif.</span><span class="info-value">${BattDates.format(device.nextCharge)}</span></div>
                                <div class="info-item"><span class="info-label">Cycle</span><span class="info-value">${device.cycle ? escapeHtml(device.cycle) + ' jours' : 'À renseigner'}</span></div>
                            </div>
                            <div class="status-badge ${badge}">${statusText}</div>
                            ${photo ? '' : `<button class="action-btn" style="background:#2196F3;margin-top:12px;" onclick="changePhoto(${id})">📷 Ajouter une photo</button>`}
                            <button class="action-btn" style="background:#546577;margin-top:12px;" onclick="editDevice(${id})">Modifier la fiche</button>
                            ${unscheduled ? '' : `<button class="action-btn complete-btn ${overdue ? 'urgent' : ''}" onclick="completeDevice(${id})">✓ Vérification effectuée · Réarmer</button>`}
                        </div>
                        ${photo ? '</div>' : ''}
                    </div>`;
            }).join('') + '</div>';
        }

        function logout() {
            if (confirm('Te déconnecter ?')) window.location.href = './logout.php';
        }
    </script>
</body>
</html>