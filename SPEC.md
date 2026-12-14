Full Prompt: Working Hours Management App (22 Bendra Būtis)
Prompt pack for Claude Code or Antigravity · prepared 22 November 2026
How to use this document
1.  Create an empty project folder and save everything from Part 1 to Part 8 as SPEC.md in its root. This is the permanent source of truth.
2.  Paste Part 0 (Master prompt) as the first message to the agent.
3.  Then paste one phase prompt at a time (Part 9). Do not move to the next phase until the acceptance criteria pass and you have committed to Git.
4.  If the agent asks a question that is answered in Part 7 (default decisions), tell it to use the default.
Part 0: Master prompt (paste first)
You are a senior full-stack engineer and patient teacher. I am relearning React and Laravel, so you work as a tutor, not only as a code generator.
Read SPEC.md completely before doing anything. It describes a web application for the youth centre 22 Bendra Būtis in Vilnius, which replaces manual working-hours tracking.
Working rules:
1.  Work on one phase at a time, only the phase I name. Never start the next phase on your own.
2.  Before writing code for a phase, give me a short plan: the approach, the files you will create or change, and the risks. Wait for my approval.
3.  After implementing, explain every important file in plain language, and what would break if a key line were removed.
4.  Write automated tests for all business logic and all permissions, run them, and show me the results.
5.  Follow the stack, rules and defaults in SPEC.md. If something is ambiguous and not covered by Part 7, ask me one clear question instead of guessing.
6.  Never put real secrets in code or commit .env. Never run destructive commands (dropping tables, deleting files, force-push) without asking me first.
7.  At the end of each phase, list what was done, what is missing, how I can test it manually, and propose a Git commit message.
Start by confirming you have read SPEC.md and summarising the project in 10 lines. Do not write code yet.
Part 1: Project summary
A secure, staff-only web application where the employees of 22 Bendra Būtis log their daily arrival and leaving times. The system calculates hours worked, compares them with each employee's target, and produces monthly and yearly totals. Employees also have a profile and personal dashboard, receive tasks from the administrator, and can see the planning of events and workshops. The administrator manages the team, targets, absences, holidays, tasks, events, corrections and monthly reports.
The app is for internal staff only. It lives at a subdomain (for example hours.22bendrabutis.lt) hosted on Hostinger shared hosting. The existing Wix website and its root and www DNS records must not be touched.
Part 2: Technology stack (fixed)
Layer
Choice
Backend
Laravel (current stable version supported by the host's PHP) with Laravel Sanctum, cookie-based SPA authentication
Database
MySQL (Hostinger shared hosting does not provide PostgreSQL)
Frontend
React + Vite + TypeScript
UI
Tailwind CSS, Recharts for charts
Frontend libraries
React Router, TanStack Query, React Hook Form + Zod, react-i18next, date-fns
Exports
Laravel Excel (maatwebsite/excel) for XLSX and CSV, generated on the server
Tests
Pest or PHPUnit for Laravel; Vitest + Testing Library for React
Repository structure: a single Git repository with /backend (Laravel) and /frontend (React). The frontend is built locally (npm run build) and the compiled files are served by Laravel, with a catch-all route for the React app that excludes /api. No Node.js process runs on the server.
Hostinger shared hosting constraints:
• Deploy over SSH (Business plan or above) with Composer; no root access, no Docker.
• The web root is fixed to public_html, so propose a folder layout that keeps Laravel's code outside the public directory and exposes only public/.
• Use Hostinger cron jobs to run php artisan schedule:run every minute.
• Send e-mail through SMTP (for example a no-reply@ mailbox on the centre's domain) with SPF and DKIM configured.
• Profile photos use Laravel storage; document the php artisan storage:link step for the host.
Part 3: Roles and business rules
Roles
• Administrator: manages employees, targets, schedules, absences, holidays, tasks, events, corrections and reports. Sees all data.
• Employee: sees and edits only their own data (within the rules below), sees their own tasks, and sees the shared events calendar.
• There is no public registration. Accounts are created only by the administrator through e-mail invitations.
Employment types
When creating an employee, the administrator chooses a type:
Type
Default daily target
Full-time
8 hours
Part-time 4h
4 hours
Part-time 2h
2 hours
The initial team is: Rugilė (savanoryste@22bendrabutis.lt, 8 h), Ugnė (jd@22bendrabutis.lt, 4 h), Neringa (jaunimui@22bendrabutis.lt, 4 h), Jonas (youth@22bendrabutis.lt, 2 h). Use these only as seed data for development, never with real passwords.
Targets and working days are stored as schedule versions with an effective date (effective_from). Changing a target never rewrites history: January and February keep the old target if the change starts in March. Each schedule defines the working weekdays (default Monday to Friday).
Daily timesheet entry
• The employee enters only: work date, arrival time, leaving time, plus location (from an admin-managed list such as Youth centre, Outside, Another city, Remote, Other), an optional description (max 500 characters), and optionally a linked event.
• The system calculates worked minutes (leaving minus arrival) on the server. The employee never types a total. Store times as TIME and durations as whole minutes (integer), never decimals.
• Validation: leaving must be after arrival on the same day; the date cannot be in the future; one entry per employee per date (database unique constraint plus validation).
• The monthly view works like a spreadsheet: one row per calendar day with arrival, leaving, hours worked, target, status, location and description, and a footer with month totals. A year view shows one row per month with hours, target and percentage, and a year total.
• Weekends, public holidays and approved absences appear as greyed rows and never count as missing.
Daily status (calculated on the server)
Ratio = worked minutes ÷ target minutes for that day.
Condition
Status
Ratio 100% or more
GOOD JOB
80% to below 100%
INSUFFICIENT
Below 80%
NOT GOOD
Working day, no entry, no absence or holiday
NOT REGISTERED
Weekend, non-working day, holiday, full-day absence, or future date
No status (greyed)
Status labels and thresholds are constants kept in one configuration place so they can be renamed (for example to neutral wording like "Below target") without code changes elsewhere.
Targets, absences and holidays
• Monthly target = sum of the daily targets over the employee's working days in that month, excluding public holidays and approved absences. A partial-day absence (for example 4 h of sick leave) reduces that day's target by the absence minutes.
• Monthly performance % = actual minutes ÷ target minutes.
• Absence types: annual leave, sick leave, other approved absence. Only the administrator registers absences.
• Lithuanian public holidays are pre-loaded automatically for each year (seeder or scheduled command), and the administrator can add custom non-working dates.
• Hours worked on a non-working day are counted as extra hours, shown separately, and have no status.
Tasks
• The administrator creates a task (title, description, due date, priority) and assigns it to one or more employees.
• Each assignment has its own status: Pending or Done, with completed_at and an optional note.
• Employees see only their own tasks and can mark them Done. The administrator sees all tasks with filters (employee, status, overdue) and can edit or reopen.
Events and workshops
• The administrator creates and edits events (title, description, category, date, start and end time, place, responsible employees).
• All logged-in employees can view the whole calendar (month, week, list) and a "my events" filter. They cannot create or edit events.
• Employees can link a timesheet entry to an event.
Profile
Each user can change their password (current password required, strong password rules, option to log out other devices), upload a profile photo (JPG, PNG or WebP, max 2 MB, resized to about 512 px, metadata stripped; initials avatar when empty), and choose the interface language.
Part 4: Data model (starting point)
Propose the final schema in the plan for Phase 1 or 2, using these tables:
• users: name, email (unique), password, role (admin or employee), status (pending, active, deactivated), avatar_path, locale, last_login_at.
• employees: user_id, employment_type, notes. Deactivating keeps all history.
• employee_schedules: employee_id, daily_target_minutes, working_days, effective_from, effective_to.
• time_entries: employee_id, work_date, arrival_time, leaving_time, worked_minutes, location_id, description, event_id (nullable), submitted_at, last_edited_by, last_edited_at. Unique on (employee_id, work_date).
• work_locations: name, active.
• absences: employee_id, type, start_date, end_date, minutes_per_day (null means full day), note, created_by.
• holidays: date, name, is_custom.
• tasks and task_assignments: task fields, plus per-employee status, completed_at, note.
• events, event_assignments, optional event_attachments.
• activity_logs: actor, action, subject, old values, new values, timestamp. Required for every administrative change and every correction of an entry.
• Invitation tokens (signed, expiring) and password reset tokens.
Part 5: Security and privacy requirements
• All routes and API endpoints require authentication except login, forgot/reset password and accept-invitation.
• Authorization on the backend with Laravel Policies. The employee ID is always derived from the logged-in user and never trusted from the request. Changing an ID in a URL or API call must return 403 or 404 and never leak data. Test this explicitly.
• Invitation links are signed and expire after 72 hours; the administrator can resend them. The administrator never sees or sets a user's password.
• Rate-limit login, password reset and invitation endpoints; use generic error messages that do not reveal whether an e-mail exists.
• Strong password policy, hashed passwords, session timeout after inactivity, secure cookies, CSRF protection, HTTPS only.
• Optional later: 2FA for the administrator account.
• Set the application time zone to Europe/Vilnius.
• Production settings: APP_DEBUG=false, no directory listing, plain 404 pages.
• Keep the app out of search engines: noindex meta tag, X-Robots-Tag: noindex header, and robots.txt disallowing crawling.
• The home page for logged-out visitors is only the login screen: centre name and logo, e-mail and password fields, a login button, a "Forgot password?" link, a language switch, and the line "Staff access only". No sign-up link, no statistics, no screenshots.
• GDPR-conscious design: least-privilege access, an activity log, a documented data-retention policy, and no personal data in logs.
• Backups: document a daily database backup stored off the server and a tested restore procedure.
Part 6: Interface requirements
• Default language Lithuanian, with English; all texts go through react-i18next from the start.
• Responsive and usable on phones (employees may log hours on the go).
• Employee dashboard: welcome message, today's target, quick entry card, today / month / year progress against target, daily-hours bar chart, monthly totals line chart, day counts by status, open tasks, upcoming events.
• Admin dashboard: total hours today, who has and has not registered, monthly statistics, daily performance overview, employee comparison, search and filter by employee, date and month, quick links to corrections and absences.
• Monthly report for the whole team or one employee, with target hours, actual hours and performance %, plus export to Excel and CSV.
Part 7: Default decisions (use these unless I change them)
1.  One arrival/leaving pair per day; no shifts past midnight in the first version (the administrator corrects exceptions).
2.  Employees can edit their own entry for 7 days; later changes need the administrator.
3.  No automatic break deduction; hours worked = leaving minus arrival.
4.  The administrator account does not log hours by default (design so an admin can optionally also have an employee profile later).
5.  Employees can view their full history for the whole year.
6.  Monthly report shows actual against expected hours, with extra hours shown separately.
7.  Absences are registered only by the administrator.
8.  Reminder e-mail to employees who have not registered by a configurable time (built after the MVP).
Part 8: Definition of done (applies to every phase)
• Code runs locally and tests pass (show the output).
• Calculation logic and permissions have automated tests, including edge cases: month boundaries, holidays, partial absences, schedule changes mid-month, and unique-entry conflicts.
• No secrets in Git; .env.example is updated.
• A short manual test checklist is provided.
• Explanation of changes given in plain language, and a commit message proposed.
Part 9: Phase prompts (paste one at a time)
Phase 1: Project setup and hello-world deployment
Work only on Phase 1. Plan first, then implement after I approve. Create the monorepo with /backend (Laravel, MySQL, Europe/Vilnius time zone) and /frontend (React + Vite + TypeScript, Tailwind, React Router, TanStack Query, react-i18next). Connect them: in development, Vite proxies /api to Laravel; in production, Laravel serves the built React app with a catch-all route that excludes /api. Add a /api/health endpoint and a page that calls it. Add .env.example, a README with setup commands, and a docs/DEPLOY_HOSTINGER.md describing the shared-hosting folder layout, SSH deployment, cron and storage:link. Acceptance: both apps run locally; the React page shows the health response; a production build is served by Laravel; deployment notes are complete.
Phase 2: Authentication, roles and invitations
Work only on Phase 2. Plan first. Implement Sanctum cookie login and logout, the Admin and Employee roles, protected routes on both frontend and backend, and the first-admin creation through an Artisan command (no public registration). Build the invitation flow: the admin invites an employee by e-mail, a signed link expiring in 72 hours lets them set a password, with resend and pending/active/deactivated states. Add forgot/reset password, rate limiting, generic error messages, session timeout, and the logged-out home page that is only the login screen. Add the activity log foundation. Acceptance: an admin can log in and invite the four seed employees; an employee cannot reach admin routes (frontend and API); a deactivated user cannot log in; tests cover invitations, expiry, rate limiting and role access.
Phase 3: Profile
Work only on Phase 3. Plan first. Build the profile page: change password (current password required, strong rules, log out other devices), photo upload with validation, resizing and metadata stripping, initials fallback, and language preference. Acceptance: invalid files are rejected; photos display correctly after deployment settings (storage:link); tests cover password change and upload validation.
Phase 4: Employment types and schedules
Work only on Phase 4. Plan first. Add employment types (full-time 8 h, part-time 4 h, part-time 2 h) with schedule versions (effective_from) and working weekdays. Build the admin screens to create, edit and deactivate employees and change targets, and seed the Lithuanian public holidays plus custom non-working dates. Acceptance: changing a target from a given date leaves earlier months unchanged; tests cover schedule lookup by date.
Phase 5: Timesheet
Work only on Phase 5. Plan first. Implement the daily entry (arrival, leaving, location, description, optional event link), server-side calculation of worked minutes, the unique entry per day, the 7-day edit window with administrator corrections logged in the activity log, the spreadsheet-style monthly view with totals, the year view, daily statuses, monthly targets and performance %, and the admin-managed location list. Put all calculation logic in a dedicated, well-tested service class. Acceptance: worked examples for an 8 h employee (8 h = GOOD JOB, 7 h = INSUFFICIENT, 5 h = NOT GOOD, none = NOT REGISTERED); a month containing a holiday and a sick day gives the correct target; partial absences reduce the target; an employee cannot read or edit another employee's entries, even by changing IDs.
Phase 6: Employee dashboard
Work only on Phase 6. Plan first. Build the employee dashboard described in Part 6, using backend-calculated figures and Recharts, with loading and error states, responsive on mobile. Acceptance: all figures match the timesheet totals; empty states are handled.
Phase 7: Tasks
Work only on Phase 7. Plan first. Implement the task flow in Part 3: admin creation and assignment, per-employee Pending/Done status, employee task list, admin filters. Acceptance: an employee sees and completes only their own assignments; tests cover permissions.
Phase 8: Events and workshops
Work only on Phase 8. Plan first. Implement the shared events calendar (month, week, list), admin create/edit/delete, responsible employees, optional linking from the timesheet, and an upcoming-events widget. Acceptance: all logged-in staff can view events; only the admin can change them.
Phase 9: Admin dashboard and reports
Work only on Phase 9. Plan first. Build the admin dashboard and the monthly reports from Part 6, absence management (annual leave, sick leave, other, including partial days), search and filters, and employee comparison charts. Acceptance: team and per-employee reports match the timesheet logic; tests cover aggregation edge cases.
Phase 10: Exports, hardening and deployment
Work only on Phase 10. Plan first. Add Excel and CSV exports (monthly timesheet and team report) with Laravel Excel, the reminder e-mail with the scheduler, the noindex measures, a security review checklist, a mobile test pass, backup and restore documentation, and the production deployment to Hostinger at the app subdomain with HTTPS. Acceptance: exports match on-screen totals; cron runs the scheduler; the deployed app passes the manual security checklist.
Part 10: Before and after development
• Confirm with the organisation the written approval for hosting and the subdomain, and check that the Hostinger plan includes SSH, Composer, cron jobs, a suitable PHP version and e-mail sending.
• Run the app for one month alongside the manual system and compare results (pilot).
• Check Lithuanian labour-law record-keeping requirements and define the data-retention period before going live.