# CSMS Test Log

Tested on XAMPP (PHP 8.5, MariaDB 10.11) on localhost, first on 2026-11-21.

Re-tested on 2026-12-03 after the final changes: cases 1–10, 14–20, 22, 23, 25 and 38–42 were run again against `http://localhost/csms_ws101/` and all passed. The other cases were last run on 2026-11-21.

Validation update on 2026-12-11: cases 11 and 43–64 were run against `http://localhost/csms_ws101/` (HTTP form posts, then the database was checked so only valid records were saved) and all passed. Case 64 is the automated rule check, run with `C:\xampp\php\php.exe tests/validation_test.php`.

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
| 17 | Delete a ticket | click Delete, confirm | Record removed, list updated | "Ticket deleted." | Pass |
| 18 | Delete a customer who has devices | customer #1 | Blocked with a friendly message | "cannot be deleted because other records still use it." | Pass |
| 19 | XSS attempt | name `<script>alert(1)</script>` | Shown as text, not run | Output escaped as `&lt;script&gt;` | Pass |
| 20 | Forged delete request (bad CSRF token) | POST with csrf_token=nope | Rejected and logged | "Your session expired." Entry in error.log | Pass |
| 21 | Upload a non-image as a profile photo | .txt file renamed to .jpg | Rejected | "Only JPG, PNG or WEBP images are allowed." | Pass |
| 22 | Export tickets to CSV (admin) | status=pending | CSV file downloads | File with header and 2 rows | Pass |
| 23 | Remember username cookie | tick "Remember my username" | Username pre-filled next time | Pre-filled after logout | Pass |
| 24 | Toggle dark mode | click "Dark mode" | Theme changes and stays after reload | Cookie saved for 1 year | Pass |
| 25 | Logout | click Log out | Session destroyed, back to login | Redirected to login; dashboard requires login again | Pass |
| 26 | Mark Ready for Pickup without proof | ticket CS-000002 as rexter | Blocked | "Upload at least one photo or video of the finished work…" | Pass |
| 27 | Upload proof photo + video + disguised PHP file | proof.png, clip.mp4, fake.jpg | Photo and video saved, fake file rejected | "2 file(s) uploaded. Skipped — fake.jpg…" | Pass |
| 28 | Upload a 6 MB photo | big.png | Rejected | "photo is too large (max 5 MB)." | Pass |
| 29 | Open a proof file directly or while logged out | /uploads/proofs/…, media.php as guest | Blocked | 403 / redirected to login | Pass |
| 30 | Remove the last proof of a Ready ticket | Remove | Blocked | "must keep at least one proof file." | Pass |
| 31 | Technician updates a ticket assigned to someone else | joshua on rexter's ticket | Blocked and logged | "Only the assigned technician or an admin can update this ticket." | Pass |
| 32 | Technician opens a released ticket | joshua on CS-000001 | Read-only | "locked. Only an admin can change it." | Pass |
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
