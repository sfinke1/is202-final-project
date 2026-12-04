-- =====================================================================
-- seed.sql: demo data for music_csr. Import AFTER schema.sql.
-- Lesson and payment dates are relative to the day you import
-- (CURDATE() ± N days), so the demo always has past and upcoming lessons.
-- =====================================================================
USE music_csr;

INSERT INTO instrument (id, name) VALUES
    (1, 'Piano'),
    (2, 'Guitar'),
    (3, 'Violin'),
    (4, 'Drums');

INSERT INTO instructor (id, name, email, hourly_rate) VALUES
    (1, 'Maria Lopez',  'maria@example.com', 45.00),
    (2, 'James Carter', 'james@example.com', 40.00),
    (3, 'Aiko Tanaka',  'aiko@example.com',  50.00);

-- Junction table rows: Maria teaches 2 instruments, James teaches 2,
-- Aiko teaches 1. Piano has 2 teachers (Maria and Aiko).
INSERT INTO instructor_instrument (instructor_id, instrument_id) VALUES
    (1, 1),  -- Maria: Piano
    (1, 3),  -- Maria: Violin
    (2, 2),  -- James: Guitar
    (2, 4),  -- James: Drums
    (3, 1);  -- Aiko:  Piano

INSERT INTO customer (id, name, phone, email) VALUES
    (1, 'Emma Wilson',  '555-0101', 'emma@example.com'),
    (2, 'Liam Brown',   '555-0102', 'liam@example.com'),
    (3, 'Olivia Davis', '555-0103', 'olivia@example.com'),
    (4, 'Noah Miller',  '555-0104', 'noah@example.com'),
    (5, 'Ava Garcia',   '555-0105', 'ava@example.com');

-- The sample files these rows point to ship in the uploads/ folder.
INSERT INTO teaching_material (id, title, instrument_id, skill_level, file_path, uploaded_at) VALUES
    (1, 'Piano Basics: Middle C Position', 1, 'beginner',     'uploads/sample_piano_basics.pdf',   CURDATE() - INTERVAL 30 DAY),
    (2, 'Open Chord Chart',                2, 'beginner',     'uploads/sample_guitar_chords.png',  CURDATE() - INTERVAL 28 DAY),
    (3, 'Violin Scales in D and A',        3, 'intermediate', 'uploads/sample_violin_scales.pdf',  CURDATE() - INTERVAL 25 DAY),
    (4, 'Drum Rudiments Workout',          4, 'advanced',     'uploads/sample_drum_rudiments.pdf', CURDATE() - INTERVAL 20 DAY);

-- 17 lessons: completed and cancelled ones in the past 3 weeks, one from
-- yesterday still marked 'scheduled' (so staff can demo "Complete"),
-- and upcoming ones over the next 2 weeks.
INSERT INTO lesson (id, customer_id, instructor_id, instrument_id, material_id, start_time, duration_min, price, status) VALUES
    ( 1, 1, 1, 1, 1,    TIMESTAMP(CURDATE() - INTERVAL 21 DAY, '15:00:00'), 60, 60.00, 'completed'),
    ( 2, 2, 2, 2, 2,    TIMESTAMP(CURDATE() - INTERVAL 20 DAY, '16:00:00'), 45, 45.00, 'completed'),
    ( 3, 3, 1, 3, 3,    TIMESTAMP(CURDATE() - INTERVAL 18 DAY, '17:00:00'), 60, 60.00, 'completed'),
    ( 4, 4, 2, 4, NULL, TIMESTAMP(CURDATE() - INTERVAL 14 DAY, '15:30:00'), 30, 30.00, 'completed'),
    ( 5, 5, 3, 1, 1,    TIMESTAMP(CURDATE() - INTERVAL 14 DAY, '16:00:00'), 60, 65.00, 'completed'),
    ( 6, 1, 1, 1, NULL, TIMESTAMP(CURDATE() - INTERVAL 14 DAY, '15:00:00'), 60, 60.00, 'completed'),
    ( 7, 2, 2, 2, NULL, TIMESTAMP(CURDATE() - INTERVAL 13 DAY, '16:00:00'), 45, 45.00, 'cancelled'),
    ( 8, 3, 1, 3, NULL, TIMESTAMP(CURDATE() - INTERVAL 11 DAY, '17:00:00'), 60, 60.00, 'completed'),
    ( 9, 5, 3, 1, NULL, TIMESTAMP(CURDATE() - INTERVAL  7 DAY, '16:00:00'), 60, 65.00, 'completed'),
    (10, 4, 2, 4, NULL, TIMESTAMP(CURDATE() - INTERVAL  7 DAY, '15:30:00'), 30, 30.00, 'completed'),
    (11, 1, 1, 1, NULL, TIMESTAMP(CURDATE() - INTERVAL  1 DAY, '15:00:00'), 60, 60.00, 'scheduled'),
    (12, 2, 2, 2, 2,    TIMESTAMP(CURDATE() + INTERVAL  2 DAY, '16:00:00'), 45, 45.00, 'scheduled'),
    (13, 3, 1, 3, 3,    TIMESTAMP(CURDATE() + INTERVAL  4 DAY, '17:00:00'), 60, 60.00, 'scheduled'),
    (14, 5, 3, 1, NULL, TIMESTAMP(CURDATE() + INTERVAL  7 DAY, '16:00:00'), 60, 65.00, 'scheduled'),
    (15, 1, 1, 1, 1,    TIMESTAMP(CURDATE() + INTERVAL  7 DAY, '15:00:00'), 60, 60.00, 'scheduled'),
    (16, 4, 2, 4, 4,    TIMESTAMP(CURDATE() + INTERVAL  9 DAY, '15:30:00'), 30, 30.00, 'cancelled'),
    (17, 2, 2, 2, NULL, TIMESTAMP(CURDATE() + INTERVAL 14 DAY, '16:00:00'), 45, 45.00, 'scheduled');

