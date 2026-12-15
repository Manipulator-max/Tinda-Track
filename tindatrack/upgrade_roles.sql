-- On a hosting account, select your database in phpMyAdmin and delete the USE line below.
USE tindatrack;
ALTER TABLE users MODIFY role ENUM('admin','employee','customer') NOT NULL DEFAULT 'customer';
