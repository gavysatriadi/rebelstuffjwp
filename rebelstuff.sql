SET FOREIGN_KEY_CHECKS=0;

-- ============================================================
-- Table structure for table `categories`
-- ============================================================

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id`          int NOT NULL AUTO_INCREMENT,
  `name`        varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `description` text COLLATE utf8mb4_general_ci,
  `created_at`  datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

LOCK TABLES `categories` WRITE;
INSERT INTO `categories` VALUES
  (1, 'Baju',   'Kaos, kemeja, polo, dan atasan lainnya',     NOW(), NOW()),
  (2, 'Celana', 'Celana panjang, jogger, dan celana pendek',  NOW(), NOW()),
  (3, 'Sepatu', 'Sepatu sneakers, kasual, dan olahraga',      NOW(), NOW()),
  (4, 'Tas',    'Tas ransel, totebag, dan sling bag',         NOW(), NOW());
UNLOCK TABLES;

-- ============================================================
-- Table structure for table `products`
-- ============================================================

DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id`            int NOT NULL AUTO_INCREMENT,
  `name`          varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `code`          varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `price`         decimal(10,2) NOT NULL,
  `unit`          varchar(255) COLLATE utf8mb4_general_ci DEFAULT 'pcs',
  `description`   text COLLATE utf8mb4_general_ci,
  `created_at`    datetime DEFAULT CURRENT_TIMESTAMP,
  `image`         text COLLATE utf8mb4_general_ci,
  `ukuran`        varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bahan`         text COLLATE utf8mb4_general_ci,
  `desain`        text COLLATE utf8mb4_general_ci,
  `category_id`   int DEFAULT NULL,
  `stock`         int NOT NULL DEFAULT 0,
  `minimum_stock` int NOT NULL DEFAULT 10,
  `updated_at`    datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_product_category` (`category_id`),
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

LOCK TABLES `products` WRITE;
INSERT INTO `products` VALUES
  (27,'Baju','B-01',150000.00,'pcs','kkdskmdaskdma', '2025-05-14 21:44:45',NULL,NULL,       'daasd',  'cassddas',1,10,10,NOW()),
  (28,'Baju','B-02',150000.00,'pcs','kewqkmqwek',    '2025-05-14 21:57:17',NULL,'S,M,L,XL','cotton', 'qkddl,dsa',1,15,10,NOW()),
  (29,'baju','B-03',150000.00,'pcs','ini baju',      '2025-05-14 22:17:35',NULL,'S,M,L,XL','cotton', 'admsmasd', 1,8,10,NOW()),
  (30,'Testing','T-01',99000.00,'pcs','Testing',       '2026-05-17 10:12:15',NULL,'S, M, L', 'Testing','Testing',  2,5,10,NOW()),
  (31,'Testing1','T-02',1000000.00,'pcs','Testing1',      '2026-05-17 10:41:15',NULL,'S, M, L', 'Testing1','Testing1',2,3,10,NOW()),
  (32,'Testing2','T-03',99999.00,'pcs','Testing2',      '2026-05-17 10:43:36',NULL,'S, M, L', 'Testing2','Testing2',3,20,10,NOW());
UNLOCK TABLES;

-- ============================================================
-- Table structure for table `product_images`
-- ============================================================

DROP TABLE IF EXISTS `product_images`;
CREATE TABLE `product_images` (
  `id`             int NOT NULL AUTO_INCREMENT,
  `product_id`     int NOT NULL,
  `image_filename` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `fk_pi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

LOCK TABLES `product_images` WRITE;
INSERT INTO `product_images` VALUES 
  (10,27,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015469/rebelstuff/tk2ddyxzsrwhrw0ihkul.jpg'),
  (11,27,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015472/rebelstuff/doqcpva3ekipl5ze0qmr.jpg'),
  (12,28,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015474/rebelstuff/uvqaztdwg0vma6qzfzba.jpg'),
  (13,28,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015476/rebelstuff/rbaqqmwjcpccxsjxyyfe.jpg'),
  (14,29,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015478/rebelstuff/tzvt2luhdr1wtky7ukxn.jpg'),
  (15,29,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779015481/rebelstuff/x4xeye9e97rw5qf8vlp2.jpg'),
  (16,30,'voucherexam.png'),
  (17,31,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779014476/rebelstuff/eylznamdiysea4h4t5ub.png'),
  (18,32,'https://res.cloudinary.com/dohpfdgki/image/upload/v1779014618/rebelstuff/ukqbawyun01fbupvxqls.png');
UNLOCK TABLES;

-- ============================================================
-- Table structure for table `users`
-- ============================================================

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`            int NOT NULL AUTO_INCREMENT,
  `username`      varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `email`         varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `full_name`     varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone`         varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `address`       text COLLATE utf8mb4_general_ci,
  `created_at`    datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

LOCK TABLES `users` WRITE;
INSERT INTO `users` VALUES 
  (1,'gavy','satriadigavy@gmail.com','$2y$10$5le4V1BB.Rhb.FQXOIjW7eE77o0mX9mqUoJDowABhmtgUe/qcUaPW',NULL,NULL,NULL,'2025-05-04 10:33:43',NOW()),
  (3,'admin','admin@gmail.com','$2y$10$oQ9Sk2CBhtVLse0B/YyFVemCPoxy5iXmC2CJ0Za5COF4rKn9/S/Ue',NULL,NULL,NULL,'2025-05-04 10:39:06',NOW()),
  (4,'akmal','akmal@gmail.com','$2y$10$TK54GDTCArUqM8gJqIV12eopIRCGnbvzKxN7.HXgdz/EzLrfBWm0C',NULL,NULL,NULL,'2025-05-04 12:03:33',NOW());
UNLOCK TABLES;

-- ============================================================
-- Table structure for table `stock_transactions`
-- ============================================================

DROP TABLE IF EXISTS `stock_transactions`;
CREATE TABLE `stock_transactions` (
  `id`               int NOT NULL AUTO_INCREMENT,
  `product_id`       int NOT NULL,
  `type`             enum('masuk','keluar') COLLATE utf8mb4_general_ci NOT NULL,
  `quantity`         int NOT NULL,
  `stock_after`      int DEFAULT NULL,
  `transaction_date` date DEFAULT NULL,
  `note`             text COLLATE utf8mb4_general_ci,
  `user_id`          int DEFAULT NULL,
  `created_at`       datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_st_product` (`product_id`),
  KEY `fk_st_user`    (`user_id`),
  CONSTRAINT `fk_st_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_st_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`    (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

LOCK TABLES `stock_transactions` WRITE;
INSERT INTO `stock_transactions` (`id`,`product_id`,`type`,`quantity`,`stock_after`,`transaction_date`,`note`,`user_id`,`created_at`) VALUES
  (27,27,'masuk', 10, 10, '2025-05-14', 'Stok awal produk', 1, '2025-05-14 21:50:00'),
  (28,28,'masuk', 15, 15, '2025-05-14', 'Stok awal produk', 1, '2025-05-14 22:00:00'),
  (29,29,'masuk',  8, 8,  '2025-05-14', 'Stok awal produk', 1, '2025-05-14 22:20:00'),
  (30,30,'masuk',  5, 5,  '2026-05-17', 'Stok awal produk', 3, '2026-05-17 10:15:00'),
  (31,31,'masuk',  3, 3,  '2026-05-17', 'Stok awal produk', 3, '2026-05-17 10:45:00'),
  (32,32,'masuk', 20, 20, '2026-05-17', 'Stok awal produk', 3, '2026-05-17 10:50:00');
UNLOCK TABLES;

SET FOREIGN_KEY_CHECKS=1;
