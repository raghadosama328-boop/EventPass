CREATE DATABASE IF NOT EXISTS eventpass
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE eventpass;

-- 1. Users Table
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Events Table
CREATE TABLE IF NOT EXISTS events (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    category VARCHAR(80) NOT NULL,
    event_date DATE NOT NULL,
    location VARCHAR(150) NOT NULL,
    seats INT NOT NULL CHECK (seats > 0),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_date (event_date)
) ENGINE=InnoDB;

-- 3. Registrations Table
CREATE TABLE IF NOT EXISTS registrations (
    registration_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    event_id INT NOT NULL,
    pass_code VARCHAR(30) NOT NULL UNIQUE,
    status ENUM('active','attended','cancelled')
        NOT NULL DEFAULT 'active',
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_reg_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_reg_event
        FOREIGN KEY (event_id)
        REFERENCES events(event_id)
        ON DELETE CASCADE,

    UNIQUE KEY unique_user_event (user_id, event_id),
    INDEX idx_reg_event_status (event_id, status)
) ENGINE=InnoDB;

-- 4. Demo Admin Account
-- Email: admin@eventpass.com
-- Password: password

INSERT INTO users
(name, email, password, role, status)
VALUES
(
    'EventPass Admin',
    'admin@eventpass.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.',
    'admin',
    'active'
)
ON DUPLICATE KEY UPDATE email = email;

-- 5. Sample Events (Avoid Duplicate Events)

INSERT INTO events
(title, description, category, event_date, location, seats)
SELECT
'Web Development Workshop',
'A practical introduction to modern web development.',
'Workshop',
DATE_ADD(CURDATE(), INTERVAL 10 DAY),
'Yanbu Industrial College',
30
WHERE NOT EXISTS (
    SELECT 1 FROM events
    WHERE title = 'Web Development Workshop'
);

INSERT INTO events
(title, description, category, event_date, location, seats)
SELECT
'Career Fair',
'Meet employers and explore career opportunities.',
'Career',
DATE_ADD(CURDATE(), INTERVAL 20 DAY),
'Main Hall',
50
WHERE NOT EXISTS (
    SELECT 1 FROM events
    WHERE title = 'Career Fair'
);

INSERT INTO events
(title, description, category, event_date, location, seats)
SELECT
'Hackathon',
'A team coding challenge for students.',
'Technology',
DATE_ADD(CURDATE(), INTERVAL 30 DAY),
'Computer Lab',
20
WHERE NOT EXISTS (
    SELECT 1 FROM events
    WHERE title = 'Hackathon'
);
