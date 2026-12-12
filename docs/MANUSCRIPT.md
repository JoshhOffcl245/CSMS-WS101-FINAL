# CSMS: Computer Service Management System

**Project Manuscript**

Web Systems and Technologies (WS101) · BSIT · Holy Cross of Davao College
Instructor: John Mari R. Giducos

**Members**

1. Tamparong, Joshua Ralph
2. Maudo, Rexter
3. Obas, Daryl
4. Avanzado, Joemhay
5. Dela Cruz, Karl Malone

---

## 1. Introduction

Small computer repair shops often track jobs on paper job slips, notebooks or chat messages. Slips get lost, customers call to ask whether their laptop is ready, and the owner cannot easily see which technician is handling which job, which jobs are overdue, or how much the shop earned in a month.

CSMS (Computer Service Management System) is a web application that replaces those paper records. It stores customers and their devices, records every repair as a ticket, moves each ticket through a fixed set of stages from intake to pickup, and keeps a dated log of every change. It is built with plain PHP, MySQL, HTML and CSS, and runs on XAMPP.

### 1.1 Objectives

General objective: build a secure, database-driven web application that manages the repair workflow of a computer service shop.

Specific objectives:

1. Record customers, their devices and the shop's service price list, with full create, read, update and delete (CRUD) operations.
2. Track each repair ticket through the stages Pending, Diagnosing, In Repair, Ready for Pickup and Released (or Cancelled), with a progress log of notes and status changes.
3. Assign tickets to technicians and show each technician their own work queue.
4. Require photo or video proof of the finished work before a device is marked ready or released.
5. Give the administrator a dashboard and reports on tickets, revenue, turnaround time and technician workload.
6. Protect the system with registration, login, password hashing, role-based access, prepared statements, output escaping and CSRF tokens.
7. Validate every form on the server and handle errors with friendly messages and a log file.

### 1.2 Scope and limitations

- The system is used by shop staff only. Customers do not log in.
- It runs on a local XAMPP server for the presentation (`http://localhost/csms_ws101/`).
- Payments are recorded as the ticket's total cost when it is released. The system does not process online payments.

---

## 2. Description of the System and Its Users

### 2.1 Users and roles

| Role | Who | What they can do |
|---|---|---|
| **Admin** | Shop owner or manager | Everything a technician can do, plus: approve, disable and delete staff accounts; add, edit and delete services; archive and restore tickets; delete customers and devices; change any ticket including released and cancelled ones; export tickets to CSV; view reports and the activity log. |
| **Technician** | Repair staff | View tickets, customers, devices and services; create customers, devices and tickets; claim unassigned tickets; update the status of tickets assigned to them, add notes and upload proof of work; edit their own profile. |

Anyone can open the Register page, but new accounts are created as technicians and stay **pending** until an admin approves them. Admin-only pages redirect technicians to the dashboard with an "Access denied" message, and the attempt is written to the activity log.

### 2.2 Modules

| Module | Description |
|---|---|
| Authentication | Register, log in, log out, "remember my username" cookie, 30-minute idle timeout, lockout after 5 failed logins. |
| Dashboard | Totals for tickets, open and overdue jobs, completed services and customers; a 6-month chart; tickets by status; the admin's unassigned queue or the technician's own queue; quick actions; recent activity, transactions and tickets. |
| Tickets | List with status tabs, search and filters; create and edit; archive and restore (admin, with an Archived tab); ticket page with progress stepper, details, assignment, status updates, progress log, proof uploads and a printable job slip; CSV export (admin). |
| Customers | List with search; create, edit, delete; customer page with their devices and ticket history. |
| Devices | List with search and filter by type; create, edit, delete. Each device belongs to one customer. |
| Services | Price list of repair services; admins can add, edit, deactivate and delete services. |
| Users (admin) | List of staff accounts; approve, disable, edit role and delete. |
| Reports (admin) | Date-range report: tickets received, repairs completed, revenue, average turnaround, monthly charts, technician performance, top services and device types. Printable. |
| Activity log (admin) | Shows the latest entries of `logs/activity.log`: logins, failed logins, blocked pages, creates, updates, deletes, and ticket archives and restores. |
| Profile | Edit name and email, upload a profile photo, change password. The light or dark theme is switched from the top bar and saved in a cookie. |

### 2.3 Ticket workflow

Pending → Diagnosing → In Repair → Ready for Pickup → Released. A ticket can be Cancelled at any open stage, but a reason is required. Every status change is saved together with a note in `ticket_notes`, inside a database transaction. A ticket cannot move to Diagnosing (or skip from Pending to a later stage) until a before-repair photo of the device has been uploaded to that ticket (a before-repair upload must be a photo; videos are refused and never count), and the last before-repair photo cannot be removed once the ticket is past Pending. A ticket cannot move to Ready for Pickup or Released until at least one proof photo or video has been uploaded. Released and cancelled tickets are locked for technicians.

Tickets are never deleted. An admin can **archive** a ticket instead: it is hidden from the ticket list, search, the dashboard, counts and reports, but its notes and proof files are kept. Archived tickets are listed in the admin-only **Archived** tab, are read-only, and can be **restored** to the active list. Both actions are written to the activity log.

### 2.4 Record codes

Every record shows a code built from its ID instead of the raw number: tickets `T-001`, customers `C-001`, devices `D-001`, services `S-001` and users `U-001`. The number is padded to 3 digits and keeps growing after 999 (`T-1000`). The code is saved in its own column when the record is created (`insert_with_code()`), and every search box accepts the code in any form: `T-005`, `t-5` or `5` all find ticket 5.

---

## 3. Database Design

The database `csms_ws101_db` has 8 tables (InnoDB, utf8mb4). It is exported with sample data in `database/csms_ws101.sql`.

### 3.1 Entity relationship diagram

![Entity relationship diagram](erd.png)

