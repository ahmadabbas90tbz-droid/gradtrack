# Security and Privacy Requirements

## 1. Security baseline
The application handles student identity, project documents, performance and registered email addresses. Enforce least privilege and privacy from day one; security checks apply both in UI and server-side actions.

## 2. Authentication and authorization
- Store only strong password hashes (`password_hash()`); never plaintext or reversible encryption.
- Rate limit login, sign-up, password reset and proposal upload endpoints.
- Use HTTPS and secure session cookie flags; rotate session identifiers after login.
- Every data-access endpoint checks actor role **and** ownership/group/cohort context.
- Current leader identity must be validated on each proposal submission; group leader is not a global role.
- For admin/supervisor sensitive actions, consider reauthentication or MFA as future hardening.

## 3. SQL/XSS/CSRF prevention
- PDO parameterized prepared statements only; no string-built SQL based on inputs.
- Validate input server-side (length, enums, IDs, dates, state transitions); enforce DB constraints.
- Contextual HTML escaping for student/supervisor content; never render feedback as unsanitized HTML.
- Use CSRF tokens on cookie-authenticated mutations and safe SameSite session cookies.
- Never trust disabled HTML inputs or hidden form controls as authorization.

## 4. PDF and evidence uploads
- Proposal upload allowed for **group leader only**; accept actual PDF MIME/signature, not extension alone.
- Enforce upload byte limit (proposed 10 MB PDF; configurable), size/type check, randomly generated server storage key.
- Store files privately outside public webroot; downloads go through authorized streaming endpoints.
- Sanitize filenames shown in UI, not only file paths; avoid executable uploads and path traversal.
- Optionally add antivirus scanning depending on hosting; never run or parse an untrusted uploaded PDF as code.
- Preserve immutable proposal version records; controls for deleting or replacing historical files require Admin-approved policy.

## 5. Notification/email privacy
- Proposal decision email has **one recipient: the current group leader's verified registered email**. Never place group members in `To`, `CC` or `BCC`.
- Include supervisor feedback as plain-text/escaped email content (not trusted HTML).
- Saturday pending-task reminders go to affected individual student accounts, not entire group mailing lists.
- Avoid sending documents/attachments by email unless explicitly designed and approved; use authenticated platform links when possible.
- SMTP passwords are server secrets/env vars, not committed in Git or documented with live values.
- Log job IDs/attempt status; restrict access to full messages and addresses.

## 6. Abuse, audit and privacy
- Audit creation of groups, leader changes, proposal decisions, task assignments, overrides, and setting changes.
- Validate roll number with university records; verifying an email does not validate student identity.
- Apply data minimization and least-retention rules for profiles, feedback and files; expose only needed data by role.
- Include backups, restoration test plan, key rotation, incident reporting, server error monitoring.
- Protect audit records from unprivileged edits; never log raw passwords, session cookies or reset tokens.

## 7. Security acceptance checklist & Phase 7 Hardening
- [x] **SQL injection prevention:** PDO parameterized prepared statements enforced across all services.
- [x] **XSS prevention:** Contextual HTML escaping on all dynamic outputs; feedback displays as harmless text.
- [x] **Object-level authorization:** Cross-group task, PDF, review, and proposal access strictly rejected server-side.
- [x] **Group formation boundaries:** Student cannot create group; ordinary member cannot submit proposal.
- [x] **Upload hardening:** Server-side `finfo` MIME inspection and `%PDF` magic bytes enforced; non-whitelisted formats rejected.
- [x] **CSRF protection:** Session-bound cryptographic tokens validated on all state-changing POST requests.
- [x] **Email privacy:** Proposal approval/rejection email dispatched strictly to Group Leader's registered address.
- [x] **Credential safety:** Passwords hashed with Bcrypt (cost 12); absent from source, logs, and downloaded bundles.
- [x] **HTTP security headers:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `X-XSS-Protection: 1; mode=block`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and `HSTS` on HTTPS.
- [x] **Session security:** Environment-aware cookies enforcing `Secure` in production, `HttpOnly = true`, and `SameSite = Strict`.
- [x] **Error handling & logging:** Stack traces suppressed in production (`APP_DEBUG=false`); custom 403, 404, 500 error templates; sensitive context fields masked in `storage/logs/app.log`.
- [x] **Direct access prevention:** Root and public `.htaccess` rules deny direct access to `.env`, hidden files, `storage/`, and internal code directories.
- [x] **Secure admin recovery:** Standalone CLI utility (`database/reset_admin_password.php`) with full audit trail and zero plaintext leaks.
