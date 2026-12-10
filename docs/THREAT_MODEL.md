# LibraryHub Threat Model

Use the tests below as demo evidence after running them yourself. The CIA column identifies the main security objective.

| Protection | Threat / weakness | Countermeasure in the app | CIA | Demonstration test |
|---|---|---|---|---|
| SQL injection | User input is concatenated into a query | Prepared statements for application queries | Confidentiality, Integrity | Submit `' OR '1'='1` as username and confirm no authentication |
| XSS | Attacker text is rendered as HTML | `htmlspecialchars` in PHP and `textContent` in monitoring UI | Confidentiality, Integrity | Use `<script>alert(1)</script>` as login name, then inspect admin events |
| CSRF | Browser submits an unwanted POST | Session-bound random token on POST forms; server verification | Integrity | Remove token and submit |
| Username enumeration | Different responses reveal account existence | Generic login/recovery responses | Confidentiality | Compare unknown username with wrong password |
| IP blocking | One source attacks many accounts | Count failed checks by IP over ten minutes; block for ten minutes | Availability | Generate ten failed checks from one client |
| Session hardening | Session fixation or stale access | Session ID rotation, HttpOnly/SameSite, configurable 30-minute idle expiry, 10-second absolute expiry, five-second browser warning, server checks, logout destruction | Confidentiality | Stay active through the absolute limit or idle past the idle limit, then open a protected URL |
| Password history | User reuses a recent password | Compare current and previous password hashes | Integrity | Reset to one of the last three |
| Honeypot | Automated registration fills hidden field | Server silently refuses a filled honeypot | Availability | Fill the hidden registration field with browser tools |
| Activity log | Security events are not attributable | Append event type, account, IP, user agent and time | Accountability | Generate failures and view the recent-events table |
| Error handling | SQL/runtime details leak to visitors | Generic responses and private error log | Confidentiality | Submit malformed form data and inspect response |
| Secrets | Credentials are committed or web-readable | Private config outside web root, sample config, `.gitignore`, blocked diagnostics | Confidentiality | Check config path and search Git history before submission |
| Security headers | Clickjacking / MIME sniffing | X-Frame-Options and X-Content-Type-Options headers | Confidentiality, Integrity | Inspect response headers in the browser |
| Encryption at rest | Mobile number is readable in database | AES-256 encryption with random IV; decrypt only for owner | Confidentiality | Inspect the stored mobile value and member dashboard |
