# GradTrack — Institutional Administrator User Guide

This guide is designed for University Administrators, Heads of Department, and FYP Coordinators.

---

## 1. Accessing the Admin Portal

- **URL:** `https://fyp.university.edu.pk/login` (or `http://localhost/GradTrack/public/login`)
- **Default Sign In:** Authenticate with your administrative credentials.
- Upon successful authentication, administrators are automatically routed to the **Admin Dashboard** (`/admin/dashboard`).

---

## 2. Institutional Dashboard & KPI Overview

The Admin Dashboard provides real-time institutional metrics calculated directly from the database:
- **Student Metrics:** Total Registered, Total Active, and Pending Approvals.
- **Supervisor Metrics:** Total Supervisors, Active Supervisors, and Pending Verifications.
- **Academic Scopes:** Total Departments, Active Classes, and FYP Groups.
- **Proposals & Tasks:** Submitted Proposals, Approved Proposals, Assigned Tasks, Completed Tasks, and Overdue Tasks.
- **Multi-Filter Toolbar:** Filter institutional data by Department, Academic Session, Cohort, Semester, Class, Supervisor, or Date Range.
- **Quick Links:** Immediate shortcuts to Student Approvals, Supervisor Approvals, Classes, Enrollments, Group Changes, Reports, Audit Logs, and Settings.

---

## 3. Student Registration & Approval Workflow

1. Navigate to **Students** (`/admin/students`).
2. Filter by status: `Pending Approval`, `Active`, `Rejected`, `Suspended`, or search by Roll Number/Name.
3. Click **Review Profile** to inspect:
   - Official University Roll Number
   - Department and Academic Cohort
   - Recorded Technical Skills and Proficiency Badges
   - Email Verification Timestamp
4. Select action:
   - **Approve Student:** Transitions account to `active`, enabling student to log in and join FYP classes.
   - **Reject Student:** Requires a mandatory written rejection reason explaining why the enrollment failed (e.g., "Roll number not in Fall 2023 roster").
   - **Suspend / Reactivate:** Immediately freezes or restores student account access.

---

## 4. Supervisor Verification & Academic Scope Scoping

1. Navigate to **Supervisors** (`/admin/supervisors`).
2. Review faculty applicant Staff IDs and official institutional emails.
3. Click **Approve** or **Reject** (with mandatory feedback).
4. **Assign Academic Scopes:**
   - Under each supervisor's detail view, assign authorized academic cohorts (e.g., Computer Science Fall 2023).
   - Supervisors can only create academic classes and supervise FYP groups within their authorized scopes.

---

## 5. Class & Enrollment Oversight

- **Academic Classes (`/admin/classes`):** View all institutional classes across all departments. Search by class code or session. View group counts and archive status.
- **Class Enrollments (`/admin/enrollments`):** Review pending student enrollment requests for classes and approve/reject with feedback.
- **FYP Group Changes (`/admin/group-changes`):** Review supervisor-submitted change requests for group membership or leadership changes.

---

## 6. Institutional Reports Management

Navigate to **Reports** (`/reports`):
Administrators have access to **10 institutional reports**:
1. *University FYP Overview Report*
2. *Department-Wise FYP Report*
3. *Class-Wise Progress Report*
4. *Supervisor Workload Report*
5. *Student Performance Report*
6. *Group Performance Report*
7. *Proposal Status Report*
8. *Weekly Task Completion Report*
9. *On-Time and Late Submission Report*
10. *Overdue Task Report*

### Export & Printing
- **CSV Export:** Click **Export to CSV**. Exports are protected against spreadsheet formula injection and encoded with UTF-8 BOM.
- **Print to PDF:** Click **Print Report**. Uses professional print stylesheets (`@media print`) with institutional headers and signatures.

---

## 7. Audit Logs & System Settings

- **Audit Logs (`/admin/audit-logs`):** Search, filter by role/action/date, and inspect historical system events. Passwords, tokens, and secrets are strictly masked.
- **System Settings (`/admin/settings`):** Manage University Name, Short Name, Logo URL, Contact Email, and review immutable weekly cycle rules (Tuesday-Monday, Saturday 6 PM PKT reminders, Monday 11:59 PM PKT deadlines).
