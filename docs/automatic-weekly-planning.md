# Automatic Weekly Project Planning Specification (Phase 4)

## 1. Architectural Overview & Design Philosophy

GradTrack incorporates an **Automatic Weekly Project Planning Module** designed to streamline milestone scheduling, module sequencing, and task allocation for university Final Year Projects.

**Strict Technical Constraint:**
- **No AI API is used or required.**
- The planning engine operates entirely on **deterministic, rule-based PHP and MySQL logic**.
- All generated schedules are reproducible, transparent, and fully editable by the project Supervisor before activation.

---

## 2. Planning Input & Generation Workflow

```
+-------------------------------------------------------------------------------+
| 1. Supervisor Input:                                                          |
|    - Project Title & Approved Proposal Context                                |
|    - Total Project Duration in Weeks (e.g., 8 to 16 weeks)                    |
|    - Project Modules, Deliverables & Complexity Weights                       |
|    - Required Technical Skills per Module                                     |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| 2. Rule-Based PHP/MySQL Engine:                                               |
|    - Distributes modules into milestone phases (Analysis, Design, Dev, Test)  |
|    - Calculates weekly pacing based on calendar weeks and total duration      |
|    - Generates atomic tasks with clear titles and acceptance criteria         |
|    - Maps required technical skill tags to tasks                              |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| 3. Skill-Based Member Matching:                                               |
|    - Evaluates FYP group members' recorded skills & proficiencies             |
|    - Recommends best-fit students for specialized technical tasks             |
|    - Computes workload balance across all group members                       |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| 4. Supervisor Review & Confirmation:                                          |
|    - Supervisor reviews, edits, reorders, adds, or deletes tasks              |
|    - Supervisor confirms or adjusts recommended student assignments           |
|    - Supervisor officially publishes the approved project plan                |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
| 5. Weekly Execution & Student Submissions:                                    |
|    - Tasks activate according to weekly academic cycle                        |
|    - Students manually submit their deliverables, code links, or proof files  |
|    - Supervisor reviews and marks as Approved or Revision Requested           |
+-------------------------------------------------------------------------------+
```

---

## 3. Weekly Task Cycle & Calendar Rules

All weekly tasks operate under the unified GradTrack calendar rules:

1. **Cycle Window:** Each academic task cycle begins on **Tuesday at 00:00:00 PKT** and concludes on **Monday at 23:59:59 PKT**.
2. **Saturday Reminder Notification:** At **6:00 PM PKT on Saturday**, an automated background scheduler checks for group members with pending/unsubmitted tasks for the current cycle and queues reminder emails.
3. **Monday Deadline & Overdue Detection:** Monday deadlines remain valid through **11:59:59 PM PKT**. Overdue detection is triggered immediately at **Tuesday 12:00:00 AM PKT**, flagging incomplete tasks without disrupting ongoing submissions.
4. **Task Revisions:** If a supervisor requests revisions, they specify an explicit revision deadline and written guidance for the assigned student.

---

## 4. Rule-Based Phasing Algorithm

The deterministic planning algorithm splits the supervisor-specified duration ($W$ weeks) into standard engineering phases:

| Phase | Standard Ratio | Description | Typical Milestones |
|---|---|---|---|
| **Phase 1: Requirements & Architecture** | ~15% of $W$ | SRS, system architecture, database design, wireframes | Week 1 - 2 |
| **Phase 2: Core Module Implementation** | ~50% of $W$ | Backend APIs, data access layer, primary frontend UI | Week 3 - 9 |
| **Phase 3: Integration & Advanced Features** | ~20% of $W$ | Third-party integrations, auth flows, module communication | Week 10 - 12 |
| **Phase 4: Testing, Refinement & Final Report** | ~15% of $W$ | Unit testing, bug fixes, final project report & presentation | Week 13 - 14 |

*Note: The Supervisor has full authority to customize milestone dates, durations, and weights before finalizing the plan.*

---

## 5. Skill-Based Member Recommendation Engine

For each atomic task, the module matches required technical skill tags against the registered skills in `student_skills`:

1. **Proficiency Scoring:**
   - `advanced`: 3 points
   - `intermediate`: 2 points
   - `beginner`: 1 point
   - Not selected: 0 points
2. **Workload Balancing Factor:**
   - Deducts penalty points for students who already have heavier task allocations assigned in the same week.
3. **Recommendation Presentation:**
   - The UI displays recommended group members with matching badges (e.g., *"Recommended: 95% Match (PHP: Advanced, MySQL: Intermediate)"*).
   - The Supervisor retains full control to accept the recommendation or assign any other group member.

---

## 6. Student Deliverable Submissions

Students manually submit their completed work via the student portal:
- Text commentary and notes explaining the implementation.
- External repository links (e.g., GitHub, GitLab commit or PR URL).
- Stored deliverable files (e.g., ZIP archive, PDF documentation, screenshots).
- Supervisor reviews submissions directly and assigns an approval or revision request with mandatory notes.
