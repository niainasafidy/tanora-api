CREATE DATABASE IF NOT EXISTS tanora_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE tanora_db;


CREATE TABLE IF NOT EXISTS admins (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  email       VARCHAR(191) NOT NULL UNIQUE,
  password    VARCHAR(255) NOT NULL,       
  name        VARCHAR(100) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO admins (email, password, name) VALUES (
  'tanorachangemakersassoc@gmail.com',
  '@dm1NL0g1n',
  'Admin Tanora'
)
ON DUPLICATE KEY UPDATE
password = VALUES(password),
name = VALUES(name);

CREATE TABLE IF NOT EXISTS volunteers (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  first_name    VARCHAR(100) NOT NULL,
  last_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(255) NOT NULL,
  start_date    DATE NOT NULL,
  program       VARCHAR(100) NOT NULL,
  status        ENUM('pending','confirmed','cancelled') DEFAULT 'confirmed',
  notes         TEXT,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS albums (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  title       VARCHAR(150) NOT NULL,
  description TEXT,
  cover_photo INT,                          
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS photos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  album_id    INT,
  filename    VARCHAR(255) NOT NULL,       
  original_name VARCHAR(255),             
  caption     VARCHAR(255),
  url         VARCHAR(500) NOT NULL,        
  width       INT,
  height      INT,
  size_bytes  INT,
  uploaded_by INT,                          
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (album_id)    REFERENCES albums(id)  ON DELETE SET NULL,
  FOREIGN KEY (uploaded_by) REFERENCES admins(id)  ON DELETE SET NULL
);

ALTER TABLE albums ADD FOREIGN KEY (cover_photo) REFERENCES photos(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS volunteer_slots (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  slot_date   DATE NOT NULL UNIQUE,
  program     VARCHAR(100) NOT NULL,
  total_spots INT NOT NULL DEFAULT 10,
  booked      INT NOT NULL DEFAULT 0,
  active      TINYINT(1) DEFAULT 1
);

INSERT INTO volunteer_slots (slot_date, program, total_spots) VALUES
  -- ('2026-04-22', 'French',3);

ALTER TABLE volunteers 
ADD COLUMN whatsapp VARCHAR(20) AFTER email;
