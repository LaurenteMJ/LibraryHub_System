-- Add the date field needed to satisfy the approved LibraryHub project fields.
-- Existing rows are preserved and remain incomplete until their profile is updated.
ALTER TABLE users ADD COLUMN enrollment_date DATE NULL AFTER course_program;
