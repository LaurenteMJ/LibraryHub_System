<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';

$errors = [];
$values = $_POST;
$questions = [
    1 => 'What was the name of your first pet?',
    2 => 'Who was your best friend in elementary school?',
    3 => 'Who was your favorite teacher in high school?',
    4 => 'What is your mother’s maiden first name?',
    5 => 'What street did you live on in Grade 1?',
    6 => 'What was the first song you learned by heart?',
    7 => 'What was the name of your elementary school?',
    8 => 'What dish did you cook for the first time?',
];
$programs = ['BS Information Technology', 'BS Computer Science', 'Other'];
$branches = ['Athenaeum'];
$message = '';

function field_value(string $key): string
{
    return h((string) ($_POST[$key] ?? ''));
}

function text_length(string $value): int
{
    preg_match_all('/./us', $value, $characters);
    return count($characters[0]);
}

function validate_person_name(string $value, string $label, bool $required, bool $allowInitial = false): ?string
{
    if ($value === '') {
        return $required ? $label . ' is required.' : null;
    }
    $isInitial = $allowInitial && preg_match('/^[\p{L}]\.?$/u', $value) === 1;
    if ($isInitial) {
        return null;
    }
    if (
        str_contains($value, '  ') ||
        !preg_match('/^\p{L}+(?: \p{L}+)*$/u', $value)
    ) {
        return $label . ' must contain letters only, with single spaces between words.';
    }
    if (text_length($value) < 2 || text_length($value) > 50) {
        return $label . ' must be 2 to 50 characters.';
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $transactionOpen = false;
    try {
        require_csrf();

        if (trim((string) ($_POST['company_website'] ?? '')) !== '') {
            http_response_code(204);
            exit;
        }

        $captchaValid = verify_captcha((string) ($_POST['captcha'] ?? ''));
        if (!$captchaValid) {
            $errors['captcha'] = 'Please enter the characters shown in the image.';
        }

        $idNumber = trim((string) ($_POST['id_number'] ?? ''));
        if (!preg_match('/^[0-9]{4}-[0-9]{4}$/', $idNumber)) {
            $errors['id_number'] = 'ID Number must follow the format xxxx-xxxx.';
        }

        foreach ([
            'first_name' => ['First Name', true],
            'middle_name' => ['Middle Name', false],
            'family_name' => ['Family Name', true],
        ] as $key => [$label, $required]) {
            $error = validate_person_name(
                trim((string) ($_POST[$key] ?? '')),
                $label,
                $required,
                $key === 'middle_name'
            );
            if ($error !== null) {
                $errors[$key] = $error;
            }
        }

        $extensionChoice = (string) ($_POST['name_extension'] ?? '');
        $extensionOther = trim((string) ($_POST['name_extension_other'] ?? ''));
        if (!in_array($extensionChoice, ['', 'Jr.', 'Sr.', 'Other'], true)) {
            $errors['name_extension'] = 'Please select a valid Name Extension.';
        } elseif ($extensionChoice === 'Other') {
            if (!in_array($extensionOther, ['I', 'II', 'III', 'IV', 'IX', 'X'], true)) {
                $errors['name_extension'] = 'Name Extension must be I, II, III, IV, IX, or X.';
            } else {
                $extensionChoice = $extensionOther;
            }
        }

        $birthdate = trim((string) ($_POST['birthdate'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate);
        $today = new DateTimeImmutable('today');
        if (!$date || $date->format('Y-m-d') !== $birthdate || $date > $today) {
            $errors['birthdate'] = 'Please enter a valid birthdate that is not in the future.';
        } elseif ($date->diff($today)->y < 18) {
            $errors['birthdate'] = 'You must be at least 18 years old to register.';
        }

        $purokStreet = trim((string) ($_POST['purok_street'] ?? ''));
        if (
            text_length($purokStreet) < 3 || text_length($purokStreet) > 50 ||
            str_contains($purokStreet, '  ') ||
            !preg_match('/^[\p{L}0-9](?:[\p{L}0-9 .,\x27\/#-]*[\p{L}0-9])?$/u', $purokStreet)
        ) {
            $errors['purok_street'] = 'Purok / Street must be 3–50 characters using letters, digits, single spaces, and common address punctuation.';
        }

        foreach ([
            'barangay' => 'Barangay',
            'municipality_city' => 'Municipality / City',
            'province' => 'Province',
            'country' => 'Country',
        ] as $key => $label) {
            $value = trim((string) ($_POST[$key] ?? ''));
            if (
                text_length($value) < 2 || text_length($value) > 50 ||
                !preg_match('/^\p{L}+(?: \p{L}+)*$/u', $value)
            ) {
                $errors[$key] = $label . ' must contain letters and single spaces only, 2–50 characters.';
            }
        }

        $zipCode = trim((string) ($_POST['zip_code'] ?? ''));
        if (!preg_match('/^[0-9]{4}$/', $zipCode)) {
            $errors['zip_code'] = 'ZIP Code must contain exactly 4 digits.';
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (strlen($email) > 100) {
            $errors['email'] = 'Email must not exceed 100 characters.';
        } elseif (str_contains($email, ' ') || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]{5,19}$/', $username)) {
            $errors['username'] = 'Username must be 6–20 letters or digits and start with a letter.';
        }

        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        if (strlen($password) < 8 || strlen($password) > 64) {
            $errors['password'] = 'Password must be 8–64 characters.';
        } elseif (
            !preg_match('/[a-z]/', $password) ||
            !preg_match('/[A-Z]/', $password) ||
            !preg_match('/[0-9]/', $password) ||
            !preg_match('/[^\p{L}\p{N}\s]/u', $password)
        ) {
            $errors['password'] = 'Password must include a lowercase letter, uppercase letter, number, and symbol.';
        }
        if ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        $program = (string) ($_POST['course_program'] ?? '');
        if (!in_array($program, $programs, true)) {
            $errors['course_program'] = 'Please select a valid Course / Program.';
        }
        $branch = (string) ($_POST['library_branch'] ?? '');
        if (!in_array($branch, $branches, true)) {
            $errors['library_branch'] = 'Please select a valid Library Branch.';
        }
        $mobile = trim((string) ($_POST['mobile_number'] ?? ''));
        if (!preg_match('/^09[0-9]{9}$/', $mobile)) {
            $errors['mobile_number'] = 'Mobile Number must contain 11 digits and start with 09.';
        }

        $questionIds = $_POST['question_id'] ?? [];
        $answers = $_POST['answer'] ?? [];
        if (!is_array($questionIds) || !is_array($answers) || count($questionIds) !== 3 || count($answers) !== 3) {
            $errors['auth_questions'] = 'Choose and answer three different authentication questions.';
            $questionIds = [];
            $answers = [];
        } else {
            $normalizedIds = array_map('intval', $questionIds);
            if (count(array_unique($normalizedIds)) !== 3 || count(array_diff($normalizedIds, array_keys($questions))) > 0) {
                $errors['auth_questions'] = 'Choose three different questions from the list.';
            }
            foreach ($answers as $index => $answer) {
                $answer = trim((string) $answer);
                if (
                    text_length($answer) < 2 || text_length($answer) > 50 ||
                    !preg_match('/^\p{L}+(?: \p{L}+)*$/u', $answer)
                ) {
                    $errors['auth_questions'] = 'Answers must be 2–50 letters and single spaces only.';
                    break;
                }
            }
        }

        if (($_POST['privacy_consent'] ?? '') !== '1') {
            $errors['privacy_consent'] = 'You must agree to the Privacy Notice to register.';
        }

        if (!$errors) {
            $check = $conn->prepare(
                'SELECT id_number, username FROM users
                 WHERE id_number = ? OR username = ? LIMIT 1'
            );
            $check->bind_param('ss', $idNumber, $username);
            $check->execute();
            $duplicate = $check->get_result()->fetch_assoc();
            $check->close();

            if ($duplicate) {
                if ($duplicate['id_number'] === $idNumber) {
                    $errors['id_number'] = 'This ID Number is already registered.';
                }
                if ($duplicate['username'] === $username) {
                    $errors['username'] = 'This username is already taken.';
                }
            }
        }

        if (!$errors) {
            $firstName = trim((string) $_POST['first_name']);
            $middleName = trim((string) ($_POST['middle_name'] ?? ''));
            $familyName = trim((string) $_POST['family_name']);
            $fullname = trim(implode(' ', array_filter([
                $firstName,
                $middleName,
                $familyName,
                $extensionChoice,
            ], static fn($value) => $value !== '')));
            if (text_length($fullname) > 100) {
                preg_match_all('/./us', $fullname, $fullnameChars);
                $fullname = implode('', array_slice($fullnameChars[0], 0, 100));
            }
            $mobileEncrypted = encrypt_sensitive($mobile);
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $otp = (string) random_int(100000, 999999);
            $otpHash = password_hash($otp, PASSWORD_DEFAULT);
            $conn->begin_transaction();
            $transactionOpen = true;

            $insert = $conn->prepare(
                'INSERT INTO users
                    (id_number, fullname, student_id, username, first_name, middle_name,
                     family_name, name_extension, birthdate, purok_street, barangay,
                     municipality_city, province, country, zip_code, email, password_hash,
                     course_program, enrollment_date, library_branch, mobile_encrypted,
                     privacy_consent_at, email_verified, account_status, profile_complete)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?,
                         NOW(), 0, "pending", 1)'
            );
            $insertValues = [
                $idNumber, $fullname, $idNumber, $username, $firstName, $middleName,
                $familyName, $extensionChoice, $birthdate, $purokStreet,
                trim((string) $_POST['barangay']),
                trim((string) $_POST['municipality_city']),
                trim((string) $_POST['province']),
                trim((string) $_POST['country']), $zipCode, $email, $passwordHash,
                $program, $branch, $mobileEncrypted,
            ];
            $insertRefs = [];
            foreach ($insertValues as $key => &$insertValue) {
                $insertRefs[$key] = &$insertValue;
            }
            unset($insertValue);
            $insert->bind_param(str_repeat('s', count($insertValues)), ...$insertRefs);
            $insert->execute();
            $userId = (int) $conn->insert_id;
            $insert->close();

            $answerInsert = $conn->prepare(
                'INSERT INTO auth_answers (user_id, question_id, answer_hash) VALUES (?, ?, ?)'
            );
            foreach ($questionIds as $index => $questionId) {
                $answerHash = password_hash(
                    normalize_auth_answer((string) $answers[$index]),
                    PASSWORD_DEFAULT
                );
                $questionId = (int) $questionId;
                $answerInsert->bind_param('iis', $userId, $questionId, $answerHash);
                $answerInsert->execute();
            }
            $answerInsert->close();

            $otpInsert = $conn->prepare(
                "INSERT INTO email_otps
                    (user_id, otp_hash, purpose, expires_at, is_used, attempts)
                 VALUES (?, ?, 'register', DATE_ADD(NOW(), INTERVAL 5 MINUTE), 0, 0)"
            );
            $otpInsert->bind_param('is', $userId, $otpHash);
            $otpInsert->execute();
            $otpInsert->close();

            $limit = $conn->prepare(
                'INSERT INTO otp_resend_limits (user_id, window_started_at, resend_count, last_sent_at)
                 VALUES (?, NOW(), 0, NOW())
                 ON DUPLICATE KEY UPDATE
                    resend_count = IF(TIMESTAMPDIFF(SECOND, window_started_at, NOW()) >= 900, 0, resend_count),
                    window_started_at = IF(TIMESTAMPDIFF(SECOND, window_started_at, NOW()) >= 900, NOW(), window_started_at),
                    last_sent_at = NOW()'
            );
            $limit->bind_param('i', $userId);
            $limit->execute();
            $limit->close();

            $expiry = (new DateTimeImmutable('+5 minutes'))->format('g:i A T');
            $otpEmail = build_otp_email('register', $fullname, $otp, $expiry);

            log_event('REGISTERED', $username, $userId);
            $conn->commit();
            $transactionOpen = false;

            session_regenerate_id(true);
            $_SESSION['pending_user_id'] = $userId;
            $_SESSION['otp_user_id'] = $userId;
            $_SESSION['otp_purpose'] = 'register';
            $otpDelivered = false;
            try {
                send_mail(
                    $email,
                    $fullname,
                    'Verify your LibraryHub account',
                    $otpEmail['html'],
                    $otpEmail['text']
                );
                $otpDelivered = true;
                unset($_SESSION['otp_delivery_pending']);
            } catch (Throwable $mailError) {
                error_log('LibraryHub registration OTP delivery failed: ' . $mailError->getMessage());
                $_SESSION['otp_message'] = 'Your account is saved, but we could not send the verification email. Please wait 30 seconds, then use Resend code.';
                $_SESSION['otp_message_type'] = 'error';
                $_SESSION['otp_delivery_pending'] = true;
            }

            if ($otpDelivered) {
                try {
                    log_event('OTP_SENT', $username, $userId, 'purpose=register');
                } catch (Throwable $logError) {
                    error_log('LibraryHub registration OTP event logging failed: ' . $logError->getMessage());
                }
            }
            redirect('verify_otp.php');
        }
    } catch (Throwable $e) {
        if ($transactionOpen) {
            $conn->rollback();
        }
        error_log('LibraryHub registration failure: ' . $e->getMessage());
        if (!$errors) {
            $message = 'Registration could not be completed. Check your information and try again.';
        }
    }
}

$stepFields = [
    1 => ['id_number', 'first_name', 'middle_name', 'family_name', 'name_extension', 'birthdate', 'mobile_number', 'course_program', 'library_branch'],
    2 => ['purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip_code'],
    3 => ['email', 'username', 'password', 'confirm_password'],
    4 => ['auth_questions', 'captcha', 'privacy_consent'],
];
$initialStep = 1;
foreach ($stepFields as $step => $fields) {
    if (array_intersect($fields, array_keys($errors))) {
        $initialStep = $step;
        break;
    }
}

page_start('Register');
?>
<section class="card register-card">
    <p class="eyebrow">LIBRARY MEMBERSHIP</p>
    <h1>Create a LibraryHub account</h1>
    <p class="page-intro">Complete each section to create your membership and request library resources.</p>
    <?php if ($message !== ''): ?><p class="message error"><?= h($message) ?></p><?php endif; ?>
    <form action="register.php" method="post" novalidate data-register-form data-registration-wizard data-initial-step="<?= $initialStep ?>">
        <?= csrf_field() ?>
        <div class="hp-field" aria-hidden="true">
            <label for="company-website">Leave this field empty</label>
            <input id="company-website" type="text" name="company_website" tabindex="-1" autocomplete="off">
        </div>
        <ol class="wizard-progress" aria-label="Registration progress">
            <?php foreach ([1 => 'Personal', 2 => 'Address', 3 => 'Account', 4 => 'Security'] as $step => $label): ?>
                <li data-step-indicator="<?= $step ?>">
                    <span class="wizard-step-number"><?= $step ?></span><span><?= h($label) ?></span>
                </li>
            <?php endforeach; ?>
        </ol>

        <section class="registration-step" data-registration-step="1" aria-labelledby="personal-title">
            <div class="step-heading"><p class="eyebrow">STEP 1 OF 4</p><h2 id="personal-title" tabindex="-1">Personal Information</h2><p class="help">Enter your student and contact details.</p></div>
            <div class="form-grid">
                <?php
                $personalFields = [
                    'id_number' => ['ID Number', true, 'xxxx-xxxx', 'text'],
                    'first_name' => ['First Name', true, 'e.g., John', 'text'],
                    'middle_name' => ['Middle Name', false, 'e.g., Alalan or A.', 'text'],
                    'family_name' => ['Family Name', true, 'e.g., Laurente', 'text'],
                    'mobile_number' => ['Mobile Number', true, '09XXXXXXXXX', 'tel'],
                    'birthdate' => ['Birthdate', true, '', 'date'],
                ];
                foreach ($personalFields as $key => [$label, $required, $placeholder, $type]):
                    $extra = $key === 'id_number' ? ' maxlength="9" pattern="[0-9]{4}-[0-9]{4}" inputmode="numeric"' : '';
                    if ($key === 'mobile_number') $extra = ' maxlength="11" inputmode="numeric"';
                    if (in_array($key, ['first_name', 'middle_name', 'family_name'], true)) $extra = ' maxlength="50"';
                    $fieldPlaceholder = $key === 'middle_name' ? 'Optional' : $placeholder;
                ?>
                    <div class="form-group">
                        <label for="<?= h($key) ?>"><?= h($label) ?><?= $required ? ' <span class="required">*</span>' : ' <span class="optional">optional</span>' ?></label>
                        <input id="<?= h($key) ?>" type="<?= h($type) ?>" name="<?= h($key) ?>" value="<?= field_value($key) ?>" placeholder="<?= h($fieldPlaceholder) ?>" <?= $required ? 'required' : '' ?><?= $extra ?>>
                        <?php if ($key === 'birthdate'): ?><p class="help age-display">Age: <output id="age" aria-live="polite">—</output></p><?php endif; ?>
                        <p class="field-error"><?= h($errors[$key] ?? '') ?></p>
                    </div>
                    <?php if ($key === 'family_name'): ?>
                        <div class="form-group">
                            <label for="name-extension">Name Extension <span class="optional">optional</span></label>
                            <select id="name-extension" name="name_extension">
                                <?php foreach (['' => 'None', 'Jr.' => 'Jr.', 'Sr.' => 'Sr.', 'Other' => 'Other'] as $value => $extensionLabel): ?>
                                    <option value="<?= h($value) ?>" <?= ($_POST['name_extension'] ?? '') === $value ? 'selected' : '' ?>><?= h($extensionLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input id="name-extension-other" name="name_extension_other" type="text" maxlength="3" value="<?= field_value('name_extension_other') ?>" placeholder="I, II, III, IV, IX, or X" hidden>
                            <p class="field-error"><?= h($errors['name_extension'] ?? '') ?></p>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php foreach ([
                    'course_program' => ['Course / Program', $programs],
                    'library_branch' => ['Preferred Library Branch', $branches],
                ] as $key => [$label, $options]): ?>
                    <div class="form-group">
                        <label for="<?= h($key) ?>"><?= h($label) ?> <span class="required">*</span></label>
                        <select id="<?= h($key) ?>" name="<?= h($key) ?>" required>
                            <option value="">Select one</option>
                            <?php foreach ($options as $option): ?><option value="<?= h($option) ?>" <?= ($_POST[$key] ?? '') === $option ? 'selected' : '' ?>><?= h($option) ?></option><?php endforeach; ?>
                        </select>
                        <p class="field-error"><?= h($errors[$key] ?? '') ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="wizard-actions wizard-actions-end"><button type="button" data-step-next>Continue to Address <span aria-hidden="true">→</span></button></div>
        </section>

        <section class="registration-step" data-registration-step="2" aria-labelledby="address-title" hidden>
            <div class="step-heading"><p class="eyebrow">STEP 2 OF 4</p><h2 id="address-title" tabindex="-1">Address</h2><p class="help">Enter your current home address.</p></div>
            <div class="form-grid">
                <?php foreach ([
                    'purok_street' => ['Purok / Street', 'e.g., Purok 3'],
                    'barangay' => ['Barangay', 'e.g., San Isidro'],
                    'municipality_city' => ['Municipality / City', 'e.g., Quezon City'],
                    'province' => ['Province', 'e.g., Metro Manila'],
                    'country' => ['Country', 'e.g., Philippines'],
                    'zip_code' => ['ZIP Code', 'e.g., 1100'],
                ] as $key => [$label, $placeholder]): ?>
                    <div class="form-group">
                        <label for="<?= h($key) ?>"><?= h($label) ?> <span class="required">*</span></label>
                        <input id="<?= h($key) ?>" name="<?= h($key) ?>" value="<?= field_value($key) ?>" placeholder="<?= h($placeholder) ?>" maxlength="<?= $key === 'zip_code' ? '4' : '50' ?>" <?= $key === 'zip_code' ? 'inputmode="numeric"' : '' ?> required>
                        <p class="field-error"><?= h($errors[$key] ?? '') ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="wizard-actions"><button type="button" class="button-secondary" data-step-previous>← Back</button><button type="button" data-step-next>Continue to Account <span aria-hidden="true">→</span></button></div>
        </section>

        <section class="registration-step" data-registration-step="3" aria-labelledby="account-title" hidden>
            <div class="step-heading"><p class="eyebrow">STEP 3 OF 4</p><h2 id="account-title" tabindex="-1">Account Details</h2><p class="help">Create your sign-in details. Use a valid email address to receive your verification code.</p></div>
            <div class="form-grid">
                <div class="form-group">
                    <label for="email">Email <span class="required">*</span></label>
                    <input id="email" type="email" name="email" value="<?= field_value('email') ?>" placeholder="you@example.com" maxlength="100" autocomplete="email" required>
                    <p class="help">You may use the same email address for another LibraryHub account. Use a unique username to keep the accounts separate.</p>
                    <p class="field-error"><?= h($errors['email'] ?? '') ?></p>
                </div>
                <div class="form-group">
                    <label for="username">Username <span class="required">*</span></label>
                    <input id="username" name="username" value="<?= field_value('username') ?>" placeholder="6–20 letters or digits" minlength="6" maxlength="20" pattern="[A-Za-z][A-Za-z0-9]{5,19}" autocomplete="username" required>
                    <p id="username-result" class="help" aria-live="polite"></p><p class="field-error"><?= h($errors['username'] ?? '') ?></p>
                </div>
                <div class="form-group">
                    <label for="password">Password <span class="required">*</span></label>
                    <div class="password-input-wrap">
                        <input id="password" type="password" name="password" minlength="8" maxlength="64" data-password-rules required autocomplete="new-password">
                        <button class="password-eye" type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <ul class="password-rules" aria-label="Password requirements">
                        <li><label><input type="checkbox" data-password-rule="lower" disabled> Lowercase letter</label></li>
                        <li><label><input type="checkbox" data-password-rule="upper" disabled> Uppercase letter</label></li>
                        <li><label><input type="checkbox" data-password-rule="number" disabled> Number</label></li>
                        <li><label><input type="checkbox" data-password-rule="symbol" disabled> Symbol</label></li>
                        <li><label><input type="checkbox" data-password-rule="length" disabled> At least 8 characters</label></li>
                    </ul>
                    <p class="field-error"><?= h($errors['password'] ?? '') ?></p>
                </div>
                <div class="form-group">
                    <label for="confirm-password">Re-enter Password <span class="required">*</span></label>
                    <div class="password-input-wrap">
                        <input id="confirm-password" type="password" name="confirm_password" minlength="8" maxlength="64" required autocomplete="new-password">
                        <button class="password-eye" type="button" data-password-toggle="confirm-password" aria-label="Show password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <p class="field-error"><?= h($errors['confirm_password'] ?? '') ?></p>
                </div>
            </div>
            <div class="wizard-actions"><button type="button" class="button-secondary" data-step-previous>← Back</button><button type="button" data-step-next>Continue to Security <span aria-hidden="true">→</span></button></div>
        </section>

        <section class="registration-step" data-registration-step="4" aria-labelledby="security-title" hidden>
            <div class="step-heading"><p class="eyebrow">STEP 4 OF 4</p><h2 id="security-title" tabindex="-1">Security and Verification</h2><p class="help">Choose three different recovery questions, complete the CAPTCHA, and agree to the privacy notice.</p></div>
            <div class="form-group">
                <h3>Authentication questions</h3>
                <p class="help">Answers use letters and single spaces only, 2–50 characters. Answers are stored as hashes.</p>
                <?php for ($index = 0; $index < 3; $index++): ?>
                    <div class="form-grid question-row">
                        <div class="form-group">
                            <label for="question-<?= $index ?>">Question <?= $index + 1 ?> <span class="required">*</span></label>
                            <select id="question-<?= $index ?>" name="question_id[]" data-auth-question required>
                                <option value="">Choose a question</option>
                                <?php foreach ($questions as $id => $question): ?>
                                    <option value="<?= $id ?>" <?= (int) ($_POST['question_id'][$index] ?? 0) === $id ? 'selected' : '' ?>>Q<?= $id ?> — <?= h($question) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="answer-<?= $index ?>">Answer <?= $index + 1 ?> <span class="required">*</span></label>
                            <input id="answer-<?= $index ?>" name="answer[]" value="<?= h((string) ($_POST['answer'][$index] ?? '')) ?>" maxlength="50" required autocomplete="off">
                        </div>
                    </div>
                <?php endfor; ?>
                <p class="field-error auth-question-error"><?= h($errors['auth_questions'] ?? '') ?></p>
            </div>
            <div class="form-group">
                <label for="captcha">Enter the characters shown <span class="required">*</span></label>
                <div class="captcha-box">
                    <img id="captcha-image" src="captcha.php" alt="Five uppercase CAPTCHA characters">
                    <button type="button" data-captcha-refresh="captcha-image" aria-label="Get a new CAPTCHA image">Refresh image</button>
                </div>
                <p class="help">Type the 5 uppercase characters. I, O, 0, and 1 are not used; letter case does not matter.</p>
                <input id="captcha" name="captcha" maxlength="5" minlength="5" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                <p class="field-error"><?= h($errors['captcha'] ?? '') ?></p>
            </div>
            <div class="form-group consent-group">
                <p><a href="privacy_notice.php">Read the LibraryHub Privacy Notice</a></p>
                <label><input type="checkbox" name="privacy_consent" value="1" <?= ($_POST['privacy_consent'] ?? '') === '1' ? 'checked' : '' ?> required>
                    I have read the Privacy Notice and agree to the collection and processing of my personal data in accordance with the Data Privacy Act of 2012 (RA 10173).
                    <span class="required">*</span>
                </label>
                <p class="field-error"><?= h($errors['privacy_consent'] ?? '') ?></p>
            </div>
            <div class="wizard-actions"><button type="button" class="button-secondary" data-step-previous>← Back</button><button type="submit">Register and send OTP</button></div>
        </section>
    </form>
</section>
<script src="../js/registration_validation.js?v=20261209a" defer></script>
<?php page_end(); ?>
