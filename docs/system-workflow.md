# End-to-End System Workflow

## 1. Main happy path
1. Student self-registers and records skills. Account becomes **Pending Verification**.
2. Admin verifies roll number/department/cohort against an official enrollment source and activates student account.
3. Admin authorizes supervisor to manage a relevant cohort or department.
4. Supervisor selects eligible approved students, creates a FYP group and appoints one student as **Group Leader**.
5. Only the leader submits a versioned proposal as a PDF (title, summary and file).
6. The group's assigned supervisor downloads/previews and reviews proposal; approves or rejects with a written message.
7. System records the decision, creates in-app status, and queues a decision email to **the current group leader only** containing the supervisor's message.
8. If rejected, the leader edits the PDF offline and resubmits a new version; repeat steps 6–7. If approved, move to execution.
9. Supervisor creates a weekly task requiring certain skills. Matching engine scores eligible group members and displays ranked suggestions and reasons.
10. Supervisor selects student and confirms assignment; nothing auto-assigns.
11. Assigned student works offline, logs in and **manually** updates status and submits evidence/notes. Submission becomes pending review.
12. Supervisor approves or requests revisions; history and timing remain visible.
13. Saturday scheduler checks current-week tasks needing submission and emails **each affected student**, not merely the group leader.
14. Students submit/update before Monday cutoff. Deadline checker flags missing required submissions as overdue.
15. Dashboards/reports summarize individual and group progress using submitted/reviewed records.

## 2. Alternative/error paths
- **Registration rejected:** show reason where appropriate; no active student access. Corrections require a controlled reapplication or Admin review.
- **Duplicate student:** prevent second active registration for same roll number in same university scope; email uniqueness as institution policy requires.
- **Group ineligible:** refuse group creation if selected member is unapproved, already active in another FYP group, or beyond group-size configuration.
- **Leader unavailable:** supervisor changes leader with recorded reason; only new leader can submit future proposal revisions and receives future decision emails.
- **Invalid PDF:** reject with useful error; do not leave a publicly accessible file.
- **Proposal rejection:** current version marked rejected; leader may upload next version; previous decisions retained.
- **Task not submitted:** Saturday reminder; after configured Monday cutoff overdue badge and reporting.
- **Student submitted but supervisor has not reviewed:** do not incorrectly treat as missing a student submission.
- **Email provider down:** persist email job and retry; business decision remains recorded and visible in app.
- **Unauthorized access:** deny server-side; show generic unauthorized page and audit risky attempts.

## 3. State reference
**Account:** `pending_verification` -> `active` / `rejected` -> (optional) `suspended`.

**Proposal (group current state):** `not_submitted` -> `pending_review` -> `approved` or `rejected`; `rejected` -> `pending_review` through a **new** uploaded version. Approved proposal updates via controlled supervisor reopening, not silent replacement.

**Weekly task:** `pending` -> `in_progress` -> `submitted` -> `approved`; supervisor may move `submitted` -> `changes_requested` -> `submitted`. `cancelled` is supervisor-only. `overdue` is a derived flag, not a replacement for the workflow state.

## 4. Suggested weekly calendar (configurable)
A Tuesday-through-Monday task cycle aligns Saturday reminders with the following Monday deadline. Use `Asia/Karachi` for local scheduling if the institution confirms this setting. Example: task week starts Tuesday, reminders on Saturday, student must submit by Monday 23:59. Do not hardcode schedule as university policy without confirmation.

## 5. User-visible messages
Always distinguish `Pending Review` from `Approved`; uploading a file is **not** proof a supervisor accepted it. Show time and timezone next to deadlines. Only promise an email was **sent** after transport acknowledgment; otherwise show `Queued`/`Delivery Failed` in admin logs. See `proposal-management.md`, `weekly-tasks.md`, and `email-notifications.md`.
