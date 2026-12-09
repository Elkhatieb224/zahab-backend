-- Zahab Platform — MySQL 8.4 Database Setup Script
-- Execute this script in MySQL Workbench (or via mysql CLI) before running:
--   php artisan migrate --seed

CREATE DATABASE IF NOT EXISTS `zahab`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `zahab`;

-- Optional: verify active database and charset
SELECT DATABASE() AS active_database, @@character_set_database AS charset, @@collation_database AS collation;
