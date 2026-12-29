# Roles and Permissions Matrix

## 1. Role model
Accounts have a primary system role: `admin`, `supervisor`, or `student`. **Group Leader is not a fourth global account role**: it is the current `leader_student_id` of a particular FYP group. A student may have leader-only permissions in their own group, never elsewhere.

## 2. Operations by actor
| Operation | Admin | Assigned Supervisor | Group Leader | Regular Group Member |
|---|---|---|---|---|
| Approve/reject registration | Yes | No | No | No |
| Configure cohorts / authorize supervisor | Yes | No | No | No |
| Create group | Oversight only* | Yes | No | No |
| Select/change group leader | Oversight/exception* | Yes | No | No |
| View relevant group roster | Yes | Own groups | Own group | Own group |
| Edit own skills/profile | Own admin details | Own details | Own student profile | Own student profile |
| Upload/resubmit group proposal PDF | No** | No | Yes, own group | No |
| Approve/reject proposal with feedback | View/audit | Yes, own group | No | No |
| View proposal status | Yes | Own groups | Own group | Own group |
| View proposal file/review feedback | Yes, authorized | Own groups | Own group | Own group, where policy permits |
| Receive proposal-decision **email** | No | No | Yes, only leader | No |
| Get skill-based task suggestions | View/admin | Yes, own group | No | No |
| Assign/edit weekly tasks | Oversight | Yes, own groups | No | No |
| Submit task evidence/update | No | No | Own tasks | Own tasks |
| Review/approve student task | View/admin | Yes, own groups | No | No |
| Receive Saturday pending-task email | No | No | If own tasks pending | If own tasks pending |
| View reports | University-wide (10 reports) | Own groups/classes (7 reports) | Own task/group summary (6 reports) | Own task/group summary (6 reports) |
| View proposal written feedback | Yes, authorized | Own groups | Yes, own group | No (status only, feedback masked) |
| View Institutional Analytics & Charts | Yes (8 charts) | No | No | No |
| View Supervisor Analytics & Charts | Yes | Yes (7 charts, own scope) | No | No |
| View Audit Logs | Yes (read-only, masked) | No | No | No |
| Manage System Settings | Yes (app_settings) | No | No | No |
| Export Reports to CSV / Print to PDF | Yes, institutional scope | Yes, authorized scope | Yes, personal scope | Yes, personal scope |

`*` Prefer supervisor-owned group creation. Admin may only resolve exceptions through a separately designed and audited override; not part of routine MVP actions. `**` Admin does not submit a proposal on a student's behalf.

## 3. Scoping requirements
- Supervisor group creation restricted to cohorts/departments Admin authorized that supervisor to manage.
- Supervisor proposal/task access restricted to groups assigned to that supervisor.
- Student task read/write restricted to own assignments; group roster and proposal summary may be group-visible.
- Group leader permission checked at request time and tied to current group leadership, not a cached UI setting.
- Admin may see reports/records as needed but cannot bypass decision identity; use audited actions for corrections.
- Reject tampered object IDs even if corresponding UI button is hidden.

## 4. Group membership changes
Changing the leader requires a supervisor action, authorization check, audit entry, and future leader-only notifications redirected to the new leader. Already sent emails remain as historical records. Group member removals after proposal submission require additional confirmation and an audit reason. Reject task assignment to someone who is no longer an active member.

## 5. Account lifecycle & Approval Workflow
1. **Student Lifecycle:** `pending_email_verification` -> (email token click) -> `pending_admin_approval` -> (Admin enrollment review) -> `active` (or `rejected` with mandatory note). Active accounts can be `suspended` or reactivated.
2. **Supervisor Lifecycle:** `pending_email_verification` -> (email token click) -> `pending_admin_approval` -> (Admin faculty credential & Staff ID check) -> `active` (or `rejected` with mandatory note). Active accounts can be `suspended` or reactivated.
3. **Role Isolation & Access Rules:**
   - Admin manages and approves supervisor and student registrations.
   - Supervisor cannot approve their own account or modify another supervisor's data.
   - Supervisor cannot access Admin management features.
   - Student cannot access Supervisor or Admin routes.
   - Unverified (`pending_email_verification`) and unapproved (`pending_admin_approval`) accounts cannot access protected dashboards.
   - Suspended accounts are immediately denied access to protected features.
   - Role escalation attempts (e.g. tampering with role parameters) are strictly rejected server-side.

## 6. Permission implementation rules
Every endpoint must validate both (a) primary role and (b) object ownership/group/cohort/class membership. Implement reusable policy checks; use scoped SQL queries, not just frontend menu visibility. Log forbidden attempts in `audit_logs` without exposing sensitive identifiers in error messages. See `authorization.md` and `security.md`.
