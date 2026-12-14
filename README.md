# FreshSupply

A PHP/MySQL web app for ordering fresh vegetables: customer accounts, cart and orders,
an admin panel, and email notifications.

## Setup

1. Copy `includes/config.example.php` to `includes/config.php` and fill in your own
   database, SMTP and admin settings. **Never commit `config.php`.**
2. Import your database schema (not included in this repo).
3. PHPMailer 6.9.3 is bundled in `vendor/phpmailer` and loaded by `includes/autoload.php`,
   so no Composer step is needed.
4. For SMTP, use an app password or a transactional email service (for example a
   Hostinger mailbox, Brevo or Resend). Do not reuse a personal account password.
5. Create a Google Apps Script web app from `docs/apps-script.gs` and set
   `GOOGLE_SCRIPT_URL` in `includes/config.php`.

## Notes

- `.htaccess` blocks web access to logs, scripts and tooling files.
- Demo data and phone numbers in this repo are placeholders.
- Hosting: Hostinger's GIT page deploys the live site from the `main` branch.
- Uploaded vegetable photos are kept in the database (table `veg_photos`), not in the site folder,
  so publishing cannot remove them. Include that table in database backups.
