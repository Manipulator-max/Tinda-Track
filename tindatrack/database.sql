CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,username VARCHAR(50) NOT NULL UNIQUE,password VARCHAR(255) NOT NULL,contact VARCHAR(50) NOT NULL DEFAULT '',role ENUM('admin','employee','customer') NOT NULL DEFAULT 'customer',consent_at DATETIME NULL);
CREATE TABLE products(id INT AUTO_INCREMENT PRIMARY KEY,sku VARCHAR(30) NOT NULL UNIQUE,name VARCHAR(100) NOT NULL,category VARCHAR(50) NOT NULL,price DECIMAL(10,2) NOT NULL,quality VARCHAR(30) NOT NULL,image VARCHAR(100) NOT NULL DEFAULT '',available TINYINT NOT NULL DEFAULT 1,archived TINYINT NOT NULL DEFAULT 0);
CREATE TABLE orders(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,type ENUM('pickup','delivery') NOT NULL,address VARCHAR(200) NOT NULL DEFAULT '',status ENUM('pending','confirmed','ready','completed','cancelled') NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE order_items(id INT AUTO_INCREMENT PRIMARY KEY,order_id INT NOT NULL,product_id INT NOT NULL,name VARCHAR(100) NOT NULL,qty INT NOT NULL,price DECIMAL(10,2) NOT NULL,FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE);
CREATE TABLE sales(id INT AUTO_INCREMENT PRIMARY KEY,product_id INT NOT NULL,sale_date DATE NOT NULL,qty INT NOT NULL,price DECIMAL(10,2) NOT NULL,source ENUM('import','order') NOT NULL,import_id INT NULL,INDEX(product_id,sale_date),INDEX(import_id));
CREATE TABLE imports(id INT AUTO_INCREMENT PRIMARY KEY,kind VARCHAR(20) NOT NULL,row_count INT NOT NULL,user_id INT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,filename VARCHAR(150) NOT NULL DEFAULT '',content MEDIUMTEXT NULL);
CREATE TABLE settings(id INT PRIMARY KEY,store_name VARCHAR(60) NOT NULL,color CHAR(7) NOT NULL,logo VARCHAR(100) NOT NULL,tagline VARCHAR(150) NOT NULL DEFAULT 'Order from your neighborhood store.',font VARCHAR(30) NOT NULL DEFAULT 'system-ui',radius INT NOT NULL DEFAULT 10,qr_secret CHAR(64) NOT NULL DEFAULT '');
INSERT INTO settings(id,store_name,color,logo) VALUES(1,'TindaTrack','#0f6b66','logo.svg');
CREATE TABLE activity_log(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,action VARCHAR(200) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE login_attempts(id INT AUTO_INCREMENT PRIMARY KEY,username VARCHAR(50) NOT NULL,ip VARCHAR(45) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(username,ip,created_at));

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
