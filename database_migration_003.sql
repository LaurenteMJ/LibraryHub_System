-- One-time migration to allow an email address to be shared by multiple accounts.
-- Back up libraryhub_db before running.

ALTER TABLE users
    DROP INDEX email,
    ADD INDEX idx_users_email (email);
