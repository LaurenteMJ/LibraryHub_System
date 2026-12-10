# LibraryHub Operations Guide

Use this guide for a local XAMPP deployment. Confirm institutional requirements before handling real member data.

## Database least privilege

The web application and CLI tasks should use a dedicated database account, not MariaDB `root`. The app needs read access to its schema, but write permissions are limited to the tables and operations it uses. In phpMyAdmin or the MariaDB client, sign in with a database administrator and run this once after replacing the password placeholder with a unique, long random password:

```sql
CREATE USER 'libraryhub_app'@'localhost'
    IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_RANDOM_PASSWORD';

GRANT SELECT ON libraryhub_db.users TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.email_otps TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.otp_resend_limits TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.auth_answers TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.password_history TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.ip_blocks TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.activity_log TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.security_flags TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.books TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.equipment TO 'libraryhub_app'@'localhost';
GRANT SELECT ON libraryhub_db.borrowing_requests TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.users TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.email_otps TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.otp_resend_limits TO 'libraryhub_app'@'localhost';
GRANT INSERT ON libraryhub_db.auth_answers TO 'libraryhub_app'@'localhost';
GRANT INSERT, DELETE ON libraryhub_db.password_history TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.ip_blocks TO 'libraryhub_app'@'localhost';
GRANT INSERT ON libraryhub_db.activity_log TO 'libraryhub_app'@'localhost';
GRANT INSERT ON libraryhub_db.security_flags TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.books TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.equipment TO 'libraryhub_app'@'localhost';
GRANT INSERT, UPDATE ON libraryhub_db.borrowing_requests TO 'libraryhub_app'@'localhost';
```

These are runtime permissions only; migrations and manual role changes should be done separately by an administrator. The application cannot update or delete activity logs or security flags. Do not grant `CREATE`, `ALTER`, `DROP`, `GRANT OPTION`, or database-wide `DELETE` to the runtime account.

Update the private config at `C:\xampp\LibraryHub-private\app_config.php` to use `libraryhub_app` and the password you just set. Do not put that password in this repository or command history. Restart Apache and run:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\LibraryHub\scripts\self_test.php
```

Confirm the least-privilege check passes. If account creation or grants fail, do not repair or edit MariaDB system tables as an app workaround. Retain the current config for local-only development and resolve the database problem safely first.

## Automated borrowing checks

The self-test creates a temporary book and borrowing requests inside a database transaction, tests checkout, stock contention, duplicate returns and overdue marking, then rolls the transaction back. It needs an existing user row to satisfy the request foreign key. Run it against a disposable or backed-up database; it never sends email.

## Scheduled overdue processing

Create a Windows Task Scheduler task:

- **Program:** `C:\xampp\php\php.exe`
- **Arguments:** `C:\xampp\htdocs\LibraryHub\scripts\update_overdue.php`
- **Trigger:** Repeat every 15 minutes
- **Run whether user is logged on or not:** according to local policy

The script is CLI-only, uses the private app config, reports the number of updated requests, and returns a failing exit code if processing fails. Review Task Scheduler's last-run result and the private application error log. The admin page is read-only with respect to overdue status.

## Database backup and restore check

Create a backup destination outside the web root on a protected drive. Restrict access to staff who need it; the dump includes personal information and encrypted mobile numbers. Encrypt the storage device or backup volume and keep a second copy in a separate protected location.

From Command Prompt, run `mysqldump` with an administrator or backup account and enter the password only at the prompt:

```text
C:\xampp\mysql\bin\mysqldump.exe -u backup_operator -p --single-transaction libraryhub_db > E:\LibraryHubBackups\libraryhub_db-YYYYMMDD-HHMM.sql
```

Replace the sample destination and date with an actual, unique backup filename. Do not store backups in `htdocs`, commit them, or send them to an unapproved online service.

Periodically restore a copy into a separate test database, never over the live database:

```text
C:\xampp\mysql\bin\mysql.exe -u database_admin -p -e "CREATE DATABASE libraryhub_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
C:\xampp\mysql\bin\mysql.exe -u database_admin -p libraryhub_restore_test < E:\LibraryHubBackups\libraryhub_db-YYYYMMDD-HHMM.sql
```

Verify that the restore contains expected tables and records, then remove the test database only after confirming the path and database name. Keep a dated record of the restore test and its result. Backups should have a documented retention window approved by the institution.

## Proposed retention schedule — requires approval

These are planning recommendations, not a confirmed legal or university policy. Obtain approval from the institution's privacy officer/library administrator before publishing them as binding notice text or automating deletion:

- Keep account/profile data while the account is active; remove or anonymize it within 12 months after closure unless an approved obligation requires longer retention.
- Keep borrowing transaction records for 2 years after return or account closure, subject to institutional audit requirements.
- Keep authentication/security activity logs and security flags for 90 days, unless an incident investigation or approved policy requires a documented hold.
- Keep encrypted backups for 30 days, subject to the approved backup and recovery policy.

The application currently does not automatically purge these records. Do not enable automatic cleanup until the periods, exceptions, and deletion/anonymization process have been approved.