The same diagram is available as a vector file in `docs/erd.svg`.

### 3.2 Relationships

| Parent (one) | Child (many) | Foreign key | On delete |
|---|---|---|---|
| customers | devices | `devices.customer_id` | RESTRICT: a customer with devices cannot be deleted |
| devices | tickets | `tickets.device_id` | RESTRICT |
| services | tickets | `tickets.service_id` | RESTRICT: a service used by tickets cannot be deleted |
| users | tickets | `tickets.technician_id` | SET NULL: the ticket becomes unassigned |
| tickets | ticket_notes | `ticket_notes.ticket_id` | CASCADE: notes are deleted with the ticket |
| users | ticket_notes | `ticket_notes.user_id` | SET NULL |
| tickets | ticket_proofs | `ticket_proofs.ticket_id` | CASCADE: proof records (and their files) are deleted with the ticket |
| users | ticket_proofs | `ticket_proofs.user_id` | SET NULL |
| users | tickets | `tickets.archived_by` | SET NULL: the archive record stays, without the user |

When a RESTRICT rule blocks a delete, MySQL returns error 1451. The app catches it and shows "This customer cannot be deleted because other records still use it." instead of a database error.

The CASCADE rules on `ticket_notes` and `ticket_proofs` never run from the app, because tickets are archived instead of deleted.

### 3.3 Table descriptions

**users**: staff accounts.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK, auto increment | User id |
| user_code | VARCHAR(20) | UNIQUE | Display code, such as U-001 |
| full_name | VARCHAR(100) | required | Display name |
| username | VARCHAR(30) | UNIQUE | Login name |
| email | VARCHAR(120) | UNIQUE | Email address |
| password_hash | VARCHAR(255) | required | Result of `password_hash()`; plain passwords are never stored |
| role | ENUM('admin','technician') | default technician | Access level |
| profile_photo | VARCHAR(255) | nullable | File name in `uploads/` |
| is_active | TINYINT(1) | default 1 | 0 = pending approval or disabled |
| created_at | DATETIME | default now | When the account was created |

**customers**: people or companies who bring in devices.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Customer id |
| customer_code | VARCHAR(20) | UNIQUE | Display code, such as C-001 |
| full_name | VARCHAR(100) | required | Name |
| phone | VARCHAR(20) | required | PH mobile number |
| email | VARCHAR(120) | UNIQUE, nullable | Email address |
| address | VARCHAR(255) | nullable | Address |
| created_at | DATETIME | default now | Date added |

**devices**: units owned by a customer.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Device id |
| device_code | VARCHAR(20) | UNIQUE | Display code, such as D-001 |
| customer_id | INT UNSIGNED | FK → customers.id | Owner |
| device_type | ENUM(Laptop, Desktop, Printer, Monitor, Smartphone, Tablet, Other) | required | Kind of device |
| brand | VARCHAR(50) | required | Brand |
| model | VARCHAR(80) | required | Model |
| serial_number | VARCHAR(80) | UNIQUE, nullable | Serial number |
| created_at | DATETIME | default now | Date registered |

**services**: the shop's price list.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Service id |
| service_code | VARCHAR(20) | UNIQUE | Display code, such as S-001 |
| service_name | VARCHAR(100) | UNIQUE | Name of the repair |
| description | VARCHAR(255) | nullable | Details |
| base_price | DECIMAL(10,2) | default 0.00 | Default price used when a ticket's cost is left blank |
| is_active | TINYINT(1) | default 1 | Inactive services cannot be chosen for new tickets |

**tickets**: one repair job.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Ticket id |
| ticket_code | VARCHAR(20) | UNIQUE | Code from the ID, padded to 3 digits, such as T-004 |
| device_id | INT UNSIGNED | FK → devices.id | Device being repaired |
| service_id | INT UNSIGNED | FK → services.id | Service performed |
| technician_id | INT UNSIGNED | FK → users.id, nullable | Assigned technician |
| issue_description | TEXT | required | Problem reported by the customer |
| status | ENUM(pending, diagnosing, in_repair, ready, released, cancelled) | default pending | Current stage |
| priority | ENUM(low, normal, urgent) | default normal | Urgency |
| total_cost | DECIMAL(10,2) | default 0.00, CHECK ≥ 0 | Amount charged; `chk_tickets_cost` rejects a negative amount |
| date_received | DATE | required | Intake date |
| due_date | DATE | nullable, CHECK | Promised date; `chk_tickets_due` rejects a date before date_received |
| released_at | DATETIME | nullable | Set when the ticket is released |
| created_at | DATETIME | default now | Record creation time |
| archived_at | DATETIME | nullable, indexed | When the ticket was archived; NULL means active |
| archived_by | INT UNSIGNED | FK → users.id, nullable | Admin who archived it |

**ticket_notes**: the progress log of a ticket.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Note id |
| ticket_id | INT UNSIGNED | FK → tickets.id | Ticket |
| user_id | INT UNSIGNED | FK → users.id, nullable | Who wrote it |
| note | VARCHAR(700) | required | Status change text and/or note |
| created_at | DATETIME | default now | When it was written |

**ticket_proofs**: before-repair photos and after-repair photos and videos.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Proof id |
| ticket_id | INT UNSIGNED | FK → tickets.id | Ticket |
| user_id | INT UNSIGNED | FK → users.id, nullable | Uploader |
| file_name | VARCHAR(80) | UNIQUE | Random file name in `uploads/proofs/` |
| media_type | ENUM('photo','video') | required | Kind of file |
| stage | ENUM('before','after') | default after | Before repair (photos only) or after repair |
| mime_type | VARCHAR(40) | required | Detected type, e.g. image/jpeg |
| file_size | INT UNSIGNED | required | Size in bytes |
| caption | VARCHAR(200) | nullable | Optional caption |
| created_at | DATETIME | default now | Upload time |

**login_attempts**: failed logins, used for the lockout.

