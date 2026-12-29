# Authorization — Role and Resource Access

## 1. Design principle
Enforce **RBAC + object ownership / cohort scope** in backend policies on every read and write. Hiding menu items does not grant security. Deny by default.

## 2. Policy predicates (conceptual)
- `isAdmin(actor)` for verification, settings, cohort authorization, audit overview.
- `isAssignedSupervisor(actor,group)` for group proposal decisions, student task assignments, review and group member changes.
- `mayCreateGroup(actor,cohort)` for supervisors explicitly authorized for that cohort, and only eligible students.
- `isCurrentLeader(actor,group)` for proposal upload or resubmission, if actor is approved and active.
- `isTaskAssignee(actor,task)` for student status updates and evidence submissions.
- `canViewGroup(actor,group)` if Admin, assigned Supervisor or current group member; sensitive records can have narrower rules.
- `canReadPrivateFile(actor,file)` must resolve proposal/task ownership through the originating record, not file ID alone.

## 3. API/route access examples
| Route intent (illustrative) | Method | Required authority |
|---|---|---|
| Student signup | POST | Guest + anti-abuse checks |
| Approve student | POST | Admin |
| Create FYP group | POST | Supervisor + authorized cohort |
| Assign leader | PATCH | Assigned supervisor + leader is active member |
| Submit proposal PDF | POST | **Current group leader only** |
| Proposal decision | POST | Assigned supervisor + current pending version |
| Get skill suggestions | GET/POST | Assigned supervisor in own group |
| Create weekly task | POST | Assigned supervisor; selected assignee is active group member |
| Student submit weekly task | POST | Current task assignee |
| Review student task | POST | Assigned supervisor |
| Download private PDF | GET | Origin-record-specific file read policy |
| Email scheduler endpoints | Internal CLI/job only | Not public HTTP routes |

## 4. Common attack paths to block
- Student changes `role=admin` in form body.
- Student guesses another group ID to read proposal or submit as leader.
- Supervisor attempts to approve proposal in someone else's assigned group.
- Student changes task `assignee_student_id` to a different person.
- User guesses stored file URL to download private evidence.
- Scheduler endpoint invoked publicly to mass-send emails.

## 5. Implementation rules
Centralize checks in policies/middleware; do not duplicate ad-hoc checks only in controllers. Use ownership-aware DB queries and recheck inside transactions for decisions. Return 403 for authenticated forbidden actions, 404 where hiding resource existence is appropriate. Tests must cover both allowed and denied cases. See `roles-permissions.md` for the matrix and `security.md` for controls.
