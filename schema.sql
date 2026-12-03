CREATE DATABASE IF NOT EXISTS courtside CHARACTER SET utf8mb4;
USE courtside;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('player','manager') NOT NULL DEFAULT 'player',
  avatar VARCHAR(255) NULL,
  phone VARCHAR(30) NULL,
  preferred_sports VARCHAR(255) NOT NULL DEFAULT '',
  skill_level ENUM('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE venues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  manager_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  location VARCHAR(200) NOT NULL,
  description TEXT NULL,
  photo VARCHAR(255) NULL,
  FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE courts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  venue_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  sport VARCHAR(40) NOT NULL DEFAULT 'Pickleball',
  price_per_hour DECIMAL(10,2) NOT NULL DEFAULT 0,
  open_hour TINYINT NOT NULL DEFAULT 6,
  close_hour TINYINT NOT NULL DEFAULT 22,
  photo VARCHAR(255) NULL,
  FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE
);

-- active stays 1 for confirmed bookings and is set to NULL on cancel so cancelled slots can be re-booked
CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NOT NULL,
  user_id INT NULL,
  guest_name VARCHAR(100) NULL,
  court_id INT NOT NULL,
  booking_date DATE NOT NULL,
  hour TINYINT NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  active TINYINT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_slot (court_id, booking_date, hour, active),
  INDEX (ref),
  INDEX (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (court_id) REFERENCES courts(id)
);

CREATE TABLE blocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  court_id INT NOT NULL,
  block_date DATE NOT NULL,
  start_hour TINYINT NOT NULL,
  end_hour TINYINT NOT NULL,
  reason VARCHAR(150) NULL,
  FOREIGN KEY (court_id) REFERENCES courts(id) ON DELETE CASCADE
);

CREATE TABLE open_plays (
  id INT AUTO_INCREMENT PRIMARY KEY,
  court_id INT NOT NULL,
  title VARCHAR(150) NOT NULL,
  sport VARCHAR(40) NOT NULL,
  skill_level VARCHAR(30) NOT NULL DEFAULT 'All levels',
  play_date DATE NOT NULL,
  start_hour TINYINT NOT NULL,
  end_hour TINYINT NOT NULL,
  max_slots INT NOT NULL,
  price_per_slot DECIMAL(10,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  FOREIGN KEY (court_id) REFERENCES courts(id)
);

CREATE TABLE open_play_regs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NOT NULL,
  open_play_id INT NOT NULL,
  user_id INT NOT NULL,
  slots INT NOT NULL DEFAULT 1,
  amount DECIMAL(10,2) NOT NULL,
  status ENUM('joined','cancelled') NOT NULL DEFAULT 'joined',
  active TINYINT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_reg (open_play_id, user_id, active),
  INDEX (ref),
  FOREIGN KEY (open_play_id) REFERENCES open_plays(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Seed data (password for all demo accounts is "password")
INSERT INTO users (id, name, email, password_hash, role, preferred_sports, skill_level) VALUES
  (1, 'Maria Manager', 'manager@demo.test', '$2y$12$t28fsu/hN2mPrBO4GmFGIOCA8mWOzzk/bCBZMeLOlk7P/ENBtYOQi', 'manager', '', 'Advanced'),
  (2, 'Paolo Player', 'player@demo.test', '$2y$12$n8OKPuq0hCWAJQrNcm0qeOLPu4izFz2GV5ivVb/gwvaH8ypA6BmC.', 'player', 'Pickleball', 'Intermediate'),
  (3, 'Ben Reyes', 'ben@demo.test', '$2y$12$3rSoR0nXU.PSSHcySoMKMO.q7VEJE/9HWwesklR1ZFTb5gC8UutyW', 'player', 'Pickleball', 'Beginner');

INSERT INTO venues (id, manager_id, name, location, description) VALUES
  (1, 1, 'Imus Pickle Hub', 'Imus, Cavite', 'Indoor courts with parking and showers.'),
  (2, 1, 'Bacoor Pickle Yard', 'Bacoor, Cavite', 'Covered outdoor courts near SM Bacoor.');

INSERT INTO courts (id, venue_id, name, sport, price_per_hour, open_hour, close_hour) VALUES
  (1, 1, 'Pickleball Court A', 'Pickleball', 300, 6, 22),
  (2, 1, 'Pickleball Court 1', 'Pickleball', 400, 7, 22),
  (3, 2, 'Pickleball Court 3', 'Pickleball', 350, 8, 23);

INSERT INTO open_plays (id, court_id, title, sport, skill_level, play_date, start_hour, end_hour, max_slots, price_per_slot, notes) VALUES
  (1, 2, 'Pickleball Social Night', 'Pickleball', 'All levels', CURDATE() + INTERVAL 1 DAY, 18, 20, 8, 150, 'Bring your own paddle. Balls provided.');

INSERT INTO open_play_regs (ref, open_play_id, user_id, slots, amount) VALUES
  ('OP-DEMO01', 1, 3, 2, 300);