-- Payments. Resulting balances (completed lessons - payments):
--   Emma $120 - $60  = $60 due      Liam  $45 - $45   = $0
--   Olivia $120 - $100 = $20 due    Noah  $60 - $0    = $60 due
--   Ava  $130 - $150 = $20 credit
INSERT INTO payment (customer_id, amount, paid_at) VALUES
    (1,  60.00, TIMESTAMP(CURDATE() - INTERVAL 21 DAY, '16:05:00')),
    (2,  45.00, TIMESTAMP(CURDATE() - INTERVAL 20 DAY, '16:50:00')),
    (5, 150.00, TIMESTAMP(CURDATE() - INTERVAL 14 DAY, '17:10:00')),
    (3, 100.00, TIMESTAMP(CURDATE() - INTERVAL 10 DAY, '09:30:00'));

-- Demo logins. Every password is "password123".
-- These are real bcrypt hashes ($2y$ format), so PHP's password_verify()
-- accepts them. setup.php can regenerate them if you ever need to.
INSERT INTO user_account (id, username, password_hash, role, customer_id, instructor_id) VALUES
    (1, 'staff',  '$2y$10$bmq9gQUFJyuIXJ96e5Bj4OtZI74erstgF7yiSVqbGcKX8z/3aEWva', 'staff',      NULL, NULL),
    (2, 'maria',  '$2y$10$pz/kZaz/DL3kZggqLHq4s.vaRawAd4YvQylhPbBn2l4//1BDsdDaW', 'instructor', NULL, 1),
    (3, 'james',  '$2y$10$mH4HnPV2iiDfCCpNshC24ueHI75Xv1wAYGfaZgfRPRZSJYEEAe6dm', 'instructor', NULL, 2),
    (4, 'aiko',   '$2y$10$.1cjkB7lNWm84plM7wbIXeI9bVcJuDusH7uUlCllwVw9mIbrtgAzC', 'instructor', NULL, 3),
    (5, 'emma',   '$2y$10$zyO0AHcK8ulqVaCUv8OiAeF36EgfYN2ZHDa3KNeR2WAfOm018Ln0m', 'customer',   1,    NULL),
    (6, 'liam',   '$2y$10$V33sYZ959ixEBcM8kEmaoOiIyvPQ4GRkPfX0y5V5fCY/Ptxe6S4PK', 'customer',   2,    NULL),
    (7, 'olivia', '$2y$10$oCRffLRDmWfpBl1og720eOGcimld4Jjc15DXFzBhBjqXrYfZKBHEe', 'customer',   3,    NULL),
    (8, 'noah',   '$2y$10$3C88EQI5p7idpRtyDIi.s.9fjaBgFj79V7ohdU9Duvh81lUBOd4Ba', 'customer',   4,    NULL),
    (9, 'ava',    '$2y$10$.vy0XUCHtxSfPByugaoY1.gYiz.A0szjXdkJ/gv1d1Wze5F61BrnS', 'customer',   5,    NULL);
