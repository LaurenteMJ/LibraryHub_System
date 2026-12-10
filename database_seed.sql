-- Fictional demo catalog records. Safe to run repeatedly because identifiers are unique.
INSERT IGNORE INTO books
    (isbn, title, author, category, total_copies, available_copies)
VALUES
    ('DEMO-BK-001', 'Introduction to Research Methods', 'LibraryHub Sample Author', 'Research', 3, 3),
    ('DEMO-BK-002', 'Foundations of Information Systems', 'LibraryHub Sample Author', 'Information Technology', 2, 2),
    ('DEMO-BK-003', 'Practical Study Skills', 'LibraryHub Sample Author', 'Reference', 4, 4);

INSERT IGNORE INTO equipment
    (asset_tag, name, description, total_units, available_units)
VALUES
    ('DEMO-EQ-001', 'Laptop', 'Sample laptop for student research use.', 2, 2),
    ('DEMO-EQ-002', 'Projector', 'Sample projector for approved library use.', 1, 1);
