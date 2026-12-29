# Database Design — MySQL

## 1. Database principles
Use MySQL 8+, InnoDB, `utf8mb4`, foreign keys, explicit indexes, UTC timestamps at rest, and application-local formatting/scheduling. Create version-controlled migrations and seed **development-only** demo data. No production passwords, SMTP credentials or user secrets inside this file.

## 2. Proposed logical tables
| Table | Important fields (illustrative) | Relations / notes |
|---|---|---|
| `users` | `id`, `name`, `email`, `password_hash`, `role`, `status`, `email_verified_at`, `created_at` | Role: admin/supervisor/student; unique normalized email. |
| `departments` | `id`, `name`, `code` | University department. |
| `cohorts` | `id`, `department_id`, `label`, `academic_year`, `is_active` | Academic batch/semester policy. |
| `student_profiles` | `user_id`, `roll_no`, `department_id`, `cohort_id`, `verification_note` | PK/FK `user_id`; unique official roll identity. |
| `supervisor_profiles` | `user_id`, `staff_code`, `department_id` | Supervisor metadata. |
| `supervisor_cohorts` | `supervisor_id`, `cohort_id`, `granted_by` | Admin grants supervisory scope. |
| `skills` | `id`, `name`, `category`, `is_active` | Controlled skill catalog: PHP, MySQL, HTML, etc. |
| `student_skills` | `student_id`, `skill_id`, `proficiency`, `updated_at` | Unique `(student_id,skill_id)`; beginner/intermediate/advanced. |
| `fyp_classes` | `id`, `name`, `class_code`, `department_id`, `cohort_id`, `academic_session`, `semester`, `section`, `primary_supervisor_id`, `status`, `created_at` | Class management aggregate; scoped to authorized supervisor; status: active/archived. |
| `class_invitations` | `id`, `class_id`, `token`, `status`, `expires_at`, `created_by`, `created_at` | Cryptographically secure join token for student invitations; active/revoked/expired. |
| `class_enrollments` | `id`, `class_id`, `student_id`, `invitation_id`, `status`, `reviewed_by`, `reviewed_at`, `rejection_reason`, `created_at` | Student enrollment decoupled from account status; pending/approved/rejected. |
| `fyp_groups` | `id`, `group_code`, `class_id`, `cohort_id`, `supervisor_id`, `leader_student_id`, `status`, `created_at` | Linked to class; leader must be active member. |
| `group_members` | `id`, `group_id`, `student_id`, `is_active`, `joined_at`, `left_at` | Membership history; virtual column `active_cohort_student` enforces one active group per cohort. |
| `group_member_change_requests` | `id`, `group_id`, `requested_by`, `change_type`, `student_id`, `new_leader_id`, `reason`, `status`, `reviewed_by`, `reviewed_at`, `admin_notes`, `created_at` | Supervisor membership change workflow reviewed by Admin. |
| `proposals` | `id`, `group_id`, `current_version_id`, `status`, `updated_at` | One proposal aggregate per group. |
| `proposal_versions` | `id`, `proposal_id`, `version_no`, `title`, `summary`, `objectives`, `file_id`, `submitted_by`, `submitted_at`, `status` | Each submitted PDF version immutable; objectives added in Phase 3. |
| `proposal_reviews` | `id`, `proposal_version_id`, `supervisor_id`, `decision`, `feedback_text`, `decided_at` | Approval/rejection and exact written message. |
| `stored_files` | `id`, `disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum`, `uploaded_by`, `created_at` | Private storage, no public disk paths returned. |
| `weekly_tasks` | `id`, `group_id`, `supervisor_id`, `assignee_student_id`, `title`, `description`, `week_start`, `due_at`, `state`, `priority`, `created_at` | Individually assigned; one active assignee per task. |
| `task_required_skills` | `task_id`, `skill_id`, `min_proficiency` | Many-to-many skill requirements. |
| `task_submissions` | `id`, `task_id`, `student_id`, `note`, `evidence_file_id`, `submitted_at`, `version_no` | Immutable manual submissions and revisions. |
| `task_reviews` | `id`, `task_submission_id`, `supervisor_id`, `decision`, `feedback_text`, `reviewed_at`, `revision_due_at` | Approve/request changes. |
| `recommendation_snapshots` | `id`, `task_id`, `student_id`, `score`, `components_json`, `calculated_at` | Optional audit/explainability, no assignment by itself. |
| `notifications` | `id`, `user_id`, `type`, `title`, `body`, `source_id`, `read_at`, `created_at` | In-app notifications scoped to user. |
| `email_outbox` | `id`, `event_type`, `recipient_user_id`, `recipient_email`, `subject`, `body`, `idempotency_key`, `status`, `attempt_count`, `next_attempt_at` | Reliable scheduled/email dispatch, unique idempotency key. |
| `email_attempts` | `id`, `outbox_id`, `attempted_at`, `result`, `error_code` | Operational email trace; protect email content. |
| `audit_logs` | `id`, `actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `created_at` | No plaintext passwords/tokens. |
| `app_settings` | `key`, `value_json`, `updated_by`, `updated_at` | Timezone, Saturday reminder, Monday cutoff, file limits, etc. |
| `password_reset_tokens` | `id`, `user_id`, `token_hash`, `expires_at`, `used_at` | Hashed short-lived token. |

## 3. Mandatory keys and relationships
- `users.email` unique after case normalization; `student_profiles.roll_no` unique under institution policy.
- `student_skills(student_id, skill_id)` and `task_required_skills(task_id, skill_id)` unique composites.
- `fyp_groups.group_code` unique; `group_members(group_id, student_id)` history constraints designed to allow controlled rejoining without duplicate active rows.
- `proposals.group_id` unique; `(proposal_id, version_no)` unique; `proposal_reviews` only one final decision per version.
- `email_outbox.idempotency_key` unique, e.g. `proposal-decision:{review_id}:leader:{recipient_id}` or `weekly-reminder:{task_week}:{user_id}`.
- Index group ownership, student assignments and deadline queries: `fyp_groups(supervisor_id, cohort_id)`, `weekly_tasks(assignee_student_id,due_at,state)`, `email_outbox(status,next_attempt_at)`, `notifications(user_id,read_at)`.

## 4. Integrity and concurrency
- Creating a group: transaction, lock chosen students or otherwise serialize membership claims, confirm approval and eligibility, insert group/members, confirm leader belongs to group, commit. Prevent same student entering two active FYP groups in the same cycle.
- Proposal upload: transaction to check current leader, current proposal status and version number; insert file metadata/version, point current version, commit; enqueue notification **after commit** using outbox event.
- Proposal review: lock pending version, verify assigned supervisor and no prior decision, persist decision and feedback, update aggregate, queue one leader-only email within reliable outbox transaction.
- Weekly reminder: select incomplete required submissions with a due Monday for active student accounts; group multiple tasks by recipient and week; unique idempotency key blocks duplicates from overlapping cron runs.
- Store timestamps UTC; convert to institution local timezone for comparisons and UI; never trust client timestamps as authoritative.

## 5. Data protection and retention
All proposal/evidence files live outside the public webroot or in private object storage; PHP stream endpoint checks policy before download. Keep historical versions and audit data according to an Admin-approved retention schedule. Backups must include database and private files; regularly test restore. Encrypt transport and limit access to backups.

## 6. Dashboard, Analytics & Reporting Query Optimization
- Real-time aggregate SQL queries use targeted indexes (`fyp_classes(department_id, cohort_id, academic_session)`, `fyp_groups(class_id, supervisor_id)`, `weekly_tasks(group_id, assignee_student_id, state)`, `audit_logs(actor_user_id, action, created_at)`).
- Progress formula enforcement: `Project Completion % = (Approved Tasks / (Total - Cancelled)) * 100`. Cancelled tasks are strictly excluded from denominators; unreviewed submissions count as 0 approved.
- Null-safe SQL aggregation: `COALESCE(SUM(...), 0)` prevents NULL results when joining across empty sets.
- Strict pagination: Institutional audit logs and large report datasets enforce SQL `LIMIT` and `OFFSET` (e.g. 25 per page for audit logs) to prevent exhausting server memory.
- `app_settings` key-value schema stores institutional configuration as validated JSON payloads, logged to `audit_logs` on update.

## 7. Proposed extensibility only
Future tables can cover meetings, team activity, evaluation rubrics and grader assignments. Do not build these into MVP until approved. Reference `security.md` and `authentication.md` for identity controls.
