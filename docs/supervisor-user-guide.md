# GradTrack — Faculty Supervisor User Guide

This guide is designed for Faculty Supervisors managing academic classes, FYP student groups, proposals, project plans, and weekly tasks.

---

## 1. Supervisor Account Registration

1. Navigate to **Register as Supervisor** (`/register-supervisor`).
2. Provide your Full Name, Staff ID (e.g., `FAC-CS-101`), Official University Email, and Password.
3. Check your inbox for the email verification link.
4. Once verified, your account enters `pending_admin_approval`. After the University Administrator verifies your faculty credentials, your account is activated.

---

## 2. Managing Academic Classes & Invitations

### Creating an Academic Class
1. Go to **My Classes** (`/supervisor/classes`).
2. Click **Create Class**.
3. Select an authorized Department and Academic Cohort.
4. Enter Class Name, Code (e.g., `CS499-F23`), Academic Session (e.g., `2023-2027`), Semester, and Section.
5. Once created, click **Generate Invitation Token**. Copy the invitation URL (`/join/{token}`) and share it with your eligible students.

---

## 3. FYP Group Formation & Group Leader Selection

1. Under **My FYP Groups** (`/supervisor/groups`), click **Create Group**.
2. Select the Academic Class.
3. Enter Project Title and Group Code.
4. Select approved enrolled students from the roster (view their registered skills and proficiency levels).
5. **Appoint ONE Group Leader:**
   - Every group must have exactly one leader.
   - For single-student projects, that student is automatically the leader.
   - Only the Group Leader has permission to submit the group's PDF proposal.

---

## 4. Proposal Reviews & PDF/ZIP Downloads

### Reviewing Proposals
1. Go to **Proposals** (`/supervisor/proposals`).
2. Click **Review Proposal** for groups pending review.
3. Preview the uploaded PDF proposal directly in your browser.
4. Choose an action:
   - **Approve Proposal:** Approves the current version. Enables the **Weekly Planning Wizard**.
   - **Reject Proposal:** Requires mandatory written feedback explaining required modifications. The system emails your exact feedback to the Group Leader only, enabling them to resubmit a revised version.

### Downloading Proposals
- **Single Proposal:** Download individual PDFs named by group code (e.g., `group1.pdf`).
- **Bulk ZIP Export:** Select multiple groups using checkboxes or click **Download All Available** to download a consolidated ZIP archive.

---

## 5. Automatic Weekly Planning Wizard

Once a group's proposal is approved, initialize project planning:
1. Navigate to **Weekly Planning** (`/supervisor/planning`).
2. Open the Planning Wizard for the approved group.
3. **Configure Project Duration:** Specify duration (e.g., 5, 8, 12, or 16 weeks).
4. **Define Modules & Tasks:** The rule-based planning engine splits the duration into phases (Requirements, Design, Implementation, QA, Final Review).
5. Review the generated milestone tasks and click **Approve Weekly Plan**.

---

## 6. Skill-Based Task Recommendations & Assignment

1. Under **Weekly Tasks** (`/supervisor/tasks`), select a planned task.
2. View **Student Recommendations**:
   - The platform calculates recommendation scores using a deterministic hybrid formula:
     - 50% Skill Match
     - 20% Proficiency Level
     - 20% Workload Balance
     - 10% Past Performance
   - Scores are advisory. The supervisor confirms final assignment to the best candidate.
3. Confirm assignment. The assignee receives an immediate in-app notification.

---

## 7. Weekly Task Reviews & Revisions

1. When a student submits task evidence, review it under **Weekly Tasks**.
2. Inspect the completion note and download/preview evidence (PDF, ZIP, PNG, JPG).
3. Actions:
   - **Approve:** Marks task as approved. Counts toward mathematical project completion.
   - **Request Changes:** Enter mandatory revision feedback and set an extended revision deadline.

---

## 8. Supervisor Analytics & Reports

- **Supervisor Analytics (`/supervisor/analytics`):** View 7 visual charts scoped strictly to your assigned classes and groups.
- **Supervisor Reports (`/reports`):** Generate and export (CSV/Print) Class Progress, Group Progress, Student Contribution, Weekly Tasks, and Overdue Work reports.
