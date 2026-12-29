# GradTrack — Project Overview

> Version: 2.0 (Single-University, Multi-Supervisor Specification) | Project type: Institutional Final Year Project Management System | Status: Core PHP / MySQL Implementation.

## 1. Institutional Scope & Purpose
GradTrack is a centralized web-based platform tailored specifically for **ONE university only**. It is **NOT** a multi-university SaaS platform (no tenant management, university onboarding, or subscription billing).

The institution-level system supports:
- One university with centralized administration.
- Multiple academic departments and cohorts.
- Multiple approved faculty Supervisors.
- Multiple academic classes managed by authorized Primary Supervisors.
- Multiple FYP groups within classes with isolated permissions.
- Student skill management and individual accountability.
- Strict role-based access control (Admin, Supervisor, Student).

## 2. Main objectives
1. Independent self-registration and single-use email verification for both Students and Supervisors.
2. Administrative review and verification of student enrollment and faculty supervisor credentials against university records.
3. Supervisor creation of academic classes (Phase 2), generation of unique invitation links, and formation of FYP groups with exactly one Group Leader per group.
4. Versioned PDF proposal workflow restricted to the Group Leader with written supervisor feedback, decision emails sent solely to the Group Leader, and single/bulk group-named PDF/ZIP downloads.
5. Deterministic rule-based weekly project planning and skill-based member recommendation without AI API dependencies.
6. Record each student's own task updates, evidence, review outcome, and submission timeliness.
7. Automated Saturday reminder emails (6:00 PM PKT) for pending tasks and Monday deadline (11:59:59 PM PKT) with Tuesday 12:00 AM overdue detection.
8. Scoped, secure role dashboards and comprehensive audit logging.
9. Advanced institutional dashboards, 8 institutional charts, 7 supervisor visual analytics charts, and 8 student personal KPIs.
10. Institutional Reports Management with 23 role-authorized reports, formula-injection-safe CSV export, and print-to-PDF formatting.
11. Administrative audit log dashboard with sensitive credential masking, and university system settings management.
12. Final security hardening (HTTP security headers, HTTPS-ready session cookies, server-side finfo MIME and magic byte validation, .htaccess access blocks), performance indexes (Migration 007), CLI Admin password recovery utility, and full documentation suite.

## 3. Actors
- **Admin / FYP Coordinator**: Central administrator for the university. Reviews and approves student and supervisor registrations, manages institutional departments, oversees system settings, institutional analytics, audit logs, and university reports.
- **Supervisor**: Faculty member. Self-registers, verifies email, obtains Admin approval, creates authorized classes, forms FYP groups, appoints Group Leaders, reviews proposals, generates weekly plans, evaluates submissions, and monitors scoped analytics/reports.
- **Student**: Enrolled student. Self-registers, verifies email, obtains Admin approval, records technical skills, joins groups, submits individual weekly deliverables, and monitors personal progress and milestones.
- **Group Leader**: An appointed student role within an FYP group possessing the single-leader authority to upload/revise proposals and receive official written review directives. Not a separate system login role.

## 4. Agreed business rules (do not silently change)
- Single university only; multi-tenant architecture is out of scope.
- Students and Supervisors self-register independently; Admin approval is strictly required before dashboard access.
- Supervisors—not students—create FYP groups and pick leaders from approved group members.
- After group creation **only its current leader** uploads proposal PDFs and revisions.
- The assigned supervisor accepts or rejects each proposal and writes a feedback message.
- A proposal decision email, with that message, is sent **only to the group leader's registered email**, not other group members.
- The platform suggests task assignees using students' recorded technical skills; supervisor makes the final choice. **No AI/API matching dependency.**
- Each student has individually assigned weekly tasks and manually updates/submits completion on the platform.
- On Saturday, the system emails individual students whose current-week tasks still require submission; message asks them to complete/update by Monday.
- A task still missing a required submission after its Monday cutoff becomes overdue for monitoring.
- Project completion percentage strictly follows verified approved deliverables: $(\text{Approved Tasks} / \text{Total Applicable Tasks}) \times 100$. Cancelled tasks are excluded. Draft progress or submissions awaiting review do not count as approved completion.

## 5. Target technology
Frontend: HTML5, CSS3, Bootstrap 5, vanilla JavaScript; backend: PHP 8.2+ (supported release), MySQL 8+, session authentication; dashboard charts: Chart.js; outbound email: SMTP + PHPMailer; scheduled jobs: server cron or equivalent. Avoid assuming particular hosting until deployment planning.

## 6. In-scope modules
Registration, login, Admin approval, student skill profiles, supervisor authorization, group formation, group leaders, versioned proposal PDFs, approval/rejection feedback, skill-based recommendation, weekly tasks, task evidence and reviews, Saturday reminder email, Monday overdue detection, basic notifications, advanced dashboards (Admin, Supervisor, Student), Chart.js visual analytics, 23 institutional reports, formula-injection-safe CSV export, browser print-to-PDF reports, audit logs dashboard, and university system settings.

## 7. Optional or later-phase scope
Meeting management, richer document library, evaluator/marks module, advanced analytics, AI-based recommendations, mobile apps, real-time chat, SMS/WhatsApp. Do not treat these as required for MVP without a scope change.

## 8. Proposed defaults needing configuration/confirmation
- **Illustrative weekly cycle:** Tuesday–Monday; Monday end-of-day is the submission cutoff.
- **Illustrative Saturday reminder check:** 18:00 in `Asia/Karachi`; **illustrative Monday cutoff:** 23:59 `Asia/Karachi`.
- Proposal PDF maximum size: 10 MB (configurable).
- Group size limits, departments/cohorts, grading, and supervisor capacity: university-defined, configurable.
These are implementation suggestions, **not user-approved institutional policies**.

## 9. Success criteria
A valid student can register and be approved; a supervisor can create a compliant group and select its leader; only that leader can submit PDF proposals; supervisor decision creates correct history, in-app state and leader-only email; weekly tasks can be suggested, assigned, manually submitted, reviewed and tracked; Saturday reminders are timely, targeted and not duplicated; authorization tests prevent cross-group data exposure.

## 10. Related documents
Read `requirements.md`, `roles-permissions.md`, `system-workflow.md`, `database.md`, `group-management.md`, `proposal-management.md`, `student-skills.md`, `weekly-tasks.md`, and `email-notifications.md` before implementation.
