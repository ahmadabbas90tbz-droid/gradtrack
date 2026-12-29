# GradTrack — Installation & Local Setup Guide

This guide describes how to install and configure **GradTrack** on a local development environment (specifically Windows with XAMPP or any standard Apache/PHP/MySQL stack).

---

## 1. System Requirements

| Component | Minimum Version | Recommended | Notes |
|---|---|---|---|
| **PHP** | 8.0.0+ | PHP 8.2 or 8.3 | Core PHP (no bulky framework dependencies) |
| **MySQL / MariaDB** | MySQL 8.0+ / MariaDB 10.4+ | MySQL 8.0+ | InnoDB storage engine, UTF8MB4 |
| **Web Server** | Apache 2.4+ with `mod_rewrite` | Apache 2.4 | Nginx also supported via fastcgi_pass |
| **Operating System** | Windows 10/11, Linux, or macOS | Windows XAMPP | Validated on Windows local development |

---

## 2. Required PHP Extensions

Ensure the following PHP extensions are enabled in your `php.ini`:

```ini
extension=pdo_mysql
extension=mbstring
extension=openssl
extension=fileinfo
extension=curl
extension=gd
extension=zip
```

To verify your CLI environment:
```powershell
php -m
```

---

## 3. Local Installation Steps (Windows / XAMPP)

### Step 1: Clone or Place Repository into Webroot
Place the `GradTrack` project directory inside your web server root:
```
C:\xampp\htdocs\GradTrack
```

### Step 2: Configure Environment Variables
Copy `.env.example` to `.env`:
```powershell
cd C:\xampp\htdocs\GradTrack
copy .env.example .env
```

Review and adjust settings in `.env`:
```ini
# Environment
APP_NAME=GradTrack
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost/gradtrack-localhost/public
APP_TIMEZONE=Asia/Karachi

# Database Credentials
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gradtrack_db
DB_USERNAME=root
DB_PASSWORD=
DB_CHARSET=utf8mb4

# Mail Dispatch (SMTP)
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS=notifications@gradtrack.edu.pk
MAIL_FROM_NAME="GradTrack FYP System"
```

### Step 3: Run Database Migrations
Execute the migration runner via the PHP CLI:
```powershell
php database/migrate.php
```
This automatically:
1. Creates the `gradtrack_db` database if it does not exist (using `utf8mb4_unicode_ci`).
2. Creates the `migrations` tracking table.
3. Sequentially executes all migrations (`001` through `007`).
4. Seeds departments, cohorts, and standard skills catalog.

### Step 4: Provision Initial Administrator
Provision the primary institutional administrator account using the protected CLI utility:
```powershell
php database/create_admin.php "Dr. Tariq Mahmood" "admin@gradtrack.edu.pk" "AdminPass123!"
```
Or execute interactively without arguments:
```powershell
php database/create_admin.php
```

---

## 4. Verification & Testing

### Run Complete Automated Test Suite
Verify that all system layers are functioning with zero errors:
```powershell
php tests/run_all.php
```
You should see:
```
>>> ALL SUITES PASSED CLEANLY! <<<
```

### Open in Browser
Start Apache and MySQL in XAMPP, then open:
- **Sign In Portal:** [`http://localhost/gradtrack-localhost/public/login`](http://localhost/gradtrack-localhost/public/login)
- **Student Registration:** [`http://localhost/gradtrack-localhost/public/register`](http://localhost/gradtrack-localhost/public/register)
- **Supervisor Registration:** [`http://localhost/gradtrack-localhost/public/register-supervisor`](http://localhost/gradtrack-localhost/public/register-supervisor)
- **Health Check API:** [`http://localhost/gradtrack-localhost/public/api/health`](http://localhost/gradtrack-localhost/public/api/health)
