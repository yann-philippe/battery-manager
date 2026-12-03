# Batt Manager V6

Le dossier `PATCH` contient les fichiers à mettre à jour. Le dossier `RESTAURATION` contient les données reconstituées pour `utilisateur-exemple`. Les chemins ci-dessous sont relatifs au dossier qui sert actuellement l’application, typiquement `public_html/batt/`.

## Installation avec le gestionnaire de fichiers cPanel

1. Avant de remplacer des fichiers, télécharge une copie du dossier Batt Manager. Garde en particulier `users/`, `photos/`, `config.php` et `vendor/`. Cherche aussi si une sauvegarde de l’hébergeur contient une version valide de `users/utilisateur-exemple.json`. Un JSON original peut contenir des appareils absents du rapport et les identifiants Google Calendar.
2. Décompresse ce ZIP sur ton ordinateur. Envoie **le contenu de `PATCH/`** à la racine de l’application, à côté du `config.php` existant. Conserve ta configuration, les dépendances déjà en place et les autres fichiers des dossiers `users/` et `photos/`. Active l’affichage des fichiers cachés dans cPanel pour copier `users/.htaccess` et `downloads/.htaccess`. Si l’un existe déjà, ajoute sa directive `Require all denied` au fichier existant.
3. Si tu as retrouvé un JSON d’origine valide, privilégie-le. Sinon, renomme le JSON vide en `utilisateur-exemple.avant-v6.json.corrompu`. Copie `RESTAURATION/photos/utilisateur-exemple/` vers `photos/utilisateur-exemple/` et conserve les JPEG en place si le nom existe déjà. Copie ensuite `RESTAURATION/users/utilisateur-exemple.json` vers `users/utilisateur-exemple.json`. Garde le fichier `users/utilisateur-exemple.token` existant, s’il existe.
4. Ouvre Batt Manager et reconnecte-toi avec le mot de passe provisoire communiqué dans la conversation. Change-le dans **Paramètres → Mot de passe**. Renseigne aussi l’adresse de notification si tu utilises les e-mails.
5. Vérifie que la fiche Parkside affiche la photo et la prochaine vérification du **13 janvier 2026**. Teste **Paramètres → Sauvegarde et restauration → Télécharger mon backup**. Depuis une fenêtre privée, le chemin web `/batt/users/utilisateur-exemple.json` doit répondre par un refus d’accès ou une page introuvable. Si le serveur ignore les fichiers `.htaccess`, bloque les accès HTTP directs à `users/` et `downloads/` dans sa configuration avant de remettre l’application en service.

Déployer les fichiers PHP et JavaScript ensemble. PHP 7.4 ou supérieur est requis. L’export et l’import utilisent l’extension ZIP, le redimensionnement des photos utilise GD et Google Calendar utilise cURL. Le cron d’e-mail continue à utiliser PHPMailer installé sur le serveur.

## Inventaire retrouvé

Les **52 fiches** viennent du rapport `listing.docx` du 19 novembre 2026. Il liste les appareils en retard à la date du rapport. Les dates de dernière vérification et les catégories viennent du rapport. Pour chaque fiche, un seul des cycles proposés dans la V5 reproduit le retard du rapport lorsqu’on applique son ancien calcul, y compris son décalage d’un jour à certains changements d’heure. Les prochaines vérifications ont ensuite été calculées en jours civils.

Les identifiants ont été repris des noms de fichiers photo, selon la convention de la V5. Les photos identiques entre plusieurs fiches du même modèle ont été attribuées dans l’ordre du rapport et des noms de fichiers. Deux JPEG sont dans `RESTAURATION/photos_non_associees/` et peuvent être conservés à part.

- `1765032074441.jpg` est un doublon exact de la photo du Lume Cube.
- `1765034003263.jpg` montre une batterie FB-NP-F550 de 2 200 mAh, absente du rapport.

Le rapport ne contient ni l’adresse de notification, ni les préférences d’affichage, ni les identifiants des anciens événements Google, ni les appareils qui n’étaient pas en retard ce jour-là. Le JSON peut être complété ensuite depuis Batt Manager.

## Sauvegardes

Batt Manager écrit le nouveau JSON dans un fichier temporaire, puis le remplace en une seule opération. Les écritures d’un même compte sont sérialisées. Un fichier vide ou illisible déclenche un message et reste disponible pour diagnostic. Une ancienne page ouverte ne peut plus renvoyer une liste complète pour remplacer l’inventaire serveur.

Les versions précédentes sont dans `users/.snapshots/`, à raison de dix par compte pour chacun des flux d’écriture. Les fichiers `*.inventory.*.json` correspondent aux versions précédant une modification de l’inventaire ou des préférences. Les anciennes photos restent disponibles pour que ces versions gardent leurs références. Le ZIP téléchargé depuis l’application contient l’inventaire et les photos associées. En cas de fichier vide, restaure via cPanel une copie d’un JSON valide avant de te reconnecter.

La V5 fournie contenait des identifiants en clair. Si des copies sont hébergées dans le dossier public, retire les archives anciennes, les notes de production et les journaux du dossier servi. Renouvelle les secrets OAuth et SMTP s’ils ont été exposés publiquement. Mets ensuite à jour `config.php` sur le serveur.

## Google Calendar

La V6 réutilise un jeton existant valide et conserve les jetons lors d’un échec de renouvellement. Si Google a révoqué l’autorisation, le bouton **Reconnecter Calendar** permet de la renouveler. En cas d’échec temporaire, **Synchroniser les rappels** permet de relancer les opérations en attente. Les dates de vérification locales sont enregistrées avant la tentative Google. Les événements déjà associés sont mis à jour à chaque réarmement.

Le JSON reconstitué ne contient aucun identifiant d’événement historique. Il n’ajoute pas de rappels en masse pour les fiches déjà en retard. Un nouvel événement pourra être créé au prochain réarmement. Si les déconnexions reviennent après environ sept jours, vérifie si l’écran de consentement OAuth est configuré en mode externe **Test**, qui limite la durée des jetons de renouvellement pour Calendar.

La synchronisation a été testée localement avec un service Google simulé, y compris la prise en charge d’un jeton expiré, d’un échec temporaire et d’un jeton révoqué. Sur l’hébergement, vérifie la connexion avec ton compte Google, l’URI de redirection de `config.php` et la création du rappel d’une fiche de test.
