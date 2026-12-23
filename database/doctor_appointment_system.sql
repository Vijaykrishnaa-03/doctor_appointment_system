-- =====================================================================
-- Doctor Appointment Management System
-- File: database/doctor_appointment_system.sql
-- Works with MySQL 5.7 (InnoDB). Import into an EXISTING database.
-- WARNING: this file drops and recreates the project tables.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS prescription_medicines;
DROP TABLE IF EXISTS prescriptions;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS doctor_unavailability;
DROP TABLE IF EXISTS doctor_availability;
DROP TABLE IF EXISTS patient_security_questions;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS doctors;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mobile                VARCHAR(15)  NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    role                  ENUM('admin','doctor','patient') NOT NULL,
    is_active             TINYINT(1)   NOT NULL DEFAULT 1,
    login_attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    login_locked_until    DATETIME     NULL DEFAULT NULL,
    recovery_attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    recovery_locked_until DATETIME     NULL DEFAULT NULL,
    created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_mobile (mobile),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(50)  NOT NULL,
    description TEXT         NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departments_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doctors (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    department_id    INT UNSIGNED NOT NULL,
    full_name        VARCHAR(100) NOT NULL,
    email            VARCHAR(120) NULL DEFAULT NULL,
    gender           ENUM('Male','Female','Other') NOT NULL,
    qualification    VARCHAR(150) NOT NULL,
    specialization   VARCHAR(150) NOT NULL,
    experience_years TINYINT UNSIGNED NOT NULL DEFAULT 0,
    consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    address          VARCHAR(255) NULL DEFAULT NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctors_user (user_id),
    KEY idx_doctors_department (department_id),
    KEY idx_doctors_name (full_name),
    CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_doctors_department FOREIGN KEY (department_id) REFERENCES departments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE patients (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(120) NULL DEFAULT NULL,
    gender        ENUM('Male','Female','Other') NOT NULL,
    date_of_birth DATE         NOT NULL,
    address       VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_patients_user (user_id),
    KEY idx_patients_name (full_name),
    CONSTRAINT fk_patients_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE patient_security_questions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id    INT UNSIGNED NOT NULL,
    question_no   TINYINT UNSIGNED NOT NULL,
    question_text VARCHAR(150) NOT NULL,
    answer_hash   VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_psq_patient_no (patient_id, question_no),
    CONSTRAINT fk_psq_patient FOREIGN KEY (patient_id) REFERENCES patients (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doctor_availability (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id    INT UNSIGNED NOT NULL,
    day_of_week  TINYINT UNSIGNED NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    slot_minutes TINYINT UNSIGNED NOT NULL DEFAULT 30,
    PRIMARY KEY (id),
    UNIQUE KEY uq_avail_doctor_day (doctor_id, day_of_week),
    CONSTRAINT fk_avail_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doctor_unavailability (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id        INT UNSIGNED NOT NULL,
    unavailable_date DATE NOT NULL,
    reason           VARCHAR(150) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_unavail_doctor_date (doctor_id, unavailable_date),
    CONSTRAINT fk_unavail_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id         INT UNSIGNED NOT NULL,
    patient_id        INT UNSIGNED NOT NULL,
    appointment_date  DATE NOT NULL,
    appointment_time  TIME NOT NULL,
    reason            VARCHAR(500) NOT NULL,
    status            ENUM('Pending','Approved','Rejected','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    active_flag       TINYINT(1) NULL DEFAULT 1,
    status_note       VARCHAR(255) NULL DEFAULT NULL,
    reschedule_count  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_appt_slot (doctor_id, appointment_date, appointment_time, active_flag),
    KEY idx_appt_patient_date (patient_id, appointment_date),
    KEY idx_appt_doctor_status (doctor_id, status),
    KEY idx_appt_status (status),
    KEY idx_appt_date (appointment_date),
    CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (id),
    CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prescriptions (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id    INT UNSIGNED NOT NULL,
    doctor_id         INT UNSIGNED NOT NULL,
    patient_id        INT UNSIGNED NOT NULL,
    diagnosis         TEXT NOT NULL,
    prescription_date DATE NOT NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_presc_appointment (appointment_id),
    KEY idx_presc_doctor (doctor_id),
    KEY idx_presc_patient (patient_id),
    CONSTRAINT fk_presc_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id),
    CONSTRAINT fk_presc_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (id),
    CONSTRAINT fk_presc_patient FOREIGN KEY (patient_id) REFERENCES patients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prescription_medicines (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    prescription_id INT UNSIGNED NOT NULL,
    medicine_name   VARCHAR(150) NOT NULL,
    dosage          VARCHAR(100) NOT NULL,
    frequency       VARCHAR(100) NOT NULL,
    duration        VARCHAR(100) NOT NULL,
    instructions    VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_pm_prescription (prescription_id),
    CONSTRAINT fk_pm_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    message    VARCHAR(255) NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_user_read (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- DATA: the three fixed departments
INSERT INTO departments (id, name, description) VALUES
(1, 'Cardiology',
    'Diagnosis and treatment of heart and blood vessel conditions, including blood pressure problems, chest pain and heart rhythm disorders.'),
(2, 'Pulmonology',
    'Care for lung and breathing conditions such as asthma, chronic cough, respiratory infections and sleep-related breathing problems.'),
(3, 'Urology',
    'Treatment of kidney, bladder and urinary tract conditions, including stones, infections and prostate-related problems.');

-- SAMPLE DATA (fictional). All sample accounts use password: Sample@123
-- No admin account is inserted here. It is created by setup_admin.php.
INSERT INTO users (id, mobile, password_hash, role, is_active) VALUES
(1, '9000000001', '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK', 'doctor',  1),
(2, '9000000002', '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK', 'doctor',  1),
(3, '9000000003', '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK', 'doctor',  1),
(4, '9000000011', '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK', 'patient', 1),
(5, '9000000012', '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK', 'patient', 1);

INSERT INTO doctors
(id, user_id, department_id, full_name, email, gender, qualification, specialization, experience_years, consultation_fee, address) VALUES
(1, 1, 1, 'Dr. Arun Sample',  'arun.sample@example.com',  'Male',   'MBBS, MD (Medicine), DM (Cardiology)', 'Interventional Cardiology', 12, 600.00, 'Sample Street 1, Sample City'),
(2, 2, 2, 'Dr. Meena Demo',   'meena.demo@example.com',   'Female', 'MBBS, MD (Pulmonary Medicine)',        'Asthma and Allergy',        8,  500.00, 'Sample Street 2, Sample City'),
(3, 3, 3, 'Dr. Ravi Example', 'ravi.example@example.com', 'Male',   'MBBS, MS, MCh (Urology)',              'Kidney Stone Treatment',    15, 700.00, 'Sample Street 3, Sample City');

INSERT INTO patients (id, user_id, full_name, email, gender, date_of_birth, address) VALUES
(1, 4, 'Anitha Test',  'anitha.test@example.com', 'Female', '1995-04-12', 'Test Nagar 10, Sample City'),
(2, 5, 'Karthik Demo', NULL,                      'Male',   '1988-09-30', 'Demo Colony 5, Sample City');

-- Sample security answers (stored lowercase, hashed):
--   Anitha : 1) first pet = bruno    2) first school = greenfield school
--   Karthik: 1) mother's maiden name = rose    2) childhood place = ooty
INSERT INTO patient_security_questions (patient_id, question_no, question_text, answer_hash) VALUES
(1, 1, 'What was your first pet''s name?',             '$2y$10$8e4sOk4kGllcxodG3ZEi7eOzTEP8ookirOo0kz.71YzfXpUcYlfVG'),
(1, 2, 'What was the name of your first school?',      '$2y$10$uyPPYX2SzFlY1gPWgTY/b.pk.3aPgtEcP0WM8ku63l5LcEdgcK7Ce'),
(2, 1, 'What is your mother''s maiden name?',          '$2y$10$H53mD20Gt39p9W/gS9tx6e4loYqFnFg5VR8eKvHhCqQ4.v.HrMuwu'),
(2, 2, 'What is your favourite childhood place?',      '$2y$10$0zptrclsVX6Jer5T5JZ5d.Q.SHkd7edUW37ErIIhv5JJ0crBS6d1a');

INSERT INTO doctor_availability (doctor_id, day_of_week, start_time, end_time, slot_minutes)
SELECT 1, d.n, '09:00:00', '13:00:00', 30
FROM (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6) d;

INSERT INTO doctor_availability (doctor_id, day_of_week, start_time, end_time, slot_minutes)
SELECT 2, d.n, '10:00:00', '14:00:00', 20
FROM (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5) d;

INSERT INTO doctor_availability (doctor_id, day_of_week, start_time, end_time, slot_minutes)
SELECT 3, d.n, '09:30:00', '12:30:00', 15
FROM (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6) d;

SET @next_mon = DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY);
SET @last_mon = DATE_SUB(CURDATE(), INTERVAL (WEEKDAY(CURDATE()) + 7) DAY);

INSERT INTO doctor_unavailability (doctor_id, unavailable_date, reason) VALUES
(1, DATE_ADD(@next_mon, INTERVAL 7 DAY), 'Medical conference (sample)');

INSERT INTO appointments
(id, doctor_id, patient_id, appointment_date, appointment_time, reason, status, active_flag, status_note) VALUES
(1, 1, 1, @last_mon, '10:00:00', 'Regular blood pressure check',  'Completed', 1,    NULL),
(2, 1, 2, @next_mon, '10:30:00', 'Chest discomfort while walking', 'Pending',   1,    NULL),
(3, 2, 1, @next_mon, '11:00:00', 'Persistent cough for two weeks', 'Approved',  1,    NULL),
(4, 1, 1, @next_mon, '11:00:00', 'Follow-up visit',                'Cancelled', NULL, 'Cancelled by patient');

INSERT INTO prescriptions (id, appointment_id, doctor_id, patient_id, diagnosis, prescription_date) VALUES
(1, 1, 1, 1, 'Mild hypertension (sample record)', @last_mon);

INSERT INTO prescription_medicines
(prescription_id, medicine_name, dosage, frequency, duration, instructions) VALUES
(1, 'Sample Tablet A', '5 mg',  'Once daily, morning', '30 days', 'Take after breakfast'),
(1, 'Sample Tablet B', '75 mg', 'Once daily, night',   '30 days', 'Take after dinner');

INSERT INTO notifications (user_id, message, is_read) VALUES
(1, 'New appointment request from Karthik Demo.', 0),
(4, 'Your prescription has been added by Dr. Arun Sample.', 0),
(4, 'Your appointment with Dr. Meena Demo has been approved.', 0);
