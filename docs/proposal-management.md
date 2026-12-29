# Project Proposal Submission, Approval and Rejection

## 1. Non-negotiable workflow
1. A Supervisor has already created a group and selected exactly one Group Leader.
2. **Only that leader** can submit the group's FYP proposal as a PDF from their own student account.
3. The group's assigned Supervisor reviews the submitted version.
4. Supervisor chooses **Approve** or **Reject** and writes a message/feedback.
5. System saves decision, reviewer and exact message, then queues an email to **the registered email of the Group Leader only**. It also shows status on platform.
6. For rejection, leader may revise PDF and submit a **new version**; the supervisor reviews again.
7. Other group members can see permitted current status in dashboard, but **do not receive the proposal decision email**.

## 2. Submission form (leader)
- Current group info (read-only), project title and optional abstract/keywords.
- PDF upload, client-side convenience checks **plus mandatory server-side checks**.
- Require group membership, current leader status, active account and an appropriate group proposal state (`not_submitted` or `rejected`).
- Show current version, submission time, decision feedback and revision history.
- Protect against accidental duplicate clicks/concurrent resubmissions.

## 3. PDF handling
Only `.pdf`, validated MIME type and PDF signature; proposed size ceiling 10 MB configurable. Save under random private storage key, preserve original name as metadata, never expose file path. Use authorized streaming/preview and safe headers. Scan files if hosting allows. Reject corrupted, wrong-type or oversized files.

## 4. Supervisor review screen & Proposal Downloads
Show group, leader, title, version number, received time, secure PDF preview/download and prior feedback. Require supervisor to actively choose an outcome and type a feedback message **for both approval and rejection** (this ensures every email includes actual supervisor text). A second decision on same version is blocked; updates require an audited correction workflow.

### Single and Bulk Proposal Downloads
1. **Single Proposal Download:**
   - The Supervisor can stream or download an individual proposal PDF securely.
   - The downloaded file is dynamically served with group-based naming: e.g., `group1.pdf`, `group2.pdf` (or `group_04_proposal_v1.pdf`), resolving confusion from arbitrary student file upload names.
2. **Selective Bulk Download:**
   - The Supervisor can check multiple groups on their proposal dashboard and trigger a batch download.
   - The system aggregates the selected groups' latest proposal PDFs into a dynamically generated `.zip` archive (e.g., `FYP_Proposals_Batch_[Timestamp].zip`).
   - Inside the ZIP archive, each file is formatted cleanly with group-based identifiers (e.g., `group1.pdf`, `group2.pdf`).
3. **Download All Available Proposals:**
   - A single-click option allows downloading all submitted proposals across all authorized groups currently under the Supervisor's classes.
4. **Secure Authorization & Access Control:**
   - Supervisors can only download proposals belonging to groups within their authorized classes.
   - File downloads are streamed through an authenticated, authorization-checked backend endpoint (never via direct public web server paths).
   - Rate limiting and audit logging are applied to all bulk download actions.

## 5. State machine
- `not_submitted` -> `pending_review` when leader uploads v1.
- `pending_review` -> `approved` on supervisor approval.
- `pending_review` -> `rejected` on supervisor rejection.
- `rejected` -> `pending_review` only upon **new version** upload by leader.
- `approved` is terminal for normal submission; reopening requires explicit authorized workflow, outside simple MVP.
Version files, reviewers, exact feedback, timestamps and email events remain immutable.

## 6. Email recipient contract
- Recipient: **one** email, captured from the current Group Leader's verified registered email as decision is committed.
- Subject examples: `GradTrack: FYP Proposal Approved — Group 01` / `GradTrack: FYP Proposal Rejected — Group 01`.
- Body: leader name; group; proposal title/version; decision; supervisor identity; **exact feedback text**; login link to view/revise.
- Never include teammates as To/CC/BCC, even though the proposal belongs to the group.
- On SMTP failure, queue/retry the same job; do not revert the recorded decision.

## 7. Business exceptions
- Rejection feedback should be actionable; make message required and non-empty.
- If leader changes after a decision, **do not resend** old decision to new leader automatically.
- If leader changes **before** a decision, the current leader at the instant of approval/rejection is recipient.
- Rejected proposal can be resubmitted only if leader active and group not archived.
- Do not add email attachments by default; use authenticated system links.

## 8. Test scenarios
Non-leader POST upload denied; valid leader PDF appears in assigned supervisor's queue; rejection sends message only to leader; approval sends message only to leader; two reviewers cannot decide same version concurrently; v2 preserves v1 and feedback; spoofed group ID blocked; single proposal download enforces group-named convention; selective and all bulk downloads stream valid ZIP with `groupX.pdf` files; unauthorized cross-supervisor proposal access blocked; failed email job safely retried once without duplicate delivery request.
