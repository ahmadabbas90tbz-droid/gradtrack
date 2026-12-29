# GradTrack — System Administration & Maintenance Guide

This guide is designed for University IT Staff, DevOps Engineers, and Server Operators responsible for maintaining GradTrack in production.

---

## 1. Routine System Backups

### Database Backup
Perform daily automated database backups using `mysqldump`:
```bash
#!/bin/bash
# /opt/scripts/backup_gradtrack.sh
BACKUP_DIR="/var/backups/gradtrack"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
mkdir -p "$BACKUP_DIR"

# Dump database with UTF8MB4 and triggers
mysqldump -u gradtrack_user -p'YourDbPassword' \
    --single-transaction \
    --quick \
    --default-character-set=utf8mb4 \
    gradtrack_prod_db | gzip > "$BACKUP_DIR/db_${TIMESTAMP}.sql.gz"

# Retain backups for 30 days
find "$BACKUP_DIR" -type f -name "db_*.sql.gz" -mtime +30 -delete
```

### Storage Directory Backup
The `storage/` directory contains uploaded proposal PDFs and task evidence files:
```bash
tar -czf "$BACKUP_DIR/storage_${TIMESTAMP}.tar.gz" -C /var/www/gradtrack storage
```

---

## 2. Database Restoration

To restore from a database backup:
```bash
gunzip < /var/backups/gradtrack/db_YYYYMMDD_HHMMSS.sql.gz | mysql -u gradtrack_user -p gradtrack_prod_db
```

---

## 3. Secure Admin Password Recovery

If an administrator loses access or forgets their password, authorized server operators can securely reset it via the CLI utility without touching the database directly:

```bash
# Interactive mode (prompts for email and new password)
php database/reset_admin_password.php

# Direct mode
php database/reset_admin_password.php "admin@gradtrack.edu.pk" "NewStrongPassword123!"
```

### Security Guarantees:
- Reuses existing administrator records; does not create duplicate accounts.
- Enforces minimum 8-character password length.
- Uses Bcrypt (cost 12) encryption.
- Automatically reactivates suspended admin accounts.
- Creates an immutable entry in `audit_logs` (`action = 'ADMIN_PASSWORD_RESET_CLI'`).
- Plaintext passwords and bcrypt hashes are NEVER output in server logs.

---

## 4. Email Queue & Outbox Maintenance

GradTrack uses an asynchronous `email_outbox` table. Emails are delivered via `cron/worker.php`.

### Manual Outbox Processing
```bash
# Process up to 50 queued emails
php cron/worker.php 50
```

### Inspecting Outbox Status
```sql
SELECT status, count(*) FROM email_outbox GROUP BY status;
```

### Handling Transient Failures
- The email worker automatically retries transient errors with exponential backoff (2 min, 8 min, 32 min, 128 min).
- Permanently failed attempts are recorded in `email_attempts` with error messages.

---

## 5. Master Scheduler Health & Monitoring

The master scheduler runs via `cron/scheduler.php`.

### Manual Scheduler Test Execution
```bash
# Run deadline/overdue checks and Saturday reminders (if due)
php cron/scheduler.php

# Force dispatch Saturday reminders regardless of current day/time
php cron/scheduler.php --force-reminders
```

### Checking Scheduler Activity Logs
```sql
SELECT * FROM scheduler_logs ORDER BY executed_at DESC LIMIT 10;
```

---

## 6. Application Log Management & Rotation

- Application logs are written to `storage/logs/app.log`.
- **Automatic Rotation:** When `app.log` exceeds 10 MB, `App\Core\Logger` automatically rotates it to `app-YYYY-MM-DD-His.log`.
- To configure Linux `logrotate` for system-level rotation:

```
# /etc/logrotate.d/gradtrack
/var/www/gradtrack/storage/logs/*.log {
    weekly
    missingok
    rotate 12
    compress
    delaycompress
    notifempty
    create 0660 www-data www-data
}
```

---

## 7. Performance Health Checklist

Perform these routine health checks monthly:
1. [ ] Check table fragmentations: `OPTIMIZE TABLE audit_logs, notifications, weekly_tasks;`
2. [ ] Check index usage using MySQL `sys.schema_unused_indexes`.
3. [ ] Verify disk space for `/var/www/gradtrack/storage/` and clean up expired temporary ZIP files.
4. [ ] Audit recent administrative actions in `audit_logs` table.
5. [ ] Ensure SSL/TLS certificates have at least 30 days before expiration.
