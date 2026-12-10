# LibraryHub — System Proposal Draft

**Status:** Draft only. Obtain instructor approval and signature before treating this as the approved proposal.

## System

- **System name:** LibraryHub — Campus Library Book and Equipment Borrowing System
- **Who uses it:** Students and authorized library administrators.
- **What it stores:** Member identity and contact details, account credentials, authentication answers, catalog records, borrowing requests, return dates and security events.
- **Why accounts need protection:** An account exposes personal information and can create or change borrowing requests associated with a student.
- **Sensitive field encrypted at rest:** Mobile Number.

## Registration fields specific to LibraryHub

| Field | Kind | Required | Rule | Error message |
|---|---|---:|---|---|
| Course / Program | Dropdown | Yes | Select a supported program value; the server checks the allow-list. | Please select a valid Course / Program. |
| Preferred Library Branch | Dropdown | Yes | Athenaeum is the only available option; the server checks the allow-list. | Please select a valid Library Branch. |
| Mobile Number | Formatted number | Yes | Exactly 11 digits and starts with 09; encrypted before storage. | Mobile Number must contain 11 digits and start with 09. |

The current Course / Program dropdown values are in `php/register.php`. Confirm them with the actual library before the instructor approves the proposal.

Registration is organized into four sections: Personal Information, Address, Account Details, and Security and Verification. Enrollment Date is not collected because it is not required for this project.

**Instructor decision:** ☐ Approved ☐ Revise and resubmit  
**Signature:** ______________________________ **Date:** ______________
