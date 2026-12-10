document.addEventListener("DOMContentLoaded", () => {
    const form = document.querySelector("[data-registration-wizard]");
    if (!form) return;

    const steps = [...form.querySelectorAll("[data-registration-step]")];
    const indicators = [...form.querySelectorAll("[data-step-indicator]")];
    let currentStep = Math.min(Math.max(Number(form.dataset.initialStep || 1), 1), steps.length);

    const field = (name) => form.elements.namedItem(name);
    const value = (name) => String(field(name)?.value || "").trim();
    const showError = (name, message) => {
        const target = field(name);
        const group = target?.closest(".form-group");
        const output = group?.querySelector(".field-error");
        if (output) output.textContent = message;
    };
    const setStep = (number, { scroll = true } = {}) => {
        currentStep = number;
        steps.forEach((step, index) => {
            step.hidden = index + 1 !== number;
        });
        indicators.forEach((indicator, index) => {
            const stepNumber = index + 1;
            indicator.classList.toggle("is-current", stepNumber === number);
            indicator.classList.toggle("is-complete", stepNumber < number);
            if (stepNumber === number) indicator.setAttribute("aria-current", "step");
            else indicator.removeAttribute("aria-current");
        });
        if (scroll) form.scrollIntoView({ behavior: "smooth", block: "start" });
        const heading = steps[number - 1]?.querySelector("h2");
        if (heading) heading.focus({ preventScroll: true });
    };

    const validateStep = (number) => {
        const step = steps[number - 1];
        step.querySelectorAll(".field-error").forEach((output) => {
            output.textContent = "";
        });
        const errors = [];
        const addError = (name, message) => {
            showError(name, message);
            errors.push(name);
        };
        const namePattern = /^\p{L}+(?: \p{L}+)*$/u;

        if (number === 1) {
            if (!/^\d{4}-\d{4}$/.test(value("id_number"))) {
                addError("id_number", "ID Number must follow the format xxxx-xxxx.");
            }
            [
                ["first_name", "First Name", true],
                ["middle_name", "Middle Name", false],
                ["family_name", "Family Name", true],
            ].forEach(([name, label, required]) => {
                const text = value(name);
                if (!text && required) addError(name, `${label} is required.`);
                else if (text) {
                    const isMiddleInitial = name === "middle_name" && /^[\p{L}]\.?$/u.test(text);
                    if (!isMiddleInitial && ([...text].length < 2 || [...text].length > 50 || !namePattern.test(text))) {
                        addError(name, name === "middle_name"
                            ? "Middle Name must be a single initial (A or A.), or a 2–50 character full name."
                            : `${label} must contain letters only, with single spaces between words.`);
                    }
                }
            });
            const extension = value("name_extension");
            if (!["", "Jr.", "Sr.", "Other"].includes(extension)) {
                addError("name_extension", "Please select a valid Name Extension.");
            } else if (extension === "Other" && !["I", "II", "III", "IV", "IX", "X"].includes(value("name_extension_other"))) {
                addError("name_extension", "Name Extension must be I, II, III, IV, IX, or X.");
            }

            const birthdate = value("birthdate");
            const dob = new Date(`${birthdate}T00:00:00`);
            const today = new Date();
            let age = today.getFullYear() - dob.getFullYear();
            if (today.getMonth() < dob.getMonth()
                || (today.getMonth() === dob.getMonth() && today.getDate() < dob.getDate())) age--;
            if (!birthdate || Number.isNaN(dob.getTime()) || dob > today) {
                addError("birthdate", "Please enter a valid birthdate that is not in the future.");
            } else if (age < 18) {
                addError("birthdate", "You must be at least 18 years old to register.");
            }
            if (!/^09\d{9}$/.test(value("mobile_number"))) {
                addError("mobile_number", "Mobile Number must contain 11 digits and start with 09.");
            }
            if (!["BS Information Technology", "BS Computer Science", "Other"].includes(value("course_program"))) {
                addError("course_program", "Please select a valid Course / Program.");
            }
            if (value("library_branch") !== "Athenaeum") {
                addError("library_branch", "Please select a valid Library Branch.");
            }
        } else if (number === 2) {
            const street = value("purok_street");
            if ([...street].length < 3 || [...street].length > 50 || street.includes("  ")
                || !/^[\p{L}0-9](?:[\p{L}0-9 .,'\/#-]*[\p{L}0-9])?$/u.test(street)) {
                addError("purok_street", "Purok / Street must be 3–50 characters using letters, digits, single spaces, and common address punctuation.");
            }
            ["barangay", "municipality_city", "province", "country"].forEach((name) => {
                const text = value(name);
                const label = name === "municipality_city" ? "Municipality / City" : name[0].toUpperCase() + name.slice(1);
                if ([...text].length < 2 || [...text].length > 50 || !namePattern.test(text)) {
                    addError(name, `${label} must contain letters and single spaces only, 2–50 characters.`);
                }
            });
            if (!/^\d{4}$/.test(value("zip_code"))) {
                addError("zip_code", "ZIP Code must contain exactly 4 digits.");
            }
        } else if (number === 3) {
            const email = value("email");
            if (email.length > 100) addError("email", "Email must not exceed 100 characters.");
            else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) addError("email", "Please enter a valid email address.");
            if (!/^[A-Za-z][A-Za-z0-9]{5,19}$/.test(value("username"))) {
                addError("username", "Username must be 6–20 letters or digits and start with a letter.");
            }
            const password = String(field("password")?.value || "");
            if (password.length < 8 || password.length > 64
                || !/[a-z]/.test(password) || !/[A-Z]/.test(password)
                || !/[0-9]/.test(password) || !/[^\p{L}\p{N}\s]/u.test(password)) {
                addError("password", "Password must be 8–64 characters and include lowercase, uppercase, a number, and a symbol.");
            }
            if (password !== String(field("confirm_password")?.value || "")) {
                addError("confirm_password", "Passwords do not match.");
            }
        } else if (number === 4) {
            const questions = [...form.querySelectorAll("[data-auth-question]")];
            const selected = questions.map((select) => select.value);
            const answers = [...form.querySelectorAll('[name="answer[]"]')]
                .map((input) => input.value.trim());
            const answerPattern = /^\p{L}+(?: \p{L}+)*$/u;
            const questionMessage = selected.some((item) => !item)
                || new Set(selected).size !== 3
                ? "Choose three different questions from the list."
                : answers.some((answer) => [...answer].length < 2 || [...answer].length > 50 || !answerPattern.test(answer))
                    ? "Answers must be 2–50 letters and single spaces only."
                    : "";
            const questionError = step.querySelector(".auth-question-error");
            if (questionError) questionError.textContent = questionMessage;
            if (questionMessage) errors.push("auth_questions");
            if (!value("captcha")) addError("captcha", "Please enter the characters shown in the image.");
            if (!field("privacy_consent")?.checked) {
                addError("privacy_consent", "You must agree to the Privacy Notice to register.");
            }
        }

        if (errors.length) {
            const first = errors[0] === "auth_questions"
                ? step.querySelector(".auth-question-error")
                : field(errors[0])?.closest(".form-group")?.querySelector(".field-error");
            first?.scrollIntoView({ behavior: "smooth", block: "center" });
            const control = field(errors[0]);
            if (control instanceof HTMLElement) control.focus({ preventScroll: true });
        }
        return errors.length === 0;
    };

    form.querySelectorAll("[data-step-next]").forEach((button) => {
        button.addEventListener("click", () => {
            if (validateStep(currentStep) && currentStep < steps.length) setStep(currentStep + 1);
        });
    });
    form.querySelectorAll("[data-step-previous]").forEach((button) => {
        button.addEventListener("click", () => setStep(Math.max(1, currentStep - 1)));
    });
    form.addEventListener("submit", (event) => {
        if (currentStep !== steps.length || !validateStep(steps.length)) {
            event.preventDefault();
            if (currentStep !== steps.length && validateStep(currentStep)) setStep(currentStep + 1);
        }
    });

    const questionSelects = [...form.querySelectorAll("[data-auth-question]")];
    const refreshQuestionChoices = () => {
        const seen = new Set();
        questionSelects.forEach((select) => {
            if (select.value && seen.has(select.value)) select.value = "";
            if (select.value) seen.add(select.value);
            [...select.options].forEach((option) => {
                option.disabled = option.value !== "" && seen.has(option.value) && option.value !== select.value;
            });
        });
        questionSelects.forEach((select) => {
            const selectedElsewhere = new Set(questionSelects
                .filter((other) => other !== select)
                .map((other) => other.value)
                .filter(Boolean));
            [...select.options].forEach((option) => {
                option.disabled = option.value !== "" && selectedElsewhere.has(option.value);
            });
        });
    };
    questionSelects.forEach((select) => select.addEventListener("change", refreshQuestionChoices));
    refreshQuestionChoices();
    setStep(currentStep, { scroll: false });
});
