document.addEventListener("DOMContentLoaded", () => {
    const body = document.body;

    const siteHeader = document.querySelector("[data-site-header]");
    const navToggle = document.querySelector("[data-nav-toggle]");
    if (siteHeader && navToggle) {
        navToggle.addEventListener("click", () => {
            const open = siteHeader.classList.toggle("nav-open");
            navToggle.setAttribute("aria-expanded", String(open));
        });
        siteHeader.querySelectorAll(".site-nav a").forEach((link) => {
            link.addEventListener("click", () => {
                siteHeader.classList.remove("nav-open");
                navToggle.setAttribute("aria-expanded", "false");
            });
        });
    }

    const loginForm = document.querySelector("[data-login-form]");
    if (loginForm) {
        const clearSensitiveLoginFields = () => {
            const username = loginForm.querySelector('[name="username"]');
            const password = loginForm.querySelector('[name="password"]');
            if (loginForm.dataset.preserveUsername !== "true" && username) {
                username.value = "";
            }
            if (password) {
                password.value = "";
                password.type = "password";
                const toggle = loginForm.querySelector('[data-password-toggle="password"]');
                if (toggle instanceof HTMLInputElement && toggle.type === "checkbox") {
                    toggle.checked = false;
                }
            }
        };
        loginForm.querySelectorAll('[name="username"], [name="password"]').forEach((input) => {
            input.addEventListener("focus", () => {
                if (!input.readOnly) return;
                input.readOnly = false;
                if (input.name === "password" || loginForm.dataset.preserveUsername !== "true") {
                    input.value = "";
                }
            }, { once: true });
        });
        clearSensitiveLoginFields();
        window.addEventListener("pageshow", clearSensitiveLoginFields);
    }

    const idleRemaining = Number(body.dataset.idleRemaining || 0);
    if (idleRemaining > 0) {
        const warning = document.getElementById("idle-warning");
        const keepalive = document.getElementById("idle-keepalive");
        const stayActive = document.getElementById("stay-active");
        const warningDelay = Math.max(0, idleRemaining - 60) * 1000;
        window.setTimeout(() => {
            if (warning) warning.hidden = false;
        }, warningDelay);
        window.setTimeout(() => {
            window.location.assign(`${body.dataset.idleLoginUrl || "login.php"}?idle=1`);
        }, idleRemaining * 1000);
        if (stayActive && keepalive) {
            stayActive.addEventListener("click", () => {
                const token = keepalive.querySelector('[name="csrf_token"]')?.value || "";
                fetch(keepalive.action, {
                    method: "POST",
                    headers: { "Content-Type": "application/x-www-form-urlencoded" },
                    body: new URLSearchParams({ csrf_token: token }),
                    credentials: "same-origin",
                }).then((response) => {
                    if (response.ok) window.location.reload();
                }).catch(() => {
                    window.location.assign(`${body.dataset.idleLoginUrl || "login.php"}?idle=1`);
                });
            });
        }
    }

    const absoluteRemaining = Number(body.dataset.absoluteRemaining || 0);
    const absoluteWarningSeconds = Number(body.dataset.absoluteWarning || 15);
    if (absoluteRemaining > 0) {
        const warning = document.getElementById("absolute-session-warning");
        const countdown = document.getElementById("absolute-session-countdown");
        const loginUrl = body.dataset.idleLoginUrl || "login.php";
        const showWarning = () => {
            if (warning) warning.hidden = false;
            let seconds = Math.min(absoluteWarningSeconds, absoluteRemaining);
            const render = () => {
                if (seconds <= 0) {
                    window.location.assign(`${loginUrl}?absolute=1`);
                    return;
                }
                if (countdown) countdown.textContent = String(seconds);
                seconds -= 1;
                window.setTimeout(render, 1000);
            };
            render();
        };
        window.setTimeout(
            showWarning,
            Math.max(0, absoluteRemaining - absoluteWarningSeconds) * 1000,
        );
        window.setTimeout(() => {
            window.location.assign(`${loginUrl}?absolute=1`);
        }, absoluteRemaining * 1000);
    }

    document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
        const input = document.getElementById(toggle.dataset.passwordToggle);
        if (!input) return;
        input.type = "password";
        if (toggle instanceof HTMLInputElement && toggle.type === "checkbox") {
            toggle.checked = false;
            toggle.addEventListener("change", () => {
                input.type = toggle.checked ? "text" : "password";
            });
        } else {
            toggle.setAttribute("aria-pressed", "false");
            toggle.addEventListener("click", () => {
                const visible = input.type === "password";
                input.type = visible ? "text" : "password";
                toggle.setAttribute("aria-pressed", String(visible));
                toggle.setAttribute("aria-label", visible ? "Hide password" : "Show password");
            });
        }
    });

    document.querySelectorAll("[data-password-rules]").forEach((input) => {
        const updateRules = () => {
            const password = input.value;
            const rules = {
                lower: /[a-z]/.test(password),
                upper: /[A-Z]/.test(password),
                number: /[0-9]/.test(password),
                symbol: /[^\p{L}\p{N}\s]/u.test(password),
                length: password.length >= 8 && password.length <= 64,
            };
            Object.entries(rules).forEach(([rule, passed]) => {
                const checkbox = input.form.querySelector(`[data-password-rule="${rule}"]`);
                if (checkbox) checkbox.checked = passed;
            });
        };
        input.addEventListener("input", updateRules);
        updateRules();
    });

    document.querySelectorAll("[data-password-meter]").forEach((input) => {
        const output = document.getElementById(input.dataset.passwordMeter);
        const minimum = Number(input.dataset.minimumLength || 8);
        const update = () => {
            const value = input.value;
            let strength = "Weak";
            const meetsRequirements = value.length >= minimum && value.length <= 64
                && /[a-z]/.test(value) && /[A-Z]/.test(value) && /[0-9]/.test(value)
                && /[^\p{L}\p{N}\s]/u.test(value);
            if (meetsRequirements && value.length >= 12) strength = "Strong";
            else if (meetsRequirements) strength = "Medium";
            if (output) {
                output.textContent = strength;
                output.className = `meter ${strength.toLowerCase()}`;
            }
            const form = input.form;
            if (form) {
                const button = form.querySelector('button[type="submit"]');
                if (button) button.disabled = strength === "Weak";
            }
        };
        input.addEventListener("input", update);
        update();
    });

    const extensionSelect = document.getElementById("name-extension");
    const extensionOther = document.getElementById("name-extension-other");
    if (extensionSelect && extensionOther) {
        const update = () => {
            extensionOther.hidden = extensionSelect.value !== "Other";
            extensionOther.required = extensionSelect.value === "Other";
        };
        extensionSelect.addEventListener("change", update);
        update();
    }

    document.querySelectorAll("[data-captcha-refresh]").forEach((button) => {
        button.addEventListener("click", () => {
            const image = document.getElementById(button.dataset.captchaRefresh);
            if (image) image.src = `captcha.php?refresh=${Date.now()}`;
        });
    });

    const birthdate = document.getElementById("birthdate");
    const age = document.getElementById("age");
    const username = document.getElementById("username");
    const usernameResult = document.getElementById("username-result");
    if (username && usernameResult) {
        let request;
        username.addEventListener("input", () => {
            if (request) request.abort();
            const value = username.value.trim();
            if (value.length < 6) {
                usernameResult.textContent = "";
                return;
            }
            request = new AbortController();
            fetch(`username_available.php?username=${encodeURIComponent(value)}`, {
                headers: { Accept: "application/json" },
                signal: request.signal,
            })
                .then((response) => response.json())
                .then((data) => {
                    usernameResult.textContent = data.message;
                    usernameResult.className = data.available ? "help success-text" : "help error-text";
                })
                .catch((error) => {
                    if (error.name !== "AbortError") usernameResult.textContent = "Username availability could not be checked.";
                });
        });
    }
    if (birthdate && age) {
        const update = () => {
            if (!birthdate.value) {
                age.textContent = "—";
                return;
            }
            const dob = new Date(`${birthdate.value}T00:00:00`);
            const today = new Date();
            let years = today.getFullYear() - dob.getFullYear();
            const beforeBirthday = today.getMonth() < dob.getMonth()
                || (today.getMonth() === dob.getMonth() && today.getDate() < dob.getDate());
            if (beforeBirthday) years -= 1;
            age.textContent = years >= 0 ? String(years) : "—";
        };
        birthdate.addEventListener("change", update);
        update();
    }

    document.querySelectorAll("[data-otp-countdown]").forEach((element) => {
        let seconds = Number(element.dataset.otpCountdown);
        const button = document.getElementById(element.dataset.buttonId || "");
        const render = () => {
            if (seconds <= 0) {
                element.textContent = "You can request a new code now.";
                if (button) button.disabled = false;
                return;
            }
            element.textContent = `You can resend in ${seconds} seconds.`;
            if (button) button.disabled = true;
            seconds -= 1;
            window.setTimeout(render, 1000);
        };
        render();
    });

    document.querySelectorAll("[data-otp-expiry]").forEach((element) => {
        let seconds = Number(element.dataset.otpExpiry);
        const tick = () => {
            if (seconds <= 0) {
                element.textContent = "Code expired. Request a new code.";
                return;
            }
            element.textContent = `Code expires in ${seconds} seconds.`;
            seconds -= 1;
            window.setTimeout(tick, 1000);
        };
        tick();
    });

    document.querySelectorAll("[data-lockout-countdown]").forEach((element) => {
        let seconds = Number(element.dataset.lockoutCountdown);
        const form = element.closest("form");
        const button = form && form.querySelector('button[type="submit"]');
        const attempts = document.getElementById("login-attempts");
        const tick = () => {
            if (seconds <= 0) {
                element.textContent = "Cooldown ended. You may try again now.";
                if (button) button.disabled = false;
                if (attempts) {
                    attempts.textContent = "You have 3 login attempts remaining.";
                    attempts.hidden = false;
                }
                return;
            }
            element.textContent = `You can't log in for the next ${seconds} seconds.`;
            if (button) button.disabled = true;
            seconds -= 1;
            window.setTimeout(tick, 1000);
        };
        tick();
    });

    // Make feedback messages announced to assistive technology and easy to dismiss.
    document.querySelectorAll(".message").forEach((message) => {
        if (message.classList.contains("idle-warning") || message.hasAttribute("data-lockout-countdown")) {
            return;
        }
        if (!message.getAttribute("role")) {
            message.setAttribute("role", message.classList.contains("error") ? "alert" : "status");
        }
        if (!message.hasAttribute("aria-live")) {
            message.setAttribute("aria-live", message.classList.contains("error") ? "assertive" : "polite");
        }
        const dismiss = document.createElement("button");
        dismiss.type = "button";
        dismiss.className = "message-dismiss";
        dismiss.setAttribute("aria-label", "Dismiss message");
        dismiss.innerHTML = "&times;";
        dismiss.addEventListener("click", () => {
            message.classList.add("is-dismissing");
            window.setTimeout(() => message.remove(), 180);
        });
        message.appendChild(dismiss);
        if (message.classList.contains("success")) {
            window.setTimeout(() => {
                if (!message.isConnected) return;
                message.classList.add("is-dismissing");
                window.setTimeout(() => message.remove(), 180);
            }, 6000);
        }
    });

    // Ask before a destructive staff action is submitted.
    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            const prompt = String(form.dataset.confirm || "Are you sure?");
            if (!window.confirm(prompt)) event.preventDefault();
        });
    });

    // Stop accidental double submissions without interfering with client validation.
    document.querySelectorAll("form").forEach((form) => {
        if ((form.getAttribute("method") || "get").toLowerCase() !== "post") return;
        form.addEventListener("submit", (event) => {
            if (event.defaultPrevented) return;
            const buttons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            window.setTimeout(() => {
                if (event.defaultPrevented) return;
                buttons.forEach((button) => {
                    button.disabled = true;
                    button.setAttribute("aria-busy", "true");
                });
            }, 0);
        });
    });
});
