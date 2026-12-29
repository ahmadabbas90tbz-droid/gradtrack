# Email Notifications and Scheduled Reminders

## 1. Events and recipients (critical)
| Event | Trigger | Email recipient | Essential content |
|---|---|---|---|
| Proposal approved | Supervisor decision saved | **Only current Group Leader** | Approved, proposal/version, exact supervisor message. |
| Proposal rejected | Supervisor decision saved | **Only current Group Leader** | Rejected, proposal/version, exact supervisor message, resubmit instructions. |
| Weekly pending tasks | Scheduled **Saturday** check | **Each individual student** with outstanding current-week submission(s) | Task list, current state, Monday submission/update deadline. |
| Monday overdue | Due cutoff check | No mandatory email in MVP | Update dashboard/report; additional emails only if separately approved. |

**Do not confuse proposal email with task email:** proposal emails go **only to Group Leader**; weekly reminders go to each relevant task assignee, including leader if their own work is pending.

## 2. Email infrastructure
Use PHPMailer with authenticated SMTP. Store host, port, sender and secret credentials in env/secret manager; use TLS; never hardcode passwords. An outbox table persists pending emails at event commit, and a CLI job dispatches them. Network failures must not roll back approved/rejected proposal decisions.

## 3. Scheduler configuration
- Institution timezone setting (proposed `Asia/Karachi`).
- Proposed Saturday schedule: 18:00 local time; verify final hour with Admin.
- Proposed Monday submission cutoff: 23:59 local time; final policy configurable.
- Cron/hosting job repeatedly checks upcoming work, acquires lock and uses idempotency keys so reruns are safe.
- Map database UTC timestamps to the configured local calendar when selecting the correct week.
- Admin monitoring screen for next/last run, failed jobs and outstanding retries.

## 4. Reliable queue delivery
1. A transaction writes decision/reminder outbox event, recipient snapshot and idempotency key.
2. Worker selects unsent due jobs with a lock, sends via SMTP, marks `sent` on provider acceptance, records attempt outcome.
3. Transient failures retry with backoff; permanent failures are flagged for Admin, without infinite loop.
4. Enforce unique `(event,recipient,cycle)` key. Example weekly reminder: `weekly-reminder:<week-start>:<student-id>`.
5. A success result means SMTP/provider accepted delivery; it cannot guarantee the user opened or received it in inbox.
6. To minimize double sends across crash windows, use stable Message-ID and reconciliation logs; recognize perfect exactly-once external delivery is not guaranteed by SMTP.

## 5. Sample proposal email
**Subject:** GradTrack — FYP Proposal Rejected

Hello [Leader Name],

The FYP proposal for [Group / Title], version [N], has been **Rejected** by [Supervisor Name].

Supervisor message: "[Exact supervisor feedback]"

Please sign in to GradTrack and submit a revised PDF when ready.

Only the Group Leader receives this decision email.

## 6. Sample Saturday reminder
**Subject:** GradTrack — Your Weekly FYP Task(s) Are Pending

Hello [Student Name],

The following tasks for this week still need to be completed and updated/submitted in GradTrack: [Task Names]. Please finish and **submit your required updates by Monday [Date], [Time] [Timezone]**.

If you have done the work offline but have not submitted it in GradTrack, the system still marks it pending.

## 7. In-app notifications
Leader receives proposal decision notification; other group members may view permitted proposal status without receiving decision email. Students receive their own assignment/review notifications. Supervisor receives new-proposal and new-task-submission alerts. `notifications` are user-scoped with unread markers.

## 8. Test cases
Leader-only recipient list; rejecting supervisor includes feedback exactly (escaped); wrong group member never added; Saturday job excludes student with fully submitted tasks; one student with three pending tasks receives one consolidated email; schedule computes correctly across month/year boundary; duplicate cron invocations and SMTP failures are logged/retried without uncontrolled duplication.
