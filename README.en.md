[Version française](README.md)

# Battery Manager

Set of PHP and JavaScript scripts for Batt-Manager, version 6, grouped in the `PATCH/` folder.

## Features

This list is based on the name and apparent role of each file in the repository.

- Authentication: `auth.php`, `auth-callback.php` and `logout.php` handle sign-in, the authentication callback and sign-out.
- Application entry point: `index.php`.
- API: `api.php` and `calendar-api.php` (calendar).
- Data: `batt-store.php` (storage), `batt-devices.php` (devices), `batt-dates.php` and `batt-dates.js` (dates, server side and browser side), `save.php` (saving).
- Backup: `backup.php`.
- Photos: `upload-photo.php` for photo uploads.
- E-mail: `cron-email.php`, meant to be called by a scheduled task.
- The `downloads/` and `users/` folders each contain an `.htaccess` file.

## Installation

There is no build step: the project consists of PHP and JavaScript files to deploy as they are.

1. Use a web server with PHP (Apache recommended, since `downloads/` and `users/` use `.htaccess` files).
2. Copy the contents of the `PATCH/` folder to the root of your Batt-Manager installation, or to the web folder of your choice.
3. Make sure PHP has write access to the folders that receive data (`users/`, `downloads/`).

The author's full instructions are in `LISEZ-MOI.md` (in French).

## Usage

- Open `index.php` in a browser through the web server.
- For e-mail reminders, schedule `cron-email.php` (cron job or equivalent) at the frequency you need.

## Project structure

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

## License

Released under the MIT license.

## Author

Yann PHILIPPE - FLOWIM
