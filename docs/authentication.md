## 1. Registration policy
Students and Supervisors register themselves through dedicated registration endpoints. Registrations do **not** activate accounts automatically.
1. **Student Registration:** Requires email verification followed by Admin enrollment verification.
2. **Supervisor Registration:** Requires email verification followed by Admin faculty credentials and Staff ID verification.
3. The Admin/FYP Coordinator oversees account approvals and retains authority to reject with written reasons or suspend accounts.

## 2. Sign-up Forms
- **Student Form (`/register/student` or `/register`):** Full name, official roll number, department, cohort/batch, registered email, password and confirmation, technical skills and proficiency.
- **Supervisor Form (`/register/supervisor`):** Full name, Staff / Faculty Employee ID, academic department, registered university email, password and confirmation. The role `supervisor` is assigned strictly server-side.

## 3. Registration lifecycle
1. Server validates all fields, format constraints, email uniqueness across all users, and Staff ID / Roll Number uniqueness.
2. Create user with role `student` or `supervisor` and `status=pending_email_verification`; hash password with PHP `password_hash()` (bcrypt cost 12).
3. Queue single-use email verification token link (valid for 24 hours).
4. User clicks verification link; server validates single-use token and advances status to `pending_admin_approval`.
5. Admin verifies student roll number or supervisor staff ID against university institutional records; Admin approves (`active`) or rejects with mandatory written reason.
6. User logs in with registered email and password once active. Pending users are restricted to an account status screen.
7. Block unverified, unapproved, rejected, or suspended accounts from accessing protected dashboards.

## 4. Login/logout/session rules
- Login by registered email and password; use PHP sessions, regenerate session ID on login and privilege changes.
- Set secure, HttpOnly, SameSite cookies; enable HTTPS in production; use server-side session expiry and inactivity timeout.
- Apply login rate limiting and backoff (maximum 5 failed attempts in 15 minutes per IP/email); never reveal whether an email exists via forgot-password flows.
- Logout invalidates server session and cookie. User status is rechecked before privileged actions.
- Password reset uses a short-lived single-use random token, stored **hashed**, sent to verified email; invalidate it when used.

## 5. Account changes
Changing email requires new-address verification before making that address the registered notification target. Group proposal email is delivered to the **current leader's verified registered email** at decision time; a new leader change affects only later events. Audit role, status, supervisor-authority, and approval/rejection changes.

## 6. User journeys
- **Pending Student:** Register -> Verify email link -> Account becomes `pending_admin_approval` -> Await Admin check -> Approved -> Dashboard access.
- **Pending Supervisor:** Register via `/register/supervisor` -> Verify email link -> Account becomes `pending_admin_approval` -> Admin checks faculty credentials -> Approved -> Supervisor Dashboard access.
- **Approved Supervisor:** Sign in -> Access Supervisor Dashboard foundation -> View profile, department, and empty state modules (Phase 2 class creation unlocks next).
- **Admin:** Protected Admin login -> Review pending students & supervisors -> Approve/reject with notes -> Manage active/suspended accounts.

## 7. Test cases
Incorrect password, brute-force attempts, duplicate email, duplicate staff ID, duplicate roll number, fake Admin role in request, expired reset token, use of old sessions after suspension, stale email verification, absent email verification, concurrent approval actions. Authentication proves identity; `authorization.md` defines what that identity may do.
