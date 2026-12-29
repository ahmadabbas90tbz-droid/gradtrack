# UI/UX Design Specifications

## 1. Design goals
Modern, professional academic SaaS UI; readable, accessible, uncluttered and task-oriented. Frontend uses Bootstrap 5 with a consistent design system (colors, spacing, forms, tables, cards, alerts). Focus on user actions, not decorative charts.

## 2. Main screens
### Public
Welcome/home, login, student sign-up, email verification/status, password recovery and minimal public help.

### Admin / FYP Coordinator
Dashboard; pending student approvals; student directory; departments/cohorts; supervisor records and authorization; group oversight; email/scheduler status; system settings; audit/reports.

### Supervisor
Dashboard; own group directory; **Create Group** with approved student skill preview; select/change Group Leader; proposals review queue with PDF preview and feedback dialog; create weekly task; ranked student recommendations; task reviews; progress reports.

### Student
Dashboard with approval/group status; My Skills editor; My Tasks by week; task detail/status/evidence upload; My Group roster; Proposal status page. **Only current group leader sees active proposal upload/resubmission control.**

### Group Leader extensions
Proposal PDF submit, revision history, supervisor approval/rejection and message panel. Leader also has ordinary student task screens.

## 3. Status patterns
Use icon + text + accessible contrast for `Pending Verification`, `Pending Review`, `Approved`, `Rejected`, `Submitted`, `Changes Requested` and `Overdue`; never rely only on color. Show deadlines including timezone and whether submission was received. Supervisor feedback must be readable as text with line breaks, safely escaped.

## 4. Dashboard content
- Admin: 16 institutional KPI cards (Students, Supervisors, Departments, Classes, Groups, Proposals, Weekly Tasks), 8 Chart.js charts (Dept distributions, proposal statuses, task trends, on-time vs late, class archiving, enrollment trends), multi-filter toolbar, quick management shortcuts.
- Supervisor: 12 scoped KPI cards (Assigned classes, supervised groups, enrolled students, proposal stats, weekly task stats, on-time/late/overdue), 7 scoped Chart.js charts (Group progress, class task completion, student contribution, weekly trends, proposal distribution, pending vs completed, student skills), Class Performance Overview, FYP Group Performance Overview with direct planning & task links.
- Student: Student academic profile banner, 8 personal KPI cards (Assigned, pending, in progress, submitted, approved, overdue, on-time, completion %), weekly progress chart, upcoming deadlines, recent supervisor feedback, milestone timeline.
- Leader: Student summary plus proposal decision, version upload panel, and supervisor written feedback (hidden from non-leader members).
- Reports: Role-scoped index of available reports (10 Admin, 7 Supervisor, 6 Student), interactive tabular report viewer with KPI summary and CSV export, print-ready HTML view with institutional headers and print CSS.
- Audit Logs: Read-only institutional log viewer with search, action/role/date filters, paginated table (25/page), and detail modal with sensitive credential masking.
- System Settings: Admin general preferences form, academic structure overview, and immutable weekly notification & scheduler rules display.

## 5. Key screen interaction rules
- Registration wizard captures student skills without blocking on unnecessary fields; error messages preserve non-secret inputs.
- Group creation student selector filters eligible approved students only and previews skills.
- Task recommendation list gives match breakdown, current load and an **Assign** confirmation, not an auto-assigned result.
- Proposal PDF form clearly shows allowed type/size and upload completion. Only supervisor can approve/reject. Rejection feedback required.
- Weekly student page distinguishes **Save Update** and **Submit for Review**; status only changes to submitted after server success.
- Pending email status is displayed carefully (queued, accepted, failed) where relevant to Admin.
- Confirm destructive/high-impact changes such as leader reassignment, task cancellation or group archiving.

## 6. Accessibility and quality
Semantic HTML, keyboard navigation, focus states, labels, form descriptions, required field markers, touch-friendly controls, visible feedback, empty/loading/error states and ARIA only where needed. Use paginated tables and search on large directories. Avoid horizontal overflow on phones.

## 7. Design handoff
Before coding, provide wireframes for at least: login/registration, Admin approvals, Supervisor group creation, leader proposal submission, Supervisor proposal review, weekly task assignment and Student weekly task dashboard. See `responsive.md` for breakpoint behavior.
