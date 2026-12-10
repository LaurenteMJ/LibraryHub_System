# LibraryHub

LibraryHub is a PHP/MySQL campus library catalog and book/equipment borrowing app with the security flows required by the IT 107 handout.

## Current implementation

- Registration uses the handout's ID Number, name, age, address, email, username, password, privacy consent and authentication-question rules.
- Registration is a four-step flow: Personal Information, Address, Account Details, and Security and Verification. It uses Course/Program and Preferred Library Branch dropdowns plus an encrypted Mobile Number.
- Registration, log-in and password reset use a hashed six-digit OTP that expires in five minutes. Each OTP is single-use and is disabled after three wrong entries.
- If a registration verification email cannot be delivered, the pending account is retained and the user can retry from the verification screen; login remains blocked until verification succeeds.
- PHP GD image CAPTCHA is used on registration, log-in and Forgot Password. Server validation is authoritative.
- Log-in has progressive lockout at 3/6/9 failed attempts (15/30/60 seconds), a live attempt/cooldown message, tier alerts, forgot-password link after two failures, and a 10-failure/10-minute IP block. Unknown-account failures are also limited within the current session.
- Authenticated sessions expire after 30 minutes of inactivity or 10 seconds absolutely, even while active; the page shows a live five-second countdown. These values are configurable outside the web root.
- Borrowing requests move through pending, approved, borrowed, returned, rejected and overdue states. Inventory changes and status transitions are transactional; a CLI task marks overdue loans without making page views modify records.
- Admin monitoring shows event summaries, hourly failures, top IPs, flags and filtered recent events. `scripts/monitor.php` detects the four required patterns.

## Interface and workflow conveniences

These additions improve the existing screens without changing the register → verify → log in → request → approve → checkout → return flow:

- Borrowing and due dates are shown as readable dates, and each open loan carries a timing badge (on track, due soon, overdue) so members and staff can see urgency at a glance.
- The member dashboard lists current loans with due dates, and the catalog summarises request totals and preserves the active search after a request is submitted.
- Staff borrowing requests can be filtered by status and by member or item, show a “showing X of Y” count, and export the current filtered view to CSV.
- Destructive staff actions (reject a request, deactivate a catalog item) ask for confirmation; success messages are dismissible and announced to assistive technology.
- Post/redirect/get is used after requests and staff updates, so refreshing a page does not resubmit a form.
- No database schema change is required for these enhancements; existing indexes already cover the filtered request list.

## Local XAMPP setup

1. Start Apache and MariaDB. This workspace has a private configuration at `C:\xampp\LibraryHub-private\app_config.php`; Gmail credentials remain in the separate `mail_config.php` beside it. Neither file belongs in the web root or Git.
2. The PHP GD extension was enabled in `C:\xampp\php\php.ini`. Restart Apache from the XAMPP Control Panel so the web-server PHP process loads it. PHP CLI already reports GD enabled.
3. The current `libraryhub_db` was backed up outside the web root before migration. `database_migration.sql`, `database_migration_002.sql`, and `database_migration_003.sql` have been applied here. The third migration allows an email address to be shared by multiple accounts. **Do not rerun these one-time migrations on this database.** Back up first before applying them to another database.
4. The current local database has three clearly labeled sample books and two sample equipment items from `database_seed.sql`. Re-running that seed is safe and idempotent; it creates no account data. These are demo entries, not the actual library collection.
5. Open `http://localhost/LibraryHub/`. Register a new account with an inbox you can access, receive the email, verify the OTP, then log in with your username and password before completing the OTP check. An email can be shared across accounts; if several accounts use it, sign in or recover access with the specific account's username.
6. To create an admin, first use a verified account, then assign its `role` to `admin` directly in phpMyAdmin. Registration never accepts a role. No account was promoted automatically.
7. Run the monitor from a terminal:

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\LibraryHub\scripts\monitor.php
   ```

   For an every-15-minutes demo schedule, use Windows Task Scheduler with the command above and set the trigger to repeat every 15 minutes. The `scripts` directory is denied by Apache and the script exits unless run by CLI.

8. Schedule overdue processing from Windows Task Scheduler. Set the program to `C:\xampp\php\php.exe`, add `C:\xampp\htdocs\LibraryHub\scripts\update_overdue.php` as the argument, and repeat every 15 minutes. Check the task's last run result and the private application error log if the task fails.

Run the local non-email self-check with `C:\xampp\php\php.exe C:\xampp\htdocs\LibraryHub\scripts\self_test.php`. It checks schema, encryption, required PHP extensions, password rules, borrowing inventory transitions and whether the app database account is restricted. It creates temporary borrowing fixtures in a transaction and rolls them back; it does not create accounts or send mail.

Before using the system beyond a local demo, follow [the database least-privilege and backup guide](docs/OPERATIONS.md). Use a dedicated `libraryhub_app` database account in the private config and test restoring a backup to a separate database.

Admins can add actual library inventory from **Dashboard → Manage Catalog**. Add each book's title, author, category, copy count, and optional ISBN. Catalog search matches book title, author, category, or ISBN; equipment search matches name, description, or asset tag.

## Database migration and old records

The migration keeps the old numeric `users.id` as a unique key so existing OTP foreign keys continue working, and makes `id_number` the primary key. New registrations use the `xxxx-xxxx` ID Number format. The old records did not have this format, so the migration assigned synthetic ID Numbers based on their old numeric IDs. It did **not** delete or overwrite the old student IDs.

Existing records are marked `profile_complete = 0`; they do not have the new username, full profile, consent timestamp or authentication answers. Do not use these incomplete legacy rows for the demo. Complete or replace them only after deciding how to retain their existing account data. Seven old rows were present and preserved when this migration ran.

## Important local environment note

The existing local private config may still connect as the XAMPP `root` database user. The app code only appends activity-log rows; use the least-privilege guide to grant no update/delete access to activity logs. Do not repair MariaDB system tables as part of this app change; if the grant operation fails, keep root confined to local development and resolve the database issue using a verified backup and MariaDB guidance.

The Gmail SMTP connection was previously authenticated successfully without sending a test message. An actual registration, resend, alert, or reset email still needs a live test with your own inbox after Apache restarts.

## Student-owned submission items

The draft System Proposal, design decisions, privacy note, threat model, error-message mapping and journal template are in `docs/`. Replace draft values with your instructor-approved proposal, actual contact details and your own test evidence. Do not invent journal entries or backdate Git commits; the required four-week/30-commit history must reflect your real development.
