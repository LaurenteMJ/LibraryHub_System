# Validation Error Message Mapping

The server is authoritative. Registration errors are rendered below their fields.

| Field / rule | Message |
|---|---|
| ID Number is not four digits, hyphen, four digits | ID Number must follow the format xxxx-xxxx. |
| ID Number already used | This ID Number is already registered. |
| Required First Name / Family Name is blank | [Field] is required. |
| Name contains anything other than letters and single spaces | [Field] must contain letters only, with single spaces between words. |
| Purok / Street has invalid characters | Purok / Street must be 3–50 characters using letters, digits, single spaces, and common address punctuation. |
| Name length outside 2–50 | [Field] must be 2 to 50 characters. |
| Invalid optional Name Extension | Name Extension must be I, II, III, IV, IX, or X. |
| Future/invalid Birthdate | Please enter a valid birthdate that is not in the future. |
| Age under 18 | You must be at least 18 years old to register. |
| Barangay, City, Province or Country invalid | [Field] must contain letters and single spaces only, 2–50 characters. |
| ZIP Code not four digits | ZIP Code must contain exactly 4 digits. |
| Email invalid | Please enter a valid email address. |
| Email is over 100 characters | Email must not exceed 100 characters. |
| Email already used | This email is already registered. |
| Username invalid | Username must be 6–20 letters or digits and start with a letter. |
| Username already used | This username is already taken. |
| Password outside 8–64 characters | Password must be 8–64 characters. |
| Password misses a required character type | Password must include a lowercase letter, uppercase letter, number, and symbol. |
| Confirmation does not match | Passwords do not match. |
| Course/Program selection invalid | Please select a valid Course / Program. |
| Branch selection invalid | Please select a valid Library Branch. |
| Mobile Number invalid | Mobile Number must contain 11 digits and start with 09. |
| Questions repeated or missing | Choose three different questions from the list. |
| Authentication answer invalid | Answers must be 2–50 letters and single spaces only. |
| CAPTCHA invalid | Please enter the characters shown in the image. |
| Privacy consent missing | You must agree to the Privacy Notice to register. |
| Recovery answers do not match | Mismatch Answer. |
| Password reset entries do not match | Mismatch Password |
| Recent password reuse | You cannot reuse a recent password. |

For general authentication, invalid username and password use the same message: “Invalid username or password.”
