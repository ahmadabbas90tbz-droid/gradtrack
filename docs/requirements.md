# Product Requirements

## 1. Scope and priority legend
`P0` = essential for initial usable system; `P1` = important enhancement; `P2` = optional/future. Requirements are IDs for implementation and acceptance tests. Student and group processes in this document are the authoritative baseline.

## 2. Functional requirements
| ID | Priority | Requirement | Acceptance condition |
|---|---|---|---|
| FR-01 | P0 | Student registers with name, roll number, department/cohort, registered email, password and skills. | Invalid or duplicate identity is rejected; new status is pending email verification. |
| FR-01B | P0 | Supervisor self-registers with name, staff ID, department, email, password. Dedicated endpoint and server-side role assignment. | Uniqueness enforced for email and staff ID; initial status is pending email verification. |
| FR-02 | P0 | Admin checks student against university records; approves or rejects with feedback. | Only approved active accounts can enter student project features. |
| FR-02B | P0 | Admin checks supervisor against faculty records; approves, rejects with mandatory written feedback, or suspends/reactivates. | Only approved active supervisors can access the Supervisor Dashboard. |
| FR-03 | P0 | Admin manages departments/cohorts and supervisor authorizations. | Supervisors can act only on authorized department/cohort scopes. |
| FR-04 | P0 | Supervisor creates FYP groups from approved eligible students. | Supervisor selects members and a single leader; students cannot create groups. |
| FR-05 | P0 | Group leader alone uploads/resubmits the group's PDF proposal. | Non-leader submissions are blocked server-side. |
| FR-06 | P0 | Assigned supervisor opens and approves/rejects a proposal version with written feedback. | Decision is immutable in review history, and latest status updates. |
| FR-06B | P0 | Supervisor downloads individual proposals (group-named: `group1.pdf`) or selective/all bulk ZIP export. | Group-based file naming enforced; secure streaming and class scoping. |
| FR-07 | P0 | A proposal decision creates an email to the **leader only** with supervisor's exact message. | Member addresses absent; no duplicate emails on retry. |
| FR-08 | P0 | Skills and proficiency are recorded per student. | Profile supports multiple skills and levels. |
| FR-09 | P0 | Rule-based automatic weekly project planning generates milestones and tasks from supervisor duration & modules. | Pacing algorithms split duration into phases; no AI API required. |
| FR-09B | P0 | System ranks eligible group members by rules (skills, proficiency, workload balance). | Show explanation and score; supervisor confirms individual assignment. |
| FR-10 | P0 | Supervisor confirms individual weekly task assignments. | Task links to exactly one student, group, supervisor and weekly period. |
| FR-11 | P0 | Student manually updates progress and submits work/evidence. | Only assignee can submit; recorded server timestamp and immutable history. |
| FR-12 | P0 | Supervisor approves submissions or requests changes with revision deadline. | Student sees status and feedback; all changes are audited. |
| FR-13 | P0 | Saturday job (6:00 PM PKT) identifies current-week missing submissions and emails affected students. | Each eligible student gets consolidated reminder; no false reminders. |
| FR-14 | P0 | Monday cutoff (11:59:59 PM PKT) with Tuesday 12:00 AM overdue detection marks missing submissions. | Correct local timezone (`Asia/Karachi`) and reliable execution. |
| FR-15 | P0 | Admin, supervisor, student and leader dashboards follow strict access boundaries. | Role/ownership tests pass at route and data-query levels. |
| FR-16 | P0 | Email delivery is logged and retried safely after transient failure. | Queue record, attempts, outcome and idempotency key present. |
| FR-17 | P1 | Notifications inbox shows relevant activity. | Seen/unseen; proposal direct notification leader only. |
| FR-18 | P1 | Supervisor/admin views individual weekly performance reports. | Source links to submitted evidence and dates. |
| FR-19 | P1 | Configurable document limits, reminder time, group size and task cutoffs. | Changes restricted to Admin and audited. |
| FR-20 | P1 | Proposal versions and revisions are preserved. | A rejected proposal may be resubmitted by leader; earlier versions still retrievable. |
| FR-21 | P2 | Meetings, expanded documents, evaluation/grades. | Only implement when explicitly approved. |
| FR-22 | P0 | Advanced Admin Dashboard with 16 real DB KPI cards, 8 institutional Chart.js charts, and multi-filter controls (Dept, Session, Cohort, Semester, Class, Supervisor, Date Range). | Filter changes update all metrics and charts; shortcuts link directly to existing management modules. |
| FR-23 | P0 | Advanced Supervisor Dashboard scoped to assigned classes and groups with 12 KPI cards, 7 charts, Class Performance Overview, and FYP Group Performance Overview. | Direct shortcuts to weekly planning and task management; strict supervisor authorization scoping. |
| FR-24 | P0 | Advanced Student Dashboard & Personal Progress with student profile banner, 8 personal KPI cards, weekly progress chart, upcoming deadlines, recent feedback, and milestone timeline. | Group Leader controls proposal submission/history/written feedback; regular member view masks written supervisor feedback. |
| FR-25 | P0 | Dedicated Performance Analytics with strictly defined completion formula: (Approved Tasks / Total Applicable Tasks) × 100. | Draft and unreviewed submissions count as 0 completion; cancelled tasks excluded; empty projects show 0%. |
| FR-26 | P0 | Reports Management System with 23 role-scoped reports (10 Admin, 7 Supervisor, 6 Student) supporting dynamic multi-filters, CSV export, and print-ready HTML layouts. | CSV includes UTF-8 BOM and formula injection protection (prefixing `=`, `+`, `-`, `@`, `\t`, `\r` with `'`); print layouts include institutional header and KPI summary. |
| FR-27 | P0 | Admin Audit Log Dashboard with paginated event stream (25/page), keyword search, multi-filters (action, role, date range), and sensitive credential masking. | Sensitive fields (passwords, tokens, secrets, SMTP credentials) masked; audit log table is strictly read-only. |
| FR-28 | P0 | University System Settings interface for Admin to view/edit institutional preferences via `app_settings` table and view immutable notification/scheduler rules. | CSRF-protected; server validated; changes logged to audit trail; scheduler cycle rules displayed without modification. |

