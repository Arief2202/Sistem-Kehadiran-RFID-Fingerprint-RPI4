CREATE DATABASE IF NOT EXISTS db_mixing_access CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_mixing_access;

-- 1. Tabel Employee
CREATE TABLE employees (
    id_employee INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nip VARCHAR(30) NOT NULL UNIQUE,
    nik VARCHAR(30) NOT NULL UNIQUE,
    foto_karyawan VARCHAR(255) DEFAULT NULL,
    nama_karyawan VARCHAR(100) NOT NULL,
    divisi_karyawan VARCHAR(80) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabel Finger (One-to-One dengan employees, maksimal 200 slot)
CREATE TABLE fingers (
    id_finger INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_employee INT UNSIGNED NOT NULL UNIQUE,
    sensor_finger_id SMALLINT UNSIGNED NOT NULL UNIQUE,
    sensor_finger_data MEDIUMBLOB DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_finger_employee FOREIGN KEY (id_employee)
        REFERENCES employees(id_employee) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 3. Tabel RFID (One-to-One dengan employees)
CREATE TABLE rfids (
    id_rfid INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_employee INT UNSIGNED NOT NULL UNIQUE,
    sensor_rfid_nuid VARCHAR(32) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rfid_employee FOREIGN KEY (id_employee)
        REFERENCES employees(id_employee) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 4. Tabel Log Keluar/Masuk
CREATE TABLE logs (
    id_log BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_employee INT UNSIGNED NOT NULL,
    in_method ENUM('rfid', 'finger') NOT NULL,
    in_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_in_time (in_time),
    CONSTRAINT fk_log_employee FOREIGN KEY (id_employee)
        REFERENCES employees(id_employee) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Akun Admin Default (NIP: ADMIN001 | NIK: 0000000000000001 | Password: 1-8 -> "12345678")
INSERT INTO employees (nip, nik, nama_karyawan, divisi_karyawan, role, password)
VALUES (
    'admin',
    '0',
    'Administrator Mixing Room',
    'Engineering & Automation',
    'admin',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
);
-- Catatan: jika hash di atas berbeda, jalankan 1x script PHP password_hash('12345678', PASSWORD_DEFAULT) atau gunakan auto-seed di config/database.php di bawah.
