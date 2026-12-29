# Weekly Tasks, Manual Updates and Supervisor Review

## 1. Business model
Weekly work is assigned at **individual student level**, not just to a group. Each task is linked to a group, assigned supervisor, selected assignee, weekly period and deadline. Student personally logs into GradTrack and **manually updates/submits** completed work. Skills guide supervisor selection using `student-skills.md`; no automatic assignment.

## 2. Suggested weekly cycle (requires Admin confirmation)
Use a configurable Tuesday-to-Monday weekly work period so that a Saturday pending reminder gives students time until Monday. Proposed reminder check: Saturday 18:00 `Asia/Karachi`; proposed submission cutoff: Monday 23:59 `Asia/Karachi`. Both must be editable settings, not hardcoded. Display dates/times clearly in every task.

## 3. Supervisor task creation
Required: group, selected week, task title, description, expected deliverable, due datetime, assignee and required skill(s); optionally estimated effort, priority and evidence requirement. Supervisor opens ranked eligible-student suggestions and explicitly chooses one member before assignment. Confirm assignee is active member of the same group.

## 4. Student updates
Student sees own tasks with status, deadline, supervisor and related requirements. Allowed actions: start progress, add progress note, upload permissible evidence, submit completed work, resubmit after changes requested. UI must distinguish **Save Progress** from **Submit for Review**. Saving a draft/progress note alone does not count as a completed submission for the Saturday check.

## 5. Task states
- `pending`: assigned but not started/submitted.
- `in_progress`: student saved progress, no submission yet.
- `submitted`: student has manually sent work for supervisor review.
- `approved`: supervisor accepted latest submission.
- `changes_requested`: supervisor returned it and requested revision.
- `cancelled`: supervisor removed task with reason (retains audit).
`overdue` is a **computed flag** for a required submission missing after the effective due date, not a second status value.

## 6. Supervisor review
Assigned supervisor views evidence and notes. Choose Approve or Request Changes, leave feedback, optionally set a new revision deadline. Preserve all submission revisions and reviewer actions. Student dashboard reflects latest state; task cannot be marked student-complete merely by editing progress percentage.

## 7. Saturday reminder eligibility
At configured Saturday check, find each currently active student's weekly tasks where **a required submission is missing**: `pending`, `in_progress`, or `changes_requested` with no valid new submission. Exclude `submitted` awaiting review, `approved`, `cancelled`, and tasks not in the eligible cycle. Send **one consolidated email per student per week** listing their pending tasks and the Monday cutoff. If student submitted before the job checked, do not remind for that task.

## 8. Monday overdue rule
At effective Monday cutoff, flag a task when it still lacks the submission required for that stage. A timely `submitted` task awaiting supervisor review must **not** become overdue due to supervisor delay. Track a late submission if it arrives after cutoff. If supervisor requests changes, use explicit `revision_due_at` where set and do not retroactively change original on-time measurement.

## 9. Individual contribution and fairness
Do not assume group completion means every member contributed equally. Reports distinguish tasks assigned, submitted, approved, returned for changes, overdue and on-time percentage. Keep source task data visible for reviews; avoid punitive interpretation of self-reported skill levels.

## 10. Acceptance tests
Student cannot submit teammate task; progress save alone triggers Saturday reminder; Saturday submission before job excludes reminder; duplicate scheduler runs produce no extra mail; first-time task member recommendation requires supervisor approval; pending supervisor review is not overdue; late submission timestamp remains recorded.
