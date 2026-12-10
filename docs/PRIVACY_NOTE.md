# LibraryHub Privacy Note (RA 10173)

LibraryHub handles personal information. The actual institution contact and retention schedule must be confirmed before submission; the placeholder contact text on the in-app notice should be replaced with a real library contact.

| Data | Classification / reason collected |
|---|---|
| ID Number, first/middle/family names, extension, birthdate | Personal information used to identify a member and check the age requirement |
| Address and ZIP Code | Personal information used for the required member record and contact/eligibility administration |
| Email | Personal information used for OTP verification, login alerts and password recovery |
| Username and password hash | Account authentication; only the password hash is stored |
| Authentication questions and answer hashes | Account recovery; normalized answers are hashed |
| Course / Program | Membership context used to administer student eligibility |
| Preferred Library Branch | Directs the member to the selected library service location |
| Mobile Number | Personal contact information; encrypted at rest and shown only to the member |
| Borrowing requests and event logs | Needed to fulfill and audit library transactions and investigate attacks |

The registration form records the consent timestamp. Collect no additional fields without a documented purpose. The retention schedule below is a proposal only; confirm it and identify an actual privacy contact with the university before the project demo or any real-data deployment.

## Proposed retention schedule — pending institutional approval

- Keep profile/account data while the account is active; delete or anonymize it within 12 months after closure unless a documented legal, audit, or operational requirement requires longer retention.
- Keep borrowing transaction records for 2 years after return or account closure, subject to the institution's approved audit requirements.
- Keep authentication/security logs and security flags for 90 days, unless a documented incident hold or approved policy requires otherwise.
- Keep encrypted backups for 30 days under the approved recovery procedure.

LibraryHub does not currently enforce automatic deletion. These proposed periods must not be presented as the institution's approved policy until reviewed by its privacy officer or authorized library administrator. Refer to [the operations guide](OPERATIONS.md) for backup and restore handling.
