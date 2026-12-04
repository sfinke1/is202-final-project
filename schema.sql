-- =====================================================================
-- schema.sql: Music Lesson CSR demo
-- Creates the music_csr database and all tables (InnoDB + foreign keys).
-- WARNING: drops any existing music_csr database first, so re-importing
-- gives you a clean start.
-- =====================================================================

DROP DATABASE IF EXISTS music_csr;
CREATE DATABASE music_csr CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE music_csr;

-- ---------------------------------------------------------------------
-- Lookup / people tables
-- ---------------------------------------------------------------------
CREATE TABLE instrument (
    id   INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE customer (
    id    INT AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(100) NOT NULL,
    phone VARCHAR(30),
    email VARCHAR(120)
) ENGINE=InnoDB;

CREATE TABLE instructor (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)  NOT NULL,
    email       VARCHAR(120),
    hourly_rate DECIMAL(8,2)  NOT NULL CHECK (hourly_rate >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- JUNCTION TABLE (many-to-many)
-- One instructor can teach many instruments, and one instrument can be
-- taught by many instructors. Each row is one (instructor, instrument)
-- pair. The composite primary key stops the same pair being added twice.
-- ---------------------------------------------------------------------
CREATE TABLE instructor_instrument (
    instructor_id INT NOT NULL,
    instrument_id INT NOT NULL,
    PRIMARY KEY (instructor_id, instrument_id),
    CONSTRAINT fk_ii_instructor FOREIGN KEY (instructor_id) REFERENCES instructor(id),
    CONSTRAINT fk_ii_instrument FOREIGN KEY (instrument_id) REFERENCES instrument(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Uploaded files live on disk in uploads/; MySQL only stores the path.
CREATE TABLE teaching_material (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(150) NOT NULL,
    instrument_id INT NOT NULL,
    skill_level   ENUM('beginner','intermediate','advanced') NOT NULL,
    file_path     VARCHAR(255) NOT NULL,
    uploaded_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_material_instrument FOREIGN KEY (instrument_id) REFERENCES instrument(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Lessons
-- price is the amount charged for this lesson. A customer's balance is
-- NOT stored anywhere; it is calculated from completed lessons minus
-- payments (see portal.php).
-- ---------------------------------------------------------------------
CREATE TABLE lesson (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    customer_id   INT NOT NULL,
    instructor_id INT NOT NULL,
    instrument_id INT NOT NULL,
    material_id   INT NULL,
    start_time    DATETIME NOT NULL,
    duration_min  INT NOT NULL CHECK (duration_min BETWEEN 15 AND 240),
    price         DECIMAL(8,2) NOT NULL CHECK (price >= 0),
    status        ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    CONSTRAINT fk_lesson_customer   FOREIGN KEY (customer_id)   REFERENCES customer(id),
    CONSTRAINT fk_lesson_instructor FOREIGN KEY (instructor_id) REFERENCES instructor(id),
    CONSTRAINT fk_lesson_instrument FOREIGN KEY (instrument_id) REFERENCES instrument(id),
    CONSTRAINT fk_lesson_material   FOREIGN KEY (material_id)   REFERENCES teaching_material(id) ON DELETE SET NULL,
    -- Extra safety net: the (instructor, instrument) pair must exist in the
    -- junction table, so the database itself refuses a lesson with a
    -- teacher who doesn't teach that instrument.
    CONSTRAINT fk_lesson_teaches FOREIGN KEY (instructor_id, instrument_id)
        REFERENCES instructor_instrument(instructor_id, instrument_id),
    INDEX idx_lesson_instructor_time (instructor_id, start_time),
    INDEX idx_lesson_customer (customer_id, status)
) ENGINE=InnoDB;

CREATE TABLE payment (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    amount      DECIMAL(8,2) NOT NULL CHECK (amount > 0),
    paid_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payment_customer FOREIGN KEY (customer_id) REFERENCES customer(id),
    INDEX idx_payment_customer (customer_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Logins. password_hash holds a bcrypt hash from PHP's password_hash(),
-- never the plain password. A customer login links to a customer row,
-- an instructor login to an instructor row, and staff link to neither.
-- ---------------------------------------------------------------------
CREATE TABLE user_account (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('staff','instructor','customer') NOT NULL,
    customer_id   INT NULL,
    instructor_id INT NULL,
    CONSTRAINT fk_user_customer   FOREIGN KEY (customer_id)   REFERENCES customer(id),
    CONSTRAINT fk_user_instructor FOREIGN KEY (instructor_id) REFERENCES instructor(id),
    CONSTRAINT chk_user_role_link CHECK (
        (role = 'staff'      AND customer_id IS NULL     AND instructor_id IS NULL) OR
        (role = 'customer'   AND customer_id IS NOT NULL AND instructor_id IS NULL) OR
        (role = 'instructor' AND customer_id IS NULL     AND instructor_id IS NOT NULL)
    )
) ENGINE=InnoDB;
