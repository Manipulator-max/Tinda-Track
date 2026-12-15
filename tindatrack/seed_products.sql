-- Run this once in phpMyAdmin (SQL tab) if your database already exists.
-- It adds the 6 starter products. Products that already exist (same stock number) are skipped.
-- Open any TindaTrack page first, so an older database is upgraded (stock column removed).
-- On a hosting account the database has another name: select it on the left in phpMyAdmin
-- and delete the USE line below. (Hosted installs already get these products automatically.)
USE tindatrack;
-- Starter products, so the Products page is not empty. Add pictures later on the Products page
-- or with "Import item images" (name the files SN-001.jpg and so on).
-- sample_data/past_sales.csv has 3 years of sales for these 6 products.
-- For a real store, archive these 6 products on the Products page or remove this block.
INSERT IGNORE INTO products(sku,name,category,price,quality,image,available) VALUES
('SN-001','Notebook','School',25,'Brand new','',1),
('SN-002','Ballpen','School',12,'Brand new','',1),
('SN-003','Crayons','School',45,'Brand new','',1),
('SN-004','Instant noodles','Grocery',13,'Brand new','',1),
('SN-005','Soft drink 1.5L','Grocery',75,'Brand new','',1),
('SN-006','Christmas lights','Holiday',150,'Brand new','',1);