| Column | Type | Key / rule | Description |
|---|---|---|---|
| id | INT UNSIGNED | PK | Attempt id |
| username | VARCHAR(30) | indexed | Username that was tried |
| ip_address | VARCHAR(45) | indexed | Client IP (IPv4 or IPv6) |
| attempted_at | DATETIME | default now | Time of the attempt |

---

## 4. Screenshots of the Main Pages

All screenshots are in `docs/screenshots/`.

| # | Page | File |
|---|---|---|
| 1 | Login | ![Login](screenshots/01_login.png) |
| 2 | Login with a wrong password | ![Login error](screenshots/02_login_error.png) |
| 3 | Register | ![Register](screenshots/03_register.png) |
| 4 | Admin dashboard | ![Admin dashboard](screenshots/04_dashboard_admin.png) |
| 5 | Ticket list | ![Tickets](screenshots/05_tickets_list.png) |
| 6 | Ticket search ("acer") | ![Ticket search](screenshots/06_tickets_search.png) |
| 7 | Ticket details, stepper, progress log and proof upload | ![Ticket view](screenshots/07_ticket_view.png) |
| 8 | New ticket form | ![Ticket form](screenshots/08_ticket_form.png) |
| 9 | Customer list | ![Customers](screenshots/09_customers_list.png) |
| 10 | Customer details with devices and tickets (JOIN) | ![Customer view](screenshots/10_customer_view.png) |
| 11 | Devices | ![Devices](screenshots/11_devices.png) |
| 12 | Services | ![Services](screenshots/12_services.png) |
| 13 | Users (admin) | ![Users](screenshots/13_users.png) |
| 14 | Reports (admin) | ![Reports](screenshots/14_reports.png) |
| 15 | Activity log (admin) | ![Activity log](screenshots/15_activity_log.png) |
| 16 | Profile | ![Profile](screenshots/16_profile.png) |
| 17 | Server-side validation errors with values kept | ![Validation](screenshots/17_validation_errors.png) |
| 18 | Technician dashboard (no admin menu) | ![Technician dashboard](screenshots/18_dashboard_technician.png) |
| 19 | Technician blocked from an admin page | ![Access denied](screenshots/19_access_denied.png) |
| 20 | Dashboard on a phone | ![Mobile](screenshots/20_dashboard_mobile.png) |
| 21 | Pending ticket with no before-repair photo: notice and upload hint | ![Before photo missing](screenshots/21_before_photo_missing.png) |
| 22 | Diagnosing refused without a before-repair photo | ![Diagnosing blocked](screenshots/22_diagnosing_blocked.png) |
| 23 | Before-repair video refused | ![Video rejected](screenshots/23_before_video_rejected.png) |
| 24 | Before-repair photo uploaded (plain test image) | ![Before photo uploaded](screenshots/24_before_photo_uploaded.png) |
| 25 | Ticket moved to Diagnosing after the photo | ![Diagnosing](screenshots/25_diagnosing_after_photo.png) |
| 26 | Database refuses a negative cost (phpMyAdmin, test database) | ![Cost check](screenshots/26_db_check_cost.png) |
| 27 | Database refuses a due date before the date received | ![Due date check](screenshots/27_db_check_due.png) |

---

## 5. How Each Requirement Is Implemented

### A. PHP programming

| Requirement | Where |
|---|---|
| Variables, data types, conditions, loops | Throughout; e.g. `validate()` loops over fields and rules and uses `match`; `header.php` loops over the navigation groups; the dashboard calculates counts and percentages. |
| Arrays | Associative lookup arrays `TICKET_STATUSES`, `PRIORITIES`, `ROLES`, `DEVICE_TYPES`, `PROOF_TYPES` in `includes/functions.php`; arrays of records from `fetchAll()`; the `$navGroups` array in `includes/header.php`; form data arrays such as `$data` and `$errors`. |
| Custom functions (at least 5, separate file) | 54 functions in `includes/functions.php` and 13 in `includes/auth.php`, e.g. `validate()`, `clean_input()`, `form_input()`, `find_record()`, `handle_delete()`, `format_code()`, `insert_with_code()`, `upload_image()`, `log_error()`, `require_admin()`, `can_work_on()`. |
| Sessions | `includes/auth.php` starts the session; `login_user()` stores the user; `require_login()` protects pages; idle timeout after 30 minutes. |
| Cookies | `csms_remember_user` (remember username, `pages/login.php`) and `csms_theme` (light or dark theme, `pages/theme.php`). |
| File handling | Profile photo upload `upload_image()`; proof uploads `upload_proof()` and private streaming in `pages/tickets/media.php`; writing `logs/error.log` and `logs/activity.log`; reading the log in `pages/activity.php`; CSV export in `pages/tickets/export.php`. |

### B. Forms and input handling

| Requirement | Where |
|---|---|
| HTML forms processed by PHP | Every `form.php`, `login.php`, `register.php`, `profile.php`, `tickets/view.php`. |
| GET | Search and filters on every list page (`?q=`, `?status=`, `?priority=`, `?mine=1`), view by id (`view.php?id=5`), edit form (`form.php?id=5`), report range (`reports.php?from=&to=`). |
| POST | Create, update, login, register, delete, archive and restore, status updates, uploads, theme switch. Delete and archive pages refuse anything but POST. |
| Sanitizing input | `clean_input()` keeps only expected fields and trims them; `get_id()` accepts only positive integers; select values are checked against the lookup arrays. |

### C. Server-side validation

