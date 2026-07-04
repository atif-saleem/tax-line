CREATE DATABASE IF NOT EXISTS tax_line
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE tax_line;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS data;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS companies_users;
DROP TABLE IF EXISTS companies;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    username VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL,
    cnic VARCHAR(20) NOT NULL,
    ntn VARCHAR(20) NOT NULL,
    mobile VARCHAR(20) DEFAULT NULL,
    email VARCHAR(100) NOT NULL,
    address TEXT DEFAULT NULL,
    reference VARCHAR(255) DEFAULT NULL,
    pin VARCHAR(255) DEFAULT NULL,
    register_date VARCHAR(30) NOT NULL,
    last_update VARCHAR(30) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_cnic (cnic),
    UNIQUE KEY uq_users_ntn (ntn),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_register_date (register_date),
    KEY idx_users_last_update (last_update)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_name VARCHAR(255) NOT NULL,
    ntn VARCHAR(20) NOT NULL,
    registration_number VARCHAR(50) DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_companies_ntn (ntn),
    KEY idx_companies_company_name (company_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_companies_users_user_company (user_id, company_id),
    KEY idx_companies_users_user_id (user_id),
    KEY idx_companies_users_company_id (company_id),
    CONSTRAINT fk_companies_users_user
        FOREIGN KEY (user_id)
        REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_companies_users_company
        FOREIGN KEY (company_id)
        REFERENCES companies (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    department_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_departments_user_id (user_id),
    CONSTRAINT fk_departments_user
        FOREIGN KEY (user_id)
        REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE data (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    upload_date VARCHAR(30) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_data_user_id (user_id),
    KEY idx_data_upload_date (upload_date),
    CONSTRAINT fk_data_user
        FOREIGN KEY (user_id)
        REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO companies (company_name, ntn, registration_number) VALUES
    ('Income Tax', 'TL-DEPT-001', 'TL-REG-001'),
    ('Sales Tax', 'TL-DEPT-002', 'TL-REG-002'),
    ('PRA', 'TL-DEPT-003', 'TL-REG-003'),
    ('SECP', 'TL-DEPT-004', 'TL-REG-004'),
    ('LCCI', 'TL-DEPT-005', 'TL-REG-005'),
    ('Trade Mark', 'TL-DEPT-006', 'TL-REG-006'),
    ('Firm Registration (AOP)', 'TL-DEPT-007', 'TL-REG-007');
