# Student Skills and Rule-Based Recommendation

## 1. Objective
Record each student's technical languages/skills and recommend the most suitable eligible group members for an individual project task. **The supervisor always chooses/approves assignee(s); the recommendation engine never auto-assigns.** No AI/API integration is required.

## 2. Skills profile
Student chooses skills from an Admin-managed catalog; examples: HTML, CSS, JavaScript, Bootstrap, PHP, MySQL, UI/UX, testing, documentation. Each skill has proficiency `beginner`, `intermediate` or `advanced` (illustrative numerical factors 1, 2, 3). Students may update their own self-assessed level; supervisor may see date and source. Avoid treating self-assessment as an objective credential.

## 3. Task requirement model
Supervisor defines title, scope, due date, difficulty, required skills and minimum proficiency where relevant. System considers **only approved active students who are current members of the selected supervisor-owned FYP group**. Tasks are assigned to exactly one student in MVP; separate related tasks for multiple people.

## 4. Proposed interpretable scoring formula
Illustrative weights (configurable; not university-approved):

| Component | Weight | Rule idea |
|---|---:|---|
| Required skill coverage | 50% | Matched required skills / all required skills, optionally weighted by importance. |
| Proficiency suitability | 20% | For matched skills, compare recorded level to minimum level; clamp to 0–1. |
| Workload availability | 20% | Higher score for fewer active due tasks/estimated task hours; no negative scores. |
| Previous timely performance | 10% | Historical reviewed submissions and on-time outcomes; use neutral score when insufficient history. |

`total_score = 50*coverage + 20*proficiency + 20*availability + 10*performance` (each component 0 to 1). Total out of 100. This is a **proposed first-pass scoring model**, not machine learning.

### Illustrative matching
Task: Build Login Module, required PHP and MySQL. Ahmad (both; intermediate) should generally appear above a student who only knows HTML, subject to workload and task-level thresholds. Show what skills matched, what's missing, load, and why each score was generated. Do not present a score as proof of skill.

## 5. Recommendation algorithm flow
1. Supervisor creates draft task and selects required skills.
2. Query active approved members of that particular group; exclude suspended users and incompatible memberships.
3. Fetch their skills, proficiency, open task workload and recent reviewed performance.
4. Compute deterministic components and score, with clear tie-breaking (higher skill coverage, then lower workload, then stable ID).
5. Display top 3 (if available) and allow review of all eligible members.
6. Supervisor selects any eligible student and confirms. If selecting lower-ranked member, optionally capture rationale.
7. Freeze assignment with supervisor ID and server timestamp; recommendation snapshots may be retained for audit.

## 6. Handling special cases
- New student without history: neutral performance component (e.g. 0.5) rather than a penalty.
- Zero required skills: show neutral/unranked suggestions or require supervisor to select skills before ranking.
- No eligible member: block assignment, explain missing group membership/approvals.
- Fairness: avoid always selecting strongest students; expose workload, allow educational assignments, and avoid discrimination.
- Skill updates should update **future** suggestions, not silently rewrite historical assignments.

## 7. Acceptance tests
A supervisor sees only group members; skill match sorts deterministically; workload influences score; non-eligible students never appear; recommendations do not create assignments until supervisor clicks confirm; a manually approved lower-ranked choice is valid and audited. See `weekly-tasks.md`.