## 3. Non-functional requirements
- **Security:** hashed passwords; CSRF protection; parameterized DB access; escaped output; allowlisted uploads; least privilege; audit logs.
- **Privacy:** students see their own tasks and appropriate group proposal status; no direct access to other students' private credentials, evidence or email.
- **Reliability:** a scheduler running again cannot send duplicate weekly or decision emails; transient SMTP failures retry without blocking transactions.
- **Correctness:** use server-generated timestamps and an institution-configurable timezone; deadline interpretation documented.
- **Usability/accessibility:** keyboard-accessible forms, explicit status text, field-level validation, responsive layout and meaningful error messages.
- **Performance:** paginated user/group lists, indexed scoped queries and background email dispatch; realistic loads measured during testing.
- **Maintainability:** small service modules, migrations, environment-specific configuration, tests, no credentials committed.
- **Auditability:** actor, target, action, timestamp and selected before/after fields for decisions or membership/permission changes.

## 4. Data integrity invariants
1. One active group membership per student within the configured FYP cycle (unless policy is explicitly revised).
2. Each group has exactly one current leader, and the leader is an active member.
3. Each proposal has immutable version files and a single current version.
4. Only assigned supervisor may decide that group's proposal; Admin may oversee, not impersonate review.
5. Email for a proposal decision has exactly one recipient: the leader's registered/verified email at decision time.
6. Task assignee is a member of the linked group and has an approved active student account.
7. Assignment recommendation does not itself create a task assignment.
8. Submission/approval dates are recorded by the server; history is not overwritten.

## 5. Feature acceptance examples
- Student pending approval tries to create a group -> denied; students cannot create groups even when approved.
- Group member but non-leader attempts proposal upload -> HTTP 403; no file retained.
- Supervisor rejects with message -> current proposal rejected; revision allowed; email queued to group leader, not to other members.
- Student completes work Friday but forgets to submit -> receives Saturday reminder because platform still sees an unsubmitted task.
- Student submits on Saturday before scheduler checks -> no reminder for that task.
- A supervisor reviews on Tuesday a task submitted before Monday deadline -> not marked overdue solely because review is pending.

## 6. Open institutional configuration decisions
Set before rollout: official verification source, minimum/maximum group size, allowed departments/cohorts, weekly cycle, Saturday reminder local time, Monday deadline local time, maximum PDF/evidence sizes, supervisor capacity, change-of-leader authority, retention policy. Track approved decisions in `implementation-plan.md`.
