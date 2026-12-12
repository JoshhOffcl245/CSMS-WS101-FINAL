# CSMS — Computer Service Management System

A PHP + MySQL web app for a computer repair shop. It records customers and their devices, tracks every repair ticket from intake to pickup, assigns technicians, and keeps a progress log for each job.

# CSMS — MEMBERS
1. Tamparong, Joshua Ralph
2. Maudo, Rexter
3. Obas, Daryl
4. Avanzado, Joemhay
5. Dela Cruz, Karl Malone

---

## Credits

The logo and interface icons are from [Lucide](https://lucide.dev) (the logo is [`monitor-cog`](https://lucide.dev/icons/monitor-cog)), used under the ISC License. The license text is in `assets/images/LICENSE-lucide.txt`.

## Setup (fresh XAMPP)

1. Copy the `csms_ws101` folder into `C:\xampp\htdocs\`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Go to `http://localhost/phpmyadmin`, click **New**, and create a database named `csms_ws101_db` (collation `utf8mb4_unicode_ci`).
   Select it on the left, click **Import**, choose `database/csms_ws101.sql`, then click **Go**.
   Importing it again resets the database to the sample data.
4. Open `http://localhost/csms_ws101/`.

The site address is detected automatically, so renaming the folder works.
The database login (`root`, no password) is the default in `config/database.php`.

**Already imported an older version?** Re-import `database/csms_ws101.sql`. It rebuilds every table, so existing data is reset to the demo data.

**Putting it online:** see [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Test accounts

| Role       | Username | Password  |
|------------|----------|-----------|
| Admin      | `admin`  | `Admin@123` |
| Technician | `joshua`  | `Tech@123`  |
| Technician | `rexter`  | `Tech@123`  |

New accounts from the Register page are technicians and stay **pending** until an admin clicks **Approve** on the Users page.

## Features

- **Tickets:** create, edit, search and filter by status, priority or "assigned to me". Every record shows a code built from its ID: tickets `T-001`, customers `C-001`, devices `D-001`, services `S-001`, users `U-001` (ids past 999 keep growing, e.g. `T-1000`). Searching `T-005`, `t-5` or `5` finds the same record. Open urgent tickets are listed first.
- **Ticket archiving:** tickets are never deleted. An admin archives a ticket (hidden from lists, counts, search, dashboard and reports) and can restore it from the **Archived** tab. Both actions are written to the activity log.
- **Progress log:** status changes and notes are saved together, so every ticket has a timeline.
- **Customers and devices:** one customer has many devices, and each device can have many tickets.
- **Service catalog:** prices are filled in automatically when a ticket is created.
- **Dashboard:** open, overdue, customer and monthly revenue counts, a repair pipeline, and a work queue.
- **Roles:** admins manage users and services, delete records, export CSV and view the activity log. Technicians handle the daily repair work.
- **Reports (admin):** pick a date range (last 30 days, last 6 months, this year or custom) to see tickets received, repairs completed, revenue, average turnaround, monthly charts, technician performance, top services and device types. The page can be printed.
- **Proof of completion:** technicians upload photos (JPG, PNG, WEBP, up to 5 MB) or videos (MP4, WEBM, MOV, up to 25 MB) of the finished repair. Files are stored privately in `uploads/proofs/` and shown only to logged-in staff.
- **Safeguards:**
  - A ticket cannot be marked **Ready for Pickup** or **Released** without at least one proof file, and its last proof cannot be removed.
  - A ticket cannot move to **Diagnosing** until a **Before repair** photo of the device is uploaded to that ticket. Before-repair uploads must be photos; videos are refused.
  - Only the assigned technician (or an admin) can update a ticket. Unassigned tickets have an **Assign to me** button.
  - Released and cancelled tickets are locked for technicians, and cancelling requires a reason.
  - 5 wrong passwords lock that username or IP for 15 minutes.
  - Sessions end after 30 minutes of inactivity.
  - Disabling an account signs that user out on their next click.
- **Profile:** edit your details, upload a photo, change your password.
- **Preferences:** light/dark theme and "remember my username" are saved in cookies.

## Access by role

| Action | Admin | Technician |
|---|:---:|:---:|
| View tickets, customers, devices; create tickets | ✔ | ✔ |
| Update status, upload proof, edit a ticket | ✔ any ticket | ✔ only tickets assigned to them |
| Change released / cancelled tickets | ✔ | ✖ |
| View services | ✔ | ✔ |
| Add, edit, delete services | ✔ | ✖ |
| Archive / restore tickets | ✔ | ✖ |
| Delete customers, devices | ✔ | ✖ |
| Approve, disable or delete accounts | ✔ | ✖ |
| Reports, activity log, CSV export | ✔ | ✖ |

## Folder structure

```
csms_ws101/
├── index.php              landing page
├── config/database.php    DB credentials, app settings, PDO connection
├── includes/
│   ├── auth.php           session start, login and role checks (included by every page)
│   ├── functions.php      reusable helpers (validation, forms, logging, uploads, DB)
│   ├── header.php / footer.php / auth_panel.php
├── pages/
│   ├── login.php  register.php  logout.php  dashboard.php  profile.php  theme.php  activity.php  reports.php
│   ├── tickets/    index, form, view, delete, export, proofs (upload/remove), media (private file streaming)
│   ├── customers/  index, form, view, delete
│   ├── devices/    index, form, delete
│   ├── services/   index, form, delete
│   └── users/      index, edit, toggle (approve/disable), delete
├── assets/css/style.css   assets/js/app.js
├── uploads/               profile photos; proofs/ holds proof photos and videos (blocked from direct access)
├── logs/                  error.log, activity.log
├── database/csms_ws101.sql   full schema and demo data
├── config/local.example.php  template for online hosting settings
└── docs/
    ├── MANUSCRIPT.md     project manuscript (final version)
    ├── erd.svg / erd.png entity relationship diagram
    ├── screenshots/      main pages
    ├── TEST_CASES.md     test log (109 cases)
    └── DEPLOYMENT.md     optional online hosting
```

`form.php` in each module handles both **create** (no `?id`) and **edit** (`?id=5`).
`delete.php` (and `tickets/archive.php`) only accept POST requests with a CSRF token and ask for confirmation first.

**Upgrading an existing database:** run `database/migrations/2026_12_11_prefixed_codes_and_ticket_archive.sql` once (adds the code columns and ticket archiving), then `database/migrations/2026_12_12_ticket_check_constraints.sql` (adds CHECK constraints on ticket cost and due date; its first query lists rows to fix first). A fresh install only needs `database/csms_ws101.sql`.

## Database (8 tables)

`users`, `customers`, `devices`, `services`, `tickets`, `ticket_notes`, `ticket_proofs`, `login_attempts`

- customers 1 → N devices (`devices.customer_id`)
- devices 1 → N tickets (`tickets.device_id`)
- services 1 → N tickets (`tickets.service_id`)
- users 1 → N tickets (`tickets.technician_id`, set to NULL if the user is deleted)
- tickets 1 → N ticket_notes (cascade delete)
- tickets 1 → N ticket_proofs (cascade delete; the files are removed too)

`ON DELETE RESTRICT` prevents deleting a customer who still has devices, or a service that tickets still use. The app shows a friendly message when that happens.

## Where each requirement is implemented

| Requirement | Location |
|---|---|
| Arrays, loops, conditions | `functions.php` lookup arrays (`TICKET_STATUSES`...), `header.php` nav array, `ticket_filters()` |
| Custom functions (20+) | `includes/functions.php`, `includes/auth.php` |
| GET (search, filter, view by id) / POST (create, update, login, delete) | every `index.php` / `form.php` |
| Server-side validation + sticky values | `validate()` and `form_input()` in `functions.php` |
| Sessions / cookies | `auth.php` (`login_user`, `require_login`), `login.php` (remember username), `theme.php` (theme) |
| File handling | `upload_image()` (profile photo), `upload_proof()` + `tickets/media.php` (proof photos/videos), `log_error()`/`log_activity()`, `tickets/export.php` (CSV) |
| JOIN queries | `ticket_list_sql()`, `tickets/view.php`, `customers/view.php` |
| try/catch + friendly errors + error log | every DB block; `set_exception_handler` in `auth.php`; `logs/error.log` |
| password_hash / password_verify | `register.php`, `login.php`, `profile.php` |
| Role-based access | `require_admin()`, `can_work_on()` in `auth.php` |
| Prepared statements | every query that uses input |
| Output escaping | `e()` helper (wraps `htmlspecialchars`) |
| Session security | `session_regenerate_id()` on login, `logout_user()` destroys the session, httponly cookie, CSRF tokens |
| Comments on complex parts | short `//` comments above the key functions in `includes/functions.php`, `includes/auth.php`, `config/database.php`, and the login, register and ticket update logic |
| ERD, table descriptions, screenshots | `docs/MANUSCRIPT.md`, `docs/erd.svg`, `docs/screenshots/` |