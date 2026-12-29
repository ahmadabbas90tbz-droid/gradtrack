# Reports, Dashboards and Analytics — Phase 6 Specification

## 1. Overview & Institutional Architecture

GradTrack is a single-university Final Year Project Management System. Phase 6 introduces full database-driven dashboards, visual analytics via Chart.js, a dedicated 23-report catalog with CSV and print-to-PDF capabilities, read-only institutional audit logs, and university system settings.

All dashboard metrics, charts, and report records are calculated from real MySQL data. Draft progress or submitted tasks awaiting review do not count toward approved completion. Cancelled tasks are strictly excluded from applicable totals.

---

## 2. Advanced Admin Dashboard & Institutional Analytics

### Admin KPI Cards (16 Real-Time MySQL Metrics)
1. **Total Registered Students**: All records in `users` with `role = 'student'`.
2. **Total Active Students**: Students with `status = 'active'`.
3. **Pending Student Approvals**: Students with `status = 'pending_admin_approval'`.
4. **Total Supervisors**: All faculty in `users` with `role = 'supervisor'`.
5. **Active Supervisors**: Supervisors with `status = 'active'`.
6. **Pending Supervisor Approvals**: Supervisors with `status = 'pending_admin_approval'`.
7. **Total Departments**: Registered academic departments in `departments`.
8. **Total Active Classes**: Classes in `fyp_classes` with `status = 'active'`.
9. **Total FYP Groups**: Registered FYP teams in `fyp_groups`.
10. **Total Submitted Proposals**: Groups with proposal submitted (`status != 'not_submitted'`).
11. **Approved Proposals**: Proposals marked `approved`.
12. **Rejected Proposals**: Proposals marked `rejected`.
13. **Total Assigned Weekly Tasks**: Non-cancelled tasks in `weekly_tasks`.
14. **Submitted Tasks**: Deliverables submitted by students awaiting supervisor review.
15. **Approved Tasks**: Verified approved deliverables counting toward graduation.
16. **Overdue Tasks**: Deliverables with `is_overdue = 1` or past deadline without approval.

### Admin Visual Analytics (8 Chart.js Visualizations)
1. **Students by Department**: Bar chart of registered students per academic faculty.
2. **Supervisors by Department**: Doughnut chart of faculty supervisor allocations.
3. **FYP Groups by Department**: Bar chart of formed student teams per department.
4. **Proposal Approval Status Distribution**: Pie chart (Approved, Pending Review, Rejected).
5. **Weekly Task Completion Trends**: Multi-line trajectory comparing assigned vs approved tasks.
6. **On-Time vs Late Submissions**: Punctuality doughnut chart comparing submissions vs deadlines.
7. **Active vs Archived Classes**: Class lifecycle status distribution.
8. **Student Enrollment Trends**: Bar chart of approved enrollments grouped by academic session.

### Admin Dashboard Filters & Shortcuts
- **Filters**: Department, Academic Session, Cohort, Semester, Class, Supervisor, Date Range (`date_from`, `date_to`).
- **Quick Shortcuts**: Student Approvals, Supervisor Approvals, Academic Classes, Class Enrollments, FYP Group Changes, University Reports, Audit Logs, System Settings.

---

## 3. Advanced Supervisor Dashboard & Scoped Analytics

Each faculty supervisor accesses a strictly isolated dashboard scoped to their authorized classes and supervised FYP groups (`supervisor_id = $userId`).

### Supervisor KPI Cards (12 Scoped Metrics)
1. **Total Assigned Classes**: Classes where `primary_supervisor_id = $userId`.
2. **Total Supervised FYP Groups**: Teams where `supervisor_id = $userId`.
3. **Total Enrolled Students**: Distinct approved students across supervisor's classes.
4. **Pending Proposal Reviews**: Proposals awaiting supervisor determination.
5. **Approved Proposals**: Proposals officially approved for weekly planning.
6. **Rejected Proposals**: Proposals returned with revision directives.
7. **Total Weekly Tasks**: Non-cancelled tasks assigned across supervised groups.
8. **Tasks Awaiting Review**: Submissions pending supervisor review.
9. **Approved Tasks**: Verified approved milestones.
10. **Overdue Tasks**: Deliverables that breached the Monday 23:59:59 PKT deadline.
11. **On-Time Submissions**: Deliverables submitted on or before deadline.
12. **Late Submissions**: Deliverables submitted past effective due date.

### Supervisor Visual Analytics (7 Scoped Visualizations)
1. **Group-Wise Project Progress**: Bar chart displaying completion percentage per group.
2. **Class-Wise Task Completion**: Bar chart of approved deliverables ratio per class.
3. **Student Contribution Distribution**: Output of approved deliverables per student.
4. **Weekly Submission Trends**: Trajectory of on-time vs late student submissions.
5. **Proposal Approval Statistics**: Status breakdown of supervised proposals.
6. **Pending vs Completed Work**: Doughnut chart of approved, submitted, in-progress, pending, and overdue tasks.
7. **Student Skill Distribution**: Technical skill inventory of enrolled students.

### Class & Group Performance Overviews
- **Class Performance Overview**: Class Name, Session, Students, Groups, Proposal Progress %, Weekly Task Completion %, Students with Overdue Tasks, direct link to class workspace.
- **FYP Group Performance Overview**: Group Code & Title, Leader Name, Approved Project Title, Proposal Status, Project Duration, Current Project Week, Task Breakdown, Overall Progress %, direct links to Group Details, Weekly Planning, and Task Directory.

---

## 4. Advanced Student Dashboard & Personal Progress

### Academic Profile Banner
Displays Student Name, Official Roll Number, Department, Batch/Cohort, Active Class, FYP Group, Group Leader, Assigned Supervisor, Approved Project Title, and Current Project Week.

### Personal KPI Cards (8 Metrics)
1. **Total Assigned Tasks**: Non-cancelled individual deliverables assigned to student.
2. **Pending Tasks**: Deliverables not yet started.
3. **In Progress Tasks**: Deliverables under active development.
4. **Submitted Tasks**: Deliverables awaiting supervisor review.
5. **Approved Tasks**: Verified approved deliverables.
6. **Overdue Tasks**: Deliverables past deadline without approval.
7. **On-Time Submissions**: Count of punctual submission events.
8. **Personal Completion Percentage**: $(\text{Approved Tasks} / \text{Total Assigned Tasks}) \times 100$.

### Personal Progress Visualizations
- **Weekly Progress Chart**: Bar chart of assigned vs approved tasks per week.
- **Upcoming Deadlines**: Imminent deliverables with countdown to Monday 23:59:59 PKT.
- **Recent Supervisor Written Feedback**: Review decisions and written supervisor directives.
- **Project Milestone Timeline**: Complete weekly milestone progress across project duration.

### Role & Record-Level Data Privacy
- **Group Leader View**: Full proposal submission actions, version history, and supervisor written review feedback.
- **Regular Group Member View**: High-level proposal status only. Written supervisor review feedback text is strictly hidden/masked to protect team leadership workflow.

---

## 5. Project Completion Calculation Formula

$$\text{Project Completion \%} = \begin{cases} 0\% & \text{if Total Applicable Tasks} = 0 \\ \text{round}\left(\frac{\text{Approved Tasks}}{\text{Total Applicable Tasks}} \times 100, 1\right) & \text{otherwise} \end{cases}$$

### Strict Mathematical Rules
- Draft progress percentages (e.g. 70%) are developmental and **do not** count as approved completion.
- Submitted tasks awaiting supervisor review count as **0 approved**.
- Approved tasks verified by supervisor count toward completion.
- Cancelled tasks are **excluded** from applicable totals (`state != 'cancelled'`).
- Groups with 0 applicable tasks display **0%** rather than dividing by zero.

---

## 6. Reports Management System (23 Reports)

### Admin Reports (10)
1. `admin_univ_overview`: University FYP Overview Report
2. `admin_dept_fyp`: Department-Wise FYP Report
3. `admin_class_progress`: Class-Wise Progress Report
4. `admin_supervisor_workload`: Supervisor Workload Report
5. `admin_student_perf`: Student Performance Report
6. `admin_group_perf`: Group Performance Report
7. `admin_proposal_status`: Proposal Status Report
8. `admin_task_completion`: Weekly Task Completion Report
9. `admin_ontime_late`: On-Time and Late Submission Report
10. `admin_overdue_tasks`: Overdue Task Report

### Supervisor Reports (7 Scoped)
1. `sup_class_progress`: Class Progress Report
2. `sup_group_progress`: Group Progress Report
3. `sup_student_contrib`: Individual Student Contribution Report
4. `sup_weekly_task`: Weekly Task Report
5. `sup_proposal_summary`: Proposal Review Summary
6. `sup_student_submissions`: Student Submission History
7. `sup_pending_overdue`: Pending and Overdue Work Report

### Student Reports (6 Scoped)
1. `stu_assigned_tasks`: Assigned Tasks Report
2. `stu_submitted_tasks`: Submitted Tasks Report
3. `stu_approved_tasks`: Approved Tasks Report
4. `stu_weekly_progress`: Personal Weekly Progress Report
5. `stu_submission_history`: Task Submission History Report
6. `stu_supervisor_feedback`: Supervisor Task Feedback Report

---

## 7. Report Export & Printing Architecture

### CSV Export Security
- **Encoding**: UTF-8 with Byte Order Mark (`\xEF\xBB\xBF`) for seamless Microsoft Excel compatibility.
- **CSV Formula Injection Prevention**: Any cell value starting with `=`, `+`, `-`, `@`, `\t`, or `\r` is automatically prefixed with a single quote `'` to block Dynamic Data Exchange (DDE) attacks.
- **Escaping**: Strict RFC 4180 compliance with double-quote escaping.

### Print-Friendly & PDF Generation
- Clean HTML document rendered without dashboard layout (`layout = null`).
- Official university header, metadata, generation timestamp, summary KPIs, tabular data, and signatory endorsement lines.
- Optimized CSS with `@media print` rules for browser print-to-PDF generation.

---

## 8. Admin Audit Log Dashboard

- **Activity Types**: Registration, Approvals, Class Creation, Enrollments, Group Changes, Proposals, Weekly Tasks, Settings updates.
- **Multi-Filter**: Keyword search, activity type, user role, actor ID, and date range.
- **Pagination**: 25 records per page with total count and page controls.
- **Credential Masking**: Sensitive keys (`password`, `token`, `smtp_password`, `secret`, `auth_token`) are automatically masked as `******** [PROTECTED]`.
- **Read-Only**: Existing records cannot be edited or deleted via dashboard.

---

## 9. University System Settings

- Stored in `app_settings` table.
- Configurable settings: University Name, Short Name, Logo Path, Contact Email, Contact Phone, Academic Year Display, Default Academic Session, Min/Max Group Sizes.
- Operational rule displays: Weekly cycle (Tuesday to Monday), Saturday reminder (18:00 PKT), Monday deadline (23:59:59 PKT), Timezone (`Asia/Karachi`).
- Changes recorded in `audit_logs` without leaking sensitive secrets.
