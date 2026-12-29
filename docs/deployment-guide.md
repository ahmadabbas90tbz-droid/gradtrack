# GradTrack — Production Deployment Guide

This document describes how to deploy **GradTrack** to a production Linux/Unix or Windows Server environment.

---

## 1. Hosting Architecture & Requirements

- **Target Architecture:** ONE University institutional server or dedicated VPS.
- **Web Server:** Apache 2.4+ (with `mod_rewrite`, `mod_headers`, `mod_expires` enabled) or Nginx.
- **PHP Version:** PHP 8.1+ or 8.2+ with CLI access.
- **Database:** MySQL 8.0+ / MariaDB 10.5+ with InnoDB.
- **SSL / TLS Certificate:** Valid HTTPS certificate (Let's Encrypt or Institutional CA).

---

## 2. Webroot & Document Root Setup

> [!IMPORTANT]
> The web server's **DocumentRoot MUST point directly to the `/public` directory**, NEVER the root repository directory.

### Apache VirtualHost Example (Port 443 / HTTPS)
```apache
<VirtualHost *:443>
    ServerName fyp.university.edu.pk
    DocumentRoot /var/www/gradtrack/public

    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/fyp.university.edu.pk.crt
    SSLCertificateKeyFile /etc/ssl/private/fyp.university.edu.pk.key

    <Directory /var/www/gradtrack/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Protect application storage and configuration outside webroot
    <Directory /var/www/gradtrack>
        Require all denied
    </Directory>
    <Directory /var/www/gradtrack/public>
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/gradtrack_error.log
    CustomLog ${APACHE_LOG_DIR}/gradtrack_access.log combined
</VirtualHost>
```

---

## 3. Directory Permissions

Set secure Unix permissions so the web server (`www-data` or `apache`) can only write to necessary directories:

```bash
# Set base owner
sudo chown -R www-data:www-data /var/www/gradtrack

# Base permissions: read/execute for directories, read for files
sudo find /var/www/gradtrack -type d -exec chmod 755 {} \;
sudo find /var/www/gradtrack -type f -exec chmod 644 {} \;

# Writable directories for storage and application logs
sudo chmod -R 775 /var/www/gradtrack/storage
sudo chmod -R 775 /var/www/gradtrack/storage/logs
sudo chmod -R 775 /var/www/gradtrack/storage/proposals
sudo chmod -R 775 /var/www/gradtrack/storage/private

# Restrict .env access to owner only
sudo chmod 600 /var/www/gradtrack/.env
```

---

## 4. Production Environment Configuration (`.env`)

In production, set:
```ini
APP_NAME=GradTrack
APP_ENV=production
APP_DEBUG=false
APP_URL=https://fyp.university.edu.pk
APP_TIMEZONE=Asia/Karachi

# Session Security
SESSION_SECURE=true

# Database Credentials
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gradtrack_prod_db
DB_USERNAME=gradtrack_user
DB_PASSWORD=YourStrongDatabasePassword123!
DB_CHARSET=utf8mb4

# Production SMTP Relay
MAIL_MAILER=smtp
MAIL_HOST=smtp.university.edu.pk
MAIL_PORT=587
MAIL_USERNAME=notifications@gradtrack.edu.pk
MAIL_PASSWORD=YourSmtpAppPassword123!
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=notifications@gradtrack.edu.pk
MAIL_FROM_NAME="GradTrack FYP System"
```

---

## 5. Production Cron & Scheduler Configuration

GradTrack uses a deterministic, rule-based scheduler running strictly via PHP CLI.

Open the system crontab (`crontab -e -u www-data`):

```cron
# 1. Email Outbox Queue Worker — Run every 2 minutes
*/2 * * * * /usr/bin/php /var/www/gradtrack/cron/worker.php 25 >> /var/www/gradtrack/storage/logs/cron_email.log 2>&1

# 2. Master Scheduler (Saturday 6 PM reminders, Monday 11:59 PM deadline tracking) — Run every 5 minutes
*/5 * * * * /usr/bin/php /var/www/gradtrack/cron/scheduler.php >> /var/www/gradtrack/storage/logs/cron_scheduler.log 2>&1
```

### Safety & Idempotency
- **No Duplicate Emails:** All queued emails use unique database idempotency keys. Repeated scheduler runs will NEVER send duplicate notifications.
- **Timezone Awareness:** Timestamps are stored in UTC; business evaluations use `Asia/Karachi`.

---

## 6. Post-Deployment Verification Checklist

1. [ ] Check `/api/health` returns HTTP 200 `{"status":"healthy"}`.
2. [ ] Verify HTTP automatically redirects to HTTPS.
3. [ ] Confirm `.env` cannot be downloaded via browser (`https://fyp.university.edu.pk/.env` returns 403 or 404).
4. [ ] Run `php database/reset_admin_password.php` to set a secure initial Admin password.
5. [ ] Check that `storage/logs/app.log` is receiving events.
6. [ ] Confirm SMTP delivery by requesting a test password reset or email verification.
