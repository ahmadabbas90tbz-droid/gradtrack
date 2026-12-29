# Testing and Acceptance Plan

## 1. Test layers
- **Unit:** validation, status transitions, deadline/calendar calculation, skill recommendation scoring, idempotency key generation.
- **Integration:** database transactions, private file storage, proposal review/outbox creation, auth/session boundaries, scheduler and SMTP adapter.
- **End-to-end:** registration-to-group-to-proposal-to-task-to-reminder-to-report scenarios using isolated test fixtures.
- **Security:** authentication, CSRF, XSS, SQL injection resistance, access controls, file upload validation.
- **UI/responsiveness:** keyboard and screen reader basics, phone/tablet/desktop, invalid/empty/loading states.
- **Operational:** cron scheduling, queue retries, logs, backup restore and failover on email outage.

## 2. High-priority acceptance matrix
| Test ID | Scenario | Expected outcome |
|---|---|---|
| T-01 | New student submits complete valid registration | Pending account; cannot access private FYP functions until Admin approval. |
| T-02 | Student modifies role field to `admin` | Server ignores/rejects role change, records only student role. |
| T-03 | Admin verifies/approves valid student | Student may login and update own skills. |
| T-04 | Student tries to create FYP group | Forbidden server-side. |
| T-05 | Supervisor selects eligible members and leader | One group created atomically; leader a current member. |
| T-06 | Two supervisors simultaneously add same student to active groups | One succeeds; the other rejected/rolled back. |
| T-07 | Group member (not leader) attempts PDF proposal | Forbidden; no upload accepted. |
| T-08 | Leader submits valid PDF | Proposal v1 pending review, private file preserved. |
| T-09 | Leader attempts wrong-type/oversize PDF | Clear validation error; no public file. |
| T-10 | Other supervisor tries proposal decision | Forbidden, no record changed. |
| T-11 | Assigned supervisor rejects proposal with feedback | Status rejected; one review; exact message in leader-only queued email. |
| T-12 | Leader resubmits v2 | v1 and review retained; v2 pending review. |
| T-13 | Supervisor approves v2 | Approved recorded; decision email **only to leader**. |
| T-14 | Proposal email queued twice due to webhook/worker retry | No second logical outbox event for same decision/leader. |
| T-15 | Task recommendation runs for group | Only eligible group students ranked; score explained; no auto-assignment. |
| T-16 | Supervisor confirms task assignee | Exactly one chosen student assigned; others unaffected. |
| T-17 | Student saves progress but doesn't submit | Still eligible for Saturday pending reminder. |
| T-18 | Student submits before Saturday job | Not listed as pending in that week's email. |
| T-19 | Student with three unsubmitted weekly tasks | One consolidated Saturday email includes all three tasks. |
| T-20 | Scheduler accidentally executes twice on Saturday | No duplicate logical email job. |
| T-21 | Student submits Monday before cutoff, supervisor reviews Tuesday | Student not overdue due to delayed supervisor review. |
| T-22 | Monday cutoff passes with no required submission | Overdue flag appears for correct assignee, local cutoff used. |
| T-23 | Student tries to submit teammate's task | Forbidden and audited. |
| T-24 | SMTP temporarily unavailable | Outbox retries; proposal decision/task records remain intact. |
| T-25 | Group leader changes before proposal review | Only **new** current leader gets that future decision email. |
| T-26 | Admin exports cohort report; supervisor exports unrelated cohort | Admin permitted subject to scope; unrelated supervisor denied. |

## 3. Test fixtures
Create Admin, Supervisor A (cohort 1), Supervisor B (cohort 2), approved and pending students, Group A with three students and one leader, Group B, proposal versions, weekly tasks spanning weekend/month boundary, and fake SMTP transport. Use synthetic emails and dummy roll numbers only.

## 4. Date and timing tests
Test `Asia/Karachi` Saturday check and Monday deadline, year/month transitions, leap year where relevant, server UTC vs institutional local time, task submitted before/after cutoff, Saturday holiday (scheduler still runs unless university policy says otherwise), and worker restart. Do not depend on developer laptop staying powered on.

## 5. Performance and operational quality gates
Choose load targets with supervisor/university: e.g., a few hundred students and concurrent requests. Paginate directories, index pending-task lookup; measure response time, queue lag and failed messages. Validate backups by a documented restore rehearsal.

## 6. Definition of done
Each P0 requirement in `requirements.md` has passing tests, accessible UI and correct server authorization. No placeholder buttons or fake email success toast. No secrets in repository. Supervisor reviews task/proposal acceptance flow in demo data. Any deferred P1/P2 feature is explicitly marked.
