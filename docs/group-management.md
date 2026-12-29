# FYP Group Management

## 1. Ownership policy
**Supervisor creates groups** after Admin activates eligible student accounts and grants the supervisor authority in relevant cohort(s). Students and Group Leaders cannot create their own group. Admin oversees registration/authorizations and can audit groups; ordinary creation remains supervisor-led.

## 2. Create group form
- Group name / unique generated code, department, academic cohort/FYP cycle.
- Assigned supervisor from current authenticated identity (cannot spoof `supervisor_id`).
- Members selected from approved, active, eligible students in the authorized cohort.
- Exactly one of chosen students selected as leader (automatically assigned if group size is 1).
- Optional project topic (can be set from approved proposal later).
- Show each student's recorded languages, proficiency and current active group membership during selection.
- Group Size: Minimum 1 student. No fixed application-imposed maximum limit; supervisor selects eligible students from class.

## 3. Creation rules
1. Supervisor has active authorization for selected cohort/department.
2. Every chosen student is active, approved and in correct eligible cohort.
3. Each student belongs to no other active group in same FYP cycle.
4. Leader is one of selected members, not an arbitrary student ID.
5. Group creation/member insert/leader assignment is atomic; failed operation rolls back.
6. Membership cannot be forged through alternate API routes.

## 4. Roles after group formation
**Supervisor** manages member assignments, leader, proposal review and individual tasks.
**Leader** may upload/resubmit group proposal PDFs; works on assigned weekly tasks like any other student.
**Regular member** sees permitted group info and own tasks; cannot upload group proposal.

## 5. Group status and lifecycle
Suggested statuses: `forming`, `proposal_pending`, `active`, `completed`, `archived`. Set transitions based on proposal approval and FYP completion. Never delete a group solely because proposal was rejected. Archive instead of hard-delete after it has student work history.

## 6. Leader/member change management
- Only assigned supervisor changes leader, with reason and audit event.
- Leader-only proposal permission and future proposal decision email follow the **current leader**.
- Past email records and proposal versions remain attributable to original recipient/uploader.
- Member change after first proposal version needs confirmation and audit; if tasks exist, preserve historical assignments and prevent unauthorized future updates.
- Suspension of a leader triggers a supervisor action to appoint a new active leader before new proposal submission.

## 7. Supervisor UI
Provide group directory (filters by cohort/status), create/edit form, approved-student selector with skill preview, leader selector, roster, proposal status/version, weekly tasks and member performance. All views are scoped to supervisor's authorized groups.

## 8. Acceptance tests
Unapproved student blocked; duplicate active memberships blocked even on concurrent requests; non-member cannot be leader; supervisor cannot build group from unauthorized cohort; leader changes immediately update proposal authorization and recipient for **future** emails; students cannot call create-group endpoint.
