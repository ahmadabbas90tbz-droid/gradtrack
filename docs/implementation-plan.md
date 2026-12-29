# Implementation Plan and Work Breakdown

> **Instruction for AI coding agents:** Read `README.md` and **all 18 Markdown files under `docs/`** before proposing implementation. First deliver a plan, module map, database ERD, routes/policies, milestones, risks and outstanding decisions. **Do not write or modify application code until the project owner explicitly approves the implementation plan.**

## 1. Agreed boundaries
GradTrack is developed exclusively for **ONE university only** (not a multi-tenant SaaS). Built with standard Core PHP + MySQL; skill recommendations and weekly planning are deterministic and rule-based (No AI API).
- Students and Supervisors self-register independently.
- Admin verifies student enrollment and supervisor faculty credentials before dashboard access.
- Approved Supervisors create classes (Phase 2), issue class invitation links, form FYP groups, and appoint single Group Leaders.
- Leader-only PDF proposal upload; Supervisor reviews with written feedback; proposal decision email sent solely to the Group Leader.
- Supervisor single and bulk proposal downloads with group-named files (`group1.pdf`) and ZIP packaging.
- Deterministic automatic weekly project planning based on duration and modules.
- Saturday pending task reminders (6:00 PM PKT); Monday submission deadline (11:59:59 PM PKT); Tuesday overdue detection.

## 2. Phased implementation sequence
| Phase | Focus Area | Deliverables | Status |
|---|---|---|---|
| **0. Foundation & DB** | Schema & Setup | Core PHP MVC structure, MySQL schema (28 tables), migration runner, seeders, environment configuration. | Completed & Verified |
| **1. Auth & Students** | Student Onboarding | Student self-registration, skill selection, single-use email verification tokens, Admin approval dashboard. | Completed & Verified |
| **1B. Supervisor Registration** | Faculty Verification | Supervisor self-registration (`/register/supervisor`), email verification, Admin supervisor management, supervisor dashboard foundation. | Completed & Verified |
| **2. Classes & Groups** | Academic Structure | Supervisor class creation, unique invitation links, student enrollment requests, FYP group formation, single Group Leader appointment. | Completed & Verified |
| **3. Proposal Lifecycle** | PDF & Reviews | Leader-only PDF upload, supervisor approval/rejection with written feedback, leader-only decision emails, single & bulk ZIP downloads. | Completed & Verified |
| **4. Weekly Planning** | Rule-Based Planning | Supervisor duration entry, rule-based milestone generation, skill-based member matching, manual student submissions, reviews. | Completed & Verified |
| **5. Scheduler & Reminders** | Automation & Outbox | CLI worker, Saturday 6 PM reminders, Monday 11:59 PM deadlines, Tuesday overdue audits, KPI reports. | Completed & Verified |
| **6. Dashboards, Analytics & Reporting** | Advanced Dashboards & Admin | 16 Admin KPIs, 8 Charts, 12 Supervisor KPIs, 7 Charts, Class/Group overviews, 8 Student KPIs, 23 Reports, CSV with BOM/Sanitization, Audit Logs, Settings. | Completed & Verified |
| **7. Final Hardening & Handover** | Security, Performance & Handover | HTTP security headers, session hardening, server-side finfo MIME verification, Migration 007 indexes, CLI Admin Password Reset utility, custom error pages, complete documentation suite. | Completed & Verified |

Indicative timing is not a guaranteed delivery commitment; adapt to semester and team capacity.

## 3. Recommended code architecture (planning only)
- `public/`: web entry point and assets, no sensitive uploaded files.
- `app/Controllers/`: request validation/control flow.
- `app/Services/`: registration, groups, proposals, recommendations, tasks, notifications.
- `app/Policies/`: role/resource authorization.
- `app/Repositories/` or models: database persistence.
- `app/Jobs/`: dispatch email outbox, Saturday reminder, Monday deadline.
- `database/migrations/`: schema versioning.
- `storage/private/`: uploaded PDFs and task evidence.
- `tests/`: unit/integration/E2E test suite.
Exact directories may be adapted by chosen PHP framework or architecture **after approval**.

## 4. Cross-module development gates
- **Authentication** before private pages; all users verified and scoped.
- **Group/leader** before proposal; proposal data cannot exist in unrelated groups.
- **Proposal approval** before normal project execution tasks (default proposed sequence; supervisor can raise institution-approved exceptions).
- **Task submission** before reminders/reporting; do not infer completion from draft updates.
- **Outbox/cron** after event persistence, so outages cannot lose decisions.

## 5. Pre-coding decisions requiring owner/university approval
1. Final app/project display name; expected academic departments/batches and whether one student can participate across different FYP cycles.
2. Department/cohort authority: can one Supervisor manage several cohorts and who assigns them?
3. Maximum/minimum group size and whether supervisor can change group membership after proposal submission.
4. Definition of current FYP week and exact Saturday reminder and Monday deadline **local hours**; timezone.
5. File size limits (PDF proposed 10 MB), evidence formats/limits and retention duration.
6. Whether group members besides leader can read full proposal feedback, or only approval status.
7. Whether task revisions after supervisor feedback use a separate revision deadline.
8. Hosting environment, SMTP provider and backup solution.

## 6. Dependencies and risk register
| Risk | Mitigation |
|---|---|
| Fake student registration | Admin enrollment verification and unique identifiers. |
| Duplicate memberships | DB constraint/transaction with locks and tests. |
| Uploaded malicious file | MIME/magic validation, private storage, safe downloads. |
| Incorrect reminder emails | Explicit local weekly calendar, queued jobs, idempotency and test clock. |
| Wrong proposal recipient | Derive current leader from group inside decision transaction; one recipient snapshot. |
| Skill ranking unfair/misleading | Show score explanation, workload and supervisor override. |
| SMTP provider outage | Outbox retries, Admin failure dashboard, truthful delivery status. |
| Scope creep | P0/P1/P2 tags and owner signoff before extra modules. |

## 7. Definition of completion
All P0 requirements demonstrated with realistic test data; forbidden workflows denied; PDF version and exact supervisor feedback preserved; decision email limited to leader; Saturday/Monday jobs pass clock/retry scenarios; secure config, backups and documented deployment; prepared demo and training instructions.

## 8. Suggested first prompt for Antigravity (planning only)
> Read `README.md` and every file in `docs/` completely. Treat them as the source of truth for GradTrack. Identify contradictions, missing university policy settings and security risks. Produce a detailed, phase-wise implementation plan with database ER diagram, module dependencies, role/ownership rules, user flows, email event contract, proposed PHP/MySQL architecture and test matrix. Respect supervisor-created groups, leader-only proposal submissions and decision emails, supervisor-approved skill-based weekly tasks, Saturday individual reminders and Monday deadlines. **Do not write any code or create application files until I explicitly approve your plan.**
