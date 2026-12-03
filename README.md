[English version](README.en.md)

# Battery Manager

Ensemble de scripts PHP et JavaScript pour Batt-Manager, version 6, regroupés dans le dossier `PATCH/`.

## Fonctionnalités

Cette liste est établie d'après le nom et le rôle apparent de chaque fichier du dépôt.

- Authentification : `auth.php`, `auth-callback.php` et `logout.php` gèrent la connexion, le retour d'authentification et la déconnexion.
- Point d'entrée de l'application : `index.php`.
- API : `api.php` et `calendar-api.php` (calendrier).
- Données : `batt-store.php` (stockage), `batt-devices.php` (appareils), `batt-dates.php` et `batt-dates.js` (dates, côté serveur et côté navigateur), `save.php` (enregistrement).
- Sauvegarde : `backup.php`.
- Photos : `upload-photo.php` pour l'envoi de photos.
- E-mails : `cron-email.php`, conçu pour être appelé par une tâche planifiée.
- Les dossiers `downloads/` et `users/` contiennent chacun un fichier `.htaccess`.

## Installation

Le projet n'a pas de procédure de compilation : il s'agit de fichiers PHP et JavaScript à déployer tels quels.

1. Disposer d'un serveur web avec PHP (Apache recommandé, les dossiers `downloads/` et `users/` utilisent des fichiers `.htaccess`).
2. Copier le contenu du dossier `PATCH/` à la racine de l'installation Batt-Manager, ou dans le dossier web de votre choix.
3. Vérifier que PHP a les droits d'écriture sur les dossiers qui reçoivent des données (`users/`, `downloads/`).

Les instructions complètes de l'auteur se trouvent dans `LISEZ-MOI.md`.

## Utilisation

- Ouvrir `index.php` dans un navigateur depuis le serveur web.
- Pour les rappels par e-mail, planifier l'exécution de `cron-email.php` (tâche cron ou équivalent) à la fréquence souhaitée.

## Structure du projet

```
LISEZ-MOI.md
PATCH/
  index.php, api.php, save.php
  auth.php, auth-callback.php, logout.php
  batt-store.php, batt-devices.php, batt-dates.php, batt-dates.js
  calendar-api.php
  backup.php, upload-photo.php, cron-email.php
  downloads/  (.htaccess)
  users/      (.htaccess)
```

## Licence

Projet publié sous licence MIT.

## Auteur

Yann PHILIPPE - FLOWIM
