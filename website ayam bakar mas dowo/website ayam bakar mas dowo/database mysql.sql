CREATE TABLE IF NOT EXISTS users (
  id VARCHAR(40) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(25) NOT NULL DEFAULT '-',
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','kasir') NOT NULL DEFAULT 'customer',
  points INT NOT NULL DEFAULT 0,
  voucher_poin INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (phone)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu (
  id VARCHAR(40) NOT NULL PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  category VARCHAR(40) NOT NULL,
  price INT NOT NULL,
  in_stock TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  description VARCHAR(500) NOT NULL DEFAULT '',
  image_url VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
  id VARCHAR(20) NOT NULL PRIMARY KEY,
  user_id VARCHAR(40) NULL,
  customer VARCHAR(100) NOT NULL,
  table_label VARCHAR(80) NOT NULL,
  payment VARCHAR(20) NOT NULL,
  items_json MEDIUMTEXT NOT NULL,
  total INT NOT NULL,
  earned_points INT NOT NULL DEFAULT 0,
  status VARCHAR(30) NOT NULL DEFAULT 'Menunggu Konfirmasi',
  review_stars TINYINT NULL,
  review_comment VARCHAR(300) NULL,
  created_at DATETIME NOT NULL,
  points_given TINYINT(1) NOT NULL DEFAULT 0,
  voucher_code VARCHAR(20) NULL,
  ip VARCHAR(45) NULL,
  INDEX idx_orders_user (user_id),
  INDEX idx_orders_created (created_at),
  INDEX idx_orders_ip (ip, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS voucher_usage (
  user_id VARCHAR(40) NOT NULL, code VARCHAR(20) NOT NULL, used_on DATE NOT NULL,
  PRIMARY KEY (user_id, code, used_on)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, created_at DATETIME NOT NULL, INDEX (ip, created_at)
) ENGINE=InnoDB;

INSERT INTO users (id,name,email,phone,password_hash,role,points,voucher_poin) VALUES
('u-kasir','Kasir Mas Dowo','kasir@masdowo.id','081200000001','$6$4X26MzTcYIrUwNsv$1.pjkd5.dU56WE2zEe4qGnpbYithhfdjZ2FJ20LdzftnVcz3NcX5z9NIgGNVAWrnMZBT0FJR0AYmNvPDo5E3I0','kasir',0,0),
('u-budi','Budi Santoso','budi@masdowo.id','081200000002','$6$i1vhtlhfe2U5sdXs$O.x2vTC4GzlgEx11dnWj75cet2W8WgkhCi1pKk8pKhYwaBmXb.52nkooIJmP1KH6V03d02OyguSjbdYNuKEc90','customer',350,0)
ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash);

INSERT INTO menu (id,name,category,price,in_stock,active,description,image_url) VALUES
('nasi','Nasi','Mie & Pelengkap',6000,1,1,'Nasi putih pulen hangat yang disajikan segar sebagai pendamping lauk bakar dan goreng.',''),
('ayam-bakar-tl','Ayam Bakar TL (Tulang Lunak)','Ayam & Ikan',22000,1,1,'Ayam tulang lunak spesial yang diungkep dengan rempah pilihan hingga empuk sampai ke tulang, dibakar dengan bumbu khas Mas Dowo.',''),
('ayam-goreng-tl','Ayam Goreng TL','Ayam & Ikan',22000,1,1,'Ayam tulang lunak berbumbu kuning gurih yang digoreng garing keemasan di luar dan tetap lembut di dalam.',''),
('ayam-sarang-tawon','Ayam Sarang Tawon (Kremes)','Ayam & Ikan',24000,1,1,'Ayam goreng ungkep dengan balutan kremesan renyah bersarang melimpah yang gurih dan renyah.',''),
('lele-goreng','Lele Goreng','Ayam & Ikan',15000,1,1,'Ikan lele segar dibumbui rempah ketumbar dan bawang putih, digoreng kering renyah disajikan dengan sambal.',''),
('pepes-ayam','Pepes Ayam','Pepes',29000,1,1,'Potongan ayam dibumbui rempah kuning lengkap dengan daun kemangi, serai, dan salam yang dikukus lalu dibakar harum.',''),
('pepes-ikan-nila','Pepes Ikan Nila','Pepes',27000,1,1,'Ikan nila segar dibalut bumbu pepes rempah dan kemangi, dikukus lembut hingga bumbu meresap sempurna.',''),
('pepes-patin','Pepes Patin','Pepes',26000,1,1,'Daging ikan patin lembut tanpa bau amis dengan racikan bumbu pepes kuning segar dan daun kemangi.',''),
('mie-tek-tek-md','Mie Tek - Tek MD (Goreng/Rebus)','Mie & Pelengkap',17000,1,1,'Mie tek-tek racikan khas Mas Dowo dengan telur, sayuran segar, dan bumbu gurih. Tersedia pilihan Goreng atau Rebus.',''),
('tahu-tempe','Tahu/Tempe (isi 4)','Mie & Pelengkap',6000,1,1,'Paket 4 potong tahu dan tempe goreng bumbu gurih sebagai pelengkap lauk utama.',''),
('tumis-toge','Tumis Toge','Mie & Pelengkap',7000,1,1,'Tauge segar ditumis cepat dengan bawang putih, irisan cabai, dan saus tiram gurih.',''),
('kol-goreng','Kol Goreng','Mie & Pelengkap',8000,1,1,'Irisan kol segar yang digoreng garing kecokelatan, cocok disantap bersama sambal dan ayam bakar.',''),
('sayur-asem','Sayur Asem','Mie & Pelengkap',7000,1,1,'Sayur asem kuah segar porsi reguler berisi jagung manis, melinjo, labu siam, dan kacang panjang.',''),
('sayur-asem-sedang','Sayur Asem Porsi Sedang','Mie & Pelengkap',4000,1,1,'Sayur asem kuah segar dalam porsi sedang, pas untuk dinikmati sendiri.','')
ON DUPLICATE KEY UPDATE name = VALUES(name);
