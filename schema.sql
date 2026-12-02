SET NAMES utf8mb4;
-- AlmostFOOD — skema MySQL / MariaDB
-- Impor file ini lewat phpMyAdmin (tab Import) atau: mysql -u root -p < schema.sql
CREATE DATABASE IF NOT EXISTS almostfood CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE almostfood;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  merchant VARCHAR(100) NOT NULL DEFAULT '',
  category VARCHAR(50) NOT NULL DEFAULT 'Fast Food',
  image VARCHAR(255) NOT NULL DEFAULT 'images/menu-default.jpg',
  description VARCHAR(255) NOT NULL DEFAULT '',
  promo VARCHAR(120) NOT NULL DEFAULT '',
  menu_list TEXT NULL,                       -- JSON array isi paket
  price INT UNSIGNED NOT NULL,
  original_price INT UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_menu_active (active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS banners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  eyebrow VARCHAR(60) NOT NULL DEFAULT '',
  title VARCHAR(100) NOT NULL,
  description VARCHAR(180) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  image_position VARCHAR(30) NOT NULL DEFAULT 'center',
  image_zoom SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_code VARCHAR(24) NOT NULL UNIQUE,
  user_id INT UNSIGNED NULL,
  customer_name VARCHAR(80) NOT NULL,
  customer_email VARCHAR(120) NOT NULL DEFAULT '',
  phone VARCHAR(30) NOT NULL,
  address TEXT NOT NULL,
  payment_method VARCHAR(40) NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  subtotal INT UNSIGNED NOT NULL,
  total INT UNSIGNED NOT NULL,
  status ENUM('Menunggu konfirmasi','Diproses','Siap diambil','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu konfirmasi',
  payment_status VARCHAR(40) NOT NULL DEFAULT 'Belum diverifikasi',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_orders_created (created_at),
  INDEX idx_orders_status (status),
  INDEX idx_orders_user (user_id),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  menu_id INT UNSIGNED NULL,
  menu_name VARCHAR(100) NOT NULL,
  unit_price INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  line_total INT UNSIGNED NOT NULL,
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_items_menu FOREIGN KEY (menu_id) REFERENCES menu_items(id) ON DELETE SET NULL,
  INDEX idx_order_items_menu (menu_id)
) ENGINE=InnoDB;

-- Admin demo: admin@hematbite.local / hematbite123  (WAJIB diganti: php create_admin.php EMAIL PASSWORD)
INSERT INTO admins (email, password_hash)
SELECT 'admin@hematbite.local', '$2y$10$.Jtf/FuVZ2cHonarqxIfnOwAY.nWDa2vpK1ymtmVRTKT99AwyNvE6'
WHERE NOT EXISTS (SELECT 1 FROM admins);

-- Data menu awal (hanya jika tabel masih kosong)
INSERT INTO menu_items (name, merchant, category, image, description, promo, menu_list, price, original_price, stock, active)
SELECT * FROM (
  SELECT 'Paket McDonald’s Ayam Hemat' AS name,'McDonald’s' AS merchant,'Fast Food' AS category,'images/paket-ayam.jpg' AS image,'Paket Ayam Hemat · Ayam Krispy, Nasi, French Fries, Iced Tea' AS description,'Paket Ayam Hemat' AS promo,'["Ayam Krispy","Nasi","French Fries","Iced Tea"]' AS menu_list,18000 AS price,25000 AS original_price,12 AS stock,1 AS active
  UNION ALL SELECT 'Sushi Point Combo Duo','Sushi Point','Sushi','images/menu-default.jpg','Sushi Combo Duo · Salmon Roll, California Roll, Inari Sushi, Ocha','Sushi Combo Duo','["Salmon Roll","California Roll","Inari Sushi","Ocha"]',25000,32000,9,1
  UNION ALL SELECT 'Pizza Hut Paket Berdua','Pizza Hut','Pizza','images/paket-hemat.jpg','Paket Berdua Hemat · Personal Pizza, Garlic Bread, Spaghetti, Iced Tea','Paket Berdua Hemat','["Personal Pizza","Garlic Bread","Spaghetti","Iced Tea"]',22000,30000,8,1
  UNION ALL SELECT 'KFC Super Komplit','KFC','Ayam','images/paket-ayam.jpg','Super Komplit Hemat · Ayam Original, Nasi, Coleslaw, Iced Tea','Super Komplit Hemat','["Ayam Original","Nasi","Coleslaw","Iced Tea"]',17000,22000,20,1
  UNION ALL SELECT 'Burger King King Deal','Burger King','Fast Food','images/menu-default.jpg','King Deal Hemat · Chicken Burger, Onion Rings, French Fries, Soft Drink','King Deal Hemat','["Chicken Burger","Onion Rings","French Fries","Soft Drink"]',16000,21000,15,1
  UNION ALL SELECT 'Domino’s Pizza + Drink','Domino’s Pizza','Pizza','images/paket-hemat.jpg','Pizza + Drink Combo · Classic Pepperoni, Chicken Pizza, Garlic Bread, Soft Drink','Pizza + Drink Combo','["Classic Pepperoni","Chicken Pizza","Garlic Bread","Soft Drink"]',19000,25000,7,1
  UNION ALL SELECT 'J.CO Donut 6 Pak','J.CO','Camilan','images/paket-hemat.jpg','Donut 6 Pak Hemat · Alcapone, Tiramisu, Oreology, Coconut Caramel, 2 Donat pilihan','Donut 6 Pak Hemat','["Alcapone","Tiramisu","Oreology","Coconut Caramel","2 Donat pilihan"]',32000,42000,6,1
  UNION ALL SELECT 'Dunkin’ Sarapan Combo','Dunkin’','Coffee','images/menu-default.jpg','Sarapan Donut & Kopi · Boston Cream, Chocolate Donut, Americano','Sarapan Donut & Kopi','["Boston Cream","Chocolate Donut","Americano"]',15000,19000,10,1
) seed WHERE NOT EXISTS (SELECT 1 FROM menu_items);

INSERT INTO banners (eyebrow, title, description, image, image_position, image_zoom, sort_order)
SELECT * FROM (
  SELECT 'Lebih hemat, tetap nikmat' AS eyebrow,'Makanan favorit, harga lebih bersahabat.' AS title,'Temukan promo hari ini dan pesan dengan mudah.' AS description,'' AS image,'center' AS image_position,100 AS image_zoom,1 AS sort_order
  UNION ALL SELECT 'Promo spesial','Paket hemat untuk setiap momen.','Nikmati pilihan menu lengkap dengan harga yang lebih bersahabat.','','center',100,2
  UNION ALL SELECT 'Pesan lebih mudah','Makanan favorit langsung dari AlmostFOOD.','Pilih menu, isi pesanan, dan tunggu makanan favoritmu tiba.','','center',100,3
) seed WHERE NOT EXISTS (SELECT 1 FROM banners);