`validate()` in `includes/functions.php` checks required fields, minimum and maximum length, email format, PH mobile numbers, username and password strength, money amounts and real calendar dates. Device fields have format rules too: a model must include at least one letter ("Aspire 5", not "44444") and a serial number must include at least one digit ("55555" or "LEN-M70-1102", not "ABCDEFG"). The `has_letter` rule rejects a customer address or a reported issue made only of numbers or symbols, such as "777" or "215632", while still allowing numbers inside normal text ("123 Main Street"). Pages add rules that depend on the data, such as "due date cannot be earlier than the date received", "give a reason when cancelling" and "upload a before-repair photo before Diagnosing" (checked against the saved `ticket_proofs` photo rows of that ticket, not the form's default stage). A file sent with the stage Before repair must be a photo: `upload_proof()` reads the real type with `finfo` and refuses a video before it is saved, with the message "Before-repair evidence must be a photo. Videos are only allowed for other supported repair stages." (screenshot 23). After-repair uploads still take photos and videos. Errors appear under each field (`field_error()`) or above the form, and `form_input()` refills the values the user typed (screenshot 17).

### D. MySQL database and relationships

8 related tables with primary keys, 9 foreign keys, UNIQUE constraints and suitable types (ENUM, DECIMAL, DATE, DATETIME). Two CHECK constraints on `tickets` repeat the form rules inside the database, so a direct SQL change cannot bypass them: `chk_tickets_cost` (total_cost IS NULL OR total_cost >= 0) and `chk_tickets_due` (due_date IS NULL OR due_date >= date_received). MariaDB 10.11 enforces them (error 4025, screenshots 26 and 27); MySQL only enforces CHECK from 8.0.16. JOIN queries: `ticket_list_sql()` joins tickets, devices, customers, services and users; `customers/view.php`, `tickets/view.php`, the dashboard and the reports page also use JOINs and GROUP BY. Exported file: `database/csms_ws101.sql`.

### E. CRUD operations

Full CRUD on customers, devices and services, plus read, update, delete on users. Tickets are created, read and updated, and are archived (a soft delete with `archived_at`) instead of deleted, so their history is never lost; an admin can restore them. Lists have search and filters. Deleting and archiving ask for confirmation in a dialog before the POST is sent (`delete_button()`, `archive_button()` and `assets/js/app.js`). The PDO connection is created once in `db()` in `config/database.php`.

### F. Error handling

Every database block is wrapped in `try/catch (PDOException $e)`. Users see friendly messages; the technical details are written to `logs/error.log` by `log_error()`. `display_errors` is turned off and `set_exception_handler()` in `includes/auth.php` catches anything left over. Edge cases handled: empty lists show an empty state, a missing record shows "not found", duplicate values (MySQL error 1062) show a message next to the field, records still in use (error 1451) cannot be deleted, and failed or invalid uploads are rejected with a reason.

### G. Authentication and authorization

Registration (`pages/register.php`), login (`pages/login.php`) and logout (`pages/logout.php`). Passwords are stored with `password_hash()` and checked with `password_verify()`. `require_login()` redirects guests to the login page; `require_admin()` blocks technicians from admin pages; `can_work_on()` limits ticket updates to the assigned technician or an admin, and blocks everyone from changing an archived ticket. Archiving and restoring (`pages/tickets/archive.php`) are admin only. New accounts must be approved, and disabled accounts are signed out on their next click.

### H. Backend security

- Prepared statements with `?` placeholders for every query that uses input. Table names in `find_record()` and `handle_delete()` come from a fixed allow-list.
- Output escaping with `e()`, a wrapper around `htmlspecialchars()`.
- CSRF token on every POST form (`csrf_field()`, `verify_csrf()`).
- `session_regenerate_id(true)` on login; `logout_user()` clears and destroys the session; session cookie is httponly and SameSite=Lax.
- Login lockout after 5 failed attempts in 15 minutes.
- Uploads are checked by their real content (`getimagesize`, `finfo`), saved with random names, and `uploads/proofs/` blocks direct access through `.htaccess`. A before-repair upload is refused unless its content is a photo, even if a video is renamed to .png.
- Database settings are kept only in `config/database.php`. The online host's password lives in `config/local.php`, which is kept out of Git and out of the shared ZIP (`config/local.example.php` holds placeholders).

### I. Code and file structure

The folders follow the suggested layout: `index.php`, `config/`, `includes/` (header, footer, functions, auth), `pages/` with one folder per module, `assets/`, `uploads/`, `logs/`, `database/`, `docs/` and `README.md`. Every page reuses `header.php`, `footer.php` and `auth.php` through `require`. Repeated logic is in functions, for example one `handle_delete()` used by all modules and one `form_input()` for all form fields. Short comments explain the important parts: validation, CSRF, uploads, login and role checks, and the transaction in the ticket update.

---

## 6. Test Cases and Results

The full test log is in `docs/TEST_CASES.md`.

Tested on XAMPP (PHP 8.5, MariaDB 10.11) on localhost, first on 2026-11-21.

Re-tested on 2026-12-03 after the final changes: cases 1–10, 14–20, 22, 23, 25 and 38–42 were run again against `http://localhost/csms_ws101/` and all passed. The other cases were last run on 2026-11-21.

Validation update on 2026-12-11: cases 11 and 43–64 were run against `http://localhost/csms_ws101/` (HTTP form posts, then the database was checked so only valid records were saved) and all passed. Case 64 is the automated rule check, run with `C:\xampp\php\php.exe tests/validation_test.php`.

Archiving and record-code update on 2026-12-11: cases 17 and 65–81 were run against a local copy of the database with an admin and a technician account (HTTP requests, then the database and `logs/activity.log` were checked) and all passed.

Before-repair photo and validation update on 2026-12-12: cases 82–93 were run against `http://localhost/csms_ws101/` with an admin and a technician account (HTTP requests, then the database was checked; the local database was backed up first and restored afterwards) and all passed. Case 94 is the automated rule check, run with `C:\xampp\php\php.exe tests/validation_test.php`. Case 94 replaces "5000" as an accepted model with a rejected one, because a model now needs a letter.

Database constraint and before-repair video update on 2026-12-12: cases 95–100 were run with direct SQL against throwaway databases (a copy of the local data with `database/migrations/2026_12_12_ticket_check_constraints.sql` applied, and a fresh install from `csms_ws101.sql`); the working database `csms_ws101_db` was not changed. Cases 101–106 were run against `http://localhost/csms_ws101/` with HTTP requests as admin, joshua and rexter, then the database and `uploads/proofs/` were checked (the local database was backed up first and restored afterwards). Case 107 and screenshots 21–27 were taken in a browser the same way; the uploaded "photo" is a plain test PNG, not a picture of a device. Cases 108 and 109 are the automated checks. All passed. Screenshots exist only for cases 82, 85, 95, 98, 101, 103, 105 and 107; the evidence for the other cases, including 82–93, is the test script output.

| # | Test case | Input | Expected result | Actual result | Pass/Fail |
|---|-----------|-------|-----------------|---------------|-----------|
| 1 | Login with correct credentials | admin / Admin@123 | Goes to the dashboard with a welcome message | Redirected to dashboard | Pass |
| 2 | Login with wrong password | admin / wrongpass | Error message, no access | "Incorrect username or password." | Pass |
| 3 | SQL injection attempt | `' OR '1'='1` as username | Rejected, no database error shown | "Incorrect username or password." | Pass |
| 4 | Open a protected page while logged out | /pages/dashboard.php | Redirected to login | Redirected to login.php | Pass |
| 5 | Technician opens an admin page | /pages/users/index.php as joshua | Blocked and redirected | "Access denied" and redirected to dashboard; attempt logged | Pass |
| 6 | Register with a weak password | password "abc" | Validation error | "Use at least 8 characters with letters and numbers." | Pass |
| 7 | Register with a taken username | username "joshua" | Duplicate error next to the field | "This username is already taken." | Pass |
| 8 | Submit a customer form with empty and invalid fields | blank name, phone "123", email "bad" | One error per field, other values kept | 3 errors shown; address kept | Pass |
| 9 | Add a customer with a duplicate email | ana.lim@email.com | Friendly duplicate message | "Another customer already uses this email." | Pass |
| 10 | Create a customer | valid data | Saved and profile page shown | Redirected to customers/view.php | Pass |
| 11 | Ticket with a due date before the received date | received 11-21, due 11-20 | Validation error | "Promised date cannot be earlier than the date received." | Pass |
| 12 | Create a ticket with a blank cost | service Diagnostics | Cost uses the service base price | Saved with ₱300.00 | Pass |
| 13 | Change ticket status to Released (after uploading proof) | status = released, note "Paid" | Status updated, released time set, note logged | Note: "Status changed: Ready for Pickup → Released. Paid" | Pass |
| 14 | Search tickets | q=acer, status=released | Only matching tickets listed | 1 matching ticket | Pass |
| 15 | Search with no results | customers q=zzz | Empty-state message | "No customers match "zzz"." | Pass |
| 16 | View a ticket that does not exist | tickets/view.php?id=999 | "Not found" message, no crash | Redirected with "Ticket not found." | Pass |
| 17 | Tickets can no longer be deleted | look for Delete on the ticket list and ticket page | No Delete button; `tickets/delete.php` removed | Only Archive is shown (see cases 70–78) | Pass |
| 18 | Delete a customer who has devices | customer #1 | Blocked with a friendly message | "cannot be deleted because other records still use it." | Pass |
| 19 | XSS attempt | name `<script>alert(1)</script>` | Shown as text, not run | Output escaped as `&lt;script&gt;` | Pass |
| 20 | Forged delete request (bad CSRF token) | POST with csrf_token=nope | Rejected and logged | "Your session expired." Entry in error.log | Pass |
| 21 | Upload a non-image as a profile photo | .txt file renamed to .jpg | Rejected | "Only JPG, PNG or WEBP images are allowed." | Pass |
| 22 | Export tickets to CSV (admin) | status=pending | CSV file downloads | File with header and 2 rows | Pass |
| 23 | Remember username cookie | tick "Remember my username" | Username pre-filled next time | Pre-filled after logout | Pass |
| 24 | Toggle dark mode | click "Dark mode" | Theme changes and stays after reload | Cookie saved for 1 year | Pass |
| 25 | Logout | click Log out | Session destroyed, back to login | Redirected to login; dashboard requires login again | Pass |
| 26 | Mark Ready for Pickup without proof | ticket T-002 as rexter | Blocked | "Upload at least one photo or video of the finished work…" | Pass |
| 27 | Upload proof photo + video + disguised PHP file | proof.png, clip.mp4, fake.jpg | Photo and video saved, fake file rejected | "2 file(s) uploaded. Skipped — fake.jpg…" | Pass |
| 28 | Upload a 6 MB photo | big.png | Rejected | "photo is too large (max 5 MB)." | Pass |
| 29 | Open a proof file directly or while logged out | /uploads/proofs/…, media.php as guest | Blocked | 403 / redirected to login | Pass |
| 30 | Remove the last proof of a Ready ticket | Remove | Blocked | "must keep at least one proof file." | Pass |
| 31 | Technician updates a ticket assigned to someone else | joshua on rexter's ticket | Blocked and logged | "Only the assigned technician or an admin can update this ticket." | Pass |
| 32 | Technician opens a released ticket | joshua on T-001 | Read-only | "locked. Only an admin can change it." | Pass |
| 33 | Claim an unassigned ticket | Assign to me | Ticket assigned, note logged | "The ticket is now assigned to you." | Pass |
| 34 | Cancel a ticket without a reason | status = cancelled, empty note | Validation error | "Give a reason when cancelling a ticket." | Pass |
| 35 | Log in before admin approval | new account testtech | Refused | "waiting for admin approval or has been disabled." | Pass |
| 36 | Admin disables a logged-in technician | Disable | User signed out on next click | "Your account is no longer active." | Pass |
| 37 | 6 wrong passwords in a row | username nobody | Locked for 15 minutes | "Too many failed attempts. Try again in 15 minute(s)." | Pass |
| 38 | Open README, SQL file or logs in the browser | /README.md, /database/csms_ws101.sql | Blocked | 403 | Pass |
| 39 | Technician opens the Reports page | /pages/reports.php as joshua | Blocked and redirected | "Access denied" and redirected to dashboard; attempt logged | Pass |
| 40 | Reports with a preset range | Last 30 days | Totals and charts for that range | Range shows "Last 30 days" | Pass |
| 41 | Reports with the end date before the start date | from 2026-12-01, to 2026-11-01 | Validation error, default range shown | "The end date cannot be before the start date." | Pass |
| 42 | Reports with an impossible date | from 2026-02-30 | Validation error | "Enter a valid start date." | Pass |
| 43 | Two customers with the same address | "Matina, Davao City" for two new customers | Both saved | Both saved, no duplicate error | Pass |
| 44 | Customer email with characters after the extension | jun@gmail.com12332 | Validation error, not saved | "The email must end with a letters-only extension such as .com or .ph, with nothing after it." | Pass |
| 45 | Customer email without a username | @gmail.com | Validation error | "Email needs exactly one @ with a name before it and a domain after it, like name@example.com." | Pass |
| 46 | Customer email without a domain | jun@ | Validation error | "Email needs exactly one @ with a name before it and a domain after it, like name@example.com." | Pass |
| 47 | Customer email with a space or two dots | ju n@gmail.com, jun@gmail..com | Validation error | "Email cannot contain spaces." / "The domain can only use letters, numbers and hyphens, with no dots next to each other, like gmail.com." | Pass |
| 48 | Customer email or mobile already used | existing email / existing mobile | Still blocked | "This email is already used by another customer." / "This mobile number is already registered to another customer." | Pass |
| 49 | New device with every required field empty | blank form | One error per field | "Owner is required.", "Device type is required.", "Brand is required.", "Model is required." | Pass |
| 50 | Device brand with only numbers | 12345 | Validation error | "Brand must include at least one letter, like Acer or HP." | Pass |
| 51 | Device brand with symbols | Acer!! | Validation error | "Brand can only use letters, numbers, spaces and . & ' + -" | Pass |
| 52 | Device model starting with a symbol | @Aspire | Validation error | "Model can only use letters, numbers, spaces and . ( ) / + _ # -" | Pass |
| 53 | Serial number with a space | SN 12 | Validation error | "Serial number cannot contain spaces." | Pass |
| 54 | Device type not in the list (edited request) | Toaster | Validation error | "Select a valid Device type." | Pass |
| 55 | Device owner not in the list (edited request) | 999999, abc | Validation error | "Select a valid Customer." | Pass |
| 56 | Valid device, then the same serial again | Acer / Aspire 5 (A515-56) / ZZQA-0001 | First saved, second refused | Saved; then "This serial number is already registered." | Pass |
| 57 | Ticket with Date received empty | blank | Validation error | "Date received is required." | Pass |
| 58 | Ticket date in the wrong format | 12/11/2026 | Validation error | "Date received must be a real calendar date with a 4-digit year." | Pass |
| 59 | Ticket with an impossible date | 2026-02-30, 2026-13-01, 20266-01-01 | Validation error, no rollover to March | "Date received must be a real calendar date with a 4-digit year." | Pass |
| 60 | Ticket received in the future | tomorrow | Validation error | "Date received cannot be in the future. Use today or an earlier date." | Pass |
| 61 | Promised date before Date received, together with another field error | received today, promised yesterday, no device | Both errors shown | "Device is required." and "Promised date cannot be earlier than the date received." | Pass |
| 62 | Impossible promised date | 2026-04-31 | Validation error | "Promised date must be a real calendar date with a 4-digit year." | Pass |
| 63 | Valid ticket dates and boundaries | received today + promised today; received yesterday + no promised date; promised 9999-12-31 | All saved | All three saved | Pass |
| 64 | Automated validation rule check | tests/validation_test.php (86 checks: emails, brands, models, serials, device types, dates) | All checks pass | 86 PASS, 0 FAIL | Pass |
| 65 | Ticket list shows codes | Tickets page | Codes like T-005, no old CS- codes | T-001 … T-007 shown | Pass |
| 66 | Codes on the other lists | Customers, Devices, Services, Users | C-, D-, S-, U- codes shown | C-001, D-001, S-001, U-001 shown | Pass |
| 67 | Search a ticket by code | q = T-005, t-5, 5 | Ticket 5 found each time | T-005 listed for all three | Pass |
| 68 | Search a customer by code | q = c-2 | Customer 2 found | C-002 listed | Pass |
| 69 | Dropdowns show codes | New ticket form | Device and service options start with their code | "D-001 · …", "S-001 · …" | Pass |
| 70 | Archive a ticket (admin) | Archive on T-005, confirm | Hidden from the list, search and dashboard; archived time and admin saved | "Ticket T-005 archived. An admin can restore it from the Archived tab." | Pass |
| 71 | Archive is logged | Activity log | Entry with user and time | "admin (admin) \| Archived ticket T-005" | Pass |
| 72 | Archived tab | Tickets → Archived as admin | Archived tickets with date, archived by and Restore | T-005, "System Administrator", Restore button | Pass |
| 73 | Open an archived ticket | tickets/view.php?id=5 | Archived banner; no edit, status or assignment controls | Banner shown, controls hidden | Pass |
| 74 | Change an archived ticket | POST a status update / open the edit form | Blocked, nothing changed | Status POST: "This ticket is archived. An admin must restore it before it can be changed."; edit form redirects back; status unchanged | Pass |
| 75 | Technician archives or restores | POST to tickets/archive.php as rexter | Refused | "Access denied" and redirected; ticket unchanged | Pass |
| 76 | Technician opens the Archived tab | tickets/index.php?archived=1 as rexter | No Archived tab, no archived tickets | Normal active list shown | Pass |
| 77 | Archive through a GET link | tickets/archive.php?id=5&action=archive | Not archived (POST only) | Redirected; ticket still active | Pass |
| 78 | Restore a ticket (admin) | Restore on T-005, confirm | Back in lists and counts; logged | "Ticket T-005 restored."; "Restored ticket T-005" in the log | Pass |
| 79 | New records get codes | add a customer and a ticket | Next codes assigned on save | C-006 and the next T- code saved | Pass |
| 80 | Migration on an existing database | old schema + migration file, with a ticket id 1000 | Codes backfilled, nothing truncated | T-001 … T-007 and T-1000; fresh install from csms_ws101.sql also works | Pass |
| 81 | Automated code and validation checks | tests/validation_test.php (100 checks) | All checks pass | 100 PASS, 0 FAIL | Pass |
| 82 | Mark Diagnosing without a before-repair photo | T-004 (Pending) as admin, status = diagnosing | Blocked, status unchanged | "Upload a before-repair photo of the device before marking it Diagnosing."; still Pending | Pass |
| 83 | Skip from Pending straight to In Repair without a photo | T-004, status = in_repair (edited request) | Blocked | Same message for In Repair; still Pending | Pass |
| 84 | Photo in the wrong category or on the wrong ticket | after-repair photo on T-004; before-repair photo on T-007; stage = bogus (edited request) | None of them unlock Diagnosing on T-004 | Still blocked; the bogus stage was saved as After repair | Pass |
| 85 | Before-repair notice on a Pending ticket | open T-004 with no before photo | Notice shown; the next-step button ("Mark as Diagnosing", built in view.php as "Mark as " + status name) replaced by an upload hint and a "Go to proof upload" link (see case 107) | "Before-repair photo needed." and "Upload a before-repair photo before marking it Diagnosing." | Pass |
| 86 | Mark Diagnosing after a before-repair photo is uploaded | upload a PNG with stage Before repair, then status = diagnosing (admin on T-004; joshua on a ticket he claimed) | Status changed and logged | Both moved to Diagnosing; "Status changed: Pending → Diagnosing." in the progress log | Pass |
| 87 | Remove the only before-repair photo of a Diagnosing ticket | Remove on T-004 | Blocked; after-repair files can still be removed | Before photo kept; the after-repair photo was removed | Pass |
| 88 | Cancel a Pending ticket that has no photo | status = cancelled, note "Customer withdrew" | Allowed | Ticket cancelled | Pass |
| 89 | Moving back to Diagnosing, and the Ready rule | T-002 (In Repair) to diagnosing, then to ready, with no photos | Both blocked with their own message | Before-repair message, then "Upload at least one photo or video of the finished work…" | Pass |
| 90 | Customer address with only numbers | 777, then "Purok 2, Barangay San Isidro" | First rejected and not saved, second saved | "Use at least one letter, not only numbers or symbols.", then saved | Pass |
| 91 | Device model with only numbers | 44444 | Validation error, not saved | "Model must include at least one letter, like Aspire 5." | Pass |
| 92 | Serial number without a digit, then a valid device | ABCDEFG; then HP-250 G8 / LEN-M70-1102 | First rejected and not saved, second saved | "Serial number must include at least one digit, like 55555 or LEN-M70-1102.", then saved | Pass |
| 93 | Reported issue with only numbers | 215632, then "Screen displays error 404" | First rejected and not saved, second saved as Pending | "Use at least one letter, not only numbers or symbols.", then saved | Pass |
| 94 | Automated rule check | tests/validation_test.php (149 checks: adds serial digit, model letter, address and issue letter rules, and which status changes need a before photo) | All checks pass | 149 PASS, 0 FAIL | Pass |
| 95 | Negative total cost, straight to the database | UPDATE total_cost = -1 and -500; INSERT with -1 (migrated copy and fresh install) | Rejected by the database | "#4025 CONSTRAINT `chk_tickets_cost` failed" each time (screenshot 26) | Pass |
| 96 | Zero and positive total cost | UPDATE total_cost = 0, 100, 1500.50; INSERT with 0 | Accepted | All accepted (rolled back afterwards) | Pass |
| 97 | Empty (NULL) total cost | UPDATE total_cost = NULL | Never stored as NULL, because the column is NOT NULL | XAMPP's MariaDB runs in non-strict mode, so NULL was stored as 0.00 with warning 1048; a strict-mode server rejects it | Pass |
| 98 | Due date earlier than the date received | received 2026-12-01, due 2026-11-30 (UPDATE and INSERT) | Rejected by the database | "#4025 CONSTRAINT `chk_tickets_due` failed" (screenshot 27) | Pass |
| 99 | Due date equal, later or empty | received 2026-12-01 with due 2026-12-01, 2026-12-05 and NULL | Accepted | All accepted | Pass |
| 100 | Running the CHECK migration | the migration on a copy of the local data; again on the same copy; on a copy with a negative cost and an early due date; the rollback statement | Added once; second run refused; bad rows listed and the ALTER stops without changing data; rollback removes both | 0 → 2 constraints; "Duplicate CHECK constraint name"; step 1 listed T-001 and T-007, the ALTER failed with #4025 and the table checksum was unchanged; rollback left 0 | Pass |
| 101 | Before-repair video | MP4 with stage Before repair on T-004 (admin); the same MP4 renamed .png and sent as image/png | Rejected with the photo-only message; no record and no file saved | "Before-repair evidence must be a photo. Videos are only allowed for other supported repair stages."; `ticket_proofs` and `uploads/proofs/` unchanged (screenshot 23) | Pass |
| 102 | Photo and video in one Before repair upload | PNG and MP4, stage Before repair | Photo saved, video skipped | "1 file(s) uploaded. Skipped — clip.mp4: Before-repair evidence must be a photo…"; only the photo stored | Pass |
| 103 | A before-repair video does not satisfy the Diagnosing rule | status = diagnosing after the rejected video; again with a before-stage video row added straight to `ticket_proofs` | Still blocked | "Upload a before-repair photo of the device before marking it Diagnosing."; still Pending (screenshot 22) | Pass |
| 104 | After-repair photos and videos still upload | MP4 and PNG with stage After repair on T-004 | Both saved; neither unlocks Diagnosing | Saved as a video and a photo; Diagnosing still blocked | Pass |
| 105 | Diagnosing after a valid before-repair photo | PNG with stage Before repair, then Mark as Diagnosing (admin on T-004 in the browser and over HTTP; joshua on T-007 after a rejected MP4) | Allowed | Both moved to Diagnosing (screenshots 24 and 25) | Pass |
| 106 | Other users trying to get around the rule | rexter (not assigned) uploads to and changes the status of joshua's T-007; an upload with no login | Blocked, nothing saved | "Only the assigned technician or an admin can change proof for this ticket."; status unchanged; the logged-out request was sent to the login page | Pass |
| 107 | Next-step button on the ticket page (follow-up to case 85) | T-004 in a browser, before and after the before-repair photo | Without the photo: hint and "Go to proof upload" instead of the button; with it: a "Mark as Diagnosing" button that changes the status | The label is built in view.php as "Mark as " + status name, which is why a text search for "Mark as Diagnosing" finds nothing; hint and link shown (screenshot 21); after the photo the "Mark as Diagnosing" button appeared and moved T-004 to Diagnosing (screenshot 25). The before-repair notice was also fixed to show as one paragraph | Pass |
| 108 | Automated rule check, run again | tests/validation_test.php | Same as case 94 | 149 PASS, 0 FAIL | Pass |
| 109 | Automated database constraint check | tests/db_constraint_test.php on a fresh install from csms_ws101.sql (17 checks) | All checks pass | 17 PASS, 0 FAIL | Pass |

---

## 7. Challenges Encountered and Lessons Learned

| Challenge | What we did | Lesson learned |
|---|---|---|
| Deleting a customer who still had devices caused a database error. | Used `ON DELETE RESTRICT` foreign keys and caught MySQL error 1451 to show a friendly message. | Let the database protect related data, and translate database errors into plain language for users. |
| Technicians could open admin pages by typing the URL. | Added `require_admin()` at the top of every admin page and logged blocked attempts. | Hiding a menu link is not security; every page must check the role on the server. |
| Users had to retype the whole form after one mistake. | Built `validate()` and `form_input()` so errors show next to the field and valid values stay. | Good validation is both a security measure and a usability feature. |
| A file renamed to `.jpg` could pretend to be an image. | Checked the real file content with `getimagesize()` and `finfo`, used random file names, and blocked direct access to the proofs folder. | Never trust the file name or extension sent by the browser. |
| Tickets were being marked ready with no evidence of the finished repair. | Required at least one proof photo or video before Ready for Pickup or Released. | Business rules belong on the server, not only in the user interface. |
| A status change and its note could be saved separately if something failed. | Saved both inside one database transaction. | Transactions keep related changes consistent. |
| Repeated wrong passwords could be used to guess accounts. | Added the `login_attempts` table and a 15-minute lockout after 5 failures. | Security features often need their own table and careful testing. |
| Dates were off when the server used a different time zone. | Set `Asia/Manila` in PHP and `+08:00` for the MySQL session. | PHP and MySQL must agree on the time zone. |
| Deleting a ticket also deleted its notes and proof photos, so the shop lost the repair history. | Replaced delete with archiving: an `archived_at` column hides the ticket everywhere, and an admin can restore it. Every ticket query was checked to add the filter. | A soft delete keeps records safe, but every list and count must remember to filter it. |
| Raw ID numbers looked unprofessional and were hard to say over the phone. | Gave every record a short code (T-005, C-012) saved in its own column, and made search accept any form of it. | Small details like readable codes make a system easier to use at the counter. |
| Working as a team of five on the same files. | Kept one header, footer, functions file and connection file, and agreed on naming conventions. | Shared, reusable code makes teamwork easier and reduces bugs. |

---

## 8. Conclusion

CSMS meets the requirements of the WS101 final project: it is a plain PHP and MySQL application with 8 related tables, full CRUD on several tables, JOIN queries, search and filters, server-side validation, error handling with a log file, registration and login with hashed passwords, two roles with access control, prepared statements, output escaping and an organized folder structure. Beyond the minimum, it adds proof-of-completion uploads, a ticket workflow with a progress log, ticket archiving with restore, readable record codes, reports, an activity log, CSRF protection, login lockout and database CHECK constraints on ticket cost and due date. All 109 test cases in the test log passed.

---

## Credits

The logo and interface icons come from Lucide (https://lucide.dev). The logo is the `monitor-cog` icon, used under the ISC License; the license text is included in `assets/images/LICENSE-lucide.txt`.

---

## Appendix: How to Run

1. Copy the `csms_ws101` folder to `C:\xampp\htdocs\`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. In phpMyAdmin, create the database `csms_ws101_db`, select it, then import `database/csms_ws101.sql`.
4. Open `http://localhost/csms_ws101/`.

To upgrade a database created before 2026-12-11, import `database/migrations/2026_12_11_prefixed_codes_and_ticket_archive.sql` once instead of step 3. It adds the record codes and ticket archiving without deleting data. Then run `database/migrations/2026_12_12_ticket_check_constraints.sql`: its first query lists any ticket with a negative cost or an early due date, which must be fixed by hand before the constraints can be added.

| Role | Username | Password |
|---|---|---|
| Admin | admin | Admin@123 |
| Technician | joshua | Tech@123 |
| Technician | rexter | Tech@123 |
