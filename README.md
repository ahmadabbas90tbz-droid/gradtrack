# GradTrack — Final Year Project Management System

![GradTrack supervisor dashboard](https://ahmadabbasportfolio.netlify.app/images/projects/gradtrack.webp)

Role-based final-year-project management system with student/supervisor dashboards, proposal review, weekly progress tracking, notifications, and thesis submissions.

## Features
- Role-based dashboards for students, supervisors, co-supervisors, and admins
- FYP group creation, proposal submission (PDF), review, and approval workflows
- Weekly task planning, progress tracking, and deadline reminders
- Thesis submission and review
- Email notifications and audit logging
- Reports with CSV export and print-ready layouts

## Tech stack
PHP · MySQL · JavaScript · HTML/CSS · Bootstrap

## Setup
1. Copy `.env.example` to `.env` and fill in your database and mail settings.
2. Create a MySQL database and run the SQL files in `database/migrations/` (and `database/seeds/` for the academic structure seed).
3. Point your web server (Apache/XAMPP or PHP built-in server) at the project root / `public/` as configured in `.htaccess`.
4. Open the app in your browser and register the first admin/supervisor account.

## Author

**Ahmad Abbas** — Full-stack web developer, Sahiwal, Pakistan
[Portfolio](https://ahmadabbasportfolio.netlify.app) · [LinkedIn](https://www.linkedin.com/in/ahmad-abbas-dev)
