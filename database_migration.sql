-- One-time additive migration for the existing LibraryHub database.
-- Back up libraryhub_db before running. Existing users and child rows are retained.
-- Legacy IDs are preserved in users.id and assigned synthetic ID Numbers until
-- those accounts complete the new registration profile.

ALTER TABLE users
    ADD COLUMN id_number CHAR(9) NULL AFTER id,
    ADD COLUMN username VARCHAR(20) NULL AFTER student_id,
    ADD COLUMN first_name VARCHAR(50) NULL,
    ADD COLUMN middle_name VARCHAR(50) NULL,
    ADD COLUMN family_name VARCHAR(50) NULL,
    ADD COLUMN name_extension VARCHAR(10) NULL,
    ADD COLUMN birthdate DATE NULL,
    ADD COLUMN purok_street VARCHAR(50) NULL,
    ADD COLUMN barangay VARCHAR(50) NULL,
    ADD COLUMN municipality_city VARCHAR(50) NULL,
    ADD COLUMN province VARCHAR(50) NULL,
    ADD COLUMN country VARCHAR(50) NULL,
    ADD COLUMN zip_code CHAR(4) NULL,
    ADD COLUMN course_program VARCHAR(80) NULL,
    ADD COLUMN year_level VARCHAR(20) NULL,
    ADD COLUMN library_branch VARCHAR(80) NULL,
    ADD COLUMN mobile_encrypted VARBINARY(512) NULL,
    ADD COLUMN privacy_consent_at DATETIME NULL,
    ADD COLUMN profile_complete TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN lockout_tier TINYINT UNSIGNED NOT NULL DEFAULT 0;

UPDATE users
SET id_number = CONCAT(
    LPAD(FLOOR((id - 1) / 10000), 4, '0'),
    '-',
    LPAD(MOD(id - 1, 10000) + 1, 4, '0')
)
WHERE id_number IS NULL;

ALTER TABLE users
    ADD UNIQUE KEY uq_users_id_number (id_number),
    ADD UNIQUE KEY uq_users_internal_id (id);

-- Make ID Number the primary key while retaining the old numeric id as a
-- unique key for existing foreign-key relationships. Legacy values below
-- are migration identifiers; new registrations use xxxx-xxxx.
ALTER TABLE users
    DROP PRIMARY KEY,
    MODIFY id_number CHAR(9) NOT NULL,
    ADD PRIMARY KEY (id_number);

ALTER TABLE users
    ADD UNIQUE KEY uq_users_username (username);

ALTER TABLE email_otps
    ADD COLUMN purpose ENUM('register', 'login', 'reset') NOT NULL DEFAULT 'register',
    ADD KEY idx_email_otps_purpose (user_id, purpose, is_used, expires_at);

CREATE TABLE auth_answers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    question_id TINYINT UNSIGNED NOT NULL,
    answer_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_auth_answer_question (user_id, question_id),
    CONSTRAINT fk_auth_answers_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_password_history_recent (user_id, created_at),
    CONSTRAINT fk_password_history_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ip_blocks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address VARCHAR(45) NOT NULL,
    blocked_until DATETIME NOT NULL,
    failure_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ip_blocks_address (ip_address),
    KEY idx_ip_blocks_expiry (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_type VARCHAR(40) NOT NULL,
    username_typed VARCHAR(255) NULL,
    user_id INT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(500) NOT NULL,
    details VARCHAR(1000) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_activity_event_time (event_type, created_at),
    KEY idx_activity_user_time (user_id, created_at),
    KEY idx_activity_ip_time (ip_address, created_at),
    KEY idx_activity_username_time (username_typed, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE security_flags (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pattern_type VARCHAR(40) NOT NULL,
    target VARCHAR(255) NOT NULL,
    severity ENUM('LOW', 'MED', 'HIGH') NOT NULL,
    details VARCHAR(1000) NOT NULL,
    flag_date DATE NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_security_flag_daily (pattern_type, target, flag_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE books (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    isbn VARCHAR(20) NULL,
    title VARCHAR(200) NOT NULL,
    author VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    total_copies SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    available_copies SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_books_isbn (isbn),
    KEY idx_books_catalog (is_active, title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE equipment (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    asset_tag VARCHAR(40) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    total_units SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    available_units SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_equipment_asset_tag (asset_tag),
    KEY idx_equipment_catalog (is_active, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE borrowing_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    resource_type ENUM('book', 'equipment') NOT NULL,
    resource_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'borrowed', 'returned', 'overdue')
        NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    due_at DATETIME NULL,
    returned_at DATETIME NULL,
    admin_note VARCHAR(500) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    KEY idx_borrow_user (user_id, requested_at),
    KEY idx_borrow_status (status, due_at),
    CONSTRAINT fk_borrow_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
