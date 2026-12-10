# LibraryHub Design Decisions

These are implementation decisions to explain during the demo. Rephrase them in your own words and confirm them with your instructor.

## Password strength

- Weak: fewer than 8 characters or fewer than two character groups.
- Medium: 8–11 characters and at least two of lowercase, uppercase, digits and symbols.
- Strong: at least 12 characters and at least three groups.
- Only Medium and Strong passwords are accepted. The same rules run in JavaScript for feedback and PHP for enforcement.

The length limit is 64 characters. This provides a useful phrase length while preventing unbounded password input. Passwords are stored with PHP's `password_hash`, not reversible encryption.

## Authentication answers

Answers are Unicode-normalized to lowercase and hashed with `password_hash` because the system only needs to compare them; it never needs to recover the original answer. Case-insensitive comparison works for accented characters too, and verification retains compatibility with answers hashed by the earlier ASCII-only normalization.

## Shared email addresses

Email addresses are used for OTP delivery, not as unique account identifiers. The student ID and username remain unique. If an email is shared, login can use the password to identify one matching account; if multiple accounts share that password, use the account's username. Password recovery also requires the username when an email matches multiple active accounts.

## CAPTCHA failures

A failed CAPTCHA is logged as `CAPTCHA_FAILED`, but it does not increment a user's password lockout counter. CAPTCHA failure does not prove that the account's password or security answer was wrong. Login and recovery credential failures do count toward account and IP protections.

## Lockout and IP blocks

Failures are tracked on the server. Lockouts occur on the 3rd, 6th and 9th consecutive failed authentication attempt for 15, 30 and 60 seconds (later tiers remain capped at 60 seconds). The log-in page displays remaining attempts and a live cooldown. Unknown-account failures are limited per session and additionally covered by the IP block. A successful password-plus-OTP login clears the account counter. Ten failed login/recovery checks from one IP in ten minutes create a ten-minute block.

## OTP handling

OTP rows store a hash, purpose, expiry, usage flag and attempt count. New codes invalidate earlier codes for that purpose. Three incorrect entries consume the code. Resends wait 60 seconds and are limited to three during a 15-minute window.

If registration email delivery fails after the account is stored, the account remains pending and the user can retry delivery from the verification screen; it cannot be used to log in until the email is verified.

## Back button and session timeout

Disabling the browser Back button cannot protect a page: a user can type the URL or replay a request. Protected PHP routes check the server-side session and role, session cookies are HttpOnly/SameSite, and responses are not cached. Authenticated sessions expire after 30 minutes of inactivity or after a 10-second absolute lifetime, even when active. The browser shows a live five-second countdown before absolute expiration; both timeouts are enforced server-side. Values are configurable in the private app config.

## Password recovery ticket

After the registered security answer succeeds, the server sends a reset OTP. Only successful verification creates a short-lived reset authorization in the session. `change_password.php` checks that ticket and consumes it on completion, so opening the URL directly or replaying the OTP is insufficient.

## Log integrity

The application only inserts into `activity_log`; monitoring pages use SELECT only. The local runtime database account is `libraryhub_app`, with no UPDATE or DELETE grant on `activity_log` or `security_flags`. Migrations and manual role changes use a separate administrator account.

## CAPTCHA and JavaScript visibility

The PHP GD CAPTCHA answer is kept in the server session and compared on the server. JavaScript validation is for immediate feedback only; server-side validation is the actual control. JavaScript files must be sent to a browser to run, so they cannot be hidden from a visitor. They contain no secrets and do not authorize actions.

## Monitoring script schedule

The script is CLI-only. On Windows, Task Scheduler can run `C:\xampp\php\php.exe` with argument `C:\xampp\htdocs\LibraryHub\scripts\monitor.php` every 15 minutes. It can also be run manually for the demo.

## Encryption at rest

The mobile number is encrypted with AES-256-CBC and a fresh random IV, then stored with that IV. The key stays in the private config outside the web root. It is decrypted only on that member's own dashboard. Passwords, answers and OTPs are hashes because the system compares them rather than displaying them.
