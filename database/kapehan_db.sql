-- MySQL dump 10.13  Distrib 8.4.3, for Win64 (x86_64)
--
-- Host: localhost    Database: kapehan_db
-- ------------------------------------------------------
-- Server version	8.4.3

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `addon_ingredients`
--

DROP TABLE IF EXISTS `addon_ingredients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `addon_ingredients` (
  `addon_id` int NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `recipe_unit` varchar(20) DEFAULT NULL,
  `qty_per_unit` decimal(12,3) NOT NULL COMMENT 'amount consumed per add-on selection',
  PRIMARY KEY (`addon_id`,`inventory_item_id`),
  KEY `idx_addon_ingredients_item` (`inventory_item_id`),
  CONSTRAINT `fk_addon_ingredients_addon` FOREIGN KEY (`addon_id`) REFERENCES `addons` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_addon_ingredients_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `addon_ingredients`
--

LOCK TABLES `addon_ingredients` WRITE;
/*!40000 ALTER TABLE `addon_ingredients` DISABLE KEYS */;
INSERT INTO `addon_ingredients` VALUES (1,3,NULL,0.009),(2,13,NULL,0.015),(3,25,NULL,0.040);
/*!40000 ALTER TABLE `addon_ingredients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `addons`
--

DROP TABLE IF EXISTS `addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `addons` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `measurement_unit` varchar(40) NOT NULL DEFAULT 'serving',
  `default_quantity` decimal(8,3) NOT NULL DEFAULT '1.000',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_addons_archived` (`archived_at`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `addons`
--

LOCK TABLES `addons` WRITE;
/*!40000 ALTER TABLE `addons` DISABLE KEYS */;
INSERT INTO `addons` VALUES (1,'Espresso',NULL,30.00,'serving',1.000,'active','2026-04-28 11:05:46',NULL),(2,'Syrup',NULL,20.00,'serving',1.000,'active','2026-04-28 11:06:10',NULL),(3,'Nata',NULL,15.00,'serving',1.000,'active','2026-04-28 11:06:28',NULL);
/*!40000 ALTER TABLE `addons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (1,'Admin Bregonia','bregonia@kapehan.com','$2y$10$ojgcxq4VxZcaeiKDZsMcve6r6FYVEWttI43XzqY284WlUVqLl01xG','2026-04-28 19:02:04','2026-10-25 21:41:39'),(2,'Kapehan Admin','Admin','$2y$10$N13YhYg6i3P.ZIz5rF5FQuq6YND37uiwZlii6qjcZuqJFwn7XTcr.','2026-06-09 15:29:19','2026-06-09 15:29:19');
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `app_settings`
--

DROP TABLE IF EXISTS `app_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` text,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `app_settings`
--

LOCK TABLES `app_settings` WRITE;
/*!40000 ALTER TABLE `app_settings` DISABLE KEYS */;
INSERT INTO `app_settings` VALUES ('asap_order_quantity_limit','8'),('asap_preparation_workload_limit','8'),('loyalty_points_per_10_spent','1'),('loyalty_redeem_discount','10.00'),('loyalty_redeem_points','100'),('loyalty_spend_per_point','100.00'),('max_cash_preorder_amount','150'),('no_show_strike_limit','3'),('paymongo_enabled','1'),('pickup_slot_capacity','6'),('pickup_slot_interval_minutes','15'),('store_close_time','21:00'),('store_open_time','07:00');
/*!40000 ALTER TABLE `app_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_log`
--

DROP TABLE IF EXISTS `audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `actor_type` enum('admin','cashier','student','faculty') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` int unsigned NOT NULL,
  `action` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'e.g. orders, products',
  `target_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_actor` (`actor_type`,`actor_id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=1337 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_log`
--

LOCK TABLES `audit_log` WRITE;
/*!40000 ALTER TABLE `audit_log` DISABLE KEYS */;
INSERT INTO `audit_log` VALUES (1,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-05-10 20:37:02'),(2,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-05-10 20:37:12'),(3,'student',1,'login',NULL,NULL,'::1','2026-05-11 15:54:12'),(4,'student',1,'place_preorder','orders',1,'::1','2026-05-11 15:55:05'),(5,'student',1,'logout',NULL,NULL,'::1','2026-05-11 15:55:08'),(6,'cashier',1,'login',NULL,NULL,'::1','2026-05-11 15:55:24'),(7,'cashier',1,'locked','orders',1,'::1','2026-05-11 15:56:24'),(8,'cashier',1,'status_preparing','orders',1,'::1','2026-05-11 15:56:26'),(9,'cashier',1,'locked','orders',1,'::1','2026-05-11 15:56:29'),(10,'cashier',1,'status_ready','orders',1,'::1','2026-05-11 15:56:30'),(11,'cashier',1,'status_claimed','orders',1,'::1','2026-05-11 15:56:33'),(12,'cashier',1,'logout',NULL,NULL,'::1','2026-05-11 15:56:36'),(13,'student',1,'login',NULL,NULL,'::1','2026-05-11 15:56:47'),(14,'student',1,'place_preorder','orders',2,'::1','2026-05-11 15:57:24'),(15,'student',1,'logout',NULL,NULL,'::1','2026-05-11 15:57:27'),(16,'cashier',1,'login',NULL,NULL,'::1','2026-05-11 15:57:36'),(17,'cashier',1,'logout',NULL,NULL,'::1','2026-05-11 16:00:41'),(18,'student',1,'login',NULL,NULL,'::1','2026-05-11 16:00:51'),(19,'student',1,'logout',NULL,NULL,'::1','2026-05-11 16:04:59'),(20,'student',1,'login',NULL,NULL,'::1','2026-05-13 09:50:32'),(21,'student',1,'logout',NULL,NULL,'::1','2026-05-13 09:51:52'),(22,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-05-17 13:35:16'),(23,'cashier',1,'locked','orders',2,'127.0.0.1','2026-05-17 13:40:16'),(24,'cashier',1,'status_preparing','orders',2,'127.0.0.1','2026-05-17 13:40:17'),(25,'cashier',1,'locked','orders',2,'127.0.0.1','2026-05-17 13:40:18'),(26,'cashier',1,'status_ready','orders',2,'127.0.0.1','2026-05-17 13:40:19'),(27,'cashier',1,'status_claimed','orders',2,'127.0.0.1','2026-05-17 13:40:22'),(28,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-05-17 13:51:01'),(29,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-05-17 13:51:20'),(30,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-05-17 13:53:30'),(31,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-05-17 13:53:49'),(32,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-05-17 14:05:32'),(33,'cashier',1,'login',NULL,NULL,'::1','2026-05-18 06:56:34'),(34,'cashier',1,'logout',NULL,NULL,'::1','2026-05-18 06:57:50'),(35,'student',1,'login',NULL,NULL,'::1','2026-06-09 15:05:57'),(36,'student',1,'logout',NULL,NULL,'::1','2026-06-09 15:06:12'),(37,'cashier',1,'login',NULL,NULL,'::1','2026-06-09 15:08:13'),(38,'admin',1,'login',NULL,NULL,'::1','2026-06-09 15:11:46'),(39,'cashier',1,'create_walkin_order','orders',3,'::1','2026-06-09 15:13:13'),(40,'admin',1,'toggle_addon_status','addons',3,'::1','2026-06-09 15:13:18'),(41,'admin',1,'toggle_addon_status','addons',3,'::1','2026-06-09 15:13:20'),(42,'admin',1,'edit_product','products',18,'::1','2026-06-09 15:13:47'),(43,'admin',1,'edit_product','products',17,'::1','2026-06-09 15:14:05'),(44,'admin',1,'edit_product','products',19,'::1','2026-06-09 15:14:17'),(45,'cashier',1,'create_walkin_order','orders',4,'::1','2026-06-09 15:14:46'),(46,'admin',1,'edit_product','products',22,'::1','2026-06-09 15:14:50'),(47,'admin',1,'edit_product','products',27,'::1','2026-06-09 15:15:02'),(48,'admin',1,'edit_product','products',27,'::1','2026-06-09 15:15:07'),(49,'admin',1,'edit_product','products',25,'::1','2026-06-09 15:15:23'),(50,'admin',1,'edit_product','products',24,'::1','2026-06-09 15:15:36'),(51,'admin',1,'edit_product','products',23,'::1','2026-06-09 15:15:55'),(52,'admin',1,'edit_product','products',23,'::1','2026-06-09 15:16:07'),(53,'admin',1,'edit_product','products',26,'::1','2026-06-09 15:16:34'),(54,'admin',1,'edit_product','products',21,'::1','2026-06-09 15:16:48'),(55,'cashier',1,'create_walkin_order','orders',5,'::1','2026-06-09 15:16:54'),(56,'cashier',1,'create_walkin_order','orders',6,'::1','2026-06-09 15:17:31'),(57,'admin',1,'edit_product','products',16,'::1','2026-06-09 15:18:12'),(58,'admin',1,'edit_product','products',28,'::1','2026-06-09 15:19:29'),(59,'admin',1,'edit_product','products',32,'::1','2026-06-09 15:19:44'),(60,'admin',1,'edit_product','products',29,'::1','2026-06-09 15:20:03'),(61,'admin',1,'edit_product','products',29,'::1','2026-06-09 15:20:18'),(62,'admin',1,'edit_product','products',30,'::1','2026-06-09 15:20:40'),(63,'admin',1,'logout',NULL,NULL,'::1','2026-06-09 15:25:39'),(64,'cashier',1,'logout',NULL,NULL,'::1','2026-06-09 15:29:59'),(65,'admin',2,'login',NULL,NULL,'::1','2026-06-09 15:32:20'),(66,'admin',2,'create_cashier',NULL,NULL,'::1','2026-06-09 15:34:01'),(67,'admin',2,'logout',NULL,NULL,'::1','2026-06-09 15:36:23'),(68,'admin',1,'login',NULL,NULL,'::1','2026-06-09 15:50:30'),(69,'admin',1,'create_cashier',NULL,NULL,'::1','2026-06-09 15:52:04'),(70,'admin',1,'logout',NULL,NULL,'::1','2026-06-09 15:52:11'),(71,'cashier',3,'login',NULL,NULL,'::1','2026-06-09 15:52:21'),(72,'cashier',1,'login',NULL,NULL,'::1','2026-06-09 18:06:27'),(73,'cashier',1,'create_walkin_order','orders',7,'::1','2026-06-09 18:09:44'),(74,'cashier',3,'logout',NULL,NULL,'::1','2026-06-09 18:09:51'),(75,'cashier',1,'logout',NULL,NULL,'::1','2026-06-09 18:12:29'),(76,'admin',2,'login',NULL,NULL,'::1','2026-06-09 18:15:23'),(77,'admin',1,'login',NULL,NULL,'::1','2026-06-09 20:59:39'),(78,'admin',1,'logout',NULL,NULL,'::1','2026-06-09 21:01:38'),(79,'student',2,'register',NULL,NULL,'::1','2026-06-10 10:09:36'),(80,'student',2,'email_verified',NULL,NULL,'::1','2026-06-10 10:10:56'),(81,'student',2,'login',NULL,NULL,'::1','2026-06-10 10:11:23'),(82,'student',2,'logout',NULL,NULL,'::1','2026-06-10 10:18:48'),(83,'cashier',2,'login',NULL,NULL,'::1','2026-06-10 10:19:08'),(84,'cashier',2,'create_walkin_order','orders',8,'::1','2026-06-10 10:19:57'),(85,'cashier',2,'create_walkin_order','orders',9,'::1','2026-06-10 10:21:14'),(86,'cashier',2,'login',NULL,NULL,'::1','2026-06-10 12:56:04'),(87,'cashier',2,'login',NULL,NULL,'::1','2026-06-10 15:07:00'),(88,'cashier',2,'create_walkin_order','orders',10,'::1','2026-06-10 15:07:35'),(89,'cashier',2,'create_walkin_order','orders',11,'::1','2026-06-10 15:08:28'),(90,'cashier',1,'login',NULL,NULL,'::1','2026-06-10 16:51:42'),(91,'cashier',1,'logout',NULL,NULL,'::1','2026-06-10 16:52:00'),(92,'admin',2,'login',NULL,NULL,'::1','2026-06-10 16:52:51'),(93,'admin',2,'create_cashier',NULL,NULL,'::1','2026-06-10 16:54:45'),(94,'admin',2,'logout',NULL,NULL,'::1','2026-06-10 17:12:14'),(95,'cashier',4,'login',NULL,NULL,'::1','2026-06-10 17:12:31'),(96,'cashier',4,'create_walkin_order','orders',12,'::1','2026-06-10 17:15:35'),(97,'cashier',4,'logout',NULL,NULL,'::1','2026-06-10 17:32:11'),(98,'cashier',2,'login',NULL,NULL,'::1','2026-06-10 17:32:24'),(99,'cashier',2,'create_walkin_order','orders',13,'::1','2026-06-10 17:33:18'),(100,'cashier',3,'login',NULL,NULL,'::1','2026-06-11 10:55:41'),(101,'cashier',3,'logout',NULL,NULL,'::1','2026-06-11 10:56:06'),(102,'cashier',4,'login',NULL,NULL,'::1','2026-06-11 15:38:17'),(103,'cashier',4,'create_walkin_order','orders',14,'::1','2026-06-11 15:39:23'),(104,'cashier',4,'create_walkin_order','orders',15,'::1','2026-06-11 15:40:57'),(105,'cashier',4,'create_walkin_order','orders',16,'::1','2026-06-11 16:07:02'),(106,'cashier',4,'login',NULL,NULL,'::1','2026-06-11 17:23:54'),(107,'cashier',1,'login',NULL,NULL,'::1','2026-08-24 14:56:46'),(108,'cashier',1,'logout',NULL,NULL,'::1','2026-08-24 14:57:21'),(109,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-08-27 13:29:39'),(110,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-08-27 13:30:47'),(111,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-27 13:33:34'),(112,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-08-27 14:00:26'),(113,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-08-27 14:02:30'),(114,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-08-27 14:03:17'),(115,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-08-27 14:10:50'),(116,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-27 14:11:08'),(117,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-28 19:47:07'),(118,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-28 20:03:09'),(119,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 16:26:10'),(120,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 16:30:27'),(121,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 16:57:27'),(122,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 16:57:34'),(123,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 16:57:52'),(124,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 17:15:20'),(125,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 17:40:55'),(126,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 17:41:36'),(127,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 17:46:04'),(128,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 17:54:41'),(129,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 17:55:02'),(130,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 17:58:24'),(131,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 18:00:13'),(132,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 19:53:06'),(133,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 20:08:28'),(134,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 20:08:56'),(135,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-29 20:13:24'),(136,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-29 20:14:33'),(137,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 07:19:10'),(138,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 07:19:35'),(139,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 07:21:09'),(140,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 07:37:03'),(141,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 07:37:41'),(142,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 08:15:47'),(143,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 08:15:55'),(144,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 21:22:41'),(145,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 21:31:14'),(146,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 21:31:44'),(147,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 21:40:38'),(148,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 21:49:19'),(149,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 21:49:25'),(150,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 21:49:44'),(151,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 21:49:57'),(152,'student',1,'login',NULL,NULL,'127.0.0.1','2026-08-30 22:04:25'),(153,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-08-30 22:04:47'),(154,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-08-31 17:12:49'),(155,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-08-31 17:14:32'),(156,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-06 14:17:40'),(157,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-06 14:49:23'),(158,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-06 14:54:23'),(159,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-07 13:10:40'),(160,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-07 13:57:54'),(161,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-08 07:11:21'),(162,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-08 15:48:58'),(163,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-08 15:54:56'),(164,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-08 15:55:22'),(165,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-08 15:56:19'),(166,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-08 16:16:18'),(167,'admin',1,'update_settings',NULL,NULL,'127.0.0.1','2026-09-08 16:17:52'),(168,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-08 16:36:04'),(169,'admin',1,'login',NULL,NULL,'::1','2026-09-16 08:29:08'),(170,'admin',1,'logout',NULL,NULL,'::1','2026-09-16 08:31:00'),(171,'student',1,'login',NULL,NULL,'::1','2026-09-16 08:31:16'),(172,'student',1,'logout',NULL,NULL,'::1','2026-09-16 08:32:19'),(173,'admin',1,'login',NULL,NULL,'::1','2026-09-16 08:32:38'),(174,'admin',1,'logout',NULL,NULL,'::1','2026-09-16 08:33:22'),(175,'student',1,'login',NULL,NULL,'::1','2026-09-16 08:44:38'),(176,'student',1,'place_preorder','orders',17,'::1','2026-09-16 08:48:42'),(177,'cashier',1,'login',NULL,NULL,'::1','2026-09-16 08:50:02'),(178,'cashier',1,'locked','orders',17,'::1','2026-09-16 08:50:37'),(179,'cashier',1,'status_preparing','orders',17,'::1','2026-09-16 08:50:38'),(180,'cashier',1,'locked','orders',17,'::1','2026-09-16 08:50:40'),(181,'cashier',1,'status_ready','orders',17,'::1','2026-09-16 08:50:42'),(182,'cashier',1,'status_claimed','orders',17,'::1','2026-09-16 08:50:46'),(183,'cashier',1,'logout',NULL,NULL,'::1','2026-09-16 09:48:05'),(184,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-20 22:09:49'),(185,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-20 22:10:41'),(186,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-09-20 22:11:00'),(187,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-09-20 22:11:03'),(188,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-20 22:11:19'),(189,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-20 22:11:26'),(190,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-20 22:12:57'),(191,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-20 22:13:21'),(192,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-20 22:13:38'),(193,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-20 22:14:05'),(194,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-22 07:17:01'),(195,'student',1,'place_preorder','orders',18,'127.0.0.1','2026-09-22 07:17:40'),(196,'admin',1,'login',NULL,NULL,'::1','2026-09-22 07:18:50'),(197,'admin',1,'logout',NULL,NULL,'::1','2026-09-22 07:19:29'),(198,'cashier',3,'login',NULL,NULL,'::1','2026-09-22 07:19:37'),(199,'cashier',3,'locked','orders',18,'::1','2026-09-22 07:19:52'),(200,'cashier',3,'status_preparing','orders',18,'::1','2026-09-22 07:20:04'),(201,'cashier',3,'locked','orders',18,'::1','2026-09-22 07:20:05'),(202,'cashier',3,'status_ready','orders',18,'::1','2026-09-22 07:20:09'),(203,'cashier',3,'status_claimed','orders',18,'::1','2026-09-22 07:20:14'),(204,'cashier',3,'logout',NULL,NULL,'::1','2026-09-22 07:20:53'),(205,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-22 07:42:27'),(206,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 07:53:29'),(207,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 07:57:29'),(208,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-24 07:57:36'),(209,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-24 07:59:09'),(210,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 08:02:29'),(211,'admin',1,'create_inventory_item','inventory_items',1,'127.0.0.1','2026-09-24 08:32:33'),(212,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 08:37:54'),(213,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 08:38:27'),(214,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 08:38:37'),(215,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 08:45:35'),(216,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 08:45:40'),(217,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-09-24 09:11:53'),(218,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 09:20:29'),(219,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-24 09:20:38'),(220,'cashier',3,'create_walkin_order','orders',19,'127.0.0.1','2026-09-24 09:20:54'),(221,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-24 09:21:25'),(222,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 09:22:09'),(223,'student',1,'place_preorder','orders',20,'127.0.0.1','2026-09-24 09:22:39'),(224,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 09:31:40'),(225,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-24 09:31:49'),(226,'cashier',3,'locked','orders',20,'127.0.0.1','2026-09-24 09:31:56'),(227,'cashier',3,'status_preparing','orders',20,'127.0.0.1','2026-09-24 09:31:57'),(228,'cashier',3,'locked','orders',20,'127.0.0.1','2026-09-24 09:31:58'),(229,'cashier',3,'status_ready','orders',20,'127.0.0.1','2026-09-24 09:31:59'),(230,'cashier',3,'status_claimed','orders',20,'127.0.0.1','2026-09-24 09:32:04'),(231,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-24 09:32:14'),(232,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 12:50:28'),(233,'student',1,'place_preorder','orders',21,'127.0.0.1','2026-09-24 12:50:55'),(234,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 12:58:41'),(235,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-24 12:59:07'),(236,'cashier',3,'locked','orders',21,'127.0.0.1','2026-09-24 12:59:13'),(237,'cashier',3,'status_preparing','orders',21,'127.0.0.1','2026-09-24 12:59:14'),(238,'cashier',3,'locked','orders',21,'127.0.0.1','2026-09-24 12:59:16'),(239,'cashier',3,'status_ready','orders',21,'127.0.0.1','2026-09-24 12:59:18'),(240,'cashier',3,'status_claimed','orders',21,'127.0.0.1','2026-09-24 12:59:21'),(241,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-24 12:59:29'),(242,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-24 13:01:42'),(243,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-24 13:01:48'),(244,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 13:02:06'),(245,'admin',1,'create_inventory_item','inventory_items',2,'127.0.0.1','2026-09-24 13:03:19'),(246,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-24 13:04:04'),(247,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-24 13:04:30'),(248,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-24 13:05:57'),(249,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-24 13:06:06'),(250,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-24 13:06:15'),(251,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 13:07:09'),(252,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-24 13:09:18'),(253,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-24 13:23:26'),(254,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-26 07:43:41'),(255,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-26 07:43:57'),(256,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-26 07:44:12'),(257,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-09-26 07:44:27'),(258,'student',1,'login',NULL,NULL,'127.0.0.1','2026-09-26 20:23:07'),(259,'student',1,'login',NULL,NULL,'::1','2026-09-26 20:25:22'),(260,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-09-26 20:28:01'),(261,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-29 10:59:14'),(262,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-09-29 20:24:54'),(263,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-09-29 20:39:14'),(264,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-09-29 20:39:33'),(265,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-09-29 20:41:28'),(266,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-01 12:41:58'),(267,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-01 12:47:33'),(268,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-01 13:42:41'),(269,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-01 13:43:32'),(270,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-01 13:43:54'),(271,'cashier',3,'login',NULL,NULL,'::1','2026-10-01 13:44:38'),(272,'student',1,'place_preorder','orders',22,'127.0.0.1','2026-10-01 13:45:17'),(273,'cashier',3,'locked','orders',22,'::1','2026-10-01 13:45:29'),(274,'cashier',3,'status_preparing','orders',22,'::1','2026-10-01 13:45:32'),(275,'cashier',3,'locked','orders',22,'::1','2026-10-01 13:45:35'),(276,'cashier',3,'status_ready','orders',22,'::1','2026-10-01 13:45:37'),(277,'cashier',3,'unlocked','orders',22,'::1','2026-10-01 13:46:14'),(278,'cashier',3,'status_claimed','orders',22,'::1','2026-10-01 13:46:59'),(279,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-01 13:47:38'),(280,'cashier',3,'logout',NULL,NULL,'::1','2026-10-01 13:47:41'),(281,'admin',1,'login',NULL,NULL,'::1','2026-10-01 13:48:42'),(282,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-01 14:00:29'),(283,'admin',1,'logout',NULL,NULL,'::1','2026-10-01 14:05:57'),(284,'admin',1,'login',NULL,NULL,'::1','2026-10-01 14:06:08'),(285,'admin',1,'login',NULL,NULL,'::1','2026-10-01 14:15:25'),(286,'admin',1,'logout',NULL,NULL,'::1','2026-10-01 14:15:40'),(287,'cashier',3,'login',NULL,NULL,'::1','2026-10-01 14:15:51'),(288,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-01 14:22:56'),(289,'cashier',3,'create_walkin_order','orders',23,'::1','2026-10-01 14:28:50'),(290,'cashier',3,'create_walkin_order','orders',24,'::1','2026-10-01 14:29:15'),(291,'cashier',3,'logout',NULL,NULL,'::1','2026-10-01 14:29:17'),(292,'cashier',3,'login',NULL,NULL,'::1','2026-10-01 14:29:23'),(293,'student',1,'place_preorder','orders',25,'127.0.0.1','2026-10-01 14:29:59'),(294,'cashier',3,'locked','orders',25,'::1','2026-10-01 14:30:08'),(295,'cashier',3,'status_preparing','orders',25,'::1','2026-10-01 14:30:09'),(296,'cashier',3,'locked','orders',25,'::1','2026-10-01 14:30:10'),(297,'cashier',3,'status_ready','orders',25,'::1','2026-10-01 14:30:11'),(298,'cashier',3,'status_claimed','orders',25,'::1','2026-10-01 14:30:14'),(299,'student',1,'place_preorder','orders',26,'127.0.0.1','2026-10-01 14:30:36'),(300,'cashier',3,'locked','orders',26,'::1','2026-10-01 14:30:48'),(301,'cashier',3,'status_preparing','orders',26,'::1','2026-10-01 14:30:49'),(302,'cashier',3,'locked','orders',26,'::1','2026-10-01 14:30:50'),(303,'cashier',3,'status_ready','orders',26,'::1','2026-10-01 14:30:51'),(304,'cashier',3,'status_claimed','orders',26,'::1','2026-10-01 14:30:54'),(305,'cashier',3,'create_walkin_order','orders',27,'::1','2026-10-01 14:31:23'),(306,'cashier',3,'create_walkin_order','orders',28,'::1','2026-10-01 14:31:36'),(307,'cashier',3,'create_walkin_order','orders',29,'::1','2026-10-01 14:31:50'),(308,'cashier',3,'create_walkin_order','orders',30,'::1','2026-10-01 14:32:04'),(309,'cashier',3,'create_walkin_order','orders',31,'::1','2026-10-01 14:32:44'),(310,'cashier',3,'create_walkin_order','orders',32,'::1','2026-10-01 14:32:57'),(311,'cashier',3,'create_walkin_order','orders',33,'::1','2026-10-01 14:33:07'),(312,'cashier',3,'create_walkin_order','orders',34,'::1','2026-10-01 14:33:12'),(313,'cashier',3,'create_walkin_order','orders',35,'::1','2026-10-01 14:33:19'),(314,'cashier',3,'create_walkin_order','orders',36,'::1','2026-10-01 14:33:28'),(315,'cashier',3,'create_walkin_order','orders',37,'::1','2026-10-01 14:33:43'),(316,'admin',1,'adjust_inventory','inventory_items',2,'::1','2026-10-01 14:35:26'),(317,'cashier',3,'create_walkin_order','orders',38,'::1','2026-10-01 14:36:32'),(318,'cashier',3,'create_walkin_order','orders',39,'::1','2026-10-01 14:37:27'),(319,'cashier',3,'create_walkin_order','orders',40,'::1','2026-10-01 14:37:38'),(320,'cashier',3,'create_walkin_order','orders',41,'::1','2026-10-01 14:37:52'),(321,'cashier',3,'create_walkin_order','orders',42,'::1','2026-10-01 14:38:00'),(322,'cashier',3,'create_walkin_order','orders',43,'::1','2026-10-01 14:38:26'),(323,'cashier',3,'create_walkin_order','orders',44,'::1','2026-10-01 14:39:21'),(324,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-04 09:01:29'),(325,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-04 09:02:16'),(326,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-04 09:02:33'),(327,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-04 09:02:40'),(328,'cashier',3,'create_walkin_order','orders',45,'127.0.0.1','2026-10-04 09:28:13'),(329,'cashier',3,'create_walkin_order','orders',46,'127.0.0.1','2026-10-04 09:29:22'),(330,'cashier',3,'create_walkin_order','orders',47,'127.0.0.1','2026-10-04 09:29:28'),(331,'cashier',3,'create_walkin_order','orders',48,'127.0.0.1','2026-10-04 09:29:37'),(332,'cashier',3,'create_walkin_order','orders',49,'127.0.0.1','2026-10-04 09:29:48'),(333,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-04 09:46:40'),(334,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-04 09:46:50'),(335,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-04 09:56:03'),(336,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-04 14:43:52'),(337,'student',1,'place_preorder','orders',50,'127.0.0.1','2026-10-04 14:44:18'),(338,'cashier',3,'login',NULL,NULL,'::1','2026-10-04 14:45:12'),(339,'cashier',3,'logout',NULL,NULL,'::1','2026-10-04 14:49:55'),(340,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-04 20:27:43'),(341,'cashier',3,'locked','orders',50,'127.0.0.1','2026-10-04 20:36:38'),(342,'cashier',3,'status_preparing','orders',50,'127.0.0.1','2026-10-04 20:36:40'),(343,'cashier',3,'locked','orders',50,'127.0.0.1','2026-10-04 20:36:41'),(344,'cashier',3,'status_ready','orders',50,'127.0.0.1','2026-10-04 20:36:42'),(345,'student',1,'login',NULL,NULL,'::1','2026-10-04 20:37:04'),(346,'cashier',3,'status_claimed','orders',50,'127.0.0.1','2026-10-04 20:37:21'),(347,'student',1,'logout',NULL,NULL,'::1','2026-10-04 20:37:32'),(348,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-04 20:42:28'),(349,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-04 20:43:05'),(350,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-04 20:44:12'),(351,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-04 20:44:19'),(352,'cashier',3,'create_walkin_order','orders',51,'127.0.0.1','2026-10-04 20:44:28'),(353,'cashier',3,'create_walkin_order','orders',52,'127.0.0.1','2026-10-04 20:44:38'),(354,'cashier',3,'create_walkin_order','orders',53,'127.0.0.1','2026-10-04 20:44:49'),(355,'cashier',3,'create_walkin_order','orders',54,'127.0.0.1','2026-10-04 20:44:58'),(356,'cashier',3,'create_walkin_order','orders',55,'127.0.0.1','2026-10-04 20:45:13'),(357,'cashier',3,'create_walkin_order','orders',56,'127.0.0.1','2026-10-04 20:45:21'),(358,'cashier',3,'create_walkin_order','orders',57,'127.0.0.1','2026-10-04 20:45:31'),(359,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-04 20:45:34'),(360,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-04 20:45:48'),(361,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-04 20:46:17'),(362,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-05 06:47:07'),(363,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-05 06:53:54'),(364,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-05 12:11:57'),(365,'cashier',3,'login',NULL,NULL,'::1','2026-10-05 12:21:15'),(366,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-05 12:31:00'),(367,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-05 12:31:20'),(368,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-05 12:42:32'),(369,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-05 12:42:45'),(370,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-05 13:12:04'),(371,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-05 13:23:23'),(372,'student',1,'login',NULL,NULL,'::1','2026-10-05 14:13:02'),(373,'student',1,'place_preorder','orders',58,'127.0.0.1','2026-10-05 14:24:40'),(374,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-05 15:29:13'),(375,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-05 15:29:26'),(376,'cashier',3,'locked','orders',58,'127.0.0.1','2026-10-05 15:29:33'),(377,'cashier',3,'unlocked','orders',58,'127.0.0.1','2026-10-05 15:29:38'),(378,'cashier',3,'locked','orders',58,'127.0.0.1','2026-10-05 15:29:41'),(379,'cashier',3,'status_preparing','orders',58,'127.0.0.1','2026-10-05 15:29:42'),(380,'cashier',3,'locked','orders',58,'127.0.0.1','2026-10-05 15:29:45'),(381,'cashier',3,'status_ready','orders',58,'127.0.0.1','2026-10-05 15:29:46'),(382,'cashier',3,'status_claimed','orders',58,'127.0.0.1','2026-10-05 15:29:48'),(383,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-05 15:48:49'),(384,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 08:39:55'),(385,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:07:18'),(386,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:07:25'),(387,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:08:53'),(388,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:20:54'),(389,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:21:01'),(390,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:21:16'),(391,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:21:30'),(392,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:25:48'),(393,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:25:52'),(394,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:25:56'),(395,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:26:15'),(396,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:28:29'),(397,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:30:58'),(398,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 09:31:07'),(399,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 09:31:18'),(400,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 13:05:28'),(401,'student',1,'place_preorder','orders',59,'127.0.0.1','2026-10-06 13:06:02'),(402,'cashier',3,'login',NULL,NULL,'::1','2026-10-06 13:06:43'),(403,'cashier',3,'locked','orders',59,'::1','2026-10-06 13:06:55'),(404,'cashier',3,'status_preparing','orders',59,'::1','2026-10-06 13:06:57'),(405,'cashier',3,'locked','orders',59,'::1','2026-10-06 13:06:58'),(406,'cashier',3,'status_ready','orders',59,'::1','2026-10-06 13:06:59'),(407,'cashier',3,'create_walkin_order','orders',60,'::1','2026-10-06 13:07:28'),(408,'admin',1,'login',NULL,NULL,'::1','2026-10-06 13:08:05'),(409,'cashier',3,'status_claimed','orders',59,'::1','2026-10-06 13:08:49'),(410,'admin',1,'logout',NULL,NULL,'::1','2026-10-06 13:16:12'),(411,'cashier',3,'create_walkin_order','orders',61,'::1','2026-10-06 13:16:25'),(412,'cashier',3,'create_walkin_order','orders',62,'::1','2026-10-06 13:16:32'),(413,'cashier',3,'create_walkin_order','orders',63,'::1','2026-10-06 13:16:38'),(414,'cashier',3,'create_walkin_order','orders',64,'::1','2026-10-06 13:16:46'),(415,'cashier',3,'create_walkin_order','orders',65,'::1','2026-10-06 13:17:04'),(416,'cashier',3,'create_walkin_order','orders',66,'::1','2026-10-06 13:17:23'),(417,'cashier',3,'create_walkin_order','orders',67,'::1','2026-10-06 13:17:36'),(418,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 13:17:44'),(419,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-06 13:17:58'),(420,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-06 13:38:38'),(421,'cashier',3,'login',NULL,NULL,'::1','2026-10-07 07:11:50'),(422,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-07 07:13:33'),(423,'student',1,'place_preorder','orders',68,'127.0.0.1','2026-10-07 07:14:06'),(424,'cashier',3,'locked','orders',68,'::1','2026-10-07 07:14:32'),(425,'cashier',3,'status_preparing','orders',68,'::1','2026-10-07 07:14:36'),(426,'cashier',3,'locked','orders',68,'::1','2026-10-07 07:15:12'),(427,'cashier',3,'status_ready','orders',68,'::1','2026-10-07 07:15:14'),(428,'cashier',3,'status_claimed','orders',68,'::1','2026-10-07 07:16:08'),(429,'cashier',3,'logout',NULL,NULL,'::1','2026-10-07 07:17:36'),(430,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-07 10:08:01'),(431,'student',1,'login',NULL,NULL,'::1','2026-10-07 10:11:10'),(432,'student',1,'place_preorder','orders',69,'::1','2026-10-07 10:11:32'),(433,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-07 10:14:11'),(434,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-07 10:26:22'),(435,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-07 10:26:42'),(436,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-07 10:34:04'),(437,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-07 10:45:37'),(438,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-07 11:01:35'),(439,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-07 11:11:59'),(440,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-07 11:12:07'),(441,'cashier',3,'create_walkin_order','orders',70,'127.0.0.1','2026-10-07 11:13:36'),(442,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-07 11:17:16'),(443,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-07 11:17:28'),(444,'cashier',3,'login',NULL,NULL,'::1','2026-10-07 11:22:36'),(445,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-07 11:22:47'),(446,'student',1,'place_preorder','orders',71,'127.0.0.1','2026-10-07 11:23:27'),(447,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-07 11:24:15'),(448,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-07 11:24:39'),(449,'cashier',3,'locked','orders',71,'127.0.0.1','2026-10-07 11:24:52'),(450,'cashier',3,'status_preparing','orders',71,'127.0.0.1','2026-10-07 11:24:55'),(451,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 09:14:46'),(452,'cashier',3,'locked','orders',69,'127.0.0.1','2026-10-08 09:14:51'),(453,'cashier',3,'status_preparing','orders',69,'127.0.0.1','2026-10-08 09:14:53'),(454,'cashier',3,'locked','orders',71,'127.0.0.1','2026-10-08 09:14:53'),(455,'cashier',3,'status_ready','orders',71,'127.0.0.1','2026-10-08 09:14:54'),(456,'cashier',3,'locked','orders',69,'127.0.0.1','2026-10-08 09:14:55'),(457,'cashier',3,'status_ready','orders',69,'127.0.0.1','2026-10-08 09:14:56'),(458,'cashier',3,'status_claimed','orders',71,'127.0.0.1','2026-10-08 09:14:57'),(459,'cashier',3,'status_claimed','orders',69,'127.0.0.1','2026-10-08 09:14:59'),(460,'cashier',3,'create_walkin_order','orders',72,'127.0.0.1','2026-10-08 09:41:43'),(461,'cashier',3,'create_walkin_order','orders',73,'127.0.0.1','2026-10-08 10:34:45'),(462,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 14:05:19'),(463,'cashier',3,'create_walkin_order','orders',74,'127.0.0.1','2026-10-08 14:05:37'),(464,'cashier',3,'create_walkin_order','orders',75,'127.0.0.1','2026-10-08 15:23:30'),(465,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 15:28:15'),(466,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-08 22:54:23'),(467,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-08 22:54:32'),(468,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 22:54:41'),(469,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:36:41'),(470,'cashier',2,'logout_timeout','cashier_sessions',9,NULL,'2026-10-08 23:40:56'),(471,'cashier',2,'logout_timeout','cashier_sessions',10,NULL,'2026-10-08 23:40:56'),(472,'cashier',2,'logout_timeout','cashier_sessions',11,NULL,'2026-10-08 23:40:56'),(473,'cashier',2,'logout_timeout','cashier_sessions',14,NULL,'2026-10-08 23:40:57'),(474,'cashier',4,'logout_timeout','cashier_sessions',16,NULL,'2026-10-08 23:40:57'),(475,'cashier',4,'logout_timeout','cashier_sessions',17,NULL,'2026-10-08 23:40:57'),(476,'cashier',3,'logout_timeout','cashier_sessions',34,NULL,'2026-10-08 23:40:57'),(477,'cashier',3,'logout_timeout','cashier_sessions',41,NULL,'2026-10-08 23:40:57'),(478,'cashier',3,'logout_timeout','cashier_sessions',48,NULL,'2026-10-08 23:40:57'),(479,'cashier',3,'logout_timeout','cashier_sessions',50,NULL,'2026-10-08 23:40:57'),(480,'cashier',3,'logout_timeout','cashier_sessions',53,NULL,'2026-10-08 23:40:57'),(481,'cashier',3,'logout_timeout','cashier_sessions',54,NULL,'2026-10-08 23:40:57'),(482,'cashier',3,'logout_timeout','cashier_sessions',55,NULL,'2026-10-08 23:40:57'),(483,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:40:57'),(484,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:43:04'),(485,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:43:11'),(486,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:43:33'),(487,'cashier',1,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:43:46'),(488,'cashier',1,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:43:56'),(489,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:44:25'),(490,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:49:46'),(491,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:49:51'),(492,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:50:47'),(493,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:51:30'),(494,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:51:46'),(495,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-08 23:54:57'),(496,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-08 23:59:34'),(497,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-09 07:46:42'),(498,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-09 08:11:44'),(499,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-09 08:11:56'),(500,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-09 08:16:56'),(501,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-09 08:39:02'),(502,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-09 08:39:55'),(503,'admin',1,'add_inventory_item','inventory_items',3,'127.0.0.1','2026-10-09 08:44:56'),(504,'admin',1,'add_inventory_item','inventory_items',4,'127.0.0.1','2026-10-09 09:01:31'),(505,'admin',1,'adjust_inventory','inventory_items',3,'127.0.0.1','2026-10-09 09:02:08'),(506,'admin',1,'adjust_inventory','inventory_items',3,'127.0.0.1','2026-10-09 09:02:57'),(507,'admin',1,'adjust_inventory','inventory_items',3,'127.0.0.1','2026-10-09 09:03:05'),(508,'admin',1,'adjust_inventory','inventory_items',3,'127.0.0.1','2026-10-09 09:03:18'),(509,'admin',1,'adjust_inventory','inventory_items',1,'127.0.0.1','2026-10-09 09:03:45'),(510,'admin',1,'add_inventory_item','inventory_items',5,'127.0.0.1','2026-10-09 09:04:08'),(511,'admin',1,'add_inventory_item','inventory_items',6,'127.0.0.1','2026-10-09 09:04:22'),(512,'admin',1,'add_inventory_item','inventory_items',7,'127.0.0.1','2026-10-09 09:04:39'),(513,'admin',1,'add_inventory_item','inventory_items',8,'127.0.0.1','2026-10-09 09:04:52'),(514,'admin',1,'add_inventory_item','inventory_items',9,'127.0.0.1','2026-10-09 09:05:04'),(515,'admin',1,'add_inventory_item','inventory_items',10,'127.0.0.1','2026-10-09 09:05:18'),(516,'admin',1,'add_inventory_item','inventory_items',11,'127.0.0.1','2026-10-09 09:05:29'),(517,'admin',1,'add_inventory_item','inventory_items',12,'127.0.0.1','2026-10-09 09:05:42'),(518,'admin',1,'add_inventory_item','inventory_items',13,'127.0.0.1','2026-10-09 09:05:53'),(519,'admin',1,'add_inventory_item','inventory_items',14,'127.0.0.1','2026-10-09 09:06:07'),(520,'admin',1,'add_inventory_item','inventory_items',15,'127.0.0.1','2026-10-09 09:07:07'),(521,'admin',1,'add_inventory_item','inventory_items',16,'127.0.0.1','2026-10-09 09:07:26'),(522,'admin',1,'add_inventory_item','inventory_items',17,'127.0.0.1','2026-10-09 09:07:57'),(523,'admin',1,'add_inventory_item','inventory_items',18,'127.0.0.1','2026-10-09 09:08:10'),(524,'admin',1,'add_inventory_item','inventory_items',19,'127.0.0.1','2026-10-09 09:08:49'),(525,'admin',1,'add_inventory_item','inventory_items',20,'127.0.0.1','2026-10-09 09:09:07'),(526,'admin',1,'add_inventory_item','inventory_items',21,'127.0.0.1','2026-10-09 09:09:22'),(527,'admin',1,'add_inventory_item','inventory_items',22,'127.0.0.1','2026-10-09 09:09:35'),(528,'admin',1,'add_inventory_item','inventory_items',23,'127.0.0.1','2026-10-09 09:09:50'),(529,'admin',1,'add_inventory_item','inventory_items',24,'127.0.0.1','2026-10-09 09:10:05'),(530,'admin',1,'add_inventory_item','inventory_items',25,'127.0.0.1','2026-10-09 09:10:19'),(531,'admin',1,'add_inventory_item','inventory_items',26,'127.0.0.1','2026-10-09 09:10:41'),(532,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-09 09:12:32'),(533,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-09 09:12:43'),(534,'admin',1,'add_inventory_item','inventory_items',27,'127.0.0.1','2026-10-09 09:13:19'),(535,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-09 09:14:54'),(536,'admin',1,'add_inventory_item','inventory_items',28,'127.0.0.1','2026-10-09 09:17:01'),(537,'admin',1,'add_inventory_item','inventory_items',29,'127.0.0.1','2026-10-09 09:18:21'),(538,'admin',1,'add_inventory_item','inventory_items',30,'127.0.0.1','2026-10-09 09:18:45'),(539,'admin',1,'add_inventory_item','inventory_items',31,'127.0.0.1','2026-10-09 09:19:00'),(540,'admin',1,'add_inventory_item','inventory_items',32,'127.0.0.1','2026-10-09 09:19:43'),(541,'admin',1,'add_inventory_item','inventory_items',33,'127.0.0.1','2026-10-09 09:19:56'),(542,'admin',1,'add_inventory_item','inventory_items',34,'127.0.0.1','2026-10-09 09:20:16'),(543,'admin',1,'add_inventory_item','inventory_items',35,'127.0.0.1','2026-10-09 09:20:31'),(544,'admin',1,'add_inventory_item','inventory_items',36,'127.0.0.1','2026-10-09 09:20:53'),(545,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-09 10:02:37'),(546,'student',3,'register',NULL,NULL,'::1','2026-10-09 20:57:09'),(547,'student',3,'email_verified',NULL,NULL,'::1','2026-10-09 20:58:10'),(548,'student',3,'login',NULL,NULL,'::1','2026-10-09 20:58:19'),(549,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-11 09:35:05'),(550,'cashier',3,'login',NULL,NULL,'::1','2026-10-11 09:35:51'),(551,'student',1,'place_preorder','orders',76,'127.0.0.1','2026-10-11 09:37:38'),(552,'cashier',3,'locked','orders',76,'::1','2026-10-11 09:41:07'),(553,'cashier',3,'unlocked','orders',76,'::1','2026-10-11 09:41:09'),(554,'cashier',3,'locked','orders',76,'::1','2026-10-11 09:41:17'),(555,'cashier',3,'unlocked','orders',76,'::1','2026-10-11 09:41:24'),(556,'cashier',3,'locked','orders',76,'::1','2026-10-11 09:41:27'),(557,'cashier',3,'status_preparing','orders',76,'::1','2026-10-11 09:41:28'),(558,'cashier',3,'locked','orders',76,'::1','2026-10-11 09:41:29'),(559,'cashier',3,'status_ready','orders',76,'::1','2026-10-11 09:41:30'),(560,'cashier',3,'status_claimed','orders',76,'::1','2026-10-11 09:41:33'),(561,'cashier',3,'create_walkin_order','orders',77,'::1','2026-10-11 09:44:02'),(562,'cashier',3,'logout',NULL,NULL,'::1','2026-10-11 09:44:52'),(563,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-11 09:48:58'),(564,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-19 07:45:20'),(565,'admin',1,'adjust_inventory','inventory_items',2,'127.0.0.1','2026-10-19 07:55:54'),(566,'student',1,'login',NULL,NULL,'::1','2026-10-19 07:57:05'),(567,'student',1,'place_preorder','orders',78,'::1','2026-10-19 07:58:11'),(568,'cashier',3,'login',NULL,NULL,'::1','2026-10-19 07:58:41'),(569,'cashier',3,'locked','orders',78,'::1','2026-10-19 07:59:01'),(570,'cashier',3,'status_preparing','orders',78,'::1','2026-10-19 07:59:03'),(571,'cashier',3,'locked','orders',78,'::1','2026-10-19 07:59:12'),(572,'cashier',3,'status_ready','orders',78,'::1','2026-10-19 07:59:12'),(573,'cashier',3,'status_claimed','orders',78,'::1','2026-10-19 07:59:53'),(574,'student',1,'place_preorder','orders',79,'::1','2026-10-19 08:01:14'),(575,'cashier',3,'locked','orders',79,'::1','2026-10-19 08:01:21'),(576,'cashier',3,'status_preparing','orders',79,'::1','2026-10-19 08:01:22'),(577,'cashier',3,'locked','orders',79,'::1','2026-10-19 08:01:22'),(578,'cashier',3,'status_ready','orders',79,'::1','2026-10-19 08:01:23'),(579,'cashier',3,'status_claimed','orders',79,'::1','2026-10-19 08:01:26'),(580,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-19 09:27:04'),(581,'cashier',3,'logout',NULL,NULL,'::1','2026-10-19 09:27:10'),(582,'student',1,'login',NULL,NULL,'::1','2026-10-21 09:13:01'),(583,'student',1,'place_preorder','orders',80,'::1','2026-10-21 09:13:53'),(584,'student',1,'logout',NULL,NULL,'::1','2026-10-21 09:14:36'),(585,'student',1,'login',NULL,NULL,'::1','2026-10-21 09:14:46'),(586,'student',1,'login',NULL,NULL,'::1','2026-10-21 09:15:28'),(587,'cashier',3,'login',NULL,NULL,'::1','2026-10-21 09:15:50'),(588,'cashier',3,'locked','orders',80,'::1','2026-10-21 09:15:57'),(589,'cashier',3,'status_preparing','orders',80,'::1','2026-10-21 09:15:59'),(590,'cashier',3,'locked','orders',80,'::1','2026-10-21 09:16:00'),(591,'cashier',3,'status_ready','orders',80,'::1','2026-10-21 09:16:02'),(592,'cashier',3,'status_claimed','orders',80,'::1','2026-10-21 09:16:10'),(593,'student',1,'place_preorder','orders',81,'::1','2026-10-21 09:17:53'),(594,'cashier',3,'locked','orders',81,'::1','2026-10-21 09:18:02'),(595,'cashier',3,'status_preparing','orders',81,'::1','2026-10-21 09:18:03'),(596,'cashier',3,'locked','orders',81,'::1','2026-10-21 09:18:05'),(597,'cashier',3,'status_ready','orders',81,'::1','2026-10-21 09:18:07'),(598,'cashier',3,'status_claimed','orders',81,'::1','2026-10-21 09:18:10'),(599,'student',1,'logout',NULL,NULL,'::1','2026-10-21 09:28:16'),(600,'cashier',3,'logout',NULL,NULL,'::1','2026-10-21 09:40:43'),(601,'admin',1,'login',NULL,NULL,'::1','2026-10-21 09:40:57'),(602,'admin',1,'update_loyalty_settings',NULL,NULL,'::1','2026-10-21 09:42:34'),(603,'admin',1,'update_loyalty_settings',NULL,NULL,'::1','2026-10-21 09:44:15'),(604,'admin',1,'update_loyalty_settings',NULL,NULL,'::1','2026-10-21 09:44:27'),(605,'cashier',3,'login',NULL,NULL,'::1','2026-10-21 09:45:40'),(606,'admin',1,'adjust_inventory','inventory_items',18,'::1','2026-10-21 09:47:17'),(607,'student',1,'login',NULL,NULL,'::1','2026-10-21 09:50:00'),(608,'admin',1,'adjust_inventory','inventory_items',18,'::1','2026-10-21 09:53:20'),(609,'admin',1,'login',NULL,NULL,'::1','2026-10-21 09:55:57'),(610,'admin',1,'logout',NULL,NULL,'::1','2026-10-21 09:56:27'),(611,'cashier',3,'login',NULL,NULL,'::1','2026-10-21 09:56:34'),(612,'cashier',3,'logout',NULL,NULL,'::1','2026-10-21 10:10:22'),(613,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 11:10:36'),(614,'admin',1,'adjust_inventory','inventory_items',27,'127.0.0.1','2026-10-21 11:11:02'),(615,'student',1,'login',NULL,NULL,'::1','2026-10-21 11:12:29'),(616,'student',1,'place_preorder','orders',83,'::1','2026-10-21 11:13:10'),(617,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-21 11:13:16'),(618,'cashier',3,'logout_timeout','cashier_sessions',69,NULL,'2026-10-21 11:13:23'),(619,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 11:13:23'),(620,'cashier',3,'locked','orders',83,'127.0.0.1','2026-10-21 11:13:30'),(621,'cashier',3,'status_preparing','orders',83,'127.0.0.1','2026-10-21 11:13:32'),(622,'cashier',3,'locked','orders',83,'127.0.0.1','2026-10-21 11:13:37'),(623,'cashier',3,'status_ready','orders',83,'127.0.0.1','2026-10-21 11:13:39'),(624,'cashier',3,'status_claimed','orders',83,'127.0.0.1','2026-10-21 11:14:31'),(625,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-21 11:14:50'),(626,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 11:14:54'),(627,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-21 11:16:45'),(628,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 11:16:59'),(629,'admin',1,'adjust_inventory','inventory_items',28,'127.0.0.1','2026-10-21 11:42:25'),(630,'admin',1,'adjust_inventory','inventory_items',27,'127.0.0.1','2026-10-21 11:43:15'),(631,'admin',1,'adjust_inventory','inventory_items',28,'127.0.0.1','2026-10-21 11:43:22'),(632,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-21 11:48:10'),(633,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 12:06:41'),(634,'student',1,'login',NULL,NULL,'::1','2026-10-21 12:07:12'),(635,'admin',1,'adjust_inventory','inventory_items',27,'127.0.0.1','2026-10-21 12:07:25'),(636,'admin',1,'adjust_inventory','inventory_items',28,'127.0.0.1','2026-10-21 12:07:39'),(637,'admin',1,'adjust_inventory','inventory_items',28,'127.0.0.1','2026-10-21 12:08:42'),(638,'admin',1,'adjust_inventory','inventory_items',27,'127.0.0.1','2026-10-21 12:08:49'),(639,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 14:30:10'),(640,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-21 14:31:22'),(641,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 14:31:59'),(642,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-21 14:32:50'),(643,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 14:32:59'),(644,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-21 14:56:59'),(645,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 14:57:52'),(646,'admin',1,'reopen_cash_drawer','cash_drawer_days',3,'127.0.0.1','2026-10-21 14:58:12'),(647,'admin',1,'logout',NULL,NULL,'127.0.0.1','2026-10-21 14:58:31'),(648,'admin',1,'login',NULL,NULL,'127.0.0.1','2026-10-21 14:58:56'),(649,'cashier',3,'login',NULL,NULL,'::1','2026-10-21 14:59:06'),(650,'admin',1,'reopen_cash_drawer','cash_drawer_days',3,'127.0.0.1','2026-10-21 15:02:43'),(651,'cashier',3,'create_walkin_order','orders',84,'::1','2026-10-21 15:05:15'),(652,'cashier',3,'logout',NULL,NULL,'::1','2026-10-21 15:09:49'),(653,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 15:47:27'),(654,'student',1,'login',NULL,NULL,'::1','2026-10-21 16:07:50'),(655,'admin',1,'login',NULL,NULL,'::1','2026-10-21 16:11:31'),(656,'cashier',3,'create_walkin_order','orders',85,'127.0.0.1','2026-10-21 16:12:02'),(657,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-21 16:12:32'),(658,'cashier',3,'logout',NULL,NULL,'127.0.0.1','2026-10-21 16:43:40'),(659,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-21 16:58:09'),(660,'student',1,'login',NULL,NULL,'::1','2026-10-21 16:58:44'),(661,'student',1,'logout',NULL,NULL,'::1','2026-10-21 17:25:50'),(662,'admin',1,'create_cashier',NULL,NULL,'::1','2026-10-21 17:27:40'),(663,'cashier',3,'create_walkin_order','orders',86,'127.0.0.1','2026-10-21 17:33:24'),(664,'cashier',3,'create_walkin_order','orders',87,'127.0.0.1','2026-10-21 17:35:38'),(665,'student',1,'login',NULL,NULL,'::1','2026-10-21 17:37:11'),(666,'student',1,'place_preorder','orders',88,'::1','2026-10-21 17:37:55'),(667,'cashier',3,'locked','orders',88,'127.0.0.1','2026-10-21 17:38:14'),(668,'cashier',3,'status_preparing','orders',88,'127.0.0.1','2026-10-21 17:38:16'),(669,'cashier',3,'locked','orders',88,'127.0.0.1','2026-10-21 17:41:55'),(670,'cashier',3,'status_ready','orders',88,'127.0.0.1','2026-10-21 17:41:57'),(671,'cashier',3,'status_claimed','orders',88,'127.0.0.1','2026-10-21 17:42:17'),(672,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-21 18:04:50'),(673,'cashier',1,'login',NULL,NULL,'::1','2026-10-21 18:22:55'),(674,'cashier',3,'logout_timeout','cashier_sessions',77,NULL,'2026-10-21 22:31:37'),(675,'cashier',1,'logout_timeout','cashier_sessions',78,NULL,'2026-10-21 22:31:37'),(676,'cashier',3,'login',NULL,NULL,'::1','2026-10-21 22:31:37'),(677,'cashier',3,'logout',NULL,NULL,'::1','2026-10-21 22:32:24'),(678,'admin',1,'login',NULL,NULL,'::1','2026-10-21 22:32:52'),(679,'admin',1,'logout',NULL,NULL,'::1','2026-10-21 22:35:30'),(680,'admin',1,'login',NULL,NULL,'::1','2026-10-21 22:45:24'),(681,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-21 22:48:38'),(682,'admin',1,'logout',NULL,NULL,'::1','2026-10-21 23:02:52'),(683,'admin',1,'login',NULL,NULL,'::1','2026-10-21 23:04:09'),(684,'student',1,'login',NULL,NULL,'::1','2026-10-21 23:14:25'),(685,'student',1,'logout',NULL,NULL,'::1','2026-10-21 23:15:08'),(686,'student',1,'login',NULL,NULL,'::1','2026-10-21 23:16:20'),(687,'admin',1,'logout',NULL,NULL,'::1','2026-10-21 23:19:54'),(688,'student',1,'logout',NULL,NULL,'::1','2026-10-21 23:20:15'),(689,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-22 10:37:42'),(690,'admin',1,'login',NULL,NULL,'::1','2026-10-22 10:39:08'),(691,'admin',1,'open_cash_drawer','cash_drawer_days',4,'::1','2026-10-22 10:39:17'),(692,'student',1,'login',NULL,NULL,'::1','2026-10-22 10:42:14'),(693,'student',1,'place_preorder','orders',89,'::1','2026-10-22 10:42:40'),(694,'cashier',3,'locked','orders',89,'127.0.0.1','2026-10-22 10:49:27'),(695,'cashier',3,'unlocked','orders',89,'127.0.0.1','2026-10-22 10:49:29'),(696,'cashier',3,'locked','orders',89,'127.0.0.1','2026-10-22 10:55:08'),(697,'cashier',3,'status_preparing','orders',89,'127.0.0.1','2026-10-22 10:55:10'),(698,'cashier',3,'locked','orders',89,'127.0.0.1','2026-10-22 10:57:58'),(699,'cashier',3,'status_ready','orders',89,'127.0.0.1','2026-10-22 10:57:59'),(700,'cashier',3,'status_claimed','orders',89,'127.0.0.1','2026-10-22 10:58:42'),(701,'student',1,'place_preorder','orders',90,'::1','2026-10-22 11:00:07'),(702,'cashier',3,'locked','orders',90,'127.0.0.1','2026-10-22 11:12:54'),(703,'cashier',3,'status_preparing','orders',90,'127.0.0.1','2026-10-22 11:12:55'),(704,'cashier',3,'locked','orders',90,'127.0.0.1','2026-10-22 11:12:56'),(705,'cashier',3,'status_ready','orders',90,'127.0.0.1','2026-10-22 11:12:57'),(706,'cashier',3,'status_claimed','orders',90,'127.0.0.1','2026-10-22 11:13:08'),(707,'student',1,'place_preorder','orders',91,'::1','2026-10-22 11:15:11'),(708,'cashier',3,'locked','orders',91,'127.0.0.1','2026-10-22 11:25:14'),(709,'cashier',3,'status_preparing','orders',91,'127.0.0.1','2026-10-22 11:25:15'),(710,'cashier',3,'locked','orders',91,'127.0.0.1','2026-10-22 11:26:50'),(711,'cashier',3,'status_ready','orders',91,'127.0.0.1','2026-10-22 11:26:51'),(712,'cashier',3,'unlocked','orders',91,'127.0.0.1','2026-10-22 11:27:17'),(713,'cashier',3,'unlocked','orders',91,'127.0.0.1','2026-10-22 11:27:20'),(714,'cashier',3,'status_claimed','orders',91,'127.0.0.1','2026-10-22 11:27:21'),(715,'student',1,'place_preorder','orders',92,'::1','2026-10-22 11:30:28'),(716,'student',1,'place_preorder','orders',93,'::1','2026-10-22 11:49:56'),(717,'cashier',3,'locked','orders',93,'127.0.0.1','2026-10-22 12:01:26'),(718,'cashier',3,'status_preparing','orders',93,'127.0.0.1','2026-10-22 12:01:27'),(719,'cashier',3,'locked','orders',93,'127.0.0.1','2026-10-22 12:01:29'),(720,'cashier',3,'status_ready','orders',93,'127.0.0.1','2026-10-22 12:01:31'),(721,'cashier',3,'status_claimed','orders',93,'127.0.0.1','2026-10-22 12:01:34'),(722,'student',1,'login',NULL,NULL,'::1','2026-10-22 12:04:38'),(723,'student',1,'place_preorder','orders',94,'::1','2026-10-22 12:05:39'),(724,'cashier',3,'locked','orders',94,'127.0.0.1','2026-10-22 12:21:50'),(725,'cashier',3,'status_preparing','orders',94,'127.0.0.1','2026-10-22 12:21:51'),(726,'cashier',3,'locked','orders',94,'127.0.0.1','2026-10-22 12:21:53'),(727,'cashier',3,'status_ready','orders',94,'127.0.0.1','2026-10-22 12:21:54'),(728,'cashier',3,'status_claimed','orders',94,'127.0.0.1','2026-10-22 12:21:57'),(729,'student',1,'place_preorder','orders',95,'::1','2026-10-22 12:23:32'),(730,'cashier',3,'locked','orders',95,'127.0.0.1','2026-10-22 12:25:16'),(731,'cashier',3,'status_preparing','orders',95,'127.0.0.1','2026-10-22 12:25:17'),(732,'cashier',3,'locked','orders',95,'127.0.0.1','2026-10-22 12:25:20'),(733,'cashier',3,'status_ready','orders',95,'127.0.0.1','2026-10-22 12:25:21'),(734,'cashier',3,'status_claimed','orders',95,'127.0.0.1','2026-10-22 12:25:24'),(735,'student',1,'place_preorder','orders',96,'::1','2026-10-22 12:25:36'),(736,'cashier',3,'locked','orders',96,'127.0.0.1','2026-10-22 12:27:38'),(737,'cashier',3,'status_preparing','orders',96,'127.0.0.1','2026-10-22 12:27:40'),(738,'cashier',3,'locked','orders',96,'127.0.0.1','2026-10-22 12:28:27'),(739,'cashier',3,'status_ready','orders',96,'127.0.0.1','2026-10-22 12:28:29'),(740,'cashier',3,'status_claimed','orders',96,'127.0.0.1','2026-10-22 12:28:55'),(741,'student',1,'place_preorder','orders',97,'::1','2026-10-22 12:29:53'),(742,'cashier',3,'locked','orders',97,'127.0.0.1','2026-10-22 13:04:32'),(743,'cashier',3,'status_preparing','orders',97,'127.0.0.1','2026-10-22 13:04:35'),(744,'cashier',3,'locked','orders',97,'127.0.0.1','2026-10-22 13:04:37'),(745,'cashier',3,'status_ready','orders',97,'127.0.0.1','2026-10-22 13:04:38'),(746,'cashier',3,'status_claimed','orders',97,'127.0.0.1','2026-10-22 13:04:41'),(747,'cashier',3,'login',NULL,NULL,'127.0.0.1','2026-10-22 13:17:31'),(748,'student',1,'login',NULL,NULL,'::1','2026-10-22 13:18:10'),(749,'student',1,'logout',NULL,NULL,'::1','2026-10-22 13:28:15'),(750,'student',1,'login',NULL,NULL,'::1','2026-10-22 13:31:08'),(751,'student',1,'logout',NULL,NULL,'::1','2026-10-22 13:32:35'),(752,'student',1,'login',NULL,NULL,'::1','2026-10-22 13:34:39'),(753,'student',1,'place_preorder','orders',98,'::1','2026-10-22 13:37:57'),(754,'cashier',3,'locked','orders',98,'127.0.0.1','2026-10-22 13:40:36'),(755,'cashier',3,'status_preparing','orders',98,'127.0.0.1','2026-10-22 13:40:37'),(756,'cashier',3,'locked','orders',98,'127.0.0.1','2026-10-22 13:40:40'),(757,'cashier',3,'status_ready','orders',98,'127.0.0.1','2026-10-22 13:40:41'),(758,'cashier',3,'status_claimed','orders',98,'127.0.0.1','2026-10-22 13:40:43'),(759,'admin',1,'login',NULL,NULL,'::1','2026-10-22 13:41:35'),(760,'cashier',3,'create_walkin_order','orders',99,'127.0.0.1','2026-10-22 13:56:58'),(761,'admin',1,'reopen_cash_drawer','cash_drawer_days',4,'::1','2026-10-22 13:59:15'),(762,'cashier',3,'logout_timeout','cashier_sessions',80,NULL,'2026-10-22 14:08:41'),(763,'admin',1,'create_size','size_options',3,'::1','2026-10-22 14:16:10'),(764,'admin',1,'login',NULL,NULL,'::1','2026-10-22 17:46:59'),(765,'cashier',3,'logout_timeout','cashier_sessions',81,NULL,'2026-10-22 17:47:33'),(766,'cashier',3,'login',NULL,NULL,'::1','2026-10-22 17:47:33'),(767,'student',1,'login',NULL,NULL,'127.0.0.1','2026-10-22 17:48:18'),(768,'student',1,'logout',NULL,NULL,'127.0.0.1','2026-10-22 18:20:22'),(769,'student',4,'register',NULL,NULL,'127.0.0.1','2026-10-22 18:24:15'),(770,'student',5,'register',NULL,NULL,'127.0.0.1','2026-10-22 18:25:48'),(771,'student',5,'email_verified',NULL,NULL,'127.0.0.1','2026-10-22 18:26:09'),(772,'student',5,'login',NULL,NULL,'127.0.0.1','2026-10-22 18:26:37'),(773,'admin',1,'update_settings',NULL,NULL,'::1','2026-10-22 18:33:12'),(774,'admin',1,'update_settings',NULL,NULL,'::1','2026-10-22 18:33:15'),(775,'student',5,'place_preorder','orders',100,'127.0.0.1','2026-10-22 18:41:07'),(776,'cashier',3,'locked','orders',100,'::1','2026-10-22 18:45:23'),(777,'cashier',3,'status_preparing','orders',100,'::1','2026-10-22 18:45:26'),(778,'cashier',3,'locked','orders',100,'::1','2026-10-22 18:46:31'),(779,'cashier',3,'status_ready','orders',100,'::1','2026-10-22 18:46:33'),(780,'student',1,'login',NULL,NULL,'::1','2026-10-22 18:49:37'),(781,'student',1,'place_preorder','orders',101,'::1','2026-10-22 18:49:52'),(782,'cashier',3,'unlocked','orders',100,'::1','2026-10-22 18:50:40'),(783,'cashier',3,'status_claimed','orders',100,'::1','2026-10-22 18:55:31'),(784,'cashier',3,'locked','orders',101,'::1','2026-10-22 18:56:08'),(785,'cashier',3,'status_preparing','orders',101,'::1','2026-10-22 18:56:09'),(786,'cashier',3,'locked','orders',101,'::1','2026-10-22 18:56:09'),(787,'cashier',3,'status_ready','orders',101,'::1','2026-10-22 18:56:11'),(788,'cashier',3,'locked','orders',92,'::1','2026-10-22 18:58:57'),(789,'cashier',3,'status_preparing','orders',92,'::1','2026-10-22 18:59:00'),(790,'cashier',3,'locked','orders',92,'::1','2026-10-22 19:00:37'),(791,'cashier',3,'status_ready','orders',92,'::1','2026-10-22 19:00:38'),(792,'cashier',3,'status_claimed','orders',92,'::1','2026-10-22 19:00:40'),(793,'cashier',3,'status_claimed','orders',101,'::1','2026-10-22 19:00:41'),(794,'cashier',3,'create_walkin_order','orders',102,'::1','2026-10-22 19:14:59'),(795,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-22 19:16:00'),(796,'admin',1,'logout',NULL,NULL,'::1','2026-10-22 19:17:45'),(797,'admin',1,'login',NULL,NULL,'::1','2026-10-22 19:18:04'),(798,'cashier',3,'logout',NULL,NULL,'::1','2026-10-22 19:20:37'),(799,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:08:29'),(800,'student',1,'logout',NULL,NULL,'::1','2026-10-23 07:09:09'),(801,'admin',1,'login',NULL,NULL,'::1','2026-10-23 07:09:30'),(802,'cashier',3,'login',NULL,NULL,'::1','2026-10-23 07:10:06'),(803,'admin',1,'open_cash_drawer','cash_drawer_days',5,'::1','2026-10-23 07:10:24'),(804,'admin',1,'logout',NULL,NULL,'::1','2026-10-23 07:10:48'),(805,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:10:59'),(806,'student',1,'place_preorder','orders',103,'::1','2026-10-23 07:17:19'),(807,'student',1,'place_preorder','orders',104,'::1','2026-10-23 07:17:28'),(808,'cashier',3,'logout',NULL,NULL,'::1','2026-10-23 07:17:43'),(809,'admin',1,'login',NULL,NULL,'::1','2026-10-23 07:17:54'),(810,'admin',1,'delete_size','size_options',3,'::1','2026-10-23 07:18:10'),(811,'student',1,'place_preorder','orders',105,'::1','2026-10-23 07:18:58'),(812,'student',1,'place_preorder','orders',106,'::1','2026-10-23 07:20:38'),(813,'admin',1,'logout',NULL,NULL,'::1','2026-10-23 07:33:59'),(814,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:47:32'),(815,'student',1,'place_preorder','orders',107,'::1','2026-10-23 07:47:45'),(816,'student',1,'place_preorder','orders',108,'::1','2026-10-23 07:47:49'),(817,'student',1,'place_preorder','orders',109,'::1','2026-10-23 07:50:24'),(818,'student',1,'paymongo_paid','orders',109,'::1','2026-10-23 07:51:47'),(819,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:52:02'),(820,'cashier',3,'login',NULL,NULL,'::1','2026-10-23 07:52:49'),(821,'cashier',3,'status_cancelled','orders',108,'::1','2026-10-23 07:53:35'),(822,'cashier',3,'status_cancelled','orders',107,'::1','2026-10-23 07:53:36'),(823,'cashier',3,'locked','orders',109,'::1','2026-10-23 07:53:47'),(824,'cashier',3,'status_preparing','orders',109,'::1','2026-10-23 07:53:47'),(825,'cashier',3,'locked','orders',109,'::1','2026-10-23 07:53:48'),(826,'cashier',3,'status_ready','orders',109,'::1','2026-10-23 07:53:49'),(827,'cashier',3,'status_claimed','orders',109,'::1','2026-10-23 07:53:51'),(828,'student',1,'place_preorder','orders',110,'::1','2026-10-23 07:54:03'),(829,'student',1,'paymongo_paid','orders',110,'::1','2026-10-23 07:54:23'),(830,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:54:32'),(831,'cashier',3,'locked','orders',110,'::1','2026-10-23 07:55:07'),(832,'cashier',3,'status_preparing','orders',110,'::1','2026-10-23 07:55:07'),(833,'cashier',3,'locked','orders',110,'::1','2026-10-23 07:55:08'),(834,'cashier',3,'status_ready','orders',110,'::1','2026-10-23 07:55:09'),(835,'cashier',3,'status_claimed','orders',110,'::1','2026-10-23 07:55:12'),(836,'student',1,'place_preorder','orders',111,'::1','2026-10-23 07:56:46'),(837,'student',1,'paymongo_paid','orders',111,'::1','2026-10-23 07:57:01'),(838,'student',1,'login',NULL,NULL,'::1','2026-10-23 07:57:29'),(839,'cashier',3,'locked','orders',111,'::1','2026-10-23 08:10:07'),(840,'cashier',3,'status_preparing','orders',111,'::1','2026-10-23 08:10:07'),(841,'student',1,'place_preorder','orders',112,'::1','2026-10-23 08:10:36'),(842,'student',1,'login',NULL,NULL,'::1','2026-10-23 08:11:12'),(843,'cashier',3,'locked','orders',111,'::1','2026-10-23 08:11:21'),(844,'cashier',3,'status_ready','orders',111,'::1','2026-10-23 08:11:22'),(845,'cashier',3,'status_cancelled','orders',112,'::1','2026-10-23 08:11:39'),(846,'cashier',3,'status_claimed','orders',111,'::1','2026-10-23 08:11:53'),(847,'student',1,'logout',NULL,NULL,'::1','2026-10-23 08:12:55'),(848,'student',1,'login',NULL,NULL,'::1','2026-10-23 08:13:04'),(849,'student',1,'place_preorder','orders',113,'::1','2026-10-23 08:13:30'),(850,'student',1,'paymongo_paid','orders',113,'::1','2026-10-23 08:13:42'),(851,'cashier',3,'locked','orders',113,'::1','2026-10-23 08:15:36'),(852,'cashier',3,'status_preparing','orders',113,'::1','2026-10-23 08:15:37'),(853,'cashier',3,'locked','orders',113,'::1','2026-10-23 08:15:40'),(854,'cashier',3,'status_ready','orders',113,'::1','2026-10-23 08:15:42'),(855,'cashier',3,'status_claimed','orders',113,'::1','2026-10-23 08:15:59'),(856,'student',1,'logout',NULL,NULL,'::1','2026-10-23 08:17:53'),(857,'admin',1,'login',NULL,NULL,'::1','2026-10-23 08:18:13'),(858,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-23 09:54:11'),(859,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-23 09:54:11'),(860,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-23 09:54:11'),(861,'admin',1,'logout_timeout',NULL,NULL,'::1','2026-10-23 09:59:20'),(862,'admin',1,'login',NULL,NULL,'::1','2026-10-23 09:59:34'),(863,'admin',1,'logout',NULL,NULL,'::1','2026-10-23 10:08:54'),(864,'cashier',3,'login',NULL,NULL,'::1','2026-10-23 10:11:48'),(865,'cashier',3,'create_x_reading','cash_register_readings',1,'::1','2026-10-23 10:12:44'),(866,'cashier',3,'create_x_reading','cash_register_readings',2,'::1','2026-10-23 10:13:03'),(867,'cashier',3,'create_x_reading','cash_register_readings',3,'::1','2026-10-23 10:13:16'),(868,'cashier',3,'create_x_reading','cash_register_readings',4,'::1','2026-10-23 10:17:34'),(869,'cashier',3,'create_x_reading','cash_register_readings',5,'::1','2026-10-23 10:18:48'),(870,'cashier',3,'create_walkin_order','orders',114,'::1','2026-10-23 10:19:33'),(871,'cashier',3,'create_x_reading','cash_register_readings',6,'::1','2026-10-23 10:19:46'),(872,'cashier',3,'create_x_reading','cash_register_readings',7,'::1','2026-10-23 10:20:28'),(873,'cashier',3,'create_x_reading','cash_register_readings',8,'::1','2026-10-23 10:25:18'),(874,'cashier',3,'logout',NULL,NULL,'::1','2026-10-23 10:26:18'),(875,'admin',1,'login',NULL,NULL,'::1','2026-10-23 10:26:28'),(876,'admin',1,'create_x_reading','cash_register_readings',9,'::1','2026-10-23 10:26:41'),(877,'admin',1,'logout',NULL,NULL,'::1','2026-10-23 11:43:23'),(878,'student',1,'login',NULL,NULL,'::1','2026-10-23 13:15:30'),(879,'student',1,'place_preorder','orders',115,'::1','2026-10-23 13:16:11'),(880,'student',1,'paymongo_paid','orders',115,'::1','2026-10-23 13:16:36'),(881,'cashier',3,'login',NULL,NULL,'::1','2026-10-23 13:17:49'),(882,'cashier',3,'locked','orders',115,'::1','2026-10-23 13:18:02'),(883,'cashier',3,'status_preparing','orders',115,'::1','2026-10-23 13:18:02'),(884,'cashier',3,'locked','orders',115,'::1','2026-10-23 13:18:21'),(885,'cashier',3,'status_ready','orders',115,'::1','2026-10-23 13:18:22'),(886,'cashier',3,'status_claimed','orders',115,'::1','2026-10-23 13:18:43'),(887,'student',1,'logout',NULL,NULL,'::1','2026-10-23 13:27:43'),(888,'cashier',3,'logout',NULL,NULL,'::1','2026-10-23 13:42:48'),(889,'admin',1,'login',NULL,NULL,'::1','2026-10-23 13:42:58'),(890,'admin',1,'edit_inventory_item','inventory_items',23,'::1','2026-10-23 14:04:43'),(891,'student',1,'login',NULL,NULL,'::1','2026-10-23 14:28:16'),(892,'student',1,'logout',NULL,NULL,'::1','2026-10-23 14:33:44'),(893,'admin',1,'logout',NULL,NULL,'::1','2026-10-23 14:33:51'),(894,'student',1,'login',NULL,NULL,'::1','2026-10-23 14:34:03'),(895,'student',1,'logout',NULL,NULL,'::1','2026-10-23 14:34:54'),(896,'admin',1,'login',NULL,NULL,'::1','2026-10-24 06:33:27'),(897,'admin',1,'logout',NULL,NULL,'::1','2026-10-24 07:10:22'),(898,'cashier',3,'login',NULL,NULL,'::1','2026-10-24 07:10:51'),(899,'cashier',3,'create_z_reading','cash_register_readings',10,'::1','2026-10-24 07:11:07'),(900,'cashier',3,'logout',NULL,NULL,'::1','2026-10-24 07:11:25'),(901,'admin',1,'login',NULL,NULL,'::1','2026-10-24 07:11:34'),(902,'admin',1,'open_cash_drawer','cash_drawer_days',6,'::1','2026-10-24 07:11:41'),(903,'admin',1,'logout',NULL,NULL,'::1','2026-10-24 07:15:24'),(904,'cashier',3,'login',NULL,NULL,'::1','2026-10-24 07:15:30'),(905,'cashier',3,'create_walkin_order','orders',116,'::1','2026-10-24 07:15:42'),(906,'cashier',3,'logout',NULL,NULL,'::1','2026-10-24 07:15:50'),(907,'admin',1,'login',NULL,NULL,'::1','2026-10-24 07:15:56'),(908,'admin',1,'logout',NULL,NULL,'::1','2026-10-24 07:29:20'),(909,'cashier',3,'login',NULL,NULL,'::1','2026-10-24 07:29:28'),(910,'cashier',3,'logout',NULL,NULL,'::1','2026-10-24 08:27:00'),(911,'student',1,'login',NULL,NULL,'::1','2026-10-24 21:14:32'),(912,'student',1,'logout',NULL,NULL,'::1','2026-10-24 21:25:51'),(913,'cashier',3,'login',NULL,NULL,'::1','2026-10-24 21:26:03'),(914,'cashier',3,'create_z_reading','cash_register_readings',11,'::1','2026-10-24 21:26:27'),(915,'cashier',3,'create_z_reading','cash_register_readings',12,'::1','2026-10-24 21:26:50'),(916,'cashier',3,'logout',NULL,NULL,'::1','2026-10-24 21:27:04'),(917,'admin',1,'login',NULL,NULL,'::1','2026-10-25 10:18:49'),(918,'admin',1,'open_cash_drawer','cash_drawer_days',7,'::1','2026-10-25 10:19:16'),(919,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 10:22:41'),(920,'student',1,'login',NULL,NULL,'::1','2026-10-25 10:49:13'),(921,'student',1,'place_preorder','orders',117,'::1','2026-10-25 10:49:18'),(922,'student',1,'logout',NULL,NULL,'::1','2026-10-25 10:50:40'),(923,'cashier',3,'login',NULL,NULL,'::1','2026-10-25 10:50:49'),(924,'cashier',3,'status_cancelled','orders',117,'::1','2026-10-25 10:56:41'),(925,'cashier',3,'logout',NULL,NULL,'::1','2026-10-25 10:57:45'),(926,'student',1,'login',NULL,NULL,'::1','2026-10-25 10:58:02'),(927,'student',1,'place_preorder','orders',118,'::1','2026-10-25 10:58:13'),(928,'student',1,'paymongo_paid','orders',118,'::1','2026-10-25 10:58:28'),(929,'student',1,'place_preorder','orders',119,'::1','2026-10-25 10:58:54'),(930,'student',1,'paymongo_paid_order_cancelled','orders',117,'::1','2026-10-25 10:59:06'),(931,'student',1,'place_preorder','orders',120,'::1','2026-10-25 10:59:20'),(932,'student',1,'logout',NULL,NULL,'::1','2026-10-25 11:00:03'),(933,'cashier',3,'login',NULL,NULL,'::1','2026-10-25 11:00:12'),(934,'cashier',3,'locked','orders',118,'::1','2026-10-25 11:00:24'),(935,'cashier',3,'status_preparing','orders',118,'::1','2026-10-25 11:00:25'),(936,'cashier',3,'status_cancelled','orders',119,'::1','2026-10-25 11:01:03'),(937,'cashier',3,'status_cancelled','orders',120,'::1','2026-10-25 11:01:04'),(938,'cashier',3,'locked','orders',118,'::1','2026-10-25 11:01:21'),(939,'cashier',3,'status_ready','orders',118,'::1','2026-10-25 11:01:21'),(940,'cashier',3,'status_claimed','orders',118,'::1','2026-10-25 11:02:29'),(941,'cashier',3,'logout',NULL,NULL,'::1','2026-10-25 11:07:39'),(942,'admin',1,'login',NULL,NULL,'::1','2026-10-25 11:07:46'),(943,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 11:21:19'),(944,'student',1,'login',NULL,NULL,'::1','2026-10-25 16:29:42'),(945,'student',1,'logout',NULL,NULL,'::1','2026-10-25 16:29:54'),(946,'admin',1,'login',NULL,NULL,'::1','2026-10-25 16:30:02'),(947,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 17:17:01'),(948,'admin',1,'login',NULL,NULL,'::1','2026-10-25 21:17:55'),(949,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 21:20:04'),(950,'admin',1,'login',NULL,NULL,'::1','2026-10-25 21:22:06'),(951,'admin',1,'update_loyalty_settings',NULL,NULL,'::1','2026-10-25 21:32:47'),(952,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 21:39:13'),(953,'cashier',3,'login',NULL,NULL,'::1','2026-10-25 21:39:37'),(954,'cashier',3,'logout',NULL,NULL,'::1','2026-10-25 21:40:33'),(955,'admin',1,'login',NULL,NULL,'::1','2026-10-25 21:40:40'),(956,'admin',1,'update_profile',NULL,NULL,'::1','2026-10-25 21:41:39'),(957,'admin',1,'create_z_reading','cash_register_readings',13,'::1','2026-10-25 21:41:55'),(958,'admin',1,'logout',NULL,NULL,'::1','2026-10-25 21:42:08'),(959,'admin',1,'login',NULL,NULL,'::1','2026-10-26 08:10:20'),(960,'admin',1,'open_cash_drawer','cash_drawer_days',8,'::1','2026-10-26 08:31:57'),(961,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 08:31:59'),(962,'student',1,'login',NULL,NULL,'::1','2026-10-26 08:32:15'),(963,'student',1,'place_preorder','orders',121,'::1','2026-10-26 08:32:20'),(964,'student',1,'paymongo_paid','orders',121,'::1','2026-10-26 08:32:46'),(965,'student',1,'logout',NULL,NULL,'::1','2026-10-26 08:33:25'),(966,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 08:33:35'),(967,'cashier',3,'locked','orders',121,'::1','2026-10-26 08:33:38'),(968,'cashier',3,'status_preparing','orders',121,'::1','2026-10-26 08:33:38'),(969,'cashier',3,'locked','orders',121,'::1','2026-10-26 08:33:39'),(970,'cashier',3,'status_ready','orders',121,'::1','2026-10-26 08:33:40'),(971,'cashier',3,'status_claimed','orders',121,'::1','2026-10-26 08:33:43'),(972,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 08:33:46'),(973,'student',1,'login',NULL,NULL,'::1','2026-10-26 08:33:56'),(974,'student',1,'logout',NULL,NULL,'::1','2026-10-26 08:34:31'),(975,'admin',1,'login',NULL,NULL,'::1','2026-10-26 08:35:30'),(976,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 08:54:21'),(977,'student',1,'login',NULL,NULL,'::1','2026-10-26 08:54:31'),(978,'student',1,'place_preorder','orders',122,'::1','2026-10-26 08:56:57'),(979,'student',1,'paymongo_paid','orders',122,'::1','2026-10-26 08:57:10'),(980,'student',1,'logout',NULL,NULL,'::1','2026-10-26 08:58:56'),(981,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 08:59:03'),(982,'cashier',3,'locked','orders',122,'::1','2026-10-26 08:59:06'),(983,'cashier',3,'status_preparing','orders',122,'::1','2026-10-26 08:59:06'),(984,'cashier',3,'locked','orders',122,'::1','2026-10-26 08:59:11'),(985,'cashier',3,'status_ready','orders',122,'::1','2026-10-26 08:59:12'),(986,'cashier',3,'status_claimed','orders',122,'::1','2026-10-26 08:59:14'),(987,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 08:59:17'),(988,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 08:59:29'),(989,'student',1,'login',NULL,NULL,'::1','2026-10-26 09:00:29'),(990,'student',1,'place_preorder','orders',123,'::1','2026-10-26 09:02:24'),(991,'student',1,'paymongo_paid','orders',123,'::1','2026-10-26 09:03:43'),(992,'cashier',3,'locked','orders',123,'::1','2026-10-26 09:03:53'),(993,'cashier',3,'status_preparing','orders',123,'::1','2026-10-26 09:03:54'),(994,'cashier',3,'locked','orders',123,'::1','2026-10-26 09:03:56'),(995,'cashier',3,'status_ready','orders',123,'::1','2026-10-26 09:03:57'),(996,'cashier',3,'unlocked','orders',123,'::1','2026-10-26 09:04:00'),(997,'cashier',3,'status_claimed','orders',123,'::1','2026-10-26 09:04:02'),(998,'student',1,'place_preorder','orders',124,'::1','2026-10-26 09:08:52'),(999,'student',1,'paymongo_paid','orders',124,'::1','2026-10-26 09:09:12'),(1000,'cashier',3,'locked','orders',124,'::1','2026-10-26 09:10:18'),(1001,'cashier',3,'status_preparing','orders',124,'::1','2026-10-26 09:10:18'),(1002,'cashier',3,'locked','orders',124,'::1','2026-10-26 09:10:19'),(1003,'cashier',3,'unlocked','orders',124,'::1','2026-10-26 09:10:21'),(1004,'cashier',3,'locked','orders',124,'::1','2026-10-26 09:11:46'),(1005,'cashier',3,'status_ready','orders',124,'::1','2026-10-26 09:11:46'),(1006,'cashier',3,'status_claimed','orders',124,'::1','2026-10-26 09:13:13'),(1007,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 09:27:39'),(1008,'student',1,'place_preorder','orders',125,'::1','2026-10-26 09:29:22'),(1009,'student',1,'paymongo_paid','orders',125,'::1','2026-10-26 09:31:33'),(1010,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 09:34:59'),(1011,'cashier',3,'locked','orders',125,'::1','2026-10-26 09:35:02'),(1012,'cashier',3,'status_preparing','orders',125,'::1','2026-10-26 09:35:03'),(1013,'cashier',3,'locked','orders',125,'::1','2026-10-26 09:35:53'),(1014,'cashier',3,'status_ready','orders',125,'::1','2026-10-26 09:35:54'),(1015,'cashier',3,'status_claimed','orders',125,'::1','2026-10-26 09:37:54'),(1016,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 09:38:27'),(1017,'admin',1,'login',NULL,NULL,'::1','2026-10-26 09:38:33'),(1018,'student',1,'logout',NULL,NULL,'::1','2026-10-26 09:40:55'),(1019,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 09:42:13'),(1020,'admin',1,'login',NULL,NULL,'::1','2026-10-26 13:51:06'),(1021,'student',1,'login',NULL,NULL,'::1','2026-10-26 14:00:25'),(1022,'admin',1,'loyalty_drink_reward_updated','products',2,'::1','2026-10-26 14:01:56'),(1023,'student',1,'place_preorder','orders',126,'::1','2026-10-26 14:18:45'),(1024,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 14:22:00'),(1025,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 14:22:06'),(1026,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 14:22:29'),(1027,'student',1,'login',NULL,NULL,'::1','2026-10-26 14:22:39'),(1028,'student',1,'logout',NULL,NULL,'::1','2026-10-26 14:28:23'),(1029,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 14:28:32'),(1030,'student',1,'place_preorder','orders',127,'::1','2026-10-26 14:28:48'),(1031,'student',1,'paymongo_paid','orders',127,'::1','2026-10-26 14:29:30'),(1032,'cashier',3,'locked','orders',127,'::1','2026-10-26 14:29:59'),(1033,'cashier',3,'status_preparing','orders',127,'::1','2026-10-26 14:29:59'),(1034,'cashier',3,'locked','orders',127,'::1','2026-10-26 14:30:06'),(1035,'cashier',3,'status_ready','orders',127,'::1','2026-10-26 14:30:10'),(1036,'cashier',3,'status_claimed','orders',127,'::1','2026-10-26 14:30:16'),(1037,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 14:31:34'),(1038,'admin',1,'login',NULL,NULL,'::1','2026-10-26 14:31:42'),(1039,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 14:32:47'),(1040,'admin',1,'login',NULL,NULL,'::1','2026-10-26 15:06:02'),(1041,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 15:06:33'),(1042,'student',1,'login',NULL,NULL,'::1','2026-10-26 15:06:57'),(1043,'admin',1,'loyalty_drink_reward_updated','products',30,'::1','2026-10-26 15:11:53'),(1044,'student',1,'place_preorder','orders',128,'::1','2026-10-26 15:13:17'),(1045,'student',1,'paymongo_paid','orders',128,'::1','2026-10-26 15:14:46'),(1046,'student',1,'login',NULL,NULL,'::1','2026-10-26 15:15:28'),(1047,'cashier',3,'locked','orders',128,'::1','2026-10-26 15:16:40'),(1048,'cashier',3,'status_preparing','orders',128,'::1','2026-10-26 15:16:40'),(1049,'cashier',3,'locked','orders',128,'::1','2026-10-26 15:16:58'),(1050,'cashier',3,'status_ready','orders',128,'::1','2026-10-26 15:17:00'),(1051,'cashier',3,'status_claimed','orders',128,'::1','2026-10-26 15:19:36'),(1052,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-26 15:20:43'),(1053,'cashier',3,'create_walkin_order','orders',129,'::1','2026-10-26 15:24:14'),(1054,'admin',1,'add_product','products',42,'::1','2026-10-26 15:29:38'),(1055,'student',1,'place_preorder','orders',130,'::1','2026-10-26 15:31:58'),(1056,'student',1,'paymongo_paid','orders',130,'::1','2026-10-26 15:32:24'),(1057,'cashier',3,'locked','orders',130,'::1','2026-10-26 15:32:46'),(1058,'cashier',3,'status_preparing','orders',130,'::1','2026-10-26 15:32:47'),(1059,'cashier',3,'locked','orders',130,'::1','2026-10-26 15:32:49'),(1060,'cashier',3,'status_ready','orders',130,'::1','2026-10-26 15:32:51'),(1061,'cashier',3,'status_claimed','orders',130,'::1','2026-10-26 15:32:56'),(1062,'admin',1,'reopen_cash_drawer','cash_drawer_days',8,'::1','2026-10-26 15:37:20'),(1063,'admin',1,'create_x_reading','cash_register_readings',14,'::1','2026-10-26 15:37:28'),(1064,'cashier',3,'logout_deactivated',NULL,NULL,'::1','2026-10-26 15:40:32'),(1065,'student',1,'logout',NULL,NULL,'::1','2026-10-26 15:41:38'),(1066,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 15:43:44'),(1067,'cashier',3,'create_walkin_order','orders',131,'::1','2026-10-26 15:47:36'),(1068,'student',1,'login',NULL,NULL,'::1','2026-10-26 15:52:35'),(1069,'admin',1,'adjust_inventory','inventory_items',18,'::1','2026-10-26 15:54:37'),(1070,'admin',1,'adjust_inventory','inventory_items',18,'::1','2026-10-26 15:54:38'),(1071,'admin',1,'edit_product','products',42,'::1','2026-10-26 15:59:25'),(1072,'student',1,'place_preorder','orders',132,'::1','2026-10-26 16:05:13'),(1073,'student',1,'paymongo_paid','orders',132,'::1','2026-10-26 16:06:30'),(1074,'student',1,'login',NULL,NULL,'::1','2026-10-26 16:07:19'),(1075,'cashier',3,'locked','orders',132,'::1','2026-10-26 16:08:35'),(1076,'cashier',3,'status_preparing','orders',132,'::1','2026-10-26 16:08:35'),(1077,'cashier',3,'locked','orders',132,'::1','2026-10-26 16:08:55'),(1078,'cashier',3,'status_ready','orders',132,'::1','2026-10-26 16:09:01'),(1079,'cashier',3,'status_claimed','orders',132,'::1','2026-10-26 16:10:31'),(1080,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 16:16:42'),(1081,'admin',1,'login',NULL,NULL,'::1','2026-10-26 18:33:58'),(1082,'cashier',3,'logout_timeout','cashier_sessions',101,NULL,'2026-10-26 18:34:12'),(1083,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 18:34:12'),(1084,'admin',1,'adjust_inventory','inventory_items',1,'::1','2026-10-26 18:40:40'),(1085,'cashier',3,'create_walkin_order','orders',133,'::1','2026-10-26 18:45:01'),(1086,'admin',1,'create_x_reading','cash_register_readings',15,'::1','2026-10-26 18:48:21'),(1087,'admin',1,'create_x_reading','cash_register_readings',16,'::1','2026-10-26 18:48:21'),(1088,'student',1,'login',NULL,NULL,'::1','2026-10-26 18:54:27'),(1089,'student',1,'place_preorder','orders',134,'::1','2026-10-26 18:56:31'),(1090,'student',1,'paymongo_paid','orders',134,'::1','2026-10-26 18:57:58'),(1091,'cashier',3,'locked','orders',134,'::1','2026-10-26 18:58:45'),(1092,'cashier',3,'status_preparing','orders',134,'::1','2026-10-26 18:58:46'),(1093,'cashier',3,'locked','orders',134,'::1','2026-10-26 18:59:00'),(1094,'cashier',3,'status_ready','orders',134,'::1','2026-10-26 18:59:07'),(1095,'cashier',3,'status_claimed','orders',134,'::1','2026-10-26 19:01:03'),(1096,'student',1,'logout',NULL,NULL,'::1','2026-10-26 19:02:33'),(1097,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 19:11:36'),(1098,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 19:12:06'),(1099,'student',1,'login',NULL,NULL,'::1','2026-10-26 20:31:29'),(1100,'student',1,'logout',NULL,NULL,'::1','2026-10-26 20:35:30'),(1101,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 20:35:39'),(1102,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 20:36:13'),(1103,'student',1,'login',NULL,NULL,'::1','2026-10-26 20:36:23'),(1104,'student',1,'logout',NULL,NULL,'::1','2026-10-26 20:44:20'),(1105,'cashier',3,'login',NULL,NULL,'::1','2026-10-26 20:44:27'),(1106,'cashier',3,'logout',NULL,NULL,'::1','2026-10-26 20:44:45'),(1107,'admin',1,'login',NULL,NULL,'::1','2026-10-26 20:44:56'),(1108,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 20:49:37'),(1109,'admin',1,'login',NULL,NULL,'::1','2026-10-26 20:51:07'),(1110,'admin',1,'archive_product','products',42,'::1','2026-10-26 21:13:25'),(1111,'admin',1,'toggle_addon_status','addons',1,'::1','2026-10-26 21:32:55'),(1112,'admin',1,'toggle_addon_status','addons',1,'::1','2026-10-26 21:32:57'),(1113,'admin',1,'toggle_addon_status','addons',1,'::1','2026-10-26 21:33:00'),(1114,'admin',1,'toggle_addon_status','addons',1,'::1','2026-10-26 21:33:02'),(1115,'admin',1,'logout',NULL,NULL,'::1','2026-10-26 21:36:27'),(1116,'student',1,'login',NULL,NULL,'::1','2026-10-27 11:18:50'),(1117,'student',1,'place_preorder','orders',135,'::1','2026-10-27 11:23:04'),(1118,'cashier',3,'login',NULL,NULL,'::1','2026-10-27 11:24:33'),(1119,'cashier',3,'logout',NULL,NULL,'::1','2026-10-27 11:25:17'),(1120,'admin',1,'login',NULL,NULL,'::1','2026-10-27 11:25:31'),(1121,'admin',1,'open_cash_drawer','cash_drawer_days',9,'::1','2026-10-27 11:25:38'),(1122,'admin',1,'logout',NULL,NULL,'::1','2026-10-27 11:25:53'),(1123,'cashier',3,'login',NULL,NULL,'::1','2026-10-27 11:26:00'),(1124,'cashier',3,'locked','orders',135,'::1','2026-10-27 11:26:08'),(1125,'cashier',3,'status_preparing','orders',135,'::1','2026-10-27 11:26:11'),(1126,'cashier',3,'locked','orders',135,'::1','2026-10-27 11:26:34'),(1127,'cashier',3,'status_ready','orders',135,'::1','2026-10-27 11:26:36'),(1128,'cashier',3,'status_claimed','orders',135,'::1','2026-10-27 11:27:01'),(1129,'student',1,'logout',NULL,NULL,'::1','2026-10-27 11:28:33'),(1130,'admin',1,'login',NULL,NULL,'::1','2026-10-27 12:12:17'),(1131,'admin',1,'logout',NULL,NULL,'::1','2026-10-27 12:27:50'),(1132,'cashier',3,'login',NULL,NULL,'::1','2026-10-27 12:28:18'),(1133,'cashier',3,'logout',NULL,NULL,'::1','2026-10-27 12:28:25'),(1134,'admin',1,'login',NULL,NULL,'::1','2026-10-27 12:28:36'),(1135,'admin',1,'loyalty_points_adjustment','student',1,'::1','2026-10-27 12:28:53'),(1136,'student',1,'login',NULL,NULL,'::1','2026-10-27 12:29:20'),(1137,'admin',1,'loyalty_drink_reward_updated','products',2,'::1','2026-10-27 12:29:55'),(1138,'student',1,'place_preorder','orders',136,'::1','2026-10-27 12:30:08'),(1139,'admin',1,'logout',NULL,NULL,'::1','2026-10-27 12:30:27'),(1140,'cashier',3,'login',NULL,NULL,'::1','2026-10-27 12:30:34'),(1141,'cashier',3,'locked','orders',136,'::1','2026-10-27 12:30:49'),(1142,'cashier',3,'status_preparing','orders',136,'::1','2026-10-27 12:30:51'),(1143,'cashier',3,'locked','orders',136,'::1','2026-10-27 12:30:53'),(1144,'cashier',3,'status_ready','orders',136,'::1','2026-10-27 12:30:55'),(1145,'cashier',3,'status_claimed','orders',136,'::1','2026-10-27 12:30:59'),(1146,'cashier',3,'logout',NULL,NULL,'::1','2026-10-27 12:31:16'),(1147,'admin',1,'login',NULL,NULL,'::1','2026-10-27 12:31:25'),(1148,'admin',1,'loyalty_drink_reward_updated','products',7,'::1','2026-10-27 12:32:13'),(1149,'admin',1,'login',NULL,NULL,'::1','2026-10-28 01:09:57'),(1150,'admin',1,'update_paymongo_availability','paused',NULL,'::1','2026-10-28 01:10:22'),(1151,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 01:10:29'),(1152,'student',1,'login',NULL,NULL,'::1','2026-10-28 01:10:42'),(1153,'student',1,'place_preorder','orders',137,'::1','2026-10-28 01:11:44'),(1154,'student',1,'request_order_cancellation','orders',137,'::1','2026-10-28 01:17:29'),(1155,'cashier',3,'logout_timeout','cashier_sessions',106,NULL,'2026-10-28 01:17:53'),(1156,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 01:17:53'),(1157,'cashier',3,'route_order_cancellation_for_refund','orders',137,'::1','2026-10-28 01:21:26'),(1158,'admin',1,'login',NULL,NULL,'::1','2026-10-28 01:22:30'),(1159,'admin',1,'record_order_refund','orders',137,'::1','2026-10-28 01:44:42'),(1160,'student',1,'place_preorder','orders',138,'::1','2026-10-28 01:59:49'),(1161,'student',1,'request_order_cancellation','orders',138,'::1','2026-10-28 02:08:23'),(1162,'cashier',3,'route_order_cancellation_for_refund','orders',138,'::1','2026-10-28 02:08:41'),(1163,'admin',1,'record_order_refund','orders',138,'::1','2026-10-28 02:09:02'),(1164,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 02:09:06'),(1165,'admin',1,'login',NULL,NULL,'::1','2026-10-28 02:12:09'),(1166,'admin',1,'update_paymongo_availability','enabled',NULL,'::1','2026-10-28 02:12:16'),(1167,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 02:12:20'),(1168,'student',1,'login',NULL,NULL,'::1','2026-10-28 02:12:30'),(1169,'student',1,'place_preorder','orders',139,'::1','2026-10-28 02:12:42'),(1170,'student',1,'paymongo_paid','orders',139,'::1','2026-10-28 02:12:59'),(1171,'student',1,'request_order_cancellation','orders',139,'::1','2026-10-28 02:13:26'),(1172,'student',1,'logout',NULL,NULL,'::1','2026-10-28 02:13:30'),(1173,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 02:13:40'),(1174,'cashier',3,'route_order_cancellation_for_refund','orders',139,'::1','2026-10-28 02:13:52'),(1175,'cashier',3,'logout',NULL,NULL,'::1','2026-10-28 02:14:00'),(1176,'admin',1,'login',NULL,NULL,'::1','2026-10-28 02:14:06'),(1177,'admin',1,'record_order_refund','orders',139,'::1','2026-10-28 02:14:45'),(1178,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 02:14:47'),(1179,'student',1,'login',NULL,NULL,'::1','2026-10-28 02:14:56'),(1180,'student',1,'logout',NULL,NULL,'::1','2026-10-28 02:15:15'),(1181,'admin',1,'login',NULL,NULL,'::1','2026-10-28 02:31:43'),(1182,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 02:40:30'),(1183,'admin',1,'login',NULL,NULL,'::1','2026-10-28 08:22:37'),(1184,'student',1,'login',NULL,NULL,'::1','2026-10-28 08:22:58'),(1185,'cashier',3,'logout_timeout','cashier_sessions',109,NULL,'2026-10-28 08:23:19'),(1186,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 08:23:19'),(1187,'student',1,'logout',NULL,NULL,'::1','2026-10-28 08:27:37'),(1188,'student',1,'login',NULL,NULL,'::1','2026-10-28 08:28:28'),(1189,'student',1,'logout',NULL,NULL,'::1','2026-10-28 08:31:40'),(1190,'student',1,'login',NULL,NULL,'::1','2026-10-28 08:33:04'),(1191,'admin',1,'open_cash_drawer','cash_drawer_days',10,'::1','2026-10-28 08:55:35'),(1192,'cashier',3,'create_walkin_order','orders',140,'::1','2026-10-28 09:00:16'),(1193,'cashier',3,'create_x_reading','cash_register_readings',17,'::1','2026-10-28 09:02:49'),(1194,'student',1,'place_preorder','orders',141,'::1','2026-10-28 09:12:28'),(1195,'student',1,'paymongo_paid','orders',141,'::1','2026-10-28 09:18:49'),(1196,'cashier',3,'locked','orders',141,'::1','2026-10-28 09:23:33'),(1197,'cashier',3,'status_preparing','orders',141,'::1','2026-10-28 09:23:34'),(1198,'cashier',3,'locked','orders',141,'::1','2026-10-28 09:28:02'),(1199,'cashier',3,'status_ready','orders',141,'::1','2026-10-28 09:28:05'),(1200,'cashier',3,'unlocked','orders',141,'::1','2026-10-28 09:29:33'),(1201,'cashier',3,'unlocked','orders',141,'::1','2026-10-28 09:30:11'),(1202,'cashier',3,'status_claimed','orders',141,'::1','2026-10-28 09:31:36'),(1203,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-28 09:36:47'),(1204,'admin',1,'create_inventory_category','inventory_categories',7,'::1','2026-10-28 09:42:53'),(1205,'admin',1,'add_inventory_item','inventory_items',37,'::1','2026-10-28 09:48:38'),(1206,'admin',1,'add_inventory_item','inventory_items',38,'::1','2026-10-28 09:50:10'),(1207,'admin',1,'login',NULL,NULL,'::1','2026-10-28 11:26:56'),(1208,'admin',1,'login',NULL,NULL,'::1','2026-10-28 13:33:38'),(1209,'admin',1,'adjust_inventory','inventory_items',27,'::1','2026-10-28 13:35:06'),(1210,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 14:07:23'),(1211,'student',1,'login',NULL,NULL,'::1','2026-10-28 14:07:37'),(1212,'admin',1,'login',NULL,NULL,'::1','2026-10-28 14:35:00'),(1213,'cashier',3,'logout_timeout','cashier_sessions',111,NULL,'2026-10-28 14:35:13'),(1214,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 14:35:13'),(1215,'student',1,'login',NULL,NULL,'::1','2026-10-28 15:07:44'),(1216,'admin',1,'loyalty_points_adjustment','student',1,'::1','2026-10-28 15:08:14'),(1217,'cashier',3,'create_walkin_order','orders',142,'::1','2026-10-28 16:20:40'),(1218,'student',1,'logout_timeout',NULL,NULL,'::1','2026-10-28 16:20:56'),(1219,'student',1,'login',NULL,NULL,'::1','2026-10-28 16:22:03'),(1220,'student',1,'place_preorder','orders',143,'::1','2026-10-28 16:24:28'),(1221,'student',1,'paymongo_paid','orders',143,'::1','2026-10-28 16:25:33'),(1222,'student',1,'login',NULL,NULL,'::1','2026-10-28 16:26:23'),(1223,'student',1,'request_order_cancellation','orders',143,'::1','2026-10-28 16:26:57'),(1224,'cashier',3,'route_order_cancellation_for_refund','orders',143,'::1','2026-10-28 16:27:28'),(1225,'admin',1,'logout_timeout',NULL,NULL,'::1','2026-10-28 16:27:38'),(1226,'admin',1,'login',NULL,NULL,'::1','2026-10-28 16:28:24'),(1227,'admin',1,'adjust_inventory','inventory_items',2,'::1','2026-10-28 16:31:09'),(1228,'admin',1,'adjust_inventory','inventory_items',2,'::1','2026-10-28 16:31:34'),(1229,'admin',1,'create_x_reading','cash_register_readings',18,'::1','2026-10-28 16:36:01'),(1230,'admin',1,'create_x_reading','cash_register_readings',19,'::1','2026-10-28 16:36:09'),(1231,'admin',1,'edit_product','products',3,'::1','2026-10-28 16:39:15'),(1232,'cashier',3,'logout_timeout','cashier_sessions',112,NULL,'2026-10-28 20:57:10'),(1233,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 20:57:10'),(1234,'cashier',3,'logout',NULL,NULL,'::1','2026-10-28 20:57:21'),(1235,'admin',1,'login',NULL,NULL,'::1','2026-10-28 20:57:29'),(1236,'admin',1,'record_order_refund','orders',143,'::1','2026-10-28 20:57:45'),(1237,'admin',1,'logout',NULL,NULL,'::1','2026-10-28 20:57:50'),(1238,'cashier',3,'login',NULL,NULL,'::1','2026-10-28 20:57:55'),(1239,'cashier',3,'create_walkin_order','orders',144,'::1','2026-10-28 21:06:43'),(1240,'cashier',3,'complete_walkin_preparation','orders',144,'::1','2026-10-28 21:27:19'),(1241,'cashier',3,'logout',NULL,NULL,'::1','2026-10-28 21:27:58'),(1242,'admin',1,'login',NULL,NULL,'::1','2026-10-28 21:28:04'),(1243,'student',1,'login',NULL,NULL,'::1','2026-10-29 09:50:33'),(1244,'student',1,'logout',NULL,NULL,'::1','2026-10-29 09:55:36'),(1245,'cashier',3,'login',NULL,NULL,'::1','2026-10-29 09:55:43'),(1246,'cashier',3,'logout',NULL,NULL,'::1','2026-10-29 10:14:35'),(1247,'admin',1,'login',NULL,NULL,'::1','2026-10-29 12:59:57'),(1248,'admin',1,'open_cash_drawer','cash_drawer_days',11,'::1','2026-10-29 13:00:07'),(1249,'admin',1,'logout',NULL,NULL,'::1','2026-10-29 13:00:13'),(1250,'cashier',3,'login',NULL,NULL,'::1','2026-10-29 13:00:24'),(1251,'cashier',3,'create_walkin_order','orders',145,'::1','2026-10-29 13:01:04'),(1252,'student',1,'login',NULL,NULL,'::1','2026-10-29 13:01:33'),(1253,'cashier',3,'complete_walkin_preparation','orders',145,'::1','2026-10-29 13:01:59'),(1254,'admin',1,'login',NULL,NULL,'::1','2026-10-29 13:06:19'),(1255,'admin',1,'logout_timeout',NULL,NULL,'::1','2026-10-29 14:31:58'),(1256,'admin',1,'login',NULL,NULL,'::1','2026-10-29 14:32:21'),(1257,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-29 14:32:30'),(1258,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-29 14:32:30'),(1259,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-29 14:32:30'),(1260,'cashier',3,'login',NULL,NULL,'::1','2026-10-29 14:32:36'),(1261,'student',1,'logout_timeout',NULL,NULL,'::1','2026-10-29 14:32:42'),(1262,'student',1,'login',NULL,NULL,'::1','2026-10-29 14:32:49'),(1263,'cashier',3,'create_walkin_order','orders',146,'::1','2026-10-29 14:33:41'),(1264,'cashier',3,'create_walkin_order','orders',147,'::1','2026-10-29 14:34:26'),(1265,'student',1,'place_preorder','orders',148,'::1','2026-10-29 14:35:12'),(1266,'student',1,'paymongo_paid','orders',148,'::1','2026-10-29 14:35:39'),(1267,'student',1,'login',NULL,NULL,'::1','2026-10-29 14:36:02'),(1268,'student',1,'place_preorder','orders',149,'::1','2026-10-29 14:39:25'),(1269,'student',1,'paymongo_paid','orders',149,'::1','2026-10-29 14:40:30'),(1270,'student',1,'login',NULL,NULL,'::1','2026-10-29 14:40:50'),(1271,'student',1,'request_order_cancellation','orders',148,'::1','2026-10-29 14:41:15'),(1272,'cashier',3,'route_order_cancellation_for_refund','orders',148,'::1','2026-10-29 14:42:16'),(1273,'cashier',3,'locked','orders',149,'::1','2026-10-29 14:42:20'),(1274,'cashier',3,'status_preparing','orders',149,'::1','2026-10-29 14:42:21'),(1275,'admin',1,'logout',NULL,NULL,'::1','2026-10-29 15:12:45'),(1276,'cashier',3,'complete_walkin_preparation','orders',146,'::1','2026-10-29 15:12:51'),(1277,'cashier',3,'complete_walkin_preparation','orders',147,'::1','2026-10-29 15:12:53'),(1278,'cashier',3,'locked','orders',149,'::1','2026-10-29 15:12:58'),(1279,'cashier',3,'status_ready','orders',149,'::1','2026-10-29 15:13:00'),(1280,'student',1,'logout',NULL,NULL,'::1','2026-10-29 15:13:10'),(1281,'admin',1,'login',NULL,NULL,'::1','2026-10-29 15:13:27'),(1282,'admin',1,'record_order_refund','orders',148,'::1','2026-10-29 15:13:44'),(1283,'admin',1,'update_paymongo_availability','paused',NULL,'::1','2026-10-29 15:13:59'),(1284,'student',1,'login',NULL,NULL,'::1','2026-10-29 15:14:13'),(1285,'admin',1,'update_paymongo_availability','enabled',NULL,'::1','2026-10-29 15:14:29'),(1286,'student',1,'place_preorder','orders',150,'::1','2026-10-29 15:14:39'),(1287,'student',1,'paymongo_paid','orders',150,'::1','2026-10-29 15:15:10'),(1288,'cashier',3,'locked','orders',150,'::1','2026-10-29 15:15:27'),(1289,'cashier',3,'status_preparing','orders',150,'::1','2026-10-29 15:15:28'),(1290,'cashier',3,'status_claimed','orders',149,'::1','2026-10-29 15:16:28'),(1291,'cashier',3,'locked','orders',150,'::1','2026-10-29 15:17:09'),(1292,'cashier',3,'status_ready','orders',150,'::1','2026-10-29 15:17:12'),(1293,'cashier',3,'status_claimed','orders',150,'::1','2026-10-29 15:17:43'),(1294,'student',1,'place_preorder','orders',151,'::1','2026-10-29 15:20:00'),(1295,'student',1,'paymongo_paid','orders',151,'::1','2026-10-29 15:20:27'),(1296,'cashier',3,'locked','orders',151,'::1','2026-10-29 15:20:52'),(1297,'cashier',3,'status_preparing','orders',151,'::1','2026-10-29 15:20:54'),(1298,'cashier',3,'locked','orders',151,'::1','2026-10-29 15:20:59'),(1299,'cashier',3,'status_ready','orders',151,'::1','2026-10-29 15:21:01'),(1300,'cashier',3,'status_claimed','orders',151,'::1','2026-10-29 15:23:55'),(1301,'student',1,'logout_timeout',NULL,NULL,'::1','2026-10-29 16:29:11'),(1302,'student',1,'login',NULL,NULL,'::1','2026-10-29 16:29:23'),(1303,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-29 16:29:27'),(1304,'cashier',3,'logout_timeout',NULL,NULL,'::1','2026-10-29 16:29:27'),(1305,'cashier',3,'login',NULL,NULL,'::1','2026-10-29 16:29:36'),(1306,'admin',1,'logout_timeout',NULL,NULL,'::1','2026-10-29 16:29:40'),(1307,'admin',1,'login',NULL,NULL,'::1','2026-10-29 16:30:02'),(1308,'admin',1,'archive_inventory_category','inventory_categories',7,'::1','2026-10-29 16:34:29'),(1309,'admin',1,'add_product','products',43,'::1','2026-10-29 16:50:32'),(1310,'admin',1,'adjust_inventory','inventory_items',1,'::1','2026-10-29 16:54:03'),(1311,'admin',1,'create_x_reading','cash_register_readings',20,'::1','2026-10-29 16:55:51'),(1312,'admin',1,'adjust_inventory','inventory_items',1,'::1','2026-10-29 16:58:54'),(1313,'student',1,'place_preorder','orders',152,'::1','2026-10-29 17:09:41'),(1314,'student',1,'paymongo_paid','orders',152,'::1','2026-10-29 17:10:38'),(1315,'cashier',3,'locked','orders',152,'::1','2026-10-29 17:13:38'),(1316,'cashier',3,'status_preparing','orders',152,'::1','2026-10-29 17:13:38'),(1317,'cashier',3,'locked','orders',152,'::1','2026-10-29 17:13:57'),(1318,'cashier',3,'status_ready','orders',152,'::1','2026-10-29 17:14:01'),(1319,'cashier',3,'status_claimed','orders',152,'::1','2026-10-29 17:14:31'),(1320,'admin',1,'login',NULL,NULL,'::1','2026-10-31 11:03:43'),(1321,'admin',1,'archive_product','products',43,'::1','2026-10-31 11:11:55'),(1322,'admin',1,'restore_products','products',43,'::1','2026-10-31 11:12:07'),(1323,'admin',1,'archive_product','products',43,'::1','2026-10-31 11:15:03'),(1324,'admin',1,'restore_products','products',43,'::1','2026-10-31 11:15:07'),(1325,'admin',1,'archive_product','products',43,'::1','2026-10-31 11:15:47'),(1326,'admin',1,'restore_products','products',43,'::1','2026-10-31 11:17:59'),(1327,'admin',1,'archive_product','products',43,'::1','2026-10-31 11:18:20'),(1328,'admin',1,'login',NULL,NULL,'::1','2026-11-09 14:18:22'),(1329,'admin',1,'logout_timeout',NULL,NULL,'::1','2026-11-09 16:24:50'),(1330,'cashier',3,'logout_timeout','cashier_sessions',118,NULL,'2026-11-11 12:27:03'),(1331,'cashier',3,'login',NULL,NULL,'::1','2026-11-11 12:27:03'),(1332,'cashier',3,'logout',NULL,NULL,'::1','2026-11-11 12:57:49'),(1333,'admin',1,'login',NULL,NULL,'::1','2026-11-12 00:14:37'),(1334,'admin',1,'logout',NULL,NULL,'::1','2026-11-12 00:14:56'),(1335,'admin',1,'login',NULL,NULL,'::1','2026-11-30 16:03:28'),(1336,'admin',1,'logout',NULL,NULL,'::1','2026-11-30 17:17:21');
/*!40000 ALTER TABLE `audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_drawer_closures`
--

DROP TABLE IF EXISTS `cash_drawer_closures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_drawer_closures` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `drawer_day_id` int unsigned NOT NULL,
  `closed_by` int unsigned DEFAULT NULL,
  `closing_amount` decimal(10,2) NOT NULL,
  `expected_closing_amount` decimal(10,2) NOT NULL,
  `variance` decimal(10,2) NOT NULL,
  `closed_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_drawer_closure_day_time` (`drawer_day_id`,`closed_at`),
  KEY `fk_drawer_closure_cashier` (`closed_by`),
  CONSTRAINT `fk_drawer_closure_cashier` FOREIGN KEY (`closed_by`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_drawer_closure_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_drawer_closures`
--

LOCK TABLES `cash_drawer_closures` WRITE;
/*!40000 ALTER TABLE `cash_drawer_closures` DISABLE KEYS */;
INSERT INTO `cash_drawer_closures` VALUES (1,1,3,2545.00,2545.00,0.00,'2026-10-08 22:54:58'),(2,2,3,1105.00,1105.00,0.00,'2026-10-21 09:22:55'),(3,3,3,5000.00,5000.00,0.00,'2026-10-21 14:34:46'),(4,3,3,5000.00,5000.00,0.00,'2026-10-21 14:56:54'),(5,3,3,5000.00,5000.00,0.00,'2026-10-21 14:59:14'),(6,3,3,5490.00,5490.00,0.00,'2026-10-21 22:32:09'),(7,4,3,1645.00,1645.00,0.00,'2026-10-22 13:58:52'),(8,4,3,2695.00,2695.00,0.00,'2026-10-23 07:10:17'),(9,5,3,1605.00,1605.00,0.00,'2026-10-24 07:11:02'),(10,6,3,1645.00,1645.00,0.00,'2026-10-24 21:26:21'),(11,7,3,1500.00,1500.00,0.00,'2026-10-25 21:39:46'),(12,8,3,2400.00,2400.00,0.00,'2026-10-26 15:35:38'),(13,8,3,4685.00,4685.00,0.00,'2026-10-27 11:25:05'),(14,9,3,1500.00,1500.00,0.00,'2026-10-28 01:42:35'),(15,10,3,1744.11,1744.11,0.00,'2026-10-29 09:55:53');
/*!40000 ALTER TABLE `cash_drawer_closures` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_drawer_days`
--

DROP TABLE IF EXISTS `cash_drawer_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_drawer_days` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `business_date` date NOT NULL,
  `opening_amount` decimal(10,2) NOT NULL,
  `opened_by` int unsigned DEFAULT NULL,
  `opened_by_admin_id` int unsigned DEFAULT NULL,
  `opened_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('open','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `closing_amount` decimal(10,2) DEFAULT NULL,
  `expected_closing_amount` decimal(10,2) DEFAULT NULL,
  `variance` decimal(10,2) DEFAULT NULL COMMENT 'Counted cash minus expected cash',
  `closed_by` int unsigned DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cash_drawer_business_date` (`business_date`),
  KEY `idx_cash_drawer_status` (`status`),
  KEY `fk_cash_drawer_opened_by` (`opened_by`),
  KEY `fk_cash_drawer_closed_by` (`closed_by`),
  KEY `fk_cash_drawer_opened_by_admin` (`opened_by_admin_id`),
  CONSTRAINT `fk_cash_drawer_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cash_drawer_opened_by` FOREIGN KEY (`opened_by`) REFERENCES `cashiers` (`id`),
  CONSTRAINT `fk_cash_drawer_opened_by_admin` FOREIGN KEY (`opened_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_drawer_days`
--

LOCK TABLES `cash_drawer_days` WRITE;
/*!40000 ALTER TABLE `cash_drawer_days` DISABLE KEYS */;
INSERT INTO `cash_drawer_days` VALUES (1,'2026-10-08',2000.00,3,NULL,'2026-10-08 09:21:50','closed',2545.00,2545.00,0.00,3,'2026-10-08 22:54:58'),(2,'2026-10-11',1000.00,3,NULL,'2026-10-11 09:36:05','closed',1105.00,1105.00,0.00,3,'2026-10-21 09:22:55'),(3,'2026-10-21',5000.00,3,NULL,'2026-10-21 09:23:19','closed',5490.00,5490.00,0.00,3,'2026-10-21 22:32:09'),(4,'2026-10-22',1500.00,NULL,1,'2026-10-22 10:39:17','closed',2695.00,2695.00,0.00,3,'2026-10-23 07:10:17'),(5,'2026-10-23',1500.00,NULL,1,'2026-10-23 07:10:24','closed',1605.00,1605.00,0.00,3,'2026-10-24 07:11:02'),(6,'2026-10-24',1500.00,NULL,1,'2026-10-24 07:11:41','closed',1645.00,1645.00,0.00,3,'2026-10-24 21:26:21'),(7,'2026-10-25',1500.00,NULL,1,'2026-10-25 10:19:16','closed',1500.00,1500.00,0.00,3,'2026-10-25 21:39:46'),(8,'2026-10-26',1500.00,NULL,1,'2026-10-26 08:31:57','closed',4685.00,4685.00,0.00,3,'2026-10-27 11:25:05'),(9,'2026-10-27',1500.00,NULL,1,'2026-10-27 11:25:38','closed',1500.00,1500.00,0.00,3,'2026-10-28 01:42:35'),(10,'2026-10-28',1500.00,NULL,1,'2026-10-28 08:55:35','closed',1744.11,1744.11,0.00,3,'2026-10-29 09:55:53'),(11,'2026-10-29',1500.00,NULL,1,'2026-10-29 13:00:07','open',NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `cash_drawer_days` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_drawer_handoffs`
--

DROP TABLE IF EXISTS `cash_drawer_handoffs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_drawer_handoffs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `drawer_day_id` int unsigned NOT NULL,
  `handed_from_cashier_id` int unsigned NOT NULL,
  `recorded_by` int unsigned NOT NULL,
  `expected_amount` decimal(10,2) NOT NULL,
  `counted_amount` decimal(10,2) NOT NULL,
  `variance` decimal(10,2) NOT NULL,
  `status` enum('pending','confirmed','disputed','unverified') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `confirmed_by` int unsigned DEFAULT NULL,
  `confirmation_amount` decimal(10,2) DEFAULT NULL,
  `confirmation_variance` decimal(10,2) DEFAULT NULL COMMENT 'Incoming count minus outgoing count',
  `confirmation_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_drawer_handoff_day_time` (`drawer_day_id`,`recorded_at`),
  KEY `fk_drawer_handoff_from_cashier` (`handed_from_cashier_id`),
  KEY `fk_drawer_handoff_cashier` (`recorded_by`),
  KEY `fk_drawer_handoff_confirmed_by` (`confirmed_by`),
  CONSTRAINT `fk_drawer_handoff_cashier` FOREIGN KEY (`recorded_by`) REFERENCES `cashiers` (`id`),
  CONSTRAINT `fk_drawer_handoff_confirmed_by` FOREIGN KEY (`confirmed_by`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_drawer_handoff_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_drawer_handoff_from_cashier` FOREIGN KEY (`handed_from_cashier_id`) REFERENCES `cashiers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_drawer_handoffs`
--

LOCK TABLES `cash_drawer_handoffs` WRITE;
/*!40000 ALTER TABLE `cash_drawer_handoffs` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_drawer_handoffs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_drawer_movements`
--

DROP TABLE IF EXISTS `cash_drawer_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_drawer_movements` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `drawer_day_id` int unsigned NOT NULL,
  `cashier_id` int unsigned NOT NULL,
  `direction` enum('in','out') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_drawer_movement_day_time` (`drawer_day_id`,`created_at`),
  KEY `fk_drawer_movement_cashier` (`cashier_id`),
  CONSTRAINT `fk_drawer_movement_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`id`),
  CONSTRAINT `fk_drawer_movement_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_drawer_movements`
--

LOCK TABLES `cash_drawer_movements` WRITE;
/*!40000 ALTER TABLE `cash_drawer_movements` DISABLE KEYS */;
/*!40000 ALTER TABLE `cash_drawer_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_drawer_reopens`
--

DROP TABLE IF EXISTS `cash_drawer_reopens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_drawer_reopens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `drawer_day_id` int unsigned NOT NULL,
  `closure_id` int unsigned NOT NULL,
  `reopened_by` int unsigned DEFAULT NULL,
  `reopened_by_admin_id` int unsigned DEFAULT NULL,
  `reopened_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expected_amount` decimal(10,2) NOT NULL,
  `recounted_amount` decimal(10,2) NOT NULL,
  `variance` decimal(10,2) NOT NULL COMMENT 'Recounted cash minus expected cash at reopen',
  PRIMARY KEY (`id`),
  KEY `idx_drawer_reopen_day_time` (`drawer_day_id`,`reopened_at`),
  KEY `idx_drawer_reopen_closure` (`closure_id`),
  KEY `fk_drawer_reopen_cashier` (`reopened_by`),
  KEY `fk_drawer_reopen_admin` (`reopened_by_admin_id`),
  CONSTRAINT `fk_drawer_reopen_admin` FOREIGN KEY (`reopened_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_drawer_reopen_cashier` FOREIGN KEY (`reopened_by`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_drawer_reopen_closure` FOREIGN KEY (`closure_id`) REFERENCES `cash_drawer_closures` (`id`),
  CONSTRAINT `fk_drawer_reopen_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_drawer_reopens`
--

LOCK TABLES `cash_drawer_reopens` WRITE;
/*!40000 ALTER TABLE `cash_drawer_reopens` DISABLE KEYS */;
INSERT INTO `cash_drawer_reopens` VALUES (1,3,3,3,NULL,'2026-10-21 14:45:31','Closed by mistake',5000.00,5000.00,0.00),(2,3,4,NULL,1,'2026-10-21 14:58:12','Closed by mistake',5000.00,5000.00,0.00),(3,3,5,NULL,1,'2026-10-21 15:02:42','Closed by mistake',5000.00,6000.00,1000.00),(4,4,7,NULL,1,'2026-10-22 13:59:15','Closed by mistake',1645.00,1645.00,0.00),(5,8,12,NULL,1,'2026-10-26 15:37:20','btnbv',2400.00,1500.00,-900.00);
/*!40000 ALTER TABLE `cash_drawer_reopens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cash_register_readings`
--

DROP TABLE IF EXISTS `cash_register_readings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cash_register_readings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `drawer_day_id` int unsigned NOT NULL,
  `reading_type` enum('X','Z') COLLATE utf8mb4_unicode_ci NOT NULL,
  `business_date` date NOT NULL,
  `issued_at` datetime NOT NULL,
  `activity_through` datetime NOT NULL,
  `issued_by_role` enum('admin','cashier') COLLATE utf8mb4_unicode_ci NOT NULL,
  `issued_by_id` int unsigned NOT NULL,
  `sales_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `transaction_count` int unsigned NOT NULL DEFAULT '0',
  `cash_sales` decimal(12,2) NOT NULL DEFAULT '0.00',
  `non_cash_sales` decimal(12,2) NOT NULL DEFAULT '0.00',
  `expected_cash` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cash_counted` decimal(12,2) DEFAULT NULL,
  `cash_variance` decimal(12,2) DEFAULT NULL,
  `cash_in` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cash_out` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `idx_register_readings_day_type` (`drawer_day_id`,`reading_type`,`issued_at`),
  CONSTRAINT `fk_register_readings_drawer_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cash_register_readings`
--

LOCK TABLES `cash_register_readings` WRITE;
/*!40000 ALTER TABLE `cash_register_readings` DISABLE KEYS */;
INSERT INTO `cash_register_readings` VALUES (1,5,'X','2026-10-23','2026-10-23 10:12:44','2026-10-23 10:12:44','cashier',3,500.00,4,0.00,500.00,1500.00,NULL,NULL,0.00,0.00),(2,5,'X','2026-10-23','2026-10-23 10:13:03','2026-10-23 10:13:03','cashier',3,500.00,4,0.00,500.00,1500.00,NULL,NULL,0.00,0.00),(3,5,'X','2026-10-23','2026-10-23 10:13:15','2026-10-23 10:13:15','cashier',3,500.00,4,0.00,500.00,1500.00,NULL,NULL,0.00,0.00),(4,5,'X','2026-10-23','2026-10-23 10:17:34','2026-10-23 10:17:34','cashier',3,500.00,4,0.00,500.00,1500.00,NULL,NULL,0.00,0.00),(5,5,'X','2026-10-23','2026-10-23 10:18:48','2026-10-23 10:18:48','cashier',3,500.00,4,0.00,500.00,1500.00,NULL,NULL,0.00,0.00),(6,5,'X','2026-10-23','2026-10-23 10:19:46','2026-10-23 10:19:46','cashier',3,605.00,5,105.00,500.00,1605.00,NULL,NULL,0.00,0.00),(7,5,'X','2026-10-23','2026-10-23 10:20:28','2026-10-23 10:20:28','cashier',3,605.00,5,105.00,500.00,1605.00,NULL,NULL,0.00,0.00),(8,5,'X','2026-10-23','2026-10-23 10:25:18','2026-10-23 10:25:18','cashier',3,605.00,5,105.00,500.00,1605.00,NULL,NULL,0.00,0.00),(9,5,'X','2026-10-23','2026-10-23 10:26:41','2026-10-23 10:26:41','admin',1,605.00,5,105.00,500.00,1605.00,NULL,NULL,0.00,0.00),(10,5,'Z','2026-10-23','2026-10-24 07:11:07','2026-10-24 07:11:02','cashier',3,700.00,6,105.00,595.00,1605.00,1605.00,0.00,0.00,0.00),(11,6,'Z','2026-10-24','2026-10-24 21:26:27','2026-10-24 21:26:21','cashier',3,145.00,1,145.00,0.00,1645.00,1645.00,0.00,0.00,0.00),(12,6,'Z','2026-10-24','2026-10-24 21:26:50','2026-10-24 21:26:21','cashier',3,145.00,1,145.00,0.00,1645.00,1645.00,0.00,0.00,0.00),(13,7,'Z','2026-10-25','2026-10-25 21:41:55','2026-10-25 21:39:46','admin',1,145.00,1,0.00,145.00,1500.00,1500.00,0.00,0.00,0.00),(14,8,'X','2026-10-26','2026-10-26 15:37:28','2026-10-26 15:37:28','admin',1,2810.00,9,900.00,1910.00,2400.00,NULL,NULL,0.00,0.00),(15,8,'X','2026-10-26','2026-10-26 18:48:21','2026-10-26 18:48:21','admin',1,5675.00,12,3185.00,2490.00,4685.00,NULL,NULL,0.00,0.00),(16,8,'X','2026-10-26','2026-10-26 18:48:21','2026-10-26 18:48:21','admin',1,5675.00,12,3185.00,2490.00,4685.00,NULL,NULL,0.00,0.00),(17,10,'X','2026-10-28','2026-10-28 09:02:49','2026-10-28 09:02:49','cashier',3,4620.54,1,0.00,4620.54,1500.00,NULL,NULL,0.00,0.00),(18,10,'X','2026-10-28','2026-10-28 16:36:01','2026-10-28 16:36:01','admin',1,9894.65,4,119.11,9775.54,1619.11,NULL,NULL,0.00,0.00),(19,10,'X','2026-10-28','2026-10-28 16:36:09','2026-10-28 16:36:09','admin',1,9894.65,4,119.11,9775.54,1619.11,NULL,NULL,0.00,0.00),(20,11,'X','2026-10-29','2026-10-29 16:55:51','2026-10-29 16:55:51','admin',1,2825.00,6,2345.00,480.00,3845.00,NULL,NULL,0.00,0.00);
/*!40000 ALTER TABLE `cash_register_readings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cashier_sessions`
--

DROP TABLE IF EXISTS `cashier_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashier_sessions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `cashier_id` int unsigned NOT NULL,
  `login_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_activity_at` datetime DEFAULT NULL,
  `logout_at` datetime DEFAULT NULL COMMENT 'NULL = still logged in',
  `logout_reason` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cs_cashier` (`cashier_id`),
  KEY `idx_cs_login_at` (`login_at`),
  KEY `idx_cs_open` (`logout_at`,`last_activity_at`),
  CONSTRAINT `fk_cs_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=120 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cashier_sessions`
--

LOCK TABLES `cashier_sessions` WRITE;
/*!40000 ALTER TABLE `cashier_sessions` DISABLE KEYS */;
INSERT INTO `cashier_sessions` VALUES (1,1,'2026-05-11 15:55:24',NULL,'2026-05-11 15:56:36',NULL),(2,1,'2026-05-11 15:57:36',NULL,'2026-05-11 16:00:41',NULL),(3,1,'2026-05-17 13:35:16',NULL,'2026-05-17 13:51:01',NULL),(4,1,'2026-05-17 13:53:49',NULL,'2026-05-17 14:05:32',NULL),(5,1,'2026-05-18 06:56:34',NULL,'2026-05-18 06:57:50',NULL),(6,1,'2026-06-09 15:08:13',NULL,'2026-06-09 15:29:59',NULL),(7,3,'2026-06-09 15:52:21',NULL,'2026-06-09 18:09:51',NULL),(8,1,'2026-06-09 18:06:27',NULL,'2026-06-09 18:12:29',NULL),(9,2,'2026-06-10 10:19:08','2026-06-10 10:19:08','2026-06-10 10:20:08','timeout'),(10,2,'2026-06-10 12:56:04','2026-06-10 12:56:04','2026-06-10 12:57:04','timeout'),(11,2,'2026-06-10 15:07:00','2026-06-10 15:07:00','2026-06-10 15:08:00','timeout'),(12,1,'2026-06-10 16:51:42',NULL,'2026-06-10 16:52:00',NULL),(13,4,'2026-06-10 17:12:31',NULL,'2026-06-10 17:32:11',NULL),(14,2,'2026-06-10 17:32:24','2026-06-10 17:32:24','2026-06-10 17:33:24','timeout'),(15,3,'2026-06-11 10:55:41',NULL,'2026-06-11 10:56:06',NULL),(16,4,'2026-06-11 15:38:17','2026-06-11 15:38:17','2026-06-11 15:39:17','timeout'),(17,4,'2026-06-11 17:23:54','2026-06-11 17:23:54','2026-06-11 17:24:54','timeout'),(18,1,'2026-08-24 14:56:46',NULL,'2026-08-24 14:57:21',NULL),(19,1,'2026-08-27 13:29:39',NULL,'2026-08-27 13:30:47',NULL),(20,1,'2026-08-27 14:00:26',NULL,'2026-08-27 14:02:30',NULL),(21,1,'2026-08-30 21:49:19',NULL,'2026-08-30 21:49:25',NULL),(22,1,'2026-09-16 08:50:02',NULL,'2026-09-16 09:48:05',NULL),(23,1,'2026-09-20 22:11:00',NULL,'2026-09-20 22:11:03',NULL),(24,3,'2026-09-22 07:19:37',NULL,'2026-09-22 07:20:53',NULL),(25,3,'2026-09-24 07:57:36',NULL,'2026-09-24 07:59:09',NULL),(26,3,'2026-09-24 09:20:38',NULL,'2026-09-24 09:21:25',NULL),(27,3,'2026-09-24 09:31:49',NULL,'2026-09-24 09:32:14',NULL),(28,3,'2026-09-24 12:59:07',NULL,'2026-09-24 12:59:29',NULL),(29,3,'2026-09-24 13:01:42',NULL,'2026-09-24 13:01:48',NULL),(30,3,'2026-09-29 20:39:33',NULL,'2026-09-29 20:41:28',NULL),(31,3,'2026-10-01 13:42:41',NULL,'2026-10-01 13:43:32',NULL),(32,3,'2026-10-01 13:44:38',NULL,'2026-10-01 13:47:41',NULL),(33,3,'2026-10-01 14:15:51',NULL,'2026-10-01 14:29:17',NULL),(34,3,'2026-10-01 14:29:23','2026-10-01 14:29:23','2026-10-01 14:30:23','timeout'),(35,3,'2026-10-04 09:02:40',NULL,'2026-10-04 09:46:40',NULL),(36,3,'2026-10-04 14:45:12',NULL,'2026-10-04 14:49:55',NULL),(37,3,'2026-10-04 20:27:43',NULL,'2026-10-04 20:42:28',NULL),(38,3,'2026-10-04 20:44:19',NULL,'2026-10-04 20:45:34',NULL),(39,3,'2026-10-05 06:47:06',NULL,'2026-10-05 06:53:54',NULL),(40,3,'2026-10-05 12:11:57',NULL,'2026-10-05 12:31:00',NULL),(41,3,'2026-10-05 12:21:15','2026-10-05 12:21:15','2026-10-05 12:22:15','timeout'),(42,3,'2026-10-05 12:42:45',NULL,'2026-10-05 13:12:04',NULL),(43,3,'2026-10-05 15:29:26',NULL,'2026-10-05 15:48:49',NULL),(44,3,'2026-10-06 09:07:25',NULL,'2026-10-06 09:08:53',NULL),(45,3,'2026-10-06 09:20:54',NULL,'2026-10-06 09:21:01',NULL),(46,3,'2026-10-06 09:25:56',NULL,'2026-10-06 09:26:15',NULL),(47,3,'2026-10-06 09:28:29',NULL,'2026-10-06 09:30:58',NULL),(48,3,'2026-10-06 13:06:43','2026-10-06 13:06:43','2026-10-06 13:07:43','timeout'),(49,3,'2026-10-07 07:11:50',NULL,'2026-10-07 07:17:36',NULL),(50,3,'2026-10-07 10:08:01','2026-10-07 10:08:01','2026-10-07 10:09:01','timeout'),(51,3,'2026-10-07 10:14:11',NULL,'2026-10-07 10:26:22',NULL),(52,3,'2026-10-07 11:12:07',NULL,'2026-10-07 11:17:16',NULL),(53,3,'2026-10-07 11:22:36','2026-10-07 11:22:36','2026-10-07 11:23:36','timeout'),(54,3,'2026-10-07 11:24:39','2026-10-07 11:24:39','2026-10-07 11:25:39','timeout'),(55,3,'2026-10-08 09:14:46','2026-10-08 09:14:46','2026-10-08 09:15:46','timeout'),(56,3,'2026-10-08 14:05:19',NULL,'2026-10-08 15:28:15',NULL),(57,3,'2026-10-08 22:54:41',NULL,'2026-10-08 23:36:41',NULL),(58,3,'2026-10-08 23:40:57','2026-10-08 23:42:16','2026-10-08 23:43:04','manual'),(59,3,'2026-10-08 23:43:11','2026-10-08 23:43:11','2026-10-08 23:43:33','manual'),(60,1,'2026-10-08 23:43:46','2026-10-08 23:43:46','2026-10-08 23:43:56','manual'),(61,3,'2026-10-08 23:44:25','2026-10-08 23:49:38','2026-10-08 23:49:46','manual'),(62,3,'2026-10-08 23:49:51','2026-10-08 23:49:51','2026-10-08 23:50:47','manual'),(63,3,'2026-10-08 23:51:30','2026-10-08 23:51:30','2026-10-08 23:51:46','manual'),(64,3,'2026-10-08 23:54:57','2026-10-08 23:59:27','2026-10-08 23:59:34','manual'),(65,3,'2026-10-09 08:11:55','2026-10-09 08:16:50','2026-10-09 08:16:56','manual'),(66,3,'2026-10-11 09:35:51','2026-10-11 09:44:37','2026-10-11 09:44:52','manual'),(67,3,'2026-10-19 07:58:41','2026-10-19 09:27:07','2026-10-19 09:27:10','manual'),(68,3,'2026-10-21 09:15:50','2026-10-21 09:38:16','2026-10-21 09:40:43','manual'),(69,3,'2026-10-21 09:45:40','2026-10-21 09:53:51','2026-10-21 10:53:51','timeout'),(70,3,'2026-10-21 09:56:34','2026-10-21 09:56:34','2026-10-21 10:10:22','manual'),(71,3,'2026-10-21 11:13:23','2026-10-21 11:14:25','2026-10-21 11:14:50','manual'),(72,3,'2026-10-21 11:14:54','2026-10-21 11:14:54','2026-10-21 11:16:45','manual'),(73,3,'2026-10-21 14:30:10','2026-10-21 14:30:10','2026-10-21 14:31:22','manual'),(74,3,'2026-10-21 14:32:59','2026-10-21 14:56:50','2026-10-21 14:56:59','manual'),(75,3,'2026-10-21 14:59:06','2026-10-21 15:07:54','2026-10-21 15:09:49','manual'),(76,3,'2026-10-21 15:47:27','2026-10-21 16:37:06','2026-10-21 16:43:40','manual'),(77,3,'2026-10-21 16:58:09','2026-10-21 18:15:48','2026-10-21 19:15:48','timeout'),(78,1,'2026-10-21 18:22:55','2026-10-21 18:22:55','2026-10-21 19:22:55','timeout'),(79,3,'2026-10-21 22:31:37','2026-10-21 22:31:37','2026-10-21 22:32:24','manual'),(80,3,'2026-10-22 10:37:42','2026-10-22 13:04:30','2026-10-22 14:04:30','timeout'),(81,3,'2026-10-22 13:17:31','2026-10-22 14:47:51','2026-10-22 15:47:51','timeout'),(82,3,'2026-10-22 17:47:33','2026-10-22 19:17:12','2026-10-22 19:20:37','manual'),(83,3,'2026-10-23 07:10:06','2026-10-23 07:10:06','2026-10-23 07:17:43','manual'),(84,3,'2026-10-23 07:52:49','2026-10-23 08:20:22','2026-10-23 09:20:22','timeout'),(85,3,'2026-10-23 10:11:48','2026-10-23 10:25:15','2026-10-23 10:26:18','manual'),(86,3,'2026-10-23 13:17:49','2026-10-23 13:42:05','2026-10-23 13:42:48','manual'),(87,3,'2026-10-24 07:10:51','2026-10-24 07:10:51','2026-10-24 07:11:25','manual'),(88,3,'2026-10-24 07:15:30','2026-10-24 07:15:30','2026-10-24 07:15:50','manual'),(89,3,'2026-10-24 07:29:28','2026-10-24 07:29:28','2026-10-24 08:27:00','manual'),(90,3,'2026-10-24 21:26:03','2026-10-24 21:26:03','2026-10-24 21:27:04','manual'),(91,3,'2026-10-25 10:50:49','2026-10-25 10:56:36','2026-10-25 10:57:45','manual'),(92,3,'2026-10-25 11:00:12','2026-10-25 11:02:29','2026-10-25 11:07:39','manual'),(93,3,'2026-10-25 21:39:37','2026-10-25 21:39:37','2026-10-25 21:40:33','manual'),(94,3,'2026-10-26 08:33:35','2026-10-26 08:33:35','2026-10-26 08:33:46','manual'),(95,3,'2026-10-26 08:59:03','2026-10-26 08:59:03','2026-10-26 08:59:17','manual'),(96,3,'2026-10-26 08:59:29','2026-10-26 09:26:47','2026-10-26 09:27:39','manual'),(97,3,'2026-10-26 09:34:59','2026-10-26 09:37:54','2026-10-26 09:38:27','manual'),(98,3,'2026-10-26 14:22:06','2026-10-26 14:22:06','2026-10-26 14:22:29','manual'),(99,3,'2026-10-26 14:28:32','2026-10-26 14:30:59','2026-10-26 14:31:34','manual'),(100,3,'2026-10-26 15:06:33','2026-10-26 15:35:38','2026-10-26 15:40:32','deactivated'),(101,3,'2026-10-26 15:43:44','2026-10-26 16:18:28','2026-10-26 17:18:28','timeout'),(102,3,'2026-10-26 18:34:12','2026-10-26 19:11:57','2026-10-26 19:12:06','manual'),(103,3,'2026-10-26 20:35:39','2026-10-26 20:35:39','2026-10-26 20:36:13','manual'),(104,3,'2026-10-26 20:44:27','2026-10-26 20:44:27','2026-10-26 20:44:45','manual'),(105,3,'2026-10-27 11:24:33','2026-10-27 11:24:33','2026-10-27 11:25:17','manual'),(106,3,'2026-10-27 11:26:00','2026-10-27 11:31:52','2026-10-27 12:31:52','timeout'),(107,3,'2026-10-27 12:28:18','2026-10-27 12:28:18','2026-10-27 12:28:25','manual'),(108,3,'2026-10-27 12:30:34','2026-10-27 12:30:34','2026-10-27 12:31:16','manual'),(109,3,'2026-10-28 01:17:53','2026-10-28 02:08:29','2026-10-28 03:08:29','timeout'),(110,3,'2026-10-28 02:13:40','2026-10-28 02:13:40','2026-10-28 02:14:00','manual'),(111,3,'2026-10-28 08:23:19','2026-10-28 09:31:01','2026-10-28 10:31:01','timeout'),(112,3,'2026-10-28 14:35:13','2026-10-28 17:08:59','2026-10-28 18:08:59','timeout'),(113,3,'2026-10-28 20:57:10','2026-10-28 20:57:10','2026-10-28 20:57:21','manual'),(114,3,'2026-10-28 20:57:55','2026-10-28 21:27:46','2026-10-28 21:27:58','manual'),(115,3,'2026-10-29 09:55:43','2026-10-29 10:14:13','2026-10-29 10:14:35','manual'),(116,3,'2026-10-29 13:00:24','2026-10-29 13:17:31','2026-10-29 14:17:31','timeout'),(117,3,'2026-10-29 14:32:36','2026-10-29 15:23:23','2026-10-29 16:23:23','timeout'),(118,3,'2026-10-29 16:29:36','2026-10-29 17:15:19','2026-10-29 18:15:19','timeout'),(119,3,'2026-11-11 12:27:03','2026-11-11 12:57:11','2026-11-11 12:57:50','manual');
/*!40000 ALTER TABLE `cashier_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cashiers`
--

DROP TABLE IF EXISTS `cashiers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashiers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT '0',
  `email_verified_at` datetime DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash',
  `pos_pin` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `deleted_at` datetime DEFAULT NULL,
  `created_by` int unsigned NOT NULL COMMENT 'admin.id who created this account',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `uq_cashiers_username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `fk_cashier_admin` (`created_by`),
  KEY `idx_cashiers_deleted_active` (`deleted_at`,`is_active`),
  CONSTRAINT `fk_cashier_admin` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cashiers`
--

LOCK TABLES `cashiers` WRITE;
/*!40000 ALTER TABLE `cashiers` DISABLE KEYS */;
INSERT INTO `cashiers` VALUES (1,'Jay Mark Amilagan','amilagan@kapehan.com',NULL,0,NULL,'$2y$12$mhvu78xgH30ZTpmIv5JyX.3bi8ls6OuLNNmKYPH.dy0W0VmVdWXJy',NULL,1,NULL,1,'2026-04-28 19:04:33','2026-04-28 19:04:33'),(2,'Khit Dela Cruz','Khit',NULL,0,NULL,'$2y$12$pFHalbl3XagSOTL87PN7/O4C5OUuxXsLMOUKrdMvisPyNbqaDkBwu',NULL,1,NULL,2,'2026-06-09 15:34:01','2026-06-09 15:34:01'),(3,'Cashier Test','cashier@kapehan.com',NULL,0,NULL,'$2y$12$M3N.kP3eQpYezOiFgHiqaeSg2p0I4UPwMYIZRkpod3cDVACNk5eea',NULL,1,NULL,1,'2026-06-09 15:52:04','2026-10-26 15:40:48'),(4,'Ara Harina','Ara',NULL,0,NULL,'$2y$12$ujPvaZfHqTbfuxI2BlGuReNYB7tHyDXi92V5bmX2hB5YrR2/7aZuG',NULL,1,NULL,2,'2026-06-10 16:54:45','2026-06-10 16:54:45'),(5,'Coco Melvin','melvin','melvin@gmail.com',0,NULL,'$2y$12$yfAbaLCnWROhU1ji7/Dgle/7tIJ2THgiI.jbji1naxns2TuQlscEa',NULL,0,NULL,1,'2026-10-21 17:27:40','2026-10-21 17:28:07');
/*!40000 ALTER TABLE `cashiers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned DEFAULT NULL,
  `name` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` tinyint NOT NULL DEFAULT '0',
  `icon` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `fk_cat_parent` (`parent_id`),
  KEY `idx_categories_archived` (`archived_at`),
  CONSTRAINT `fk_cat_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,NULL,'Coffee',1,NULL,'2026-04-28 19:11:46',NULL),(2,1,'Signature Coffee',1,NULL,'2026-04-28 19:11:46',NULL),(3,1,'Hot Coffee',2,NULL,'2026-04-28 19:21:02',NULL),(4,1,'Iced Coffee',3,NULL,'2026-04-28 20:21:43',NULL),(5,NULL,'Other Drinks',1,NULL,'2026-04-28 22:05:03',NULL),(6,5,'Matcha Series',1,NULL,'2026-04-28 22:05:03',NULL),(7,5,'Non-Coffee',2,NULL,'2026-04-28 22:07:09',NULL),(8,5,'Milktea',3,NULL,'2026-04-28 22:11:04',NULL),(9,5,'Cocktails',4,NULL,'2026-04-28 22:14:23',NULL);
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_otps`
--

DROP TABLE IF EXISTS `email_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_otps` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_type` enum('student','faculty','cashier') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int unsigned NOT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `otp` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` enum('verification','password_reset') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `attempts` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_lookup` (`user_type`,`user_id`,`purpose`),
  KEY `idx_otp_expires` (`expires_at`),
  KEY `idx_otp_email` (`email`,`purpose`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_otps`
--

LOCK TABLES `email_otps` WRITE;
/*!40000 ALTER TABLE `email_otps` DISABLE KEYS */;
INSERT INTO `email_otps` VALUES (1,'student',2,'delacruzkhitm@gmail.com','091227','verification','2026-06-10 02:24:29','2026-06-10 10:10:55',0,'2026-06-10 10:09:29'),(2,'student',3,'gabrielj.deramos09@gmail.com','495509','verification','2026-10-09 21:12:03','2026-10-09 20:58:10',0,'2026-10-09 20:57:03'),(4,'student',5,'harina.ara.eccbsinfotech@gmail.com','384170','verification','2026-10-22 18:40:37','2026-10-22 18:26:09',0,'2026-10-22 18:25:37');
/*!40000 ALTER TABLE `email_otps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `faculty`
--

DROP TABLE IF EXISTS `faculty`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `faculty` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `faculty_id_no` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash',
  `email_verified` tinyint(1) NOT NULL DEFAULT '0',
  `email_verified_at` datetime DEFAULT NULL,
  `registration_expires_at` datetime DEFAULT NULL,
  `id_declaration` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Faculty agreed to ID declaration',
  `privacy_notice_accepted_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `no_show_count` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `faculty_id_no` (`faculty_id_no`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `faculty`
--

LOCK TABLES `faculty` WRITE;
/*!40000 ALTER TABLE `faculty` DISABLE KEYS */;
/*!40000 ALTER TABLE `faculty` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_batches`
--

DROP TABLE IF EXISTS `inventory_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inventory_item_id` int unsigned NOT NULL,
  `batch_code` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `received_quantity` decimal(12,3) NOT NULL,
  `remaining_quantity` decimal(12,3) NOT NULL,
  `purchase_cost_per_stock_unit` decimal(12,4) DEFAULT NULL,
  `received_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` date DEFAULT NULL,
  `status` enum('active','depleted','expired','void') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_by_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_batch_code` (`inventory_item_id`,`batch_code`),
  KEY `idx_inventory_batch_fefo` (`inventory_item_id`,`status`,`expires_at`,`id`),
  CONSTRAINT `fk_inventory_batch_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_batches`
--

LOCK TABLES `inventory_batches` WRITE;
/*!40000 ALTER TABLE `inventory_batches` DISABLE KEYS */;
INSERT INTO `inventory_batches` VALUES (1,1,'LEGACY-1',997.768,997.768,105.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(2,2,'LEGACY-2',0.000,0.000,2.8000,'2026-11-11 12:33:11',NULL,'depleted',NULL,NULL),(3,3,'LEGACY-3',1.922,1.922,1000.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(4,4,'LEGACY-4',1.000,1.000,1400.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(5,5,'LEGACY-5',6.000,6.000,180.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(6,6,'LEGACY-6',6.000,6.000,130.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(7,7,'LEGACY-7',3.814,3.814,170.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(8,8,'LEGACY-8',3.890,3.890,120.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(9,9,'LEGACY-9',1.425,1.425,250.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(10,10,'LEGACY-10',1.400,1.400,350.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(11,11,'LEGACY-11',1.971,1.971,350.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(12,12,'LEGACY-12',1.835,1.835,380.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(13,13,'LEGACY-13',2.469,2.469,150.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(14,14,'LEGACY-14',1.216,1.216,450.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(15,15,'LEGACY-15',1.712,1.712,400.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(16,16,'LEGACY-16',1.988,1.988,450.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(17,17,'LEGACY-17',0.512,0.512,1800.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(18,18,'LEGACY-18',5.746,5.746,500.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(19,19,'LEGACY-19',0.500,0.500,700.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(20,20,'LEGACY-20',0.500,0.500,800.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(21,21,'LEGACY-21',0.500,0.500,1000.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(22,22,'LEGACY-22',2.000,2.000,250.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(23,23,'LEGACY-23',1.875,1.875,350.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(24,24,'LEGACY-24',2.000,2.000,400.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(25,25,'LEGACY-25',1.880,1.880,250.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(26,26,'LEGACY-26',11.843,11.843,5.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(27,27,'LEGACY-27',1145.000,1145.000,2.2000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(28,28,'LEGACY-28',911.000,911.000,2.8000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(29,29,'LEGACY-29',1000.000,1000.000,0.4500,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(30,30,'LEGACY-30',1500.000,1500.000,0.9000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(31,31,'LEGACY-31',500.000,500.000,0.7000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(32,32,'LEGACY-32',500.000,500.000,0.2000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(33,33,'LEGACY-33',2000.000,2000.000,0.1000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(34,34,'LEGACY-34',200.000,200.000,4.5000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(35,35,'LEGACY-35',300.000,300.000,3.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(36,36,'LEGACY-36',1000.000,1000.000,0.1500,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(37,37,'LEGACY-37',10.000,10.000,250.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL),(38,38,'LEGACY-38',10.000,10.000,50.0000,'2026-11-11 12:33:11',NULL,'active',NULL,NULL);
/*!40000 ALTER TABLE `inventory_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_categories`
--

DROP TABLE IF EXISTS `inventory_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_category_name` (`name`),
  KEY `idx_inventory_categories_archived` (`archived_at`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_categories`
--

LOCK TABLES `inventory_categories` WRITE;
/*!40000 ALTER TABLE `inventory_categories` DISABLE KEYS */;
INSERT INTO `inventory_categories` VALUES (1,'Dairy & Alternatives',2,'2026-10-23 10:05:13',NULL),(2,'Cups & Packaging',5,'2026-10-23 10:05:13',NULL),(3,'Coffee & Tea',1,'2026-10-23 10:05:13',NULL),(4,'Syrups & Sauces',3,'2026-10-23 10:05:13',NULL),(5,'Dry Goods & Baking',4,'2026-10-23 10:05:13',NULL),(6,'Other',99,'2026-10-23 10:05:13',NULL),(7,'Pastries',100,'2026-10-28 09:42:53','2026-10-29 16:34:29');
/*!40000 ALTER TABLE `inventory_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_items`
--

DROP TABLE IF EXISTS `inventory_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `category` varchar(80) NOT NULL DEFAULT 'Other',
  `unit` varchar(20) NOT NULL COMMENT 'g, kg, ml, L, pcs',
  `purchase_unit` varchar(20) DEFAULT NULL,
  `purchase_to_stock_factor` decimal(14,6) NOT NULL DEFAULT '1.000000',
  `batch_tracking_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `quantity_on_hand` decimal(12,3) NOT NULL DEFAULT '0.000',
  `reorder_level` decimal(12,3) NOT NULL DEFAULT '0.000',
  `cost_per_unit` decimal(10,2) NOT NULL DEFAULT '0.00',
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_inventory_items_archived` (`archived_at`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_items`
--

LOCK TABLES `inventory_items` WRITE;
/*!40000 ALTER TABLE `inventory_items` DISABLE KEYS */;
INSERT INTO `inventory_items` VALUES (1,'Fresh milk','Dairy & Alternatives','L','L',1.000000,0,997.768,5.000,105.00,'2026-11-11 12:33:11',NULL),(2,'16oz hot cups','Cups & Packaging','pcs','pcs',1.000000,0,0.000,200.000,2.80,'2026-11-11 12:33:11',NULL),(3,'Espresso coffee beans','Coffee & Tea','kg','kg',1.000000,0,1.922,1.500,1000.00,'2026-11-11 12:33:11',NULL),(4,'Deacf coffee beans','Coffee & Tea','kg','kg',1.000000,0,1.000,0.300,1400.00,'2026-11-11 12:33:11',NULL),(5,'Oat milk','Dairy & Alternatives','L','L',1.000000,0,6.000,2.000,180.00,'2026-11-11 12:33:11',NULL),(6,'Soy milk','Dairy & Alternatives','L','L',1.000000,0,6.000,2.000,130.00,'2026-11-11 12:33:11',NULL),(7,'Condensed milk','Dairy & Alternatives','L','L',1.000000,0,3.814,1.000,170.00,'2026-11-11 12:33:11',NULL),(8,'Evaporated milk','Dairy & Alternatives','L','L',1.000000,0,3.890,1.000,120.00,'2026-11-11 12:33:11',NULL),(9,'Whipping cream','Dairy & Alternatives','L','L',1.000000,0,1.425,1.000,250.00,'2026-11-11 12:33:11',NULL),(10,'Vanilla syrup','Syrups & Sauces','L','L',1.000000,0,1.400,0.500,350.00,'2026-11-11 12:33:11',NULL),(11,'Caramel syrup','Syrups & Sauces','L','L',1.000000,0,1.971,0.500,350.00,'2026-11-11 12:33:11',NULL),(12,'Hazelnut syrup','Syrups & Sauces','L','L',1.000000,0,1.835,0.500,380.00,'2026-11-11 12:33:11',NULL),(13,'Sugar syrup','Syrups & Sauces','L','L',1.000000,0,2.469,1.000,150.00,'2026-11-11 12:33:11',NULL),(14,'Caramel sauce','Syrups & Sauces','L','L',1.000000,0,1.216,0.500,450.00,'2026-11-11 12:33:11',NULL),(15,'Chocolate sauce','Syrups & Sauces','L','L',1.000000,0,1.712,0.500,400.00,'2026-11-11 12:33:11',NULL),(16,'White chocolate sauce','Syrups & Sauces','L','L',1.000000,0,1.988,0.500,450.00,'2026-11-11 12:33:11',NULL),(17,'Matcha powder','Dry Goods & Baking','kg','kg',1.000000,0,0.512,0.250,1800.00,'2026-11-11 12:33:11',NULL),(18,'Chocolate powder','Dry Goods & Baking','kg','kg',1.000000,0,5.746,0.250,500.00,'2026-11-11 12:33:11',NULL),(19,'Cocoa powder','Dry Goods & Baking','kg','kg',1.000000,0,0.500,0.150,700.00,'2026-11-11 12:33:11',NULL),(20,'Black tea leaves','Coffee & Tea','kg','kg',1.000000,0,0.500,0.150,800.00,'2026-11-11 12:33:11',NULL),(21,'Green tea leaves','Coffee & Tea','kg','kg',1.000000,0,0.500,0.150,1000.00,'2026-11-11 12:33:11',NULL),(22,'Chai concentrate','Other','L','L',1.000000,0,2.000,0.500,250.00,'2026-11-11 12:33:11',NULL),(23,'Strawberry puree','Syrups & Sauces','L','L',1.000000,0,1.875,0.500,350.00,'2026-11-11 12:33:11',NULL),(24,'Blueberry syrup','Syrups & Sauces','L','L',1.000000,0,2.000,0.500,400.00,'2026-11-11 12:33:11',NULL),(25,'Fruit jelly or popping boba','Other','kg','kg',1.000000,0,1.880,0.500,250.00,'2026-11-11 12:33:11',NULL),(26,'Ice','Other','kg','kg',1.000000,0,11.843,5.000,5.00,'2026-11-11 12:33:11',NULL),(27,'16oz cups','Cups & Packaging','pcs','pcs',1.000000,0,1145.000,250.000,2.20,'2026-11-11 12:33:11',NULL),(28,'22oz cups','Cups & Packaging','pcs','pcs',1.000000,0,911.000,250.000,2.80,'2026-11-11 12:33:11',NULL),(29,'Straws','Cups & Packaging','pcs','pcs',1.000000,0,1000.000,250.000,0.45,'2026-11-11 12:33:11',NULL),(30,'Cup lids','Cups & Packaging','pcs','pcs',1.000000,0,1500.000,350.000,0.90,'2026-11-11 12:33:11',NULL),(31,'Cup sleeves','Cups & Packaging','pcs','pcs',1.000000,0,500.000,100.000,0.70,'2026-11-11 12:33:11',NULL),(32,'Stirrers','Other','pcs','pcs',1.000000,0,500.000,100.000,0.20,'2026-11-11 12:33:11',NULL),(33,'Napkins','Cups & Packaging','pcs','pcs',1.000000,0,2000.000,500.000,0.10,'2026-11-11 12:33:11',NULL),(34,'Cup carriers','Cups & Packaging','pcs','pcs',1.000000,0,200.000,50.000,4.50,'2026-11-11 12:33:11',NULL),(35,'Takeaway bags','Cups & Packaging','pcs','pcs',1.000000,0,300.000,75.000,3.00,'2026-11-11 12:33:11',NULL),(36,'Order seal stickers','Other','pcs','pcs',1.000000,0,1000.000,250.000,0.15,'2026-11-11 12:33:11',NULL),(37,'Blue berry cheese cake','Pastries','pcs','pcs',1.000000,0,10.000,0.000,250.00,'2026-11-11 12:33:11','2026-10-29 16:34:29'),(38,'Banane Bread','Pastries','pcs','pcs',1.000000,0,10.000,0.000,50.00,'2026-11-11 12:33:11','2026-10-29 16:34:29');
/*!40000 ALTER TABLE `inventory_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_log`
--

DROP TABLE IF EXISTS `inventory_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `inventory_item_id` int unsigned NOT NULL,
  `change_amount` decimal(12,3) NOT NULL COMMENT 'negative = deduction, positive = restock',
  `unit_cost_snapshot` decimal(10,2) DEFAULT NULL,
  `reason` varchar(30) NOT NULL COMMENT 'sale, restock, waste, correction',
  `supplier` varchar(150) DEFAULT NULL,
  `order_id` int unsigned DEFAULT NULL,
  `actor_role` varchar(20) DEFAULT NULL,
  `actor_id` int unsigned DEFAULT NULL,
  `previous_stock` decimal(12,3) DEFAULT NULL,
  `new_stock` decimal(12,3) DEFAULT NULL,
  `batch_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `inventory_item_id` (`inventory_item_id`),
  KEY `idx_inventory_log_batch` (`batch_id`),
  CONSTRAINT `fk_inventory_log_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_log_ibfk_1` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=359 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_log`
--

LOCK TABLES `inventory_log` WRITE;
/*!40000 ALTER TABLE `inventory_log` DISABLE KEYS */;
INSERT INTO `inventory_log` VALUES (1,1,20.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:32:33'),(2,1,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:37:54'),(3,1,-5.000,NULL,'waste',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:38:27'),(4,1,-1.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:38:37'),(5,1,20.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:45:35'),(6,1,-40.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 08:45:40'),(7,1,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 09:11:53'),(8,2,20.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:03:19'),(9,2,-10.000,NULL,'waste',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:04:04'),(10,2,30.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:04:30'),(11,2,39.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:05:57'),(12,2,-39.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:06:06'),(13,2,-39.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-24 13:06:15'),(14,2,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-09-26 07:44:27'),(15,2,-0.100,NULL,'waste',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-01 14:35:26'),(16,2,0.100,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-04 09:02:16'),(17,2,-10.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-07 10:34:04'),(18,2,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 08:39:55'),(19,3,5000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 08:44:56'),(20,4,1.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:01:31'),(21,3,-4500.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:02:08'),(22,3,495.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:02:57'),(23,3,-995.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:03:05'),(24,3,5.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:03:18'),(25,1,6.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:03:45'),(26,5,6.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:04:08'),(27,6,6.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:04:22'),(28,7,4.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:04:39'),(29,8,4.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:04:52'),(30,9,3.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:05:04'),(31,10,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:05:18'),(32,11,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:05:29'),(33,12,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:05:42'),(34,13,3.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:05:53'),(35,14,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:06:07'),(36,15,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:07:07'),(37,16,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:07:26'),(38,17,1.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:07:57'),(39,18,1.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:08:10'),(40,19,0.500,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:08:49'),(41,20,0.500,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:09:07'),(42,21,0.500,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:09:22'),(43,22,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:09:35'),(44,23,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:09:50'),(45,24,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:10:05'),(46,25,2.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:10:19'),(47,26,20.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:10:41'),(48,2,-11.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:12:32'),(49,2,500.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:12:43'),(50,27,1000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:13:19'),(51,2,-500.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:14:54'),(52,28,1000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:17:01'),(53,29,1000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:18:21'),(54,30,1500.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:18:45'),(55,31,500.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:19:00'),(56,32,500.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:19:43'),(57,33,2000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:19:56'),(58,34,200.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:20:16'),(59,35,300.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:20:31'),(60,36,1000.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-09 09:20:53'),(61,2,500.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-19 07:55:54'),(62,1,-0.180,NULL,'sale',NULL,78,'cashier',3,NULL,NULL,NULL,'2026-10-19 07:59:03'),(63,18,-0.020,NULL,'sale',NULL,78,'cashier',3,NULL,NULL,NULL,'2026-10-19 07:59:03'),(64,27,-1.000,NULL,'sale',NULL,78,'cashier',3,NULL,NULL,NULL,'2026-10-19 07:59:03'),(65,3,-0.025,NULL,'sale',NULL,79,'cashier',3,NULL,NULL,NULL,'2026-10-19 08:01:22'),(66,28,-1.000,NULL,'sale',NULL,79,'cashier',3,NULL,NULL,NULL,'2026-10-19 08:01:22'),(67,18,-0.224,NULL,'sale',NULL,80,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:15:59'),(68,1,-1.984,NULL,'sale',NULL,80,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:15:59'),(69,28,-8.000,NULL,'sale',NULL,80,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:15:59'),(70,3,-0.150,NULL,'sale',NULL,81,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:18:03'),(71,1,-1.488,NULL,'sale',NULL,81,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:18:03'),(72,28,-6.000,NULL,'sale',NULL,81,'cashier',3,NULL,NULL,NULL,'2026-10-21 09:18:03'),(73,18,-0.756,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 09:47:17'),(74,18,0.756,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 09:53:20'),(75,27,-990.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 11:11:02'),(76,1,-1.350,NULL,'sale',NULL,83,'cashier',3,NULL,NULL,NULL,'2026-10-21 11:13:32'),(77,3,-0.081,NULL,'sale',NULL,83,'cashier',3,NULL,NULL,NULL,'2026-10-21 11:13:32'),(78,17,-0.090,NULL,'sale',NULL,83,'cashier',3,NULL,NULL,NULL,'2026-10-21 11:13:32'),(79,26,-1.260,NULL,'sale',NULL,83,'cashier',3,NULL,NULL,NULL,'2026-10-21 11:13:32'),(80,27,-9.000,NULL,'sale',NULL,83,'cashier',3,NULL,NULL,NULL,'2026-10-21 11:13:32'),(81,28,-985.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 11:42:25'),(82,27,990.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 11:43:15'),(83,28,985.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 11:43:22'),(84,27,-990.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 12:07:25'),(85,28,-985.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 12:07:39'),(86,28,985.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 12:08:42'),(87,27,990.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 12:08:49'),(88,2,-1.000,NULL,'sale',NULL,84,'cashier',3,NULL,NULL,NULL,'2026-10-21 15:05:15'),(89,3,-0.018,NULL,'sale',NULL,84,'cashier',3,NULL,NULL,NULL,'2026-10-21 15:05:15'),(90,7,-0.045,NULL,'sale',NULL,84,'cashier',3,NULL,NULL,NULL,'2026-10-21 15:05:15'),(91,8,-0.055,NULL,'sale',NULL,84,'cashier',3,NULL,NULL,NULL,'2026-10-21 15:05:15'),(92,1,-0.160,NULL,'sale',NULL,85,'cashier',3,NULL,NULL,NULL,'2026-10-21 16:12:02'),(93,16,-0.012,NULL,'sale',NULL,85,'cashier',3,NULL,NULL,NULL,'2026-10-21 16:12:02'),(94,17,-0.012,NULL,'sale',NULL,85,'cashier',3,NULL,NULL,NULL,'2026-10-21 16:12:02'),(95,26,-0.140,NULL,'sale',NULL,85,'cashier',3,NULL,NULL,NULL,'2026-10-21 16:12:02'),(96,27,-1.000,NULL,'sale',NULL,85,'cashier',3,NULL,NULL,NULL,'2026-10-21 16:12:02'),(97,27,-980.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 16:12:32'),(98,3,-0.050,NULL,'sale',NULL,86,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:33:24'),(99,1,-0.386,NULL,'sale',NULL,86,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:33:24'),(100,7,-0.096,NULL,'sale',NULL,86,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:33:24'),(101,26,-0.386,NULL,'sale',NULL,86,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:33:24'),(102,28,-2.000,NULL,'sale',NULL,86,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:33:24'),(103,1,-0.150,NULL,'sale',NULL,87,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:35:38'),(104,3,-0.018,NULL,'sale',NULL,87,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:35:38'),(105,9,-0.035,NULL,'sale',NULL,87,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:35:38'),(106,10,-0.015,NULL,'sale',NULL,87,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:35:38'),(107,27,-1.000,NULL,'sale',NULL,87,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:35:38'),(108,1,-1.200,NULL,'sale',NULL,88,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:38:16'),(109,3,-0.072,NULL,'sale',NULL,88,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:38:16'),(110,17,-0.080,NULL,'sale',NULL,88,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:38:16'),(111,26,-1.120,NULL,'sale',NULL,88,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:38:16'),(112,27,-8.000,NULL,'sale',NULL,88,'cashier',3,NULL,NULL,NULL,'2026-10-21 17:38:16'),(113,27,100.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 18:04:50'),(114,27,800.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-21 22:48:38'),(115,1,-0.160,NULL,'sale',NULL,89,'cashier',3,NULL,NULL,NULL,'2026-10-22 10:55:10'),(116,3,-0.018,NULL,'sale',NULL,89,'cashier',3,NULL,NULL,NULL,'2026-10-22 10:55:10'),(117,12,-0.010,NULL,'sale',NULL,89,'cashier',3,NULL,NULL,NULL,'2026-10-22 10:55:10'),(118,15,-0.020,NULL,'sale',NULL,89,'cashier',3,NULL,NULL,NULL,'2026-10-22 10:55:10'),(119,27,-1.000,NULL,'sale',NULL,89,'cashier',3,NULL,NULL,NULL,'2026-10-22 10:55:10'),(120,18,-0.028,NULL,'sale',NULL,90,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:12:55'),(121,1,-0.248,NULL,'sale',NULL,90,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:12:55'),(122,28,-1.000,NULL,'sale',NULL,90,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:12:55'),(123,1,-0.140,NULL,'sale',NULL,91,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:25:15'),(124,2,-1.000,NULL,'sale',NULL,91,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:25:15'),(125,3,-0.018,NULL,'sale',NULL,91,'cashier',3,NULL,NULL,NULL,'2026-10-22 11:25:15'),(126,1,-0.160,NULL,'sale',NULL,93,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:01:27'),(127,3,-0.018,NULL,'sale',NULL,93,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:01:27'),(128,14,-0.020,NULL,'sale',NULL,93,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:01:27'),(129,27,-1.000,NULL,'sale',NULL,93,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:01:27'),(130,1,-0.150,NULL,'sale',NULL,94,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:21:51'),(131,17,-0.012,NULL,'sale',NULL,94,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:21:51'),(132,23,-0.025,NULL,'sale',NULL,94,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:21:51'),(133,26,-0.140,NULL,'sale',NULL,94,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:21:51'),(134,27,-1.000,NULL,'sale',NULL,94,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:21:51'),(135,1,-0.160,NULL,'sale',NULL,95,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:25:17'),(136,3,-0.018,NULL,'sale',NULL,95,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:25:17'),(137,9,-0.025,NULL,'sale',NULL,95,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:25:17'),(138,13,-0.010,NULL,'sale',NULL,95,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:25:17'),(139,27,-1.000,NULL,'sale',NULL,95,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:25:17'),(140,1,-0.160,NULL,'sale',NULL,96,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:27:40'),(141,3,-0.018,NULL,'sale',NULL,96,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:27:40'),(142,14,-0.020,NULL,'sale',NULL,96,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:27:40'),(143,27,-1.000,NULL,'sale',NULL,96,'cashier',3,NULL,NULL,NULL,'2026-10-22 12:27:40'),(144,13,-0.015,NULL,'sale',NULL,97,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:04:35'),(145,26,-0.160,NULL,'sale',NULL,97,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:04:35'),(146,27,-1.000,NULL,'sale',NULL,97,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:04:35'),(147,1,-0.170,NULL,'sale',NULL,98,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:40:37'),(148,17,-0.012,NULL,'sale',NULL,98,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:40:37'),(149,26,-0.140,NULL,'sale',NULL,98,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:40:37'),(150,27,-1.000,NULL,'sale',NULL,98,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:40:37'),(151,1,-0.150,NULL,'sale',NULL,99,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:56:58'),(152,17,-0.012,NULL,'sale',NULL,99,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:56:58'),(153,23,-0.025,NULL,'sale',NULL,99,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:56:58'),(154,26,-0.140,NULL,'sale',NULL,99,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:56:58'),(155,27,-1.000,NULL,'sale',NULL,99,'cashier',3,NULL,NULL,NULL,'2026-10-22 13:56:58'),(156,3,-0.050,NULL,'sale',NULL,100,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:45:26'),(157,28,-2.000,NULL,'sale',NULL,100,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:45:26'),(158,3,-0.018,NULL,'sale',NULL,101,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:56:09'),(159,2,-1.000,NULL,'sale',NULL,101,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:56:09'),(160,1,-0.160,NULL,'sale',NULL,92,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:59:00'),(161,3,-0.018,NULL,'sale',NULL,92,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:59:00'),(162,12,-0.010,NULL,'sale',NULL,92,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:59:00'),(163,15,-0.020,NULL,'sale',NULL,92,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:59:00'),(164,27,-1.000,NULL,'sale',NULL,92,'cashier',3,NULL,NULL,NULL,'2026-10-22 18:59:00'),(165,1,-1.800,NULL,'sale',NULL,102,'cashier',3,NULL,NULL,NULL,'2026-10-22 19:14:59'),(166,18,-0.200,NULL,'sale',NULL,102,'cashier',3,NULL,NULL,NULL,'2026-10-22 19:14:59'),(167,27,-10.000,NULL,'sale',NULL,102,'cashier',3,NULL,NULL,NULL,'2026-10-22 19:14:59'),(168,27,-800.000,NULL,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-22 19:16:00'),(169,1,-0.160,NULL,'sale',NULL,109,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:53:47'),(170,3,-0.018,NULL,'sale',NULL,109,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:53:47'),(171,12,-0.010,NULL,'sale',NULL,109,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:53:47'),(172,15,-0.020,NULL,'sale',NULL,109,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:53:47'),(173,27,-1.000,NULL,'sale',NULL,109,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:53:47'),(174,1,-0.160,NULL,'sale',NULL,110,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:55:07'),(175,9,-0.025,NULL,'sale',NULL,110,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:55:07'),(176,17,-0.012,NULL,'sale',NULL,110,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:55:07'),(177,26,-0.140,NULL,'sale',NULL,110,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:55:07'),(178,27,-1.000,NULL,'sale',NULL,110,'cashier',3,NULL,NULL,NULL,'2026-10-23 07:55:07'),(179,3,-0.018,NULL,'sale',NULL,111,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:10:07'),(180,2,-1.000,NULL,'sale',NULL,111,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:10:07'),(181,1,-0.160,NULL,'sale',NULL,113,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:15:37'),(182,3,-0.018,NULL,'sale',NULL,113,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:15:37'),(183,9,-0.025,NULL,'sale',NULL,113,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:15:37'),(184,13,-0.010,NULL,'sale',NULL,113,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:15:37'),(185,27,-1.000,NULL,'sale',NULL,113,'cashier',3,NULL,NULL,NULL,'2026-10-23 08:15:37'),(186,1,-0.160,NULL,'sale',NULL,114,'cashier',3,NULL,NULL,NULL,'2026-10-23 10:19:33'),(187,2,-1.000,NULL,'sale',NULL,114,'cashier',3,NULL,NULL,NULL,'2026-10-23 10:19:33'),(188,3,-0.018,NULL,'sale',NULL,114,'cashier',3,NULL,NULL,NULL,'2026-10-23 10:19:33'),(189,15,-0.020,NULL,'sale',NULL,114,'cashier',3,NULL,NULL,NULL,'2026-10-23 10:19:33'),(190,2,-1.000,NULL,'sale',NULL,115,'cashier',3,NULL,NULL,NULL,'2026-10-23 13:18:02'),(191,3,-0.018,NULL,'sale',NULL,115,'cashier',3,NULL,NULL,NULL,'2026-10-23 13:18:02'),(192,7,-0.045,NULL,'sale',NULL,115,'cashier',3,NULL,NULL,NULL,'2026-10-23 13:18:02'),(193,8,-0.055,NULL,'sale',NULL,115,'cashier',3,NULL,NULL,NULL,'2026-10-23 13:18:02'),(194,1,-0.150,NULL,'sale',NULL,116,'cashier',3,NULL,NULL,NULL,'2026-10-24 07:15:42'),(195,3,-0.018,NULL,'sale',NULL,116,'cashier',3,NULL,NULL,NULL,'2026-10-24 07:15:42'),(196,9,-0.035,NULL,'sale',NULL,116,'cashier',3,NULL,NULL,NULL,'2026-10-24 07:15:42'),(197,10,-0.015,NULL,'sale',NULL,116,'cashier',3,NULL,NULL,NULL,'2026-10-24 07:15:42'),(198,27,-1.000,NULL,'sale',NULL,116,'cashier',3,NULL,NULL,NULL,'2026-10-24 07:15:42'),(199,1,-0.160,NULL,'sale',NULL,118,'cashier',3,NULL,NULL,NULL,'2026-10-25 11:00:25'),(200,3,-0.018,NULL,'sale',NULL,118,'cashier',3,NULL,NULL,NULL,'2026-10-25 11:00:25'),(201,12,-0.010,NULL,'sale',NULL,118,'cashier',3,NULL,NULL,NULL,'2026-10-25 11:00:25'),(202,15,-0.020,NULL,'sale',NULL,118,'cashier',3,NULL,NULL,NULL,'2026-10-25 11:00:25'),(203,27,-1.000,NULL,'sale',NULL,118,'cashier',3,NULL,NULL,NULL,'2026-10-25 11:00:25'),(204,3,-0.018,NULL,'sale',NULL,121,'cashier',3,NULL,NULL,NULL,'2026-10-26 08:33:38'),(205,2,-1.000,NULL,'sale',NULL,121,'cashier',3,NULL,NULL,NULL,'2026-10-26 08:33:38'),(206,1,-0.180,NULL,'sale',NULL,122,'cashier',3,NULL,NULL,NULL,'2026-10-26 08:59:06'),(207,18,-0.020,NULL,'sale',NULL,122,'cashier',3,NULL,NULL,NULL,'2026-10-26 08:59:06'),(208,27,-1.000,NULL,'sale',NULL,122,'cashier',3,NULL,NULL,NULL,'2026-10-26 08:59:06'),(209,1,-0.150,NULL,'sale',NULL,123,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:03:54'),(210,3,-0.009,NULL,'sale',NULL,123,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:03:54'),(211,17,-0.010,NULL,'sale',NULL,123,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:03:54'),(212,26,-0.140,NULL,'sale',NULL,123,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:03:54'),(213,27,-1.000,NULL,'sale',NULL,123,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:03:54'),(214,1,-0.160,NULL,'sale',NULL,124,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:10:18'),(215,3,-0.018,NULL,'sale',NULL,124,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:10:18'),(216,12,-0.010,NULL,'sale',NULL,124,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:10:18'),(217,15,-0.020,NULL,'sale',NULL,124,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:10:18'),(218,27,-1.000,NULL,'sale',NULL,124,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:10:18'),(219,1,-0.160,NULL,'sale',NULL,125,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:35:03'),(220,2,-1.000,NULL,'sale',NULL,125,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:35:03'),(221,3,-0.018,NULL,'sale',NULL,125,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:35:03'),(222,10,-0.015,NULL,'sale',NULL,125,'cashier',3,NULL,NULL,NULL,'2026-10-26 09:35:03'),(223,1,-0.360,NULL,'sale',NULL,127,'cashier',3,NULL,NULL,NULL,'2026-10-26 14:29:59'),(224,18,-0.040,NULL,'sale',NULL,127,'cashier',3,NULL,NULL,NULL,'2026-10-26 14:29:59'),(225,27,-2.000,NULL,'sale',NULL,127,'cashier',3,NULL,NULL,NULL,'2026-10-26 14:29:59'),(226,17,-0.014,NULL,'sale',NULL,128,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:16:40'),(227,3,-0.012,NULL,'sale',NULL,128,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:16:40'),(228,1,-0.206,NULL,'sale',NULL,128,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:16:40'),(229,26,-0.193,NULL,'sale',NULL,128,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:16:40'),(230,28,-1.000,NULL,'sale',NULL,128,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:16:40'),(231,27,765.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-26 15:20:43'),(232,1,-1.240,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(233,3,-0.108,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(234,12,-0.040,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(235,15,-0.080,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(236,27,-8.000,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(237,17,-0.040,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(238,26,-0.560,NULL,'sale',NULL,129,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:24:14'),(239,27,-1.000,NULL,'sale',NULL,130,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:32:47'),(240,18,-0.150,NULL,'sale',NULL,130,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:32:47'),(241,26,-0.100,NULL,'sale',NULL,130,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:32:47'),(242,1,-0.100,NULL,'sale',NULL,130,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:32:47'),(243,3,-0.073,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(244,1,-0.842,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(245,11,-0.029,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(246,14,-0.024,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(247,26,-0.813,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(248,27,-4.000,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(249,23,-0.025,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(250,18,-0.170,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(251,28,-3.000,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(252,13,-0.073,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(253,25,-0.080,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(254,17,-0.014,NULL,'sale',NULL,131,'cashier',3,NULL,NULL,NULL,'2026-10-26 15:47:36'),(255,18,3.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-26 15:54:37'),(256,18,3.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-26 15:54:38'),(257,3,-0.034,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(258,1,-0.746,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(259,15,-0.028,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(260,26,-0.413,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(261,28,-2.000,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(262,13,-0.028,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(263,25,-0.040,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(264,18,-0.060,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(265,27,-3.000,NULL,'sale',NULL,132,'cashier',3,NULL,NULL,NULL,'2026-10-26 16:08:35'),(266,1,12.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-26 18:40:40'),(267,1,-0.630,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(268,2,-3.000,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(269,3,-0.081,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(270,12,-0.045,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(271,17,-0.010,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(272,26,-0.140,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(273,27,-1.000,NULL,'sale',NULL,133,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:45:01'),(274,17,-0.056,NULL,'sale',NULL,134,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:58:45'),(275,3,-0.048,NULL,'sale',NULL,134,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:58:45'),(276,1,-0.824,NULL,'sale',NULL,134,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:58:46'),(277,26,-0.772,NULL,'sale',NULL,134,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:58:46'),(278,28,-4.000,NULL,'sale',NULL,134,'cashier',3,NULL,NULL,NULL,'2026-10-26 18:58:46'),(279,1,-0.180,NULL,'sale',NULL,135,'cashier',3,NULL,NULL,NULL,'2026-10-27 11:26:11'),(280,18,-0.020,NULL,'sale',NULL,135,'cashier',3,NULL,NULL,NULL,'2026-10-27 11:26:11'),(281,27,-1.000,NULL,'sale',NULL,135,'cashier',3,NULL,NULL,NULL,'2026-10-27 11:26:11'),(282,1,-0.150,NULL,'sale',NULL,136,'cashier',3,NULL,NULL,NULL,'2026-10-27 12:30:51'),(283,3,-0.018,NULL,'sale',NULL,136,'cashier',3,NULL,NULL,NULL,'2026-10-27 12:30:51'),(284,9,-0.035,NULL,'sale',NULL,136,'cashier',3,NULL,NULL,NULL,'2026-10-27 12:30:51'),(285,10,-0.015,NULL,'sale',NULL,136,'cashier',3,NULL,NULL,NULL,'2026-10-27 12:30:51'),(286,27,-1.000,NULL,'sale',NULL,136,'cashier',3,NULL,NULL,NULL,'2026-10-27 12:30:51'),(287,3,-0.850,NULL,'sale',NULL,140,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:00:16'),(288,1,-5.500,NULL,'sale',NULL,140,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:00:16'),(289,14,-0.700,NULL,'sale',NULL,140,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:00:16'),(290,28,-25.000,NULL,'sale',NULL,140,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:00:16'),(291,13,-0.375,NULL,'sale',NULL,140,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:00:16'),(292,3,-0.850,NULL,'sale',NULL,141,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:23:34'),(293,1,-5.150,NULL,'sale',NULL,141,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:23:34'),(294,10,-0.525,NULL,'sale',NULL,141,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:23:34'),(295,9,-1.200,NULL,'sale',NULL,141,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:23:34'),(296,28,-25.000,NULL,'sale',NULL,141,'cashier',3,NULL,NULL,NULL,'2026-10-28 09:23:34'),(297,27,300.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 09:36:47'),(298,37,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 09:48:38'),(299,38,10.000,NULL,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 09:50:10'),(300,27,50.000,2.20,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 13:35:06'),(301,1,-0.160,105.00,'sale',NULL,142,'cashier',3,NULL,NULL,NULL,'2026-10-28 16:20:40'),(302,3,-0.018,1000.00,'sale',NULL,142,'cashier',3,NULL,NULL,NULL,'2026-10-28 16:20:40'),(303,12,-0.010,380.00,'sale',NULL,142,'cashier',3,NULL,NULL,NULL,'2026-10-28 16:20:40'),(304,15,-0.020,400.00,'sale',NULL,142,'cashier',3,NULL,NULL,NULL,'2026-10-28 16:20:40'),(305,27,-1.000,2.20,'sale',NULL,142,'cashier',3,NULL,NULL,NULL,'2026-10-28 16:20:40'),(306,2,1.000,2.80,'correction',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 16:31:09'),(307,2,-489.000,2.80,'waste',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-28 16:31:34'),(308,1,-0.170,105.00,'sale',NULL,144,'cashier',3,NULL,NULL,NULL,'2026-10-28 21:06:43'),(309,17,-0.012,1800.00,'sale',NULL,144,'cashier',3,NULL,NULL,NULL,'2026-10-28 21:06:43'),(310,26,-0.140,5.00,'sale',NULL,144,'cashier',3,NULL,NULL,NULL,'2026-10-28 21:06:43'),(311,27,-1.000,2.20,'sale',NULL,144,'cashier',3,NULL,NULL,NULL,'2026-10-28 21:06:43'),(312,1,-1.270,105.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(313,3,-0.081,1000.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(314,14,-0.020,450.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(315,27,-8.000,2.20,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(316,12,-0.010,380.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(317,15,-0.020,400.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(318,17,-0.046,1800.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(319,26,-0.560,5.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(320,9,-0.070,250.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(321,13,-0.010,150.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(322,23,-0.025,350.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(323,18,-0.010,500.00,'sale',NULL,145,'cashier',3,NULL,NULL,NULL,'2026-10-29 13:01:04'),(324,1,-0.160,105.00,'sale',NULL,146,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:33:41'),(325,3,-0.018,1000.00,'sale',NULL,146,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:33:41'),(326,12,-0.010,380.00,'sale',NULL,146,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:33:41'),(327,15,-0.020,400.00,'sale',NULL,146,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:33:41'),(328,27,-1.000,2.20,'sale',NULL,146,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:33:41'),(329,1,-1.240,105.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(330,17,-0.034,1800.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(331,26,-0.420,5.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(332,27,-7.000,2.20,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(333,3,-0.099,1000.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(334,9,-0.100,250.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(335,18,-0.020,500.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(336,23,-0.025,350.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(337,10,-0.015,350.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(338,13,-0.010,150.00,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(339,2,-1.000,2.80,'sale',NULL,147,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:34:26'),(340,1,-0.330,105.00,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(341,18,-0.020,500.00,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(342,27,-2.000,2.20,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(343,3,-0.009,1000.00,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(344,17,-0.010,1800.00,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(345,26,-0.140,5.00,'sale',NULL,149,'cashier',3,NULL,NULL,NULL,'2026-10-29 14:42:21'),(346,1,-0.180,105.00,'sale',NULL,150,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:15:28'),(347,18,-0.020,500.00,'sale',NULL,150,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:15:28'),(348,27,-1.000,2.20,'sale',NULL,150,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:15:28'),(349,1,-0.160,105.00,'sale',NULL,151,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:20:54'),(350,9,-0.025,250.00,'sale',NULL,151,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:20:54'),(351,17,-0.012,1800.00,'sale',NULL,151,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:20:54'),(352,26,-0.140,5.00,'sale',NULL,151,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:20:54'),(353,27,-1.000,2.20,'sale',NULL,151,'cashier',3,NULL,NULL,NULL,'2026-10-29 15:20:54'),(354,1,-0.446,105.00,'waste',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-29 16:54:03'),(355,1,1000.000,105.00,'restock',NULL,NULL,'admin',1,NULL,NULL,NULL,'2026-10-29 16:58:54'),(356,18,-0.252,500.00,'sale',NULL,152,'cashier',3,NULL,NULL,NULL,'2026-10-29 17:13:38'),(357,1,-2.232,105.00,'sale',NULL,152,'cashier',3,NULL,NULL,NULL,'2026-10-29 17:13:38'),(358,28,-9.000,2.80,'sale',NULL,152,'cashier',3,NULL,NULL,NULL,'2026-10-29 17:13:38');
/*!40000 ALTER TABLE `inventory_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_order_batch_deductions`
--

DROP TABLE IF EXISTS `inventory_order_batch_deductions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_order_batch_deductions` (
  `order_id` int unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `batch_id` bigint unsigned NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`,`inventory_item_id`,`batch_id`),
  KEY `idx_order_batch_deduction_batch` (`batch_id`),
  KEY `fk_order_batch_deduction_item` (`inventory_item_id`),
  CONSTRAINT `fk_order_batch_deduction_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_order_batch_deduction_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_order_batch_deduction_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_order_batch_deductions`
--

LOCK TABLES `inventory_order_batch_deductions` WRITE;
/*!40000 ALTER TABLE `inventory_order_batch_deductions` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_order_batch_deductions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_order_deductions`
--

DROP TABLE IF EXISTS `inventory_order_deductions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_order_deductions` (
  `order_id` int unsigned NOT NULL,
  `actor_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_id` int unsigned DEFAULT NULL,
  `processed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  CONSTRAINT `fk_inventory_deduction_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_order_deductions`
--

LOCK TABLES `inventory_order_deductions` WRITE;
/*!40000 ALTER TABLE `inventory_order_deductions` DISABLE KEYS */;
INSERT INTO `inventory_order_deductions` VALUES (76,'cashier',3,'2026-10-11 09:41:28'),(77,'cashier',3,'2026-10-11 09:44:02'),(78,'cashier',3,'2026-10-19 07:59:03'),(79,'cashier',3,'2026-10-19 08:01:22'),(80,'cashier',3,'2026-10-21 09:15:59'),(81,'cashier',3,'2026-10-21 09:18:03'),(83,'cashier',3,'2026-10-21 11:13:32'),(84,'cashier',3,'2026-10-21 15:05:15'),(85,'cashier',3,'2026-10-21 16:12:02'),(86,'cashier',3,'2026-10-21 17:33:24'),(87,'cashier',3,'2026-10-21 17:35:38'),(88,'cashier',3,'2026-10-21 17:38:16'),(89,'cashier',3,'2026-10-22 10:55:10'),(90,'cashier',3,'2026-10-22 11:12:55'),(91,'cashier',3,'2026-10-22 11:25:15'),(92,'cashier',3,'2026-10-22 18:59:00'),(93,'cashier',3,'2026-10-22 12:01:27'),(94,'cashier',3,'2026-10-22 12:21:51'),(95,'cashier',3,'2026-10-22 12:25:17'),(96,'cashier',3,'2026-10-22 12:27:40'),(97,'cashier',3,'2026-10-22 13:04:35'),(98,'cashier',3,'2026-10-22 13:40:37'),(99,'cashier',3,'2026-10-22 13:56:58'),(100,'cashier',3,'2026-10-22 18:45:26'),(101,'cashier',3,'2026-10-22 18:56:09'),(102,'cashier',3,'2026-10-22 19:14:59'),(109,'cashier',3,'2026-10-23 07:53:47'),(110,'cashier',3,'2026-10-23 07:55:07'),(111,'cashier',3,'2026-10-23 08:10:07'),(113,'cashier',3,'2026-10-23 08:15:37'),(114,'cashier',3,'2026-10-23 10:19:33'),(115,'cashier',3,'2026-10-23 13:18:02'),(116,'cashier',3,'2026-10-24 07:15:42'),(118,'cashier',3,'2026-10-25 11:00:25'),(121,'cashier',3,'2026-10-26 08:33:38'),(122,'cashier',3,'2026-10-26 08:59:06'),(123,'cashier',3,'2026-10-26 09:03:54'),(124,'cashier',3,'2026-10-26 09:10:18'),(125,'cashier',3,'2026-10-26 09:35:03'),(127,'cashier',3,'2026-10-26 14:29:59'),(128,'cashier',3,'2026-10-26 15:16:40'),(129,'cashier',3,'2026-10-26 15:24:14'),(130,'cashier',3,'2026-10-26 15:32:47'),(131,'cashier',3,'2026-10-26 15:47:36'),(132,'cashier',3,'2026-10-26 16:08:35'),(133,'cashier',3,'2026-10-26 18:45:01'),(134,'cashier',3,'2026-10-26 18:58:46'),(135,'cashier',3,'2026-10-27 11:26:11'),(136,'cashier',3,'2026-10-27 12:30:51'),(140,'cashier',3,'2026-10-28 09:00:16'),(141,'cashier',3,'2026-10-28 09:23:34'),(142,'cashier',3,'2026-10-28 16:20:40'),(144,'cashier',3,'2026-10-28 21:06:43'),(145,'cashier',3,'2026-10-29 13:01:04'),(146,'cashier',3,'2026-10-29 14:33:41'),(147,'cashier',3,'2026-10-29 14:34:26'),(149,'cashier',3,'2026-10-29 14:42:21'),(150,'cashier',3,'2026-10-29 15:15:28'),(151,'cashier',3,'2026-10-29 15:20:54'),(152,'cashier',3,'2026-10-29 17:13:38');
/*!40000 ALTER TABLE `inventory_order_deductions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_order_reservations`
--

DROP TABLE IF EXISTS `inventory_order_reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_order_reservations` (
  `order_id` int unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `reserved_quantity` decimal(12,3) NOT NULL,
  `actor_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_id` int unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`,`inventory_item_id`),
  KEY `idx_inventory_reservation_item` (`inventory_item_id`),
  CONSTRAINT `fk_inventory_reservation_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inventory_reservation_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_order_reservations`
--

LOCK TABLES `inventory_order_reservations` WRITE;
/*!40000 ALTER TABLE `inventory_order_reservations` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_order_reservations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_order_restorations`
--

DROP TABLE IF EXISTS `inventory_order_restorations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_order_restorations` (
  `order_id` int unsigned NOT NULL,
  `actor_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actor_id` int unsigned DEFAULT NULL,
  `restored_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  CONSTRAINT `fk_inventory_restoration_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_order_restorations`
--

LOCK TABLES `inventory_order_restorations` WRITE;
/*!40000 ALTER TABLE `inventory_order_restorations` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_order_restorations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_waste_batch_allocations`
--

DROP TABLE IF EXISTS `inventory_waste_batch_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_waste_batch_allocations` (
  `waste_id` bigint unsigned NOT NULL,
  `batch_id` bigint unsigned NOT NULL,
  `quantity` decimal(12,3) NOT NULL,
  PRIMARY KEY (`waste_id`,`batch_id`),
  KEY `idx_inventory_waste_allocation_batch` (`batch_id`),
  CONSTRAINT `fk_inventory_waste_allocation_batch` FOREIGN KEY (`batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inventory_waste_allocation_record` FOREIGN KEY (`waste_id`) REFERENCES `inventory_waste_records` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_waste_batch_allocations`
--

LOCK TABLES `inventory_waste_batch_allocations` WRITE;
/*!40000 ALTER TABLE `inventory_waste_batch_allocations` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_waste_batch_allocations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_waste_records`
--

DROP TABLE IF EXISTS `inventory_waste_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_waste_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_key` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `selected_batch_id` bigint unsigned DEFAULT NULL,
  `quantity` decimal(12,3) NOT NULL,
  `unit_snapshot` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `waste_reason` enum('expired','damaged','spilled','preparation_error','spoiled','quality_issue','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit_cost_snapshot` decimal(12,4) DEFAULT NULL,
  `estimated_loss` decimal(14,2) DEFAULT NULL,
  `recorded_by_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by_id` int unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_waste_request` (`request_key`),
  KEY `idx_inventory_waste_item_date` (`inventory_item_id`,`created_at`),
  KEY `idx_inventory_waste_reason_date` (`waste_reason`,`created_at`),
  KEY `fk_inventory_waste_selected_batch` (`selected_batch_id`),
  CONSTRAINT `fk_inventory_waste_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inventory_waste_selected_batch` FOREIGN KEY (`selected_batch_id`) REFERENCES `inventory_batches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_waste_records`
--

LOCK TABLES `inventory_waste_records` WRITE;
/*!40000 ALTER TABLE `inventory_waste_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_waste_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempts` (
  `identifier_hash` char(32) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'md5(identifier) — same identifier the app already used as a session key',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`identifier_hash`),
  KEY `idx_login_attempts_locked_until` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Persistent brute-force throttle, replaces the old session-only version';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
INSERT INTO `login_attempts` VALUES ('0217fcd3b8600794805684c4a7334a20',3,NULL,'2026-10-21 06:29:34'),('149bbcad516a0d4a5e040640cb1eeb10',2,NULL,'2026-10-07 03:01:27'),('4529ed646254ef7d324177a84ccec230',1,NULL,'2026-09-24 01:21:59'),('4b9bba4fbdb7be733edf5fa49e5194cb',1,NULL,'2026-09-24 05:09:09'),('56517685ec1abf3d577d9c46a898378e',1,NULL,'2026-09-24 05:01:35'),('98c2075590fd8dc0876400d47b6ee7f9',1,NULL,'2026-10-21 06:31:44'),('a56951bcdfed9dbdd6aac2de2a94d936',1,NULL,'2026-10-26 01:00:17');
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `loyalty_points_ledger`
--

DROP TABLE IF EXISTS `loyalty_points_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loyalty_points_ledger` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `customer_type` enum('student','faculty') COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` int unsigned NOT NULL,
  `order_id` int unsigned DEFAULT NULL,
  `reward_product_id` int unsigned DEFAULT NULL,
  `entry_type` enum('earn','redeem','earn_reversal','redeem_reversal','adjustment') COLLATE utf8mb4_unicode_ci NOT NULL,
  `points_delta` int NOT NULL,
  `amount_value` decimal(10,2) NOT NULL DEFAULT '0.00',
  `actor_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `actor_id` int unsigned DEFAULT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loyalty_order_entry` (`order_id`,`entry_type`),
  KEY `idx_loyalty_customer_history` (`customer_type`,`customer_id`,`created_at`),
  KEY `idx_loyalty_reward_product` (`reward_product_id`),
  CONSTRAINT `fk_loyalty_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=58 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `loyalty_points_ledger`
--

LOCK TABLES `loyalty_points_ledger` WRITE;
/*!40000 ALTER TABLE `loyalty_points_ledger` DISABLE KEYS */;
INSERT INTO `loyalty_points_ledger` VALUES (1,'student',1,76,NULL,'earn',100,1000.00,'cashier',3,'Earned from paid order','2026-10-11 09:41:33'),(2,'student',1,78,NULL,'redeem',-100,10.00,'student',1,'Redeemed at checkout','2026-10-19 07:58:11'),(3,'student',1,78,NULL,'earn',9,95.00,'cashier',3,'Earned from paid order','2026-10-19 07:59:53'),(4,'student',1,79,NULL,'earn',9,95.00,'cashier',3,'Earned from paid order','2026-10-19 08:01:26'),(5,'student',1,80,NULL,'earn',100,1000.00,'cashier',3,'Earned from paid order','2026-10-21 09:16:10'),(6,'student',1,81,NULL,'earn',105,1050.00,'cashier',3,'Earned from paid order','2026-10-21 09:18:10'),(7,'student',1,83,NULL,'earn',121,1215.00,'cashier',3,'Earned from paid order','2026-10-21 11:14:31'),(8,'student',1,85,NULL,'redeem',-100,10.00,'cashier',3,'Redeemed at checkout','2026-10-21 16:12:02'),(9,'student',1,85,NULL,'earn',13,135.00,'cashier',3,'Earned from paid order','2026-10-21 16:12:02'),(10,'student',1,86,NULL,'redeem',-100,10.00,'cashier',3,'Redeemed at checkout','2026-10-21 17:33:24'),(11,'student',1,86,NULL,'earn',26,260.00,'cashier',3,'Earned from paid order','2026-10-21 17:33:24'),(12,'student',1,88,NULL,'earn',108,1080.00,'cashier',3,'Earned from paid order','2026-10-21 17:42:17'),(13,'student',1,89,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-22 10:58:42'),(14,'student',1,90,NULL,'earn',12,125.00,'cashier',3,'Earned from paid order','2026-10-22 11:13:08'),(15,'student',1,91,NULL,'earn',8,85.00,'cashier',3,'Earned from paid order','2026-10-22 11:27:21'),(16,'student',1,93,NULL,'earn',15,155.00,'cashier',3,'Earned from paid order','2026-10-22 12:01:34'),(17,'student',1,94,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-22 12:21:57'),(18,'student',1,95,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-22 12:25:24'),(19,'student',1,96,NULL,'earn',15,155.00,'cashier',3,'Earned from paid order','2026-10-22 12:28:55'),(20,'student',1,97,NULL,'earn',5,55.00,'cashier',3,'Earned from paid order','2026-10-22 13:04:41'),(21,'student',1,98,NULL,'earn',12,125.00,'cashier',3,'Earned from paid order','2026-10-22 13:40:43'),(22,'student',5,100,NULL,'earn',19,190.00,'cashier',3,'Earned from paid order','2026-10-22 18:55:31'),(23,'student',1,92,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-22 19:00:40'),(24,'student',1,101,NULL,'earn',7,75.00,'cashier',3,'Earned from paid order','2026-10-22 19:00:41'),(25,'student',1,109,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-23 07:53:51'),(26,'student',1,110,NULL,'earn',13,135.00,'cashier',3,'Earned from paid order','2026-10-23 07:55:12'),(27,'student',1,111,NULL,'earn',7,75.00,'cashier',3,'Earned from paid order','2026-10-23 08:11:53'),(28,'student',1,113,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-23 08:15:59'),(29,'student',1,115,NULL,'earn',9,95.00,'cashier',3,'Earned from paid order','2026-10-23 13:18:43'),(30,'student',1,118,NULL,'earn',14,145.00,'cashier',3,'Earned from paid order','2026-10-25 11:02:29'),(31,'student',1,122,NULL,'earn',1,105.00,'cashier',3,'Earned from paid order','2026-10-26 08:59:14'),(32,'student',1,123,NULL,'earn',1,135.00,'cashier',3,'Earned from paid order','2026-10-26 09:04:02'),(33,'student',1,124,NULL,'earn',1,145.00,'cashier',3,'Earned from paid order','2026-10-26 09:13:13'),(34,'student',1,125,NULL,'earn',1,105.00,'cashier',3,'Earned from paid order','2026-10-26 09:37:54'),(35,'student',1,127,NULL,'earn',2,210.00,'cashier',3,'Earned from paid order','2026-10-26 14:30:16'),(36,'student',1,128,30,'redeem',-100,20.00,'student',1,'Redeemed for Espresso Matcha (product #30)','2026-10-26 15:13:17'),(37,'student',1,128,NULL,'earn',1,135.00,'cashier',3,'Earned from paid order','2026-10-26 15:19:36'),(38,'student',1,129,30,'redeem',-100,20.00,'cashier',3,'Redeemed for Espresso Matcha (product #30)','2026-10-26 15:24:14'),(39,'student',1,129,NULL,'earn',9,900.00,'cashier',3,'Earned from paid order','2026-10-26 15:24:14'),(40,'student',1,130,NULL,'earn',10,1000.00,'cashier',3,'Earned from paid order','2026-10-26 15:32:56'),(41,'student',1,132,NULL,'earn',5,580.00,'cashier',3,'Earned from paid order','2026-10-26 16:10:31'),(42,'student',1,133,30,'redeem',-100,20.00,'cashier',3,'Redeemed for Espresso Matcha (product #30)','2026-10-26 18:45:01'),(43,'student',1,133,NULL,'earn',4,490.00,'cashier',3,'Earned from paid order','2026-10-26 18:45:01'),(44,'student',1,134,30,'redeem',-100,20.00,'student',1,'Redeemed for Espresso Matcha (product #30)','2026-10-26 18:56:31'),(45,'student',1,134,NULL,'earn',6,600.00,'cashier',3,'Earned from paid order','2026-10-26 19:01:03'),(46,'student',1,135,NULL,'earn',1,105.00,'cashier',3,'Earned from paid order','2026-10-27 11:27:01'),(47,'student',1,NULL,NULL,'adjustment',1000,0.00,'admin',1,'developer','2026-10-27 12:28:53'),(48,'student',1,136,2,'redeem',-1000,145.00,'student',1,'Redeemed for Vanilla Cold Foam (product #2)','2026-10-27 12:30:08'),(49,'student',1,141,NULL,'redeem',-100,10.00,'student',1,'Redeemed for general order discount','2026-10-28 09:12:28'),(50,'student',1,141,NULL,'earn',48,4865.00,'cashier',3,'Earned from paid order','2026-10-28 09:31:36'),(51,'student',1,NULL,NULL,'adjustment',1000,0.00,'admin',1,'Developer','2026-10-28 15:08:14'),(52,'student',1,142,NULL,'earn',1,119.11,'cashier',3,'Earned from paid order','2026-10-28 16:20:40'),(53,'student',1,149,NULL,'earn',2,240.00,'cashier',3,'Earned from paid order','2026-10-29 15:16:28'),(54,'student',1,150,NULL,'earn',1,105.00,'cashier',3,'Earned from paid order','2026-10-29 15:17:43'),(55,'student',1,151,NULL,'earn',1,135.00,'cashier',3,'Earned from paid order','2026-10-29 15:23:55'),(56,'student',1,152,NULL,'redeem',-1000,100.00,'student',1,'Redeemed for general order discount','2026-10-29 17:09:41'),(57,'student',1,152,NULL,'earn',10,1025.00,'cashier',3,'Earned from paid order','2026-10-29 17:14:31');
/*!40000 ALTER TABLE `loyalty_points_ledger` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `loyalty_product_reward_audit`
--

DROP TABLE IF EXISTS `loyalty_product_reward_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loyalty_product_reward_audit` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `product_name_snapshot` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `old_points_required` int unsigned DEFAULT NULL,
  `new_points_required` int unsigned NOT NULL,
  `old_discount_amount` decimal(10,2) DEFAULT NULL,
  `new_discount_amount` decimal(10,2) NOT NULL,
  `old_is_active` tinyint(1) DEFAULT NULL,
  `new_is_active` tinyint(1) NOT NULL,
  `actor_id` int unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_loyalty_reward_audit_product` (`product_id`,`created_at`),
  KEY `idx_loyalty_reward_audit_actor` (`actor_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `loyalty_product_reward_audit`
--

LOCK TABLES `loyalty_product_reward_audit` WRITE;
/*!40000 ALTER TABLE `loyalty_product_reward_audit` DISABLE KEYS */;
INSERT INTO `loyalty_product_reward_audit` VALUES (1,2,'Vanilla Cold Foam',NULL,250,NULL,145.00,NULL,1,1,'2026-10-26 14:01:56'),(2,30,'Espresso Matcha',NULL,100,NULL,20.00,NULL,1,1,'2026-10-26 15:11:53'),(3,2,'Vanilla Cold Foam',250,1000,145.00,145.00,1,1,1,'2026-10-27 12:29:55'),(4,7,'Americano',NULL,750,NULL,75.00,NULL,0,1,'2026-10-27 12:32:13');
/*!40000 ALTER TABLE `loyalty_product_reward_audit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `loyalty_product_rewards`
--

DROP TABLE IF EXISTS `loyalty_product_rewards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loyalty_product_rewards` (
  `product_id` int unsigned NOT NULL,
  `points_required` int unsigned NOT NULL,
  `discount_amount` decimal(10,2) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_by` int unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`),
  KEY `idx_loyalty_rewards_active` (`is_active`,`product_id`),
  CONSTRAINT `fk_loyalty_reward_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `loyalty_product_rewards`
--

LOCK TABLES `loyalty_product_rewards` WRITE;
/*!40000 ALTER TABLE `loyalty_product_rewards` DISABLE KEYS */;
INSERT INTO `loyalty_product_rewards` VALUES (2,1000,145.00,1,1,'2026-10-27 12:29:55'),(7,750,75.00,0,1,'2026-10-27 12:32:13'),(30,100,20.00,1,1,'2026-10-26 15:11:53');
/*!40000 ALTER TABLE `loyalty_product_rewards` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_cancellation_requests`
--

DROP TABLE IF EXISTS `order_cancellation_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_cancellation_requests` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `requester_role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `requester_id` int unsigned NOT NULL,
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','rejected','cancelled_unpaid','refund_required','refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `refund_reference` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `refund_gcash_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `refund_gcash_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `refund_qr_filename` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `handled_by_cashier_id` int unsigned DEFAULT NULL,
  `handled_by_admin_id` int unsigned DEFAULT NULL,
  `handled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cancellation_order` (`order_id`),
  KEY `idx_cancellation_status` (`status`,`created_at`),
  KEY `fk_cancellation_cashier` (`handled_by_cashier_id`),
  KEY `fk_cancellation_admin` (`handled_by_admin_id`),
  CONSTRAINT `fk_cancellation_admin` FOREIGN KEY (`handled_by_admin_id`) REFERENCES `admins` (`id`),
  CONSTRAINT `fk_cancellation_cashier` FOREIGN KEY (`handled_by_cashier_id`) REFERENCES `cashiers` (`id`),
  CONSTRAINT `fk_cancellation_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_cancellation_requests`
--

LOCK TABLES `order_cancellation_requests` WRITE;
/*!40000 ALTER TABLE `order_cancellation_requests` DISABLE KEYS */;
INSERT INTO `order_cancellation_requests` VALUES (1,137,'student',1,'wrong time','refunded','9012378498126',NULL,NULL,NULL,3,1,'2026-10-28 01:44:42','2026-10-28 01:17:29','2026-10-28 01:44:42'),(2,138,'student',1,'Wrong Time','refunded','8172364181253','Jhulmar','09952345609',NULL,3,1,'2026-10-28 02:09:02','2026-10-28 02:08:23','2026-10-28 02:09:02'),(3,139,'student',1,'wrong time','refunded','7812377491723',NULL,NULL,NULL,3,1,'2026-10-28 02:14:45','2026-10-28 02:13:26','2026-10-28 02:14:45'),(4,143,'student',1,'Ayoko na','refunded','889129837171263',NULL,NULL,NULL,3,1,'2026-10-28 20:57:45','2026-10-28 16:26:57','2026-10-28 20:57:45'),(5,148,'student',1,'yoko na','refunded','712371263876',NULL,NULL,NULL,3,1,'2026-10-29 15:13:44','2026-10-29 14:41:15','2026-10-29 15:13:44');
/*!40000 ALTER TABLE `order_cancellation_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_detail_addon_ingredients`
--

DROP TABLE IF EXISTS `order_detail_addon_ingredients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_detail_addon_ingredients` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_detail_addon_id` bigint unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `inventory_item_name_snapshot` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `qty_per_addon` decimal(12,3) NOT NULL,
  `recipe_unit` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_detail_addon_ingredients_line` (`order_detail_addon_id`),
  KEY `idx_order_detail_addon_ingredients_item` (`inventory_item_id`),
  CONSTRAINT `fk_order_detail_addon_ingredients_addon_line` FOREIGN KEY (`order_detail_addon_id`) REFERENCES `order_detail_addons` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_detail_addon_ingredients_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_detail_addon_ingredients`
--

LOCK TABLES `order_detail_addon_ingredients` WRITE;
/*!40000 ALTER TABLE `order_detail_addon_ingredients` DISABLE KEYS */;
INSERT INTO `order_detail_addon_ingredients` VALUES (1,1,13,'Sugar syrup',0.015,NULL),(2,2,25,'Fruit jelly or popping boba',0.040,NULL),(3,3,3,'Espresso coffee beans',0.009,NULL),(4,4,13,'Sugar syrup',0.015,NULL),(5,5,3,'Espresso coffee beans',0.009,NULL),(6,6,25,'Fruit jelly or popping boba',0.040,NULL),(7,7,13,'Sugar syrup',0.015,NULL),(8,8,3,'Espresso coffee beans',0.009,NULL),(9,9,25,'Fruit jelly or popping boba',0.040,NULL),(10,10,3,'Espresso coffee beans',0.009,NULL),(11,11,3,'Espresso coffee beans',0.009,NULL),(12,12,3,'Espresso coffee beans',0.009,NULL),(13,13,13,'Sugar syrup',0.015,NULL),(14,14,3,'Espresso coffee beans',0.009,NULL);
/*!40000 ALTER TABLE `order_detail_addon_ingredients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_detail_addons`
--

DROP TABLE IF EXISTS `order_detail_addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_detail_addons` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_detail_id` int unsigned NOT NULL,
  `addon_id` int DEFAULT NULL,
  `addon_name_snapshot` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `measurement_unit_snapshot` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'serving',
  `measurement_amount_snapshot` decimal(8,3) NOT NULL DEFAULT '1.000',
  `price_at_time` decimal(10,2) NOT NULL DEFAULT '0.00',
  `subtotal_at_time` decimal(10,2) NOT NULL DEFAULT '0.00',
  `quantity_per_product` decimal(8,3) NOT NULL DEFAULT '1.000',
  PRIMARY KEY (`id`),
  KEY `idx_order_detail_addons_line` (`order_detail_id`),
  KEY `idx_order_detail_addons_addon` (`addon_id`),
  CONSTRAINT `fk_order_detail_addons_addon` FOREIGN KEY (`addon_id`) REFERENCES `addons` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_detail_addons_line` FOREIGN KEY (`order_detail_id`) REFERENCES `order_details` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_detail_addons`
--

LOCK TABLES `order_detail_addons` WRITE;
/*!40000 ALTER TABLE `order_detail_addons` DISABLE KEYS */;
INSERT INTO `order_detail_addons` VALUES (1,174,2,'Syrup','L',1.000,20.00,20.00,1.000),(2,175,3,'Nata','kg',1.000,15.00,15.00,1.000),(3,176,1,'Espresso','kg',1.000,30.00,30.00,1.000),(4,176,2,'Syrup','L',1.000,20.00,20.00,1.000),(5,177,1,'Espresso','kg',1.000,30.00,30.00,1.000),(6,177,3,'Nata','kg',1.000,15.00,15.00,1.000),(7,177,2,'Syrup','L',1.000,20.00,20.00,1.000),(8,178,1,'Espresso','kg',1.000,30.00,30.00,1.000),(9,179,3,'Nata','kg',1.000,15.00,15.00,1.000),(10,182,1,'Espresso','kg',1.000,30.00,30.00,1.000),(11,183,1,'Espresso','kg',1.000,30.00,30.00,1.000),(12,190,1,'Espresso','kg',1.000,30.00,30.00,1.000),(13,190,2,'Syrup','L',1.000,20.00,20.00,1.000),(14,191,1,'Espresso','kg',1.000,30.00,30.00,1.000);
/*!40000 ALTER TABLE `order_detail_addons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_detail_sweetener_snapshots`
--

DROP TABLE IF EXISTS `order_detail_sweetener_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_detail_sweetener_snapshots` (
  `order_detail_id` int unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `inventory_item_name_snapshot` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity_per_drink_stock_unit` decimal(12,3) NOT NULL,
  `quantity_used_stock_unit` decimal(12,3) NOT NULL,
  `stock_unit_snapshot` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`order_detail_id`,`inventory_item_id`),
  KEY `idx_order_sweetener_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_order_sweetener_snapshot_detail` FOREIGN KEY (`order_detail_id`) REFERENCES `order_details` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_sweetener_snapshot_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_detail_sweetener_snapshots`
--

LOCK TABLES `order_detail_sweetener_snapshots` WRITE;
/*!40000 ALTER TABLE `order_detail_sweetener_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_detail_sweetener_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_details`
--

DROP TABLE IF EXISTS `order_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_details` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `quantity` tinyint NOT NULL,
  `price_at_time` decimal(8,2) NOT NULL COMMENT 'Snapshot price at time of order',
  `subtotal` decimal(10,2) NOT NULL COMMENT 'quantity * price_at_time',
  `customization_note` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'e.g. Large · Less Sugar · +Oat Milk, +Extra Shot',
  `sugar_level` varchar(60) DEFAULT NULL,
  `sweetness_percent` tinyint unsigned DEFAULT NULL,
  `sweetness_measure_snapshot` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_od_order` (`order_id`),
  KEY `idx_od_product` (`product_id`),
  CONSTRAINT `fk_od_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_od_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=218 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_details`
--

LOCK TABLES `order_details` WRITE;
/*!40000 ALTER TABLE `order_details` DISABLE KEYS */;
INSERT INTO `order_details` VALUES (1,1,3,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(2,2,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(3,3,39,1,75.00,75.00,'22oz · Full Sugar',NULL,NULL,NULL),(4,4,39,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(5,4,38,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(6,5,33,1,125.00,125.00,'22oz · Full Sugar',NULL,NULL,NULL),(7,5,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(8,5,20,2,115.00,230.00,'16oz · Full Sugar',NULL,NULL,NULL),(9,6,25,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(10,7,22,1,115.00,115.00,'16oz · Full Sugar',NULL,NULL,NULL),(11,7,25,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(12,8,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(13,8,38,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(14,9,41,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(15,10,20,1,115.00,115.00,'16oz · Full Sugar',NULL,NULL,NULL),(16,11,41,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(17,12,26,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(18,13,26,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(19,14,9,2,95.00,190.00,'16oz · Full Sugar',NULL,NULL,NULL),(20,15,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(21,16,20,1,115.00,115.00,'16oz · Full Sugar',NULL,NULL,NULL),(22,17,4,1,145.00,145.00,'16oz \\u00b7 Full Sugar',NULL,NULL,NULL),(23,18,30,1,135.00,135.00,'16oz \\u00b7 Full Sugar',NULL,NULL,NULL),(24,18,4,1,145.00,145.00,'16oz \\u00b7 Full Sugar',NULL,NULL,NULL),(25,19,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(26,19,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(27,19,10,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(28,20,33,1,105.00,105.00,'16oz \\u00b7 Full Sugar',NULL,NULL,NULL),(29,21,30,1,135.00,135.00,'16oz - Full Sugar',NULL,NULL,NULL),(30,21,32,1,125.00,125.00,'16oz - Full Sugar',NULL,NULL,NULL),(31,21,29,1,135.00,135.00,'16oz - Full Sugar',NULL,NULL,NULL),(32,22,33,1,105.00,105.00,'16oz - Full Sugar',NULL,NULL,NULL),(33,23,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(34,23,7,1,75.00,75.00,'16oz · Full Sugar',NULL,NULL,NULL),(35,24,5,3,145.00,435.00,'16oz · Full Sugar',NULL,NULL,NULL),(36,24,4,1,180.00,180.00,'22oz · Less Sugar · +Nata',NULL,NULL,NULL),(37,25,4,2,195.00,390.00,'22oz - Full Sugar - +Espresso',NULL,NULL,NULL),(38,25,31,1,165.00,165.00,'16oz - Less Sugar - +Syrup',NULL,NULL,NULL),(39,25,4,2,195.00,390.00,'22oz - Full Sugar - +Espresso',NULL,NULL,NULL),(40,26,16,1,120.00,120.00,'16oz - Full Sugar',NULL,NULL,NULL),(41,26,17,2,85.00,170.00,'16oz - Full Sugar',NULL,NULL,NULL),(42,27,30,1,165.00,165.00,'16oz · No Sugar · +Espresso',NULL,NULL,NULL),(43,27,12,1,110.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(44,28,24,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(45,28,34,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(46,28,21,2,125.00,250.00,'16oz · Full Sugar',NULL,NULL,NULL),(47,28,26,1,140.00,140.00,'16oz · Full Sugar · +Nata',NULL,NULL,NULL),(48,29,37,1,79.00,79.00,'16oz · Less Sugar',NULL,NULL,NULL),(49,29,38,2,55.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(50,29,19,1,95.00,95.00,'16oz · Full Sugar',NULL,NULL,NULL),(51,30,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(52,30,14,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(53,30,12,2,110.00,220.00,'16oz · Full Sugar',NULL,NULL,NULL),(54,31,35,1,109.00,109.00,'16oz · 50% Sugar · +Espresso',NULL,NULL,NULL),(55,31,36,1,94.00,94.00,'16oz · Full Sugar · +Nata',NULL,NULL,NULL),(56,31,18,1,80.00,80.00,'16oz · Full Sugar · +Nata',NULL,NULL,NULL),(57,31,11,1,140.00,140.00,'16oz · Full Sugar · +Espresso',NULL,NULL,NULL),(58,31,22,1,165.00,165.00,'22oz · Less Sugar · +Espresso',NULL,NULL,NULL),(59,32,36,1,119.00,119.00,'22oz · Less Sugar · +Syrup',NULL,NULL,NULL),(60,32,41,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(61,32,37,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(62,33,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(63,33,9,1,95.00,95.00,'16oz · Full Sugar',NULL,NULL,NULL),(64,33,15,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(65,33,24,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(66,34,28,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(67,35,13,1,145.00,145.00,'22oz · Full Sugar · +Nata',NULL,NULL,NULL),(68,36,21,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(69,36,36,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(70,37,29,1,155.00,155.00,'16oz · Full Sugar · +Syrup',NULL,NULL,NULL),(71,38,39,1,75.00,75.00,'16oz · Full Sugar · +Syrup',NULL,NULL,NULL),(72,38,41,1,75.00,75.00,'16oz · Full Sugar · +Syrup',NULL,NULL,NULL),(73,38,26,1,155.00,155.00,'16oz · Full Sugar · +Espresso',NULL,NULL,NULL),(74,39,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(75,40,33,1,125.00,125.00,'22oz · 50% Sugar',NULL,NULL,NULL),(76,41,39,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(77,41,34,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(78,42,5,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(79,42,16,1,120.00,120.00,'16oz · Full Sugar',NULL,NULL,NULL),(80,43,12,1,110.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(81,44,9,1,95.00,95.00,'16oz · Full Sugar',NULL,NULL,NULL),(82,45,36,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(83,46,34,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(84,47,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(85,48,11,1,110.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(86,49,23,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(87,50,10,1,105.00,105.00,'16oz - Full Sugar',NULL,NULL,NULL),(88,51,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(89,52,24,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(90,53,11,1,110.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(91,54,34,1,79.00,79.00,'16oz · Full Sugar',NULL,NULL,NULL),(92,55,19,1,115.00,115.00,'22oz · Full Sugar',NULL,NULL,NULL),(93,56,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(94,57,25,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(95,58,33,1,105.00,105.00,'16oz - Full Sugar',NULL,NULL,NULL),(96,59,32,1,125.00,125.00,'16oz - Full Sugar',NULL,NULL,NULL),(97,60,32,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(98,61,6,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(99,62,18,1,65.00,65.00,'16oz · Full Sugar',NULL,NULL,NULL),(100,63,20,1,115.00,115.00,'16oz · Full Sugar',NULL,NULL,NULL),(101,64,10,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(102,65,21,1,145.00,145.00,'22oz · Full Sugar',NULL,NULL,NULL),(103,66,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(104,67,24,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(105,68,33,1,125.00,125.00,'22oz - Full Sugar',NULL,NULL,NULL),(106,69,4,1,145.00,145.00,'16oz - Full Sugar',NULL,NULL,NULL),(107,70,7,1,75.00,75.00,'16oz · No Sugar',NULL,NULL,NULL),(108,71,6,1,155.00,155.00,'16oz - Full Sugar',NULL,NULL,NULL),(109,72,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(110,73,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(111,74,1,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(112,75,13,1,110.00,110.00,'16oz · Full Sugar',NULL,NULL,NULL),(113,76,33,8,125.00,1000.00,'22oz - Full Sugar',NULL,NULL,NULL),(114,77,15,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(115,78,33,1,105.00,105.00,'16oz - Full Sugar',NULL,NULL,NULL),(116,79,7,1,95.00,95.00,'22oz - Full Sugar',NULL,NULL,NULL),(117,80,33,8,125.00,1000.00,'22oz · Full Sugar',NULL,NULL,NULL),(118,81,3,6,175.00,1050.00,'22oz · Full Sugar',NULL,NULL,NULL),(120,83,30,9,135.00,1215.00,'16oz · Full Sugar',NULL,NULL,NULL),(121,84,9,1,95.00,95.00,'16oz · Full Sugar',NULL,NULL,NULL),(122,85,28,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(123,86,20,2,135.00,270.00,'22oz · Full Sugar',NULL,NULL,NULL),(124,87,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(125,88,30,8,135.00,1080.00,'16oz · Full Sugar',NULL,NULL,NULL),(126,89,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(127,90,33,1,125.00,125.00,'22oz · Full Sugar',NULL,NULL,NULL),(128,91,8,1,85.00,85.00,'16oz · Full Sugar',NULL,NULL,NULL),(129,92,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(130,93,6,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(131,94,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(132,95,1,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(133,96,6,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(134,97,41,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(135,98,32,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(136,99,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(137,100,7,2,95.00,190.00,'22oz · Full Sugar',NULL,NULL,NULL),(138,101,7,1,75.00,75.00,'16oz · Full Sugar',NULL,NULL,NULL),(139,102,33,10,105.00,1050.00,'16oz · Full Sugar',NULL,NULL,NULL),(140,103,7,1,74.00,74.00,'12oz · Full Sugar',NULL,NULL,NULL),(141,104,7,1,74.00,74.00,'12oz · Full Sugar',NULL,NULL,NULL),(142,105,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(143,106,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(144,107,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(145,108,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(146,109,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(147,110,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(148,111,7,1,75.00,75.00,'16oz · Full Sugar',NULL,NULL,NULL),(149,112,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(150,113,1,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(151,114,10,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(152,115,9,1,95.00,95.00,'16oz · Full Sugar',NULL,NULL,NULL),(153,116,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(154,117,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(155,118,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(156,119,3,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(157,120,3,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(158,120,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(159,121,7,1,75.00,75.00,'16oz · Full Sugar',NULL,NULL,NULL),(160,122,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(161,123,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(162,124,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(163,125,15,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(164,126,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(165,127,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(166,127,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(167,128,30,1,155.00,155.00,'22oz · Full Sugar',NULL,NULL,NULL),(168,129,4,4,145.00,580.00,'16oz · Full Sugar',NULL,NULL,NULL),(169,129,30,4,135.00,540.00,'16oz · Full Sugar',NULL,NULL,NULL),(170,130,42,1,1000.00,1000.00,'16oz · Full Sugar',NULL,NULL,NULL),(171,131,26,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(172,131,39,1,55.00,55.00,'16oz · Full Sugar',NULL,NULL,NULL),(173,131,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(174,131,13,1,150.00,150.00,'22oz · 50% Sugar · +Syrup',NULL,NULL,NULL),(175,131,40,1,90.00,90.00,'22oz · Less Sugar · +Nata',NULL,NULL,NULL),(176,131,30,1,205.00,205.00,'22oz · 50% Sugar · +Espresso, +Syrup',NULL,NULL,NULL),(177,131,42,1,1065.00,1065.00,'16oz · 50% Sugar · +Espresso, +Nata, +Syrup',NULL,NULL,NULL),(178,132,21,1,175.00,175.00,'22oz · No Sugar · +Espresso',NULL,NULL,NULL),(179,132,40,1,90.00,90.00,'22oz · Less Sugar · +Nata',NULL,NULL,NULL),(180,132,33,3,105.00,315.00,'16oz · Full Sugar',NULL,NULL,NULL),(181,133,14,2,105.00,210.00,'16oz · Full Sugar',NULL,NULL,NULL),(182,133,14,1,135.00,135.00,'16oz · Full Sugar · +Espresso',NULL,NULL,NULL),(183,133,30,1,165.00,165.00,'16oz · Full Sugar · +Espresso',NULL,NULL,NULL),(184,134,30,4,155.00,620.00,'22oz · Full Sugar',NULL,NULL,NULL),(185,135,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(186,136,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(187,137,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(188,138,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(189,139,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(190,140,6,25,225.00,5625.00,'22oz · Full Sugar · +Espresso, +Syrup',NULL,NULL,NULL),(191,141,2,25,195.00,4875.00,'22oz · Less Sugar · +Espresso',NULL,NULL,NULL),(192,142,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(193,143,1,2,145.00,290.00,'16oz · Full Sugar',NULL,NULL,NULL),(194,144,32,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(195,145,6,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(196,145,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(197,145,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(198,145,32,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(199,145,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(200,145,1,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(201,145,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(202,145,5,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(203,146,4,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(204,147,32,1,125.00,125.00,'16oz · Full Sugar',NULL,NULL,NULL),(205,147,5,2,145.00,290.00,'16oz · Full Sugar',NULL,NULL,NULL),(206,147,31,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(207,147,2,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(208,147,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(209,147,1,1,145.00,145.00,'16oz · Full Sugar',NULL,NULL,NULL),(210,147,8,1,85.00,85.00,'16oz · Full Sugar',NULL,NULL,NULL),(211,148,6,1,155.00,155.00,'16oz · Full Sugar',NULL,NULL,NULL),(212,148,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(213,149,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(214,149,30,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(215,150,33,1,105.00,105.00,'16oz · Full Sugar',NULL,NULL,NULL),(216,151,29,1,135.00,135.00,'16oz · Full Sugar',NULL,NULL,NULL),(217,152,33,9,125.00,1125.00,'22oz · 50% Sugar',NULL,NULL,NULL);
/*!40000 ALTER TABLE `order_details` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_feedback`
--

DROP TABLE IF EXISTS `order_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_feedback` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL COMMENT 'One feedback per order',
  `student_id` int unsigned DEFAULT NULL,
  `faculty_id` int unsigned DEFAULT NULL,
  `cashier_id` int unsigned DEFAULT NULL COMMENT 'NULL for walk-in orders processed by unknown cashier',
  `rating` tinyint NOT NULL,
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `idx_fb_student` (`student_id`),
  KEY `idx_fb_cashier` (`cashier_id`),
  KEY `idx_fb_rating` (`rating`),
  KEY `idx_fb_created` (`created_at`),
  KEY `fk_feedback_faculty` (`faculty_id`),
  CONSTRAINT `fk_fb_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fb_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fb_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_feedback_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_feedback`
--

LOCK TABLES `order_feedback` WRITE;
/*!40000 ALTER TABLE `order_feedback` DISABLE KEYS */;
INSERT INTO `order_feedback` VALUES (1,118,1,NULL,3,5,NULL,'2026-10-25 16:29:51'),(2,121,1,NULL,3,5,'Great experience and the drink is good','2026-10-26 08:34:26'),(3,122,1,NULL,3,5,NULL,'2026-10-26 09:00:41'),(4,115,1,NULL,3,5,NULL,'2026-10-26 09:00:50'),(5,113,1,NULL,3,5,NULL,'2026-10-26 09:00:56'),(6,111,1,NULL,3,5,NULL,'2026-10-26 09:01:01'),(7,110,1,NULL,3,5,NULL,'2026-10-26 09:01:06'),(8,109,1,NULL,3,5,NULL,'2026-10-26 09:01:14'),(9,101,1,NULL,3,5,NULL,'2026-10-26 09:01:21'),(10,98,1,NULL,3,5,NULL,'2026-10-26 09:01:28'),(11,97,1,NULL,3,5,NULL,'2026-10-26 09:01:37'),(12,91,1,NULL,3,5,NULL,'2026-10-26 09:01:42'),(13,94,1,NULL,3,5,NULL,'2026-10-26 09:01:53'),(14,90,1,NULL,3,5,NULL,'2026-10-26 09:02:03'),(15,123,1,NULL,3,5,NULL,'2026-10-26 09:04:23'),(16,124,1,NULL,3,5,NULL,'2026-10-26 09:13:26'),(17,125,1,NULL,3,4,NULL,'2026-10-26 09:38:19'),(18,127,1,NULL,3,5,NULL,'2026-10-26 14:30:26'),(19,135,1,NULL,3,5,NULL,'2026-10-27 11:27:39'),(20,136,1,NULL,3,5,NULL,'2026-10-27 12:31:06'),(21,149,1,NULL,3,5,NULL,'2026-10-29 15:18:10'),(22,150,1,NULL,3,5,NULL,'2026-10-29 15:18:18'),(23,151,1,NULL,3,3,NULL,'2026-10-29 15:24:18');
/*!40000 ALTER TABLE `order_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Human-readable e.g. ORD-20240101-0001',
  `order_type` enum('walk-in','pre-order') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','preparing','ready','claimed','cancelled','no_show') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `walkin_prep_status` enum('preparing','completed') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `walkin_completed_at` datetime DEFAULT NULL,
  `student_id` int unsigned DEFAULT NULL COMMENT 'NULL for walk-in, can also reference faculty',
  `faculty_id` int unsigned DEFAULT NULL,
  `cashier_id` int unsigned DEFAULT NULL COMMENT 'NULL until cashier processes',
  `total_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `subtotal_amount` decimal(10,2) DEFAULT NULL,
  `vat_amount` decimal(10,2) DEFAULT NULL,
  `vat_exemption_amount` decimal(10,2) DEFAULT NULL,
  `discount_type` enum('none','pwd','senior') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_amount` decimal(10,2) DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `delivery_location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `locked_by` int unsigned DEFAULT NULL COMMENT 'Cashier ID who locked this order for preparation',
  `locked_at` datetime DEFAULT NULL COMMENT 'When the order was locked',
  `lock_expire_at` datetime DEFAULT NULL COMMENT 'When the lock expires (auto-unlock)',
  `pickup_time` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pickup_date` date DEFAULT NULL,
  `customer_arrived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `fk_order_cashier` (`cashier_id`),
  KEY `idx_orders_status` (`status`),
  KEY `idx_orders_type` (`order_type`),
  KEY `idx_orders_created_at` (`created_at`),
  KEY `idx_orders_student` (`student_id`),
  KEY `idx_orders_locked` (`locked_by`,`locked_at`),
  KEY `idx_orders_lock_expire` (`lock_expire_at`),
  KEY `fk_order_faculty` (`faculty_id`),
  KEY `idx_orders_walkin_prep_queue` (`order_type`,`walkin_prep_status`,`created_at`),
  CONSTRAINT `fk_order_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `cashiers` (`id`),
  CONSTRAINT `fk_order_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `cashiers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=153 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (1,'ORD-20260511-0001','pre-order','claimed',NULL,NULL,1,NULL,1,155.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-05-11 15:55:05','2026-05-11 15:56:33',NULL,NULL,NULL,'ASAP',NULL,NULL),(2,'ORD-20260511-0002','pre-order','claimed',NULL,NULL,1,NULL,1,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-05-11 15:57:24','2026-05-17 13:40:22',NULL,NULL,NULL,'18:00',NULL,NULL),(3,'ORD-20260609-0001','walk-in','claimed','completed','2026-06-09 15:13:13',NULL,NULL,1,75.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-09 15:13:13','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(4,'ORD-20260609-0002','walk-in','claimed','completed','2026-06-09 15:14:46',NULL,NULL,1,110.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-09 15:14:46','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(5,'ORD-20260609-0003','walk-in','claimed','completed','2026-06-09 15:16:54',NULL,NULL,1,500.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-09 15:16:54','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(6,'ORD-20260609-0004','walk-in','claimed','completed','2026-06-09 15:17:31',NULL,NULL,1,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-09 15:17:31','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(7,'ORD-20260609-0005','walk-in','claimed','completed','2026-06-09 18:09:44',NULL,NULL,1,240.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-09 18:09:44','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(8,'ORD-20260610-0001','walk-in','claimed','completed','2026-06-10 10:19:56',NULL,NULL,2,160.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 10:19:56','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(9,'ORD-20260610-0002','walk-in','claimed','completed','2026-06-10 10:21:14',NULL,NULL,2,55.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 10:21:14','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(10,'ORD-20260610-0003','walk-in','claimed','completed','2026-06-10 15:07:35',NULL,NULL,2,115.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 15:07:35','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(11,'ORD-20260610-0004','walk-in','claimed','completed','2026-06-10 15:08:28',NULL,NULL,2,55.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 15:08:28','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(12,'ORD-20260610-0005','walk-in','claimed','completed','2026-06-10 17:15:35',NULL,NULL,4,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 17:15:35','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(13,'ORD-20260610-0006','walk-in','claimed','completed','2026-06-10 17:33:18',NULL,NULL,2,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-10 17:33:18','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(14,'ORD-20260611-0001','walk-in','claimed','completed','2026-06-11 15:39:23',NULL,NULL,4,190.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-11 15:39:23','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(15,'ORD-20260611-0002','walk-in','claimed','completed','2026-06-11 15:40:57',NULL,NULL,4,135.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-11 15:40:57','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(16,'ORD-20260611-0003','walk-in','claimed','completed','2026-06-11 16:07:02',NULL,NULL,4,115.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-06-11 16:07:02','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(17,'ORD-20260916-0001','pre-order','claimed',NULL,NULL,1,NULL,1,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-09-16 08:48:42','2026-09-16 08:50:46',NULL,NULL,NULL,'07:00','2026-09-16',NULL),(18,'ORD-20260922-0001','pre-order','claimed',NULL,NULL,1,NULL,3,280.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-09-22 07:17:40','2026-09-22 07:20:14',NULL,NULL,NULL,'09:30','2026-09-23',NULL),(19,'ORD-20260924-0001','walk-in','claimed','completed','2026-09-24 09:20:54',NULL,NULL,3,395.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-09-24 09:20:54','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(20,'ORD-20260924-0002','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-09-24 09:22:39','2026-09-24 09:32:04',NULL,NULL,NULL,'09:30','2026-09-24',NULL),(21,'ORD-20260924-0003','pre-order','claimed',NULL,NULL,1,NULL,3,395.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-09-24 12:50:55','2026-09-24 12:59:21',NULL,NULL,NULL,'13:00','2026-09-24',NULL),(22,'ORD-20261001-0001','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-01 13:45:17','2026-10-01 13:46:59',NULL,NULL,NULL,'14:00','2026-10-01',NULL),(23,'ORD-20261001-0002','walk-in','claimed','completed','2026-10-01 14:28:50',NULL,NULL,3,220.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:28:50','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(24,'ORD-20261001-0003','walk-in','claimed','completed','2026-10-01 14:29:15',NULL,NULL,3,615.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:29:15','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(25,'ORD-20261001-0004','pre-order','claimed',NULL,NULL,1,NULL,3,945.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-01 14:29:59','2026-10-01 14:30:14',NULL,NULL,NULL,'14:30','2026-10-01',NULL),(26,'ORD-20261001-0005','pre-order','claimed',NULL,NULL,1,NULL,3,290.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-01 14:30:36','2026-10-01 14:30:54',NULL,NULL,NULL,'14:45','2026-10-01',NULL),(27,'ORD-20261001-0006','walk-in','claimed','completed','2026-10-01 14:31:23',NULL,NULL,3,275.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:31:23','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(28,'ORD-20261001-0007','walk-in','claimed','completed','2026-10-01 14:31:36',NULL,NULL,3,594.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:31:36','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(29,'ORD-20261001-0008','walk-in','claimed','completed','2026-10-01 14:31:50',NULL,NULL,3,284.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:31:50','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(30,'ORD-20261001-0009','walk-in','claimed','completed','2026-10-01 14:32:04',NULL,NULL,3,377.86,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:32:04','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(31,'ORD-20261001-0010','walk-in','claimed','completed','2026-10-01 14:32:44',NULL,NULL,3,588.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:32:44','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(32,'ORD-20261001-0011','walk-in','claimed','completed','2026-10-01 14:32:57',NULL,NULL,3,253.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:32:57','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(33,'ORD-20261001-0012','walk-in','claimed','completed','2026-10-01 14:33:07',NULL,NULL,3,470.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:33:07','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(34,'ORD-20261001-0013','walk-in','claimed','completed','2026-10-01 14:33:12',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:33:12','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(35,'ORD-20261001-0014','walk-in','claimed','completed','2026-10-01 14:33:19',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:33:19','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(36,'ORD-20261001-0015','walk-in','claimed','completed','2026-10-01 14:33:28',NULL,NULL,3,167.57,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:33:28','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(37,'ORD-20261001-0016','walk-in','claimed','completed','2026-10-01 14:33:43',NULL,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:33:43','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(38,'ORD-20261001-0017','walk-in','claimed','completed','2026-10-01 14:36:32',NULL,NULL,3,305.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:36:32','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(39,'ORD-20261001-0018','walk-in','claimed','completed','2026-10-01 14:37:27',NULL,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:37:27','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(40,'ORD-20261001-0019','walk-in','claimed','completed','2026-10-01 14:37:38',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:37:38','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(41,'ORD-20261001-0020','walk-in','claimed','completed','2026-10-01 14:37:52',NULL,NULL,3,134.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:37:52','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(42,'ORD-20261001-0021','walk-in','claimed','completed','2026-10-01 14:38:00',NULL,NULL,3,265.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:38:00','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(43,'ORD-20261001-0022','walk-in','claimed','completed','2026-10-01 14:38:26',NULL,NULL,3,110.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:38:26','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(44,'ORD-20261001-0023','walk-in','claimed','completed','2026-10-01 14:39:21',NULL,NULL,3,95.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-01 14:39:21','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(45,'ORD-20261004-0001','walk-in','claimed','completed','2026-10-04 09:28:13',NULL,NULL,3,79.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 09:28:13','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(46,'ORD-20261004-0002','walk-in','claimed','completed','2026-10-04 09:29:22',NULL,NULL,3,79.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 09:29:22','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(47,'ORD-20261004-0003','walk-in','claimed','completed','2026-10-04 09:29:28',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 09:29:28','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(48,'ORD-20261004-0004','walk-in','claimed','completed','2026-10-04 09:29:37',NULL,NULL,3,110.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 09:29:37','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(49,'ORD-20261004-0005','walk-in','claimed','completed','2026-10-04 09:29:48',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 09:29:48','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(50,'ORD-20261004-0006','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-04 14:44:18','2026-10-04 20:37:21',NULL,NULL,NULL,'14:45','2026-10-04',NULL),(51,'ORD-20261004-0007','walk-in','claimed','completed','2026-10-04 20:44:28',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:44:28','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(52,'ORD-20261004-0008','walk-in','claimed','completed','2026-10-04 20:44:38',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:44:38','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(53,'ORD-20261004-0009','walk-in','claimed','completed','2026-10-04 20:44:49',NULL,NULL,3,110.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:44:49','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(54,'ORD-20261004-0010','walk-in','claimed','completed','2026-10-04 20:44:58',NULL,NULL,3,79.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:44:58','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(55,'ORD-20261004-0011','walk-in','claimed','completed','2026-10-04 20:45:13',NULL,NULL,3,115.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:45:13','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(56,'ORD-20261004-0012','walk-in','claimed','completed','2026-10-04 20:45:21',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:45:21','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(57,'ORD-20261004-0013','walk-in','claimed','completed','2026-10-04 20:45:31',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-04 20:45:31','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(58,'ORD-20261005-0001','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-05 14:24:40','2026-10-05 15:29:48',NULL,NULL,NULL,'14:30','2026-10-05',NULL),(59,'ORD-20261006-0001','pre-order','claimed',NULL,NULL,1,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-06 13:06:02','2026-10-06 13:08:49',NULL,NULL,NULL,'13:15','2026-10-06',NULL),(60,'ORD-20261006-0002','walk-in','claimed','completed','2026-10-06 13:07:28',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:07:28','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(61,'ORD-20261006-0003','walk-in','claimed','completed','2026-10-06 13:16:25',NULL,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:16:25','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(62,'ORD-20261006-0004','walk-in','claimed','completed','2026-10-06 13:16:32',NULL,NULL,3,65.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:16:32','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(63,'ORD-20261006-0005','walk-in','claimed','completed','2026-10-06 13:16:38',NULL,NULL,3,115.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:16:38','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(64,'ORD-20261006-0006','walk-in','claimed','completed','2026-10-06 13:16:46',NULL,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:16:46','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(65,'ORD-20261006-0007','walk-in','claimed','completed','2026-10-06 13:17:04',NULL,NULL,3,119.11,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:17:04','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(66,'ORD-20261006-0008','walk-in','claimed','completed','2026-10-06 13:17:23',NULL,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:17:23','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(67,'ORD-20261006-0009','walk-in','claimed','completed','2026-10-06 13:17:36',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-06 13:17:36','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(68,'ORD-20261007-0001','pre-order','claimed',NULL,NULL,1,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-07 07:14:06','2026-10-07 07:16:08',NULL,NULL,NULL,'08:00','2026-10-07',NULL),(69,'ORD-20261007-0002','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-07 10:11:32','2026-10-08 09:14:59',NULL,NULL,NULL,'11:00','2026-10-07',NULL),(70,'ORD-20261007-0003','walk-in','claimed','completed','2026-10-07 11:13:36',NULL,NULL,3,75.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-07 11:13:36','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(71,'ORD-20261007-0004','pre-order','claimed',NULL,NULL,1,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-07 11:23:27','2026-10-08 09:14:57',NULL,NULL,NULL,'11:30','2026-10-07',NULL),(72,'ORD-20261008-0001','walk-in','claimed','completed','2026-10-08 09:41:43',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-08 09:41:43','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(73,'ORD-20261008-0002','walk-in','claimed','completed','2026-10-08 10:34:45',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-08 10:34:45','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(74,'ORD-20261008-0003','walk-in','claimed','completed','2026-10-08 14:05:37',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-08 14:05:37','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(75,'ORD-20261008-0004','walk-in','claimed','completed','2026-10-08 15:23:30',NULL,NULL,3,110.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-08 15:23:30','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(76,'ORD-20261011-0001','pre-order','claimed',NULL,NULL,1,NULL,3,1000.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-11 09:37:38','2026-10-11 09:41:33',NULL,NULL,NULL,'09:45','2026-10-11',NULL),(77,'ORD-20261011-0002','walk-in','claimed','completed','2026-10-11 09:44:02',NULL,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-11 09:44:02','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(78,'ORD-20261019-0001','pre-order','claimed',NULL,NULL,1,NULL,3,95.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-19 07:58:11','2026-10-19 07:59:53',NULL,NULL,NULL,'08:15','2026-10-19',NULL),(79,'ORD-20261019-0002','pre-order','claimed',NULL,NULL,1,NULL,3,95.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-19 08:01:14','2026-10-19 08:01:26',NULL,NULL,NULL,'08:15','2026-10-19',NULL),(80,'ORD-20261021-0001','pre-order','claimed',NULL,NULL,1,NULL,3,1000.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-21 09:13:53','2026-10-21 09:16:10',NULL,NULL,NULL,'09:30','2026-10-21',NULL),(81,'ORD-20261021-0002','pre-order','claimed',NULL,NULL,1,NULL,3,1050.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-21 09:17:53','2026-10-21 09:18:10',NULL,NULL,NULL,'09:30','2026-10-21',NULL),(83,'ORD-20261021-0003','pre-order','claimed',NULL,NULL,1,NULL,3,1215.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-21 11:13:10','2026-10-21 11:14:31',NULL,NULL,NULL,'11:30','2026-10-21',NULL),(84,'ORD-20261021-0004','walk-in','claimed','completed','2026-10-21 15:05:15',NULL,NULL,3,95.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-21 15:05:15','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(85,'ORD-20261021-0005','walk-in','claimed','completed','2026-10-21 16:12:02',1,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-21 16:12:02','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(86,'ORD-20261021-0006','walk-in','claimed','completed','2026-10-21 17:33:24',1,NULL,3,260.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-21 17:33:24','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(87,'ORD-20261021-0007','walk-in','claimed','completed','2026-10-21 17:35:38',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-21 17:35:38','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(88,'ORD-20261021-0008','pre-order','claimed',NULL,NULL,1,NULL,3,1080.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-21 17:37:55','2026-10-21 17:42:17',NULL,NULL,NULL,'17:45','2026-10-21',NULL),(89,'ORD-20261022-0001','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 10:42:40','2026-10-22 10:58:42',NULL,NULL,NULL,'11:00','2026-10-22',NULL),(90,'ORD-20261022-0002','pre-order','claimed',NULL,NULL,1,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 11:00:07','2026-10-22 11:13:08',NULL,NULL,NULL,'11:15','2026-10-22',NULL),(91,'ORD-20261022-0003','pre-order','claimed',NULL,NULL,1,NULL,3,85.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 11:15:11','2026-10-22 11:27:21',NULL,NULL,NULL,'11:30','2026-10-22',NULL),(92,'ORD-20261022-0004','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 11:30:28','2026-10-22 19:00:40',NULL,NULL,NULL,'15:00','2026-10-22',NULL),(93,'ORD-20261022-0005','pre-order','claimed',NULL,NULL,1,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 11:49:56','2026-10-22 12:01:34',NULL,NULL,NULL,'12:00','2026-10-22',NULL),(94,'ORD-20261022-0006','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 12:05:39','2026-10-22 12:21:57',NULL,NULL,NULL,'12:15','2026-10-22',NULL),(95,'ORD-20261022-0007','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 12:23:32','2026-10-22 12:25:24',NULL,NULL,NULL,'12:30','2026-10-22',NULL),(96,'ORD-20261022-0008','pre-order','claimed',NULL,NULL,1,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 12:25:36','2026-10-22 12:28:55',NULL,NULL,NULL,'12:45','2026-10-22',NULL),(97,'ORD-20261022-0009','pre-order','claimed',NULL,NULL,1,NULL,3,55.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 12:29:53','2026-10-22 13:04:41',NULL,NULL,NULL,'13:00','2026-10-22',NULL),(98,'ORD-20261022-0010','pre-order','claimed',NULL,NULL,1,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 13:37:57','2026-10-22 13:40:43',NULL,NULL,NULL,'13:45','2026-10-22',NULL),(99,'ORD-20261022-0011','walk-in','claimed','completed','2026-10-22 13:56:58',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-22 13:56:58','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(100,'ORD-20261022-0012','pre-order','claimed',NULL,NULL,5,NULL,3,190.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 18:41:07','2026-10-22 18:55:31',NULL,NULL,NULL,'19:00','2026-10-22',NULL),(101,'ORD-20261022-0013','pre-order','claimed',NULL,NULL,1,NULL,3,75.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-22 18:49:52','2026-10-22 19:00:41',NULL,NULL,NULL,'19:00','2026-10-22',NULL),(102,'ORD-20261022-0014','walk-in','claimed','completed','2026-10-22 19:14:59',NULL,NULL,3,1050.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-22 19:14:59','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(103,'ORD-20261023-0001','pre-order','cancelled',NULL,NULL,1,NULL,NULL,74.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:17:19','2026-10-23 07:17:19',NULL,NULL,NULL,'07:30','2026-10-23',NULL),(104,'ORD-20261023-0002','pre-order','cancelled',NULL,NULL,1,NULL,NULL,74.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:17:28','2026-10-23 07:17:28',NULL,NULL,NULL,'07:30','2026-10-23',NULL),(105,'ORD-20261023-0003','pre-order','cancelled',NULL,NULL,1,NULL,NULL,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:18:58','2026-10-23 07:18:58',NULL,NULL,NULL,'07:30','2026-10-23',NULL),(106,'ORD-20261023-0004','pre-order','cancelled',NULL,NULL,1,NULL,NULL,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:20:38','2026-10-23 07:20:38',NULL,NULL,NULL,'07:30','2026-10-23',NULL),(107,'ORD-20261023-0005','pre-order','cancelled',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:47:44','2026-10-23 07:53:36',NULL,NULL,NULL,'08:00','2026-10-23',NULL),(108,'ORD-20261023-0006','pre-order','cancelled',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:47:49','2026-10-23 07:53:35',NULL,NULL,NULL,'08:00','2026-10-23',NULL),(109,'ORD-20261023-0007','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:50:24','2026-10-23 07:53:51',NULL,NULL,NULL,'08:00','2026-10-23',NULL),(110,'ORD-20261023-0008','pre-order','claimed',NULL,NULL,1,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:54:03','2026-10-23 07:55:12',NULL,NULL,NULL,'08:00','2026-10-23',NULL),(111,'ORD-20261023-0009','pre-order','claimed',NULL,NULL,1,NULL,3,75.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 07:56:46','2026-10-23 08:11:53',NULL,NULL,NULL,'08:15','2026-10-23',NULL),(112,'ORD-20261023-0010','pre-order','cancelled',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 08:10:36','2026-10-23 08:11:39',NULL,NULL,NULL,'08:30','2026-10-23',NULL),(113,'ORD-20261023-0011','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 08:13:30','2026-10-23 08:15:59',NULL,NULL,NULL,'08:30','2026-10-23',NULL),(114,'ORD-20261023-0012','walk-in','claimed','completed','2026-10-23 10:19:33',NULL,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-23 10:19:33','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(115,'ORD-20261023-0013','pre-order','claimed',NULL,NULL,1,NULL,3,95.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-23 13:16:11','2026-10-23 13:18:43',NULL,NULL,NULL,'13:30','2026-10-23',NULL),(116,'ORD-20261024-0001','walk-in','claimed','completed','2026-10-24 07:15:41',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-24 07:15:41','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(117,'ORD-20261025-0001','pre-order','cancelled',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-25 10:49:18','2026-10-25 10:56:41',NULL,NULL,NULL,'11:00','2026-10-25',NULL),(118,'ORD-20261025-0002','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-25 10:58:13','2026-10-25 11:02:29',NULL,NULL,NULL,'11:15','2026-10-25',NULL),(119,'ORD-20261025-0003','pre-order','cancelled',NULL,NULL,1,NULL,3,155.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-25 10:58:54','2026-10-25 11:01:03',NULL,NULL,NULL,'11:15','2026-10-25',NULL),(120,'ORD-20261025-0004','pre-order','cancelled',NULL,NULL,1,NULL,3,300.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-25 10:59:20','2026-10-25 11:01:04',NULL,NULL,NULL,'11:15','2026-10-25',NULL),(121,'ORD-20261026-0001','pre-order','claimed',NULL,NULL,1,NULL,3,75.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 08:32:20','2026-10-26 08:33:43',NULL,NULL,NULL,'08:45','2026-10-26',NULL),(122,'ORD-20261026-0002','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 08:56:57','2026-10-26 08:59:14',NULL,NULL,NULL,'09:15','2026-10-26',NULL),(123,'ORD-20261026-0003','pre-order','claimed',NULL,NULL,1,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 09:02:24','2026-10-26 09:04:02',NULL,NULL,NULL,'09:15','2026-10-26',NULL),(124,'ORD-20261026-0004','pre-order','claimed',NULL,NULL,1,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 09:08:52','2026-10-26 09:13:13',NULL,NULL,NULL,'09:15','2026-10-26',NULL),(125,'ORD-20261026-0005','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 09:29:21','2026-10-26 09:37:54',NULL,NULL,NULL,'09:45','2026-10-26',NULL),(126,'ORD-20261026-0006','pre-order','cancelled',NULL,NULL,1,NULL,NULL,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 14:18:45','2026-10-26 14:28:16',NULL,NULL,NULL,'ASAP','2026-10-26',NULL),(127,'ORD-20261026-0007','pre-order','claimed',NULL,NULL,1,NULL,3,210.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 14:28:48','2026-10-26 14:30:16',NULL,NULL,NULL,'ASAP','2026-10-26',NULL),(128,'ORD-20261026-0008','pre-order','claimed',NULL,NULL,1,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 15:13:17','2026-10-26 15:19:36',NULL,NULL,NULL,'ASAP','2026-10-26',NULL),(129,'ORD-20261026-0009','walk-in','claimed','completed','2026-10-26 15:24:14',1,NULL,3,900.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-26 15:24:14','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(130,'ORD-20261026-0010','pre-order','claimed',NULL,NULL,1,NULL,3,1000.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 15:31:58','2026-10-26 15:32:56',NULL,NULL,NULL,'ASAP','2026-10-26',NULL),(131,'ORD-20261026-0011','walk-in','claimed','completed','2026-10-26 15:47:36',NULL,NULL,3,1795.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-26 15:47:36','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(132,'ORD-20261026-0012','pre-order','claimed',NULL,NULL,1,NULL,3,580.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 16:05:13','2026-10-26 16:10:31',NULL,NULL,NULL,'17:00','2026-10-26',NULL),(133,'ORD-20261026-0013','walk-in','claimed','completed','2026-10-26 18:45:01',1,NULL,3,490.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-26 18:45:01','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(134,'ORD-20261026-0014','pre-order','claimed',NULL,NULL,1,NULL,3,600.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-26 18:56:31','2026-10-26 19:01:03',NULL,NULL,NULL,'19:15','2026-10-26',NULL),(135,'ORD-20261027-0001','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-27 11:23:04','2026-10-27 11:27:01',NULL,NULL,NULL,'ASAP','2026-10-27',NULL),(136,'ORD-20261027-0002','pre-order','claimed',NULL,NULL,1,NULL,3,0.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-27 12:30:08','2026-10-27 12:30:59',NULL,NULL,NULL,'ASAP','2026-10-27',NULL),(137,'ORD-20261028-0001','pre-order','cancelled',NULL,NULL,1,NULL,NULL,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-28 01:11:44','2026-10-28 01:44:42',NULL,NULL,NULL,'07:00','2026-10-28',NULL),(138,'ORD-20261028-0002','pre-order','cancelled',NULL,NULL,1,NULL,NULL,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-28 01:59:49','2026-10-28 02:09:02',NULL,NULL,NULL,'07:00','2026-10-28',NULL),(139,'ORD-20261028-0003','pre-order','cancelled',NULL,NULL,1,NULL,NULL,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-28 02:12:42','2026-10-28 02:14:45',NULL,NULL,NULL,'07:00','2026-10-28',NULL),(140,'ORD-20261028-0004','walk-in','claimed','completed','2026-10-28 09:00:16',NULL,NULL,3,4620.54,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-28 09:00:16','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(141,'ORD-20261028-0005','pre-order','claimed',NULL,NULL,1,NULL,3,4865.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-28 09:12:28','2026-10-28 09:31:36',NULL,NULL,NULL,'ASAP','2026-10-28',NULL),(142,'ORD-20261028-0006','walk-in','claimed','completed','2026-10-28 16:20:40',1,NULL,3,119.11,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-28 16:20:40','2026-10-28 21:01:32',NULL,NULL,NULL,NULL,NULL,NULL),(143,'ORD-20261028-0007','pre-order','cancelled',NULL,NULL,1,NULL,NULL,290.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-28 16:24:28','2026-10-28 20:57:45',NULL,NULL,NULL,'19:00','2026-10-28',NULL),(144,'ORD-20261028-0008','walk-in','claimed','completed','2026-10-28 21:27:19',NULL,NULL,3,125.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-28 21:06:43','2026-10-28 21:27:19',NULL,NULL,NULL,NULL,NULL,NULL),(145,'ORD-20261029-0001','walk-in','claimed','completed','2026-10-29 13:01:59',NULL,NULL,3,1130.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-29 13:01:04','2026-10-29 13:01:59',NULL,NULL,NULL,NULL,NULL,NULL),(146,'ORD-20261029-0002','walk-in','claimed','completed','2026-10-29 15:12:51',NULL,NULL,3,145.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-29 14:33:41','2026-10-29 15:12:51',NULL,NULL,NULL,NULL,NULL,NULL),(147,'ORD-20261029-0003','walk-in','claimed','completed','2026-10-29 15:12:53',NULL,NULL,3,1070.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2026-10-29 14:34:26','2026-10-29 15:12:53',NULL,NULL,NULL,NULL,NULL,NULL),(148,'ORD-20261029-0004','pre-order','cancelled',NULL,NULL,1,NULL,NULL,290.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-29 14:35:12','2026-10-29 15:13:44',NULL,NULL,NULL,'14:45','2026-10-29',NULL),(149,'ORD-20261029-0005','pre-order','claimed',NULL,NULL,1,NULL,3,240.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-29 14:39:25','2026-10-29 15:16:28',NULL,NULL,NULL,'14:45','2026-10-29',NULL),(150,'ORD-20261029-0006','pre-order','claimed',NULL,NULL,1,NULL,3,105.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-29 15:14:39','2026-10-29 15:17:43',NULL,NULL,NULL,'ASAP','2026-10-29',NULL),(151,'ORD-20261029-0007','pre-order','claimed',NULL,NULL,1,NULL,3,135.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-29 15:20:00','2026-10-29 15:23:55',NULL,NULL,NULL,'ASAP','2026-10-29',NULL),(152,'ORD-20261029-0008','pre-order','claimed',NULL,NULL,1,NULL,3,1025.00,NULL,NULL,NULL,NULL,NULL,'',NULL,'2026-10-29 17:09:41','2026-10-29 17:14:31',NULL,NULL,NULL,'17:15','2026-10-29',NULL);
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_denominations`
--

DROP TABLE IF EXISTS `payment_denominations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_denominations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` int unsigned NOT NULL,
  `denomination` decimal(8,2) NOT NULL COMMENT 'e.g. 1000, 500, 0.50',
  `quantity` smallint unsigned NOT NULL DEFAULT '0',
  `subtotal` decimal(10,2) GENERATED ALWAYS AS ((`denomination` * `quantity`)) STORED,
  PRIMARY KEY (`id`),
  KEY `idx_payment_id` (`payment_id`),
  CONSTRAINT `fk_denom_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bill and coin breakdown for cash payments';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_denominations`
--

LOCK TABLES `payment_denominations` WRITE;
/*!40000 ALTER TABLE `payment_denominations` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_denominations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_proofs`
--

DROP TABLE IF EXISTS `payment_proofs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_proofs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` int unsigned NOT NULL,
  `file_key` char(52) COLLATE utf8mb4_unicode_ci NOT NULL,
  `extracted_reference` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ocr_available` tinyint(1) NOT NULL DEFAULT '0',
  `review_status` enum('submitted','verified','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'submitted',
  `review_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reviewed_by_id` int unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_proofs_payment_created` (`payment_id`,`created_at`,`id`),
  KEY `idx_payment_proofs_status` (`review_status`,`created_at`),
  CONSTRAINT `fk_payment_proofs_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_proofs`
--

LOCK TABLES `payment_proofs` WRITE;
/*!40000 ALTER TABLE `payment_proofs` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_proofs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_webhook_events`
--

DROP TABLE IF EXISTS `payment_webhook_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_webhook_events` (
  `event_key` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `received_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_webhook_events`
--

LOCK TABLES `payment_webhook_events` WRITE;
/*!40000 ALTER TABLE `payment_webhook_events` DISABLE KEYS */;
INSERT INTO `payment_webhook_events` VALUES ('evt_22iJ1wWkCrJiJ5QiUAPQwp3j','checkout_session.payment.paid','2026-10-26 09:31:33'),('evt_3qwqHykU37fQ7YyXSJRSP1uq','checkout_session.payment.paid','2026-10-26 14:29:30'),('evt_5bV6oXxfH3ii2nRobj1FhCxH','checkout_session.payment.paid','2026-10-28 02:12:59'),('evt_6UUbBDuanpaEJV6yWaZUC6af','checkout_session.payment.paid','2026-10-25 10:58:28'),('evt_8wwMo7BMc3taesLZ2agUF866','checkout_session.payment.paid','2026-10-29 14:35:39'),('evt_BSNhx6DX1fSnWz1fVEtZ6FTp','checkout_session.payment.paid','2026-10-26 09:09:12'),('evt_cCMMnXW2j3M2CMZ1Vep8UzkW','checkout_session.payment.paid','2026-10-26 18:57:58'),('evt_CKtvLY9dszKS82oTgaAWrH2G','checkout_session.payment.paid','2026-10-26 08:57:10'),('evt_CpmUQfTu63T6SRX4mTLLNBMF','checkout_session.payment.paid','2026-10-23 07:54:23'),('evt_DzdqcJUxyTiFWCcn81qQWUQ8','checkout_session.payment.paid','2026-10-29 17:10:38'),('evt_Fg9u8sjQq5LGtsfn5Sa2YEMZ','checkout_session.payment.paid','2026-10-28 09:18:49'),('evt_GCVFwLfSaVGu6EgZcDFxheDZ','checkout_session.payment.paid','2026-10-26 08:32:46'),('evt_K8CG4ka1Br3sVqKVgkhsPjZP','checkout_session.payment.paid','2026-10-26 09:03:43'),('evt_M8MnsUZJXucGYBrEmxDA4Ejw','checkout_session.payment.paid','2026-10-23 08:13:42'),('evt_ohuFwh9fsD1LKdt2h1ERp8o7','checkout_session.payment.paid','2026-10-29 14:40:30'),('evt_oSibYsjsQQTBtVLKJoBGZxrc','checkout_session.payment.paid','2026-10-25 10:59:06'),('evt_p74e2sDdFJcsZYHD3E1ii3bn','checkout_session.payment.paid','2026-10-26 16:06:30'),('evt_Pr9po1KCmicgYPF7c7AAZrxQ','checkout_session.payment.paid','2026-10-23 07:57:01'),('evt_QqrL5gPry4yQG38tVWaUoSjN','checkout_session.payment.paid','2026-10-23 07:51:47'),('evt_Smhm7tjnnVeS8xErD4Ehjrs7','checkout_session.payment.paid','2026-10-23 13:16:36'),('evt_T2wt7UEhupJRjcMhQ7KPsQWd','checkout_session.payment.paid','2026-10-26 15:32:24'),('evt_tcukyF7bep9idJ57TZtj6bEa','checkout_session.payment.paid','2026-10-28 16:25:33'),('evt_THSsdvscrVf1futjAYHznJs1','checkout_session.payment.paid','2026-10-29 15:20:27'),('evt_VPYYjsZw5i5durc71Nvfwa7G','checkout_session.payment.paid','2026-10-26 15:14:46'),('evt_wyVShykbcBqdA1gbK5rdqoBo','checkout_session.payment.paid','2026-10-29 15:15:10');
/*!40000 ALTER TABLE `payment_webhook_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL COMMENT 'One payment per order',
  `drawer_day_id` int unsigned DEFAULT NULL,
  `payment_method` enum('cash','online','GCash','PayMaya','Online Banking') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `change_given` decimal(10,2) NOT NULL DEFAULT '0.00',
  `payment_status` enum('pending','paid','refunded','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `reference_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'For online payments (GCash, PayMaya, etc.)',
  `recipient_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recipient_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gcash_qr_key_snapshot` varchar(52) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `gateway` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gateway_session_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gateway_payment_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_id` (`order_id`),
  KEY `idx_payments_drawer_day` (`drawer_day_id`),
  KEY `idx_payments_gateway_session` (`gateway_session_id`),
  CONSTRAINT `fk_payment_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `fk_payments_drawer_day` FOREIGN KEY (`drawer_day_id`) REFERENCES `cash_drawer_days` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=153 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES (1,1,NULL,'GCash',155.00,0.00,'paid','98538158264728',NULL,NULL,NULL,'2026-05-11 15:55:05','2026-05-11 15:55:05','2026-05-11 15:55:05',NULL,NULL,NULL),(2,2,NULL,'GCash',105.00,0.00,'paid','64826384629947',NULL,NULL,NULL,'2026-05-11 15:57:24','2026-05-11 15:57:24','2026-05-11 15:57:24',NULL,NULL,NULL),(3,3,NULL,'cash',75.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-09 15:13:13','2026-06-09 15:13:13','2026-06-09 15:13:13',NULL,NULL,NULL),(4,4,NULL,'cash',110.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-09 15:14:46','2026-06-09 15:14:46','2026-06-09 15:14:46',NULL,NULL,NULL),(5,5,NULL,'cash',500.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-09 15:16:54','2026-06-09 15:16:54','2026-06-09 15:16:54',NULL,NULL,NULL),(6,6,NULL,'cash',125.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-09 15:17:31','2026-06-09 15:17:31','2026-06-09 15:17:31',NULL,NULL,NULL),(7,7,NULL,'GCash',240.00,0.00,'paid','1234567890',NULL,NULL,NULL,'2026-06-09 18:09:44','2026-06-09 18:09:44','2026-06-09 18:09:44',NULL,NULL,NULL),(8,8,NULL,'cash',160.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-10 10:19:57','2026-06-10 10:19:57','2026-06-10 10:19:57',NULL,NULL,NULL),(9,9,NULL,'GCash',55.00,0.00,'paid','12345678',NULL,NULL,NULL,'2026-06-10 10:21:14','2026-06-10 10:21:14','2026-06-10 10:21:14',NULL,NULL,NULL),(10,10,NULL,'cash',115.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-10 15:07:35','2026-06-10 15:07:35','2026-06-10 15:07:35',NULL,NULL,NULL),(11,11,NULL,'cash',55.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-10 15:08:28','2026-06-10 15:08:28','2026-06-10 15:08:28',NULL,NULL,NULL),(12,12,NULL,'GCash',125.00,0.00,'paid','3041 718 703362',NULL,NULL,NULL,'2026-06-10 17:15:35','2026-06-10 17:15:35','2026-06-10 17:15:35',NULL,NULL,NULL),(13,13,NULL,'cash',125.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-10 17:33:18','2026-06-10 17:33:18','2026-06-10 17:33:18',NULL,NULL,NULL),(14,14,NULL,'cash',190.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-11 15:39:23','2026-06-11 15:39:23','2026-06-11 15:39:23',NULL,NULL,NULL),(15,15,NULL,'cash',135.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-11 15:40:57','2026-06-11 15:40:57','2026-06-11 15:40:57',NULL,NULL,NULL),(16,16,NULL,'cash',115.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-06-11 16:07:02','2026-06-11 16:07:02','2026-06-11 16:07:02',NULL,NULL,NULL),(17,17,NULL,'cash',145.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-09-16 08:48:42','2026-09-16 08:48:42',NULL,NULL,NULL),(18,18,NULL,'GCash',280.00,0.00,'paid','897123049871234',NULL,NULL,NULL,'2026-09-22 07:17:40','2026-09-22 07:17:40','2026-09-22 07:17:40',NULL,NULL,NULL),(19,19,NULL,'cash',400.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-09-24 09:20:54','2026-09-24 09:20:54','2026-09-24 09:20:54',NULL,NULL,NULL),(20,20,NULL,'GCash',105.00,0.00,'paid','9012837490123874',NULL,NULL,NULL,'2026-09-24 09:22:39','2026-09-24 09:22:39','2026-09-24 09:22:39',NULL,NULL,NULL),(21,21,NULL,'GCash',395.00,0.00,'paid','982772894789',NULL,NULL,NULL,'2026-09-24 12:50:55','2026-09-24 12:50:55','2026-09-24 12:50:55',NULL,NULL,NULL),(22,22,NULL,'GCash',105.00,0.00,'paid','80928732892394',NULL,NULL,NULL,'2026-10-01 13:45:17','2026-10-01 13:45:17','2026-10-01 13:45:17',NULL,NULL,NULL),(23,23,NULL,'cash',220.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:28:50','2026-10-01 14:28:50','2026-10-01 14:28:50',NULL,NULL,NULL),(24,24,NULL,'cash',1000.00,385.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:29:15','2026-10-01 14:29:15','2026-10-01 14:29:15',NULL,NULL,NULL),(25,25,NULL,'GCash',945.00,0.00,'paid','98172398712973',NULL,NULL,NULL,'2026-10-01 14:29:59','2026-10-01 14:29:59','2026-10-01 14:29:59',NULL,NULL,NULL),(26,26,NULL,'GCash',290.00,0.00,'paid','81283989128',NULL,NULL,NULL,'2026-10-01 14:30:36','2026-10-01 14:30:36','2026-10-01 14:30:36',NULL,NULL,NULL),(27,27,NULL,'cash',500.00,225.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:31:23','2026-10-01 14:31:23','2026-10-01 14:31:23',NULL,NULL,NULL),(28,28,NULL,'cash',1000.00,406.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:31:36','2026-10-01 14:31:36','2026-10-01 14:31:36',NULL,NULL,NULL),(29,29,NULL,'cash',500.00,216.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:31:50','2026-10-01 14:31:50','2026-10-01 14:31:50',NULL,NULL,NULL),(30,30,NULL,'cash',378.00,0.14,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:32:04','2026-10-01 14:32:04','2026-10-01 14:32:04',NULL,NULL,NULL),(31,31,NULL,'cash',588.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:32:44','2026-10-01 14:32:44','2026-10-01 14:32:44',NULL,NULL,NULL),(32,32,NULL,'cash',1000.00,747.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:32:57','2026-10-01 14:32:57','2026-10-01 14:32:57',NULL,NULL,NULL),(33,33,NULL,'cash',470.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:33:07','2026-10-01 14:33:07','2026-10-01 14:33:07',NULL,NULL,NULL),(34,34,NULL,'cash',500.00,355.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:33:12','2026-10-01 14:33:12','2026-10-01 14:33:12',NULL,NULL,NULL),(35,35,NULL,'cash',200.00,55.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:33:19','2026-10-01 14:33:19','2026-10-01 14:33:19',NULL,NULL,NULL),(36,36,NULL,'cash',168.00,0.43,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:33:28','2026-10-01 14:33:28','2026-10-01 14:33:28',NULL,NULL,NULL),(37,37,NULL,'cash',155.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:33:43','2026-10-01 14:33:43','2026-10-01 14:33:43',NULL,NULL,NULL),(38,38,NULL,'cash',1000.00,695.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:36:32','2026-10-01 14:36:32','2026-10-01 14:36:32',NULL,NULL,NULL),(39,39,NULL,'cash',105.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:37:27','2026-10-01 14:37:27','2026-10-01 14:37:27',NULL,NULL,NULL),(40,40,NULL,'cash',125.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:37:38','2026-10-01 14:37:38','2026-10-01 14:37:38',NULL,NULL,NULL),(41,41,NULL,'cash',200.00,66.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:37:52','2026-10-01 14:37:52','2026-10-01 14:37:52',NULL,NULL,NULL),(42,42,NULL,'cash',500.00,235.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:38:00','2026-10-01 14:38:00','2026-10-01 14:38:00',NULL,NULL,NULL),(43,43,NULL,'cash',110.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:38:26','2026-10-01 14:38:26','2026-10-01 14:38:26',NULL,NULL,NULL),(44,44,NULL,'cash',95.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-01 14:39:21','2026-10-01 14:39:21','2026-10-01 14:39:21',NULL,NULL,NULL),(45,45,NULL,'cash',100.00,21.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 09:28:13','2026-10-04 09:28:13','2026-10-04 09:28:13',NULL,NULL,NULL),(46,46,NULL,'cash',100.00,21.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 09:29:22','2026-10-04 09:29:22','2026-10-04 09:29:22',NULL,NULL,NULL),(47,47,NULL,'cash',145.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 09:29:28','2026-10-04 09:29:28','2026-10-04 09:29:28',NULL,NULL,NULL),(48,48,NULL,'cash',120.00,10.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 09:29:37','2026-10-04 09:29:37','2026-10-04 09:29:37',NULL,NULL,NULL),(49,49,NULL,'cash',130.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 09:29:48','2026-10-04 09:29:48','2026-10-04 09:29:48',NULL,NULL,NULL),(50,50,NULL,'GCash',105.00,0.00,'paid','98729138472893',NULL,NULL,NULL,'2026-10-04 14:44:18','2026-10-04 14:44:18','2026-10-04 14:44:18',NULL,NULL,NULL),(51,51,NULL,'cash',150.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:44:28','2026-10-04 20:44:28','2026-10-04 20:44:28',NULL,NULL,NULL),(52,52,NULL,'cash',150.00,25.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:44:38','2026-10-04 20:44:38','2026-10-04 20:44:38',NULL,NULL,NULL),(53,53,NULL,'cash',120.00,10.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:44:49','2026-10-04 20:44:49','2026-10-04 20:44:49',NULL,NULL,NULL),(54,54,NULL,'cash',100.00,21.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:44:58','2026-10-04 20:44:58','2026-10-04 20:44:58',NULL,NULL,NULL),(55,55,NULL,'cash',120.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:45:13','2026-10-04 20:45:13','2026-10-04 20:45:13',NULL,NULL,NULL),(56,56,NULL,'cash',145.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:45:21','2026-10-04 20:45:21','2026-10-04 20:45:21',NULL,NULL,NULL),(57,57,NULL,'cash',125.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-04 20:45:31','2026-10-04 20:45:31','2026-10-04 20:45:31',NULL,NULL,NULL),(58,58,NULL,'GCash',105.00,0.00,'paid','981723981273',NULL,NULL,NULL,'2026-10-05 15:29:42','2026-10-05 14:24:40','2026-10-05 15:29:42',NULL,NULL,NULL),(59,59,NULL,'GCash',125.00,0.00,'paid','987128937','JH****R B.','09761873671',NULL,'2026-10-06 13:06:57','2026-10-06 13:06:02','2026-10-06 13:06:57',NULL,NULL,NULL),(60,60,NULL,'cash',150.00,25.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:07:28','2026-10-06 13:07:28','2026-10-06 13:07:28',NULL,NULL,NULL),(61,61,NULL,'cash',200.00,45.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:16:25','2026-10-06 13:16:25','2026-10-06 13:16:25',NULL,NULL,NULL),(62,62,NULL,'cash',100.00,35.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:16:32','2026-10-06 13:16:32','2026-10-06 13:16:32',NULL,NULL,NULL),(63,63,NULL,'cash',200.00,85.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:16:38','2026-10-06 13:16:38','2026-10-06 13:16:38',NULL,NULL,NULL),(64,64,NULL,'cash',200.00,95.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:16:46','2026-10-06 13:16:46','2026-10-06 13:16:46',NULL,NULL,NULL),(65,65,NULL,'cash',120.00,0.89,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:17:04','2026-10-06 13:17:04','2026-10-06 13:17:04',NULL,NULL,NULL),(66,66,NULL,'cash',150.00,15.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:17:23','2026-10-06 13:17:23','2026-10-06 13:17:23',NULL,NULL,NULL),(67,67,NULL,'cash',200.00,75.00,'paid',NULL,NULL,NULL,NULL,'2026-10-06 13:17:36','2026-10-06 13:17:36','2026-10-06 13:17:36',NULL,NULL,NULL),(68,68,NULL,'GCash',125.00,0.00,'paid','19278389127','JH****R B.','09761873671',NULL,'2026-10-07 07:14:36','2026-10-07 07:14:06','2026-10-07 07:14:36',NULL,NULL,NULL),(69,69,NULL,'GCash',145.00,0.00,'paid','54661345678','JH****R B.','09761873671',NULL,'2026-10-08 09:14:53','2026-10-07 10:11:32','2026-10-08 09:14:53',NULL,NULL,NULL),(70,70,NULL,'cash',100.00,25.00,'paid',NULL,NULL,NULL,NULL,'2026-10-07 11:13:36','2026-10-07 11:13:36','2026-10-07 11:13:36',NULL,NULL,NULL),(71,71,NULL,'GCash',155.00,0.00,'paid','6543765789876','JH****R B.','09761873671',NULL,'2026-10-07 11:24:55','2026-10-07 11:23:27','2026-10-07 11:24:55',NULL,NULL,NULL),(72,72,1,'cash',150.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-08 09:41:43','2026-10-08 09:41:43','2026-10-08 09:41:43',NULL,NULL,NULL),(73,73,1,'cash',150.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-08 10:34:45','2026-10-08 10:34:45','2026-10-08 10:34:45',NULL,NULL,NULL),(74,74,1,'cash',200.00,55.00,'paid',NULL,NULL,NULL,NULL,'2026-10-08 14:05:37','2026-10-08 14:05:37','2026-10-08 14:05:37',NULL,NULL,NULL),(75,75,1,'cash',110.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-08 15:23:30','2026-10-08 15:23:30','2026-10-08 15:23:30',NULL,NULL,NULL),(76,76,NULL,'GCash',1000.00,0.00,'paid','798172367816','JH****R B.','09761873671',NULL,'2026-10-11 09:41:28','2026-10-11 09:37:38','2026-10-11 09:41:28',NULL,NULL,NULL),(77,77,2,'cash',105.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-11 09:44:02','2026-10-11 09:44:02','2026-10-11 09:44:02',NULL,NULL,NULL),(78,78,NULL,'GCash',95.00,0.00,'paid','231546785','JH****R B.','09761873671',NULL,'2026-10-19 07:59:03','2026-10-19 07:58:11','2026-10-19 07:59:03',NULL,NULL,NULL),(79,79,NULL,'GCash',95.00,0.00,'paid','34675187','JH****R B.','09761873671',NULL,'2026-10-19 08:01:22','2026-10-19 08:01:14','2026-10-19 08:01:22',NULL,NULL,NULL),(80,80,NULL,'GCash',1000.00,0.00,'paid','781236186','JH****R B.','09761873671',NULL,'2026-10-21 09:15:59','2026-10-21 09:13:53','2026-10-21 09:15:59',NULL,NULL,NULL),(81,81,NULL,'GCash',1050.00,0.00,'paid','23457694','JH****R B.','09761873671',NULL,'2026-10-21 09:18:03','2026-10-21 09:17:53','2026-10-21 09:18:03',NULL,NULL,NULL),(83,83,NULL,'GCash',1215.00,0.00,'paid','54675407','JH****R B.','09761873671',NULL,'2026-10-21 11:13:32','2026-10-21 11:13:10','2026-10-21 11:13:32',NULL,NULL,NULL),(84,84,3,'cash',100.00,5.00,'paid',NULL,NULL,NULL,NULL,'2026-10-21 15:05:15','2026-10-21 15:05:15','2026-10-21 15:05:15',NULL,NULL,NULL),(85,85,3,'cash',135.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-21 16:12:02','2026-10-21 16:12:02','2026-10-21 16:12:02',NULL,NULL,NULL),(86,86,3,'cash',1000.00,740.00,'paid',NULL,NULL,NULL,NULL,'2026-10-21 17:33:24','2026-10-21 17:33:24','2026-10-21 17:33:24',NULL,NULL,NULL),(87,87,3,'GCash',145.00,0.00,'paid','2345678976',NULL,NULL,NULL,'2026-10-21 17:35:38','2026-10-21 17:35:38','2026-10-21 17:35:38',NULL,NULL,NULL),(88,88,NULL,'GCash',1080.00,0.00,'paid','1234567890','JH****R B.','09761873671',NULL,'2026-10-21 17:38:16','2026-10-21 17:37:55','2026-10-21 17:38:16',NULL,NULL,NULL),(89,89,NULL,'GCash',145.00,0.00,'paid','546721354','JH****R B.','09761873671',NULL,'2026-10-22 10:55:10','2026-10-22 10:42:40','2026-10-22 10:55:10',NULL,NULL,NULL),(90,90,NULL,'GCash',125.00,0.00,'paid','546721348','JH****R B.','09761873671',NULL,'2026-10-22 11:12:55','2026-10-22 11:00:07','2026-10-22 11:12:55',NULL,NULL,NULL),(91,91,NULL,'GCash',85.00,0.00,'paid','546721345','JH****R B.','09761873671',NULL,'2026-10-22 11:25:15','2026-10-22 11:15:11','2026-10-22 11:25:15',NULL,NULL,NULL),(92,92,NULL,'GCash',145.00,0.00,'paid','54612487','JH****R B.','09761873671',NULL,'2026-10-22 18:59:00','2026-10-22 11:30:28','2026-10-22 18:59:00',NULL,NULL,NULL),(93,93,NULL,'GCash',155.00,0.00,'paid','346751279','JH****R B.','09761873671',NULL,'2026-10-22 12:01:27','2026-10-22 11:49:56','2026-10-22 12:01:27',NULL,NULL,NULL),(94,94,NULL,'GCash',145.00,0.00,'paid','2437540','JH****R B.','09761873671',NULL,'2026-10-22 12:21:51','2026-10-22 12:05:39','2026-10-22 12:21:51',NULL,NULL,NULL),(95,95,NULL,'GCash',145.00,0.00,'paid','546721378','JH****R B.','09761873671',NULL,'2026-10-22 12:25:17','2026-10-22 12:23:32','2026-10-22 12:25:17',NULL,NULL,NULL),(96,96,NULL,'GCash',155.00,0.00,'paid','24364675','JH****R B.','09761873671',NULL,'2026-10-22 12:27:40','2026-10-22 12:25:36','2026-10-22 12:27:40',NULL,NULL,NULL),(97,97,NULL,'GCash',55.00,0.00,'paid','234876107','JH****R B.','09761873671',NULL,'2026-10-22 13:04:35','2026-10-22 12:29:53','2026-10-22 13:04:35',NULL,NULL,NULL),(98,98,NULL,'GCash',125.00,0.00,'paid','76123718672','JH****R B.','09761873671',NULL,'2026-10-22 13:40:37','2026-10-22 13:37:57','2026-10-22 13:40:37',NULL,NULL,NULL),(99,99,4,'cash',145.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-22 13:56:58','2026-10-22 13:56:58','2026-10-22 13:56:58',NULL,NULL,NULL),(100,100,NULL,'GCash',190.00,0.00,'paid','1234574534657','JH****R B.','09761873671',NULL,'2026-10-22 18:45:26','2026-10-22 18:41:07','2026-10-22 18:45:26',NULL,NULL,NULL),(101,101,NULL,'GCash',75.00,0.00,'paid','243758461','JH****R B.','09761873671',NULL,'2026-10-22 18:56:09','2026-10-22 18:49:52','2026-10-22 18:56:09',NULL,NULL,NULL),(102,102,4,'cash',1050.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-22 19:14:59','2026-10-22 19:14:59','2026-10-22 19:14:59',NULL,NULL,NULL),(103,103,NULL,'GCash',74.00,0.00,'failed',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:17:19','2026-10-23 07:17:19','paymongo',NULL,NULL),(104,104,NULL,'GCash',74.00,0.00,'failed',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:17:28','2026-10-23 07:17:28','paymongo',NULL,NULL),(105,105,NULL,'GCash',135.00,0.00,'failed',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:18:58','2026-10-23 07:18:58','paymongo',NULL,NULL),(106,106,NULL,'GCash',135.00,0.00,'failed',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:20:38','2026-10-23 07:20:38','paymongo',NULL,NULL),(107,107,NULL,'GCash',145.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:47:45','2026-10-23 07:47:45','paymongo','cs_ec58112b73e6b523dc735db3',NULL),(108,108,NULL,'GCash',145.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-10-23 07:47:49','2026-10-23 07:47:49','paymongo','cs_4b058497b3e287f708cc020e',NULL),(109,109,NULL,'GCash',145.00,0.00,'paid','pay_2hXsjuM89g8oMGYennDXbpE3',NULL,NULL,NULL,'2026-10-23 07:51:47','2026-10-23 07:50:24','2026-10-23 07:51:47','paymongo','cs_6c6703c35795ddec96f67856','pay_2hXsjuM89g8oMGYennDXbpE3'),(110,110,NULL,'GCash',135.00,0.00,'paid','pay_HVmSdS6j9c4vta7cmtiijKDY',NULL,NULL,NULL,'2026-10-23 07:54:23','2026-10-23 07:54:03','2026-10-23 07:54:23','paymongo','cs_d14557001b14bec14b4b05b8','pay_HVmSdS6j9c4vta7cmtiijKDY'),(111,111,NULL,'GCash',75.00,0.00,'paid','pay_HayQPNT1f33sFHF1SFbShM1Q',NULL,NULL,NULL,'2026-10-23 07:57:01','2026-10-23 07:56:46','2026-10-23 07:57:01','paymongo','cs_0630dfa2f8d0774ae2125eb5','pay_HayQPNT1f33sFHF1SFbShM1Q'),(112,112,NULL,'GCash',145.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-10-23 08:10:36','2026-10-23 08:10:37','paymongo','cs_052aef7feb89d7c78eb9d06c',NULL),(113,113,NULL,'GCash',145.00,0.00,'paid','pay_qWbA2Ukrnn48hajoynD7o2AY',NULL,NULL,NULL,'2026-10-23 08:13:42','2026-10-23 08:13:30','2026-10-23 08:13:42','paymongo','cs_448420a28851a82db0bb8d02','pay_qWbA2Ukrnn48hajoynD7o2AY'),(114,114,5,'cash',500.00,395.00,'paid',NULL,NULL,NULL,NULL,'2026-10-23 10:19:33','2026-10-23 10:19:33','2026-10-23 10:19:33',NULL,NULL,NULL),(115,115,NULL,'GCash',95.00,0.00,'paid','pay_fjvJTacG5zrY5pssxLj7MPAY',NULL,NULL,NULL,'2026-10-23 13:16:36','2026-10-23 13:16:11','2026-10-23 13:16:36','paymongo','cs_be5472b92dc28488fcb29620','pay_fjvJTacG5zrY5pssxLj7MPAY'),(116,116,6,'cash',200.00,55.00,'paid',NULL,NULL,NULL,NULL,'2026-10-24 07:15:41','2026-10-24 07:15:41','2026-10-24 07:15:41',NULL,NULL,NULL),(117,117,NULL,'GCash',145.00,0.00,'paid','pay_Es2K5dJoMHXeYCngDcrmxewX',NULL,NULL,NULL,'2026-10-25 10:59:06','2026-10-25 10:49:18','2026-10-25 10:59:06','paymongo','cs_89cba72424226e31dec90ee6','pay_Es2K5dJoMHXeYCngDcrmxewX'),(118,118,NULL,'GCash',145.00,0.00,'paid','pay_zYd78HkM2o7RK1Whz9YdbPm3',NULL,NULL,NULL,'2026-10-25 10:58:28','2026-10-25 10:58:13','2026-10-25 10:58:28','paymongo','cs_c4efe0657dedf9a4cd607f34','pay_zYd78HkM2o7RK1Whz9YdbPm3'),(119,119,NULL,'GCash',155.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-10-25 10:58:54','2026-10-25 10:58:54','paymongo','cs_b7b35d76138b9fa5224686a0',NULL),(120,120,NULL,'GCash',300.00,0.00,'pending',NULL,NULL,NULL,NULL,NULL,'2026-10-25 10:59:20','2026-10-25 10:59:20','paymongo','cs_cb33bd22b3fd2867a0bdb23b',NULL),(121,121,NULL,'GCash',75.00,0.00,'paid','pay_hNqeaMsirNvWm8QLcGS13PJn',NULL,NULL,NULL,'2026-10-26 08:32:46','2026-10-26 08:32:20','2026-10-26 08:32:46','paymongo','cs_ca373e7e720a0ceda1c249b0','pay_hNqeaMsirNvWm8QLcGS13PJn'),(122,122,NULL,'GCash',105.00,0.00,'paid','pay_bTe3iuoA7DoGT4b3qwEYMERy',NULL,NULL,NULL,'2026-10-26 08:57:10','2026-10-26 08:56:57','2026-10-26 08:57:10','paymongo','cs_5a9f298c36c2b6c162f78e0c','pay_bTe3iuoA7DoGT4b3qwEYMERy'),(123,123,NULL,'GCash',135.00,0.00,'paid','pay_mPwMoCkR9W6YKe9fpcSBPmus',NULL,NULL,NULL,'2026-10-26 09:03:43','2026-10-26 09:02:24','2026-10-26 09:03:43','paymongo','cs_60b647da10db9228030a5688','pay_mPwMoCkR9W6YKe9fpcSBPmus'),(124,124,NULL,'GCash',145.00,0.00,'paid','pay_CTNXi8XGDhm57qdadczYEK6p',NULL,NULL,NULL,'2026-10-26 09:09:12','2026-10-26 09:08:52','2026-10-26 09:09:12','paymongo','cs_11dd38ef54cccccc24d0e379','pay_CTNXi8XGDhm57qdadczYEK6p'),(125,125,NULL,'GCash',105.00,0.00,'paid','pay_ftNsVu6M6SsmwU9FNdmTrZqC',NULL,NULL,NULL,'2026-10-26 09:31:33','2026-10-26 09:29:22','2026-10-26 09:31:33','paymongo','cs_5949abdb2a85db4d4f41f52f','pay_ftNsVu6M6SsmwU9FNdmTrZqC'),(126,126,NULL,'GCash',105.00,0.00,'failed',NULL,NULL,NULL,NULL,NULL,'2026-10-26 14:18:45','2026-10-26 14:28:16','paymongo','cs_5f20201f99d3569424410218',NULL),(127,127,NULL,'GCash',210.00,0.00,'paid','pay_59w1QxPZtwfY3tqWKvWZYV4m',NULL,NULL,NULL,'2026-10-26 14:29:30','2026-10-26 14:28:48','2026-10-26 14:29:30','paymongo','cs_59bcea0c1ae9f5de4aeecb06','pay_59w1QxPZtwfY3tqWKvWZYV4m'),(128,128,NULL,'GCash',135.00,0.00,'paid','pay_UQfn1zARc5FEr9KdrsPcpbZd',NULL,NULL,NULL,'2026-10-26 15:14:46','2026-10-26 15:13:17','2026-10-26 15:14:46','paymongo','cs_89221533cc9925789d2de54e','pay_UQfn1zARc5FEr9KdrsPcpbZd'),(129,129,8,'cash',1000.00,100.00,'paid',NULL,NULL,NULL,NULL,'2026-10-26 15:24:14','2026-10-26 15:24:14','2026-10-26 15:24:14',NULL,NULL,NULL),(130,130,NULL,'GCash',1000.00,0.00,'paid','pay_r5uNFcoJ8B74P93JRN3awdpk',NULL,NULL,NULL,'2026-10-26 15:32:24','2026-10-26 15:31:58','2026-10-26 15:32:24','paymongo','cs_97577077ceeed338718b4c1c','pay_r5uNFcoJ8B74P93JRN3awdpk'),(131,131,8,'cash',2000.00,205.00,'paid',NULL,NULL,NULL,NULL,'2026-10-26 15:47:36','2026-10-26 15:47:36','2026-10-26 15:47:36',NULL,NULL,NULL),(132,132,NULL,'GCash',580.00,0.00,'paid','pay_GzWxRSqpiojUCT43B9kVvL3k',NULL,NULL,NULL,'2026-10-26 16:06:30','2026-10-26 16:05:13','2026-10-26 16:06:30','paymongo','cs_9b8f72dbbae57824b0c891a6','pay_GzWxRSqpiojUCT43B9kVvL3k'),(133,133,8,'cash',1000.00,510.00,'paid',NULL,NULL,NULL,NULL,'2026-10-26 18:45:01','2026-10-26 18:45:01','2026-10-26 18:45:01',NULL,NULL,NULL),(134,134,NULL,'GCash',600.00,0.00,'paid','pay_P1aERHZs64iLtd1PHpmuFmAH',NULL,NULL,NULL,'2026-10-26 18:57:58','2026-10-26 18:56:31','2026-10-26 18:57:58','paymongo','cs_eb673b02680a0cc3a3003c01','pay_P1aERHZs64iLtd1PHpmuFmAH'),(135,135,NULL,'GCash',105.00,0.00,'paid','1234567890123','JH****R B.','09761873671',NULL,'2026-10-27 11:26:11','2026-10-27 11:23:04','2026-10-27 11:26:11',NULL,NULL,NULL),(136,136,NULL,'GCash',0.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-27 12:30:08','2026-10-27 12:30:08','2026-10-27 12:30:08',NULL,NULL,NULL),(137,137,NULL,'GCash',135.00,0.00,'refunded','9128739182739','JH****R B.','09761873671',NULL,'2026-10-28 01:21:26','2026-10-28 01:11:44','2026-10-28 01:44:42',NULL,NULL,NULL),(138,138,NULL,'GCash',135.00,0.00,'refunded','9812731726419','JH****R B.','09761873671',NULL,'2026-10-28 02:08:41','2026-10-28 01:59:49','2026-10-28 02:09:02',NULL,NULL,NULL),(139,139,NULL,'GCash',135.00,0.00,'refunded','pay_gy26FLpomkcyzmGvrbY1pMRo',NULL,NULL,NULL,'2026-10-28 02:12:59','2026-10-28 02:12:42','2026-10-28 02:14:45','paymongo','cs_3fc9fca3f89fe79417227a6d','pay_gy26FLpomkcyzmGvrbY1pMRo'),(140,140,10,'GCash',4620.54,0.00,'paid','2345678900987',NULL,NULL,NULL,'2026-10-28 09:00:16','2026-10-28 09:00:16','2026-10-28 09:00:16',NULL,NULL,NULL),(141,141,NULL,'GCash',4865.00,0.00,'paid','pay_i3LLRHHbEGQdTvkcn9SbEEEk',NULL,NULL,NULL,'2026-10-28 09:18:49','2026-10-28 09:12:28','2026-10-28 09:18:49','paymongo','cs_5d984aa4a89a02d36fc96eb9','pay_i3LLRHHbEGQdTvkcn9SbEEEk'),(142,142,10,'cash',200.00,80.89,'paid',NULL,NULL,NULL,NULL,'2026-10-28 16:20:40','2026-10-28 16:20:40','2026-10-28 16:20:40',NULL,NULL,NULL),(143,143,NULL,'GCash',290.00,0.00,'refunded','pay_4YP8xB4Fpq74FgaJ4Jn4fv1z',NULL,NULL,NULL,'2026-10-28 16:25:33','2026-10-28 16:24:28','2026-10-28 20:57:45','paymongo','cs_5b5b2255b8351e009d5a110d','pay_4YP8xB4Fpq74FgaJ4Jn4fv1z'),(144,144,10,'cash',125.00,0.00,'paid',NULL,NULL,NULL,NULL,'2026-10-28 21:06:43','2026-10-28 21:06:43','2026-10-28 21:06:43',NULL,NULL,NULL),(145,145,11,'cash',1200.00,70.00,'paid',NULL,NULL,NULL,NULL,'2026-10-29 13:01:04','2026-10-29 13:01:04','2026-10-29 13:01:04',NULL,NULL,NULL),(146,146,11,'cash',200.00,55.00,'paid',NULL,NULL,NULL,NULL,'2026-10-29 14:33:41','2026-10-29 14:33:41','2026-10-29 14:33:41',NULL,NULL,NULL),(147,147,11,'cash',1100.00,30.00,'paid',NULL,NULL,NULL,NULL,'2026-10-29 14:34:26','2026-10-29 14:34:26','2026-10-29 14:34:26',NULL,NULL,NULL),(148,148,NULL,'GCash',290.00,0.00,'refunded','pay_sXxP5c89RyN7zqTekA2LezYx',NULL,NULL,NULL,'2026-10-29 14:35:39','2026-10-29 14:35:12','2026-10-29 15:13:44','paymongo','cs_8777878afddda6b89f9d52ed','pay_sXxP5c89RyN7zqTekA2LezYx'),(149,149,NULL,'GCash',240.00,0.00,'paid','pay_pde7eKN7beQ3ikxBATqGfBp9',NULL,NULL,NULL,'2026-10-29 14:40:30','2026-10-29 14:39:25','2026-10-29 14:40:30','paymongo','cs_ae92b6e187725eed6d1f5eaa','pay_pde7eKN7beQ3ikxBATqGfBp9'),(150,150,NULL,'GCash',105.00,0.00,'paid','pay_D5swbVP82tcxksrGv3yxFDgc',NULL,NULL,NULL,'2026-10-29 15:15:10','2026-10-29 15:14:39','2026-10-29 15:15:10','paymongo','cs_9ab6e92fd8302c5b368095b9','pay_D5swbVP82tcxksrGv3yxFDgc'),(151,151,NULL,'GCash',135.00,0.00,'paid','pay_ZsXMha7fV1d9GVvrHXUJvs7v',NULL,NULL,NULL,'2026-10-29 15:20:27','2026-10-29 15:20:00','2026-10-29 15:20:27','paymongo','cs_fa8e8f8cc155f8be7b1081bb','pay_ZsXMha7fV1d9GVvrHXUJvs7v'),(152,152,NULL,'GCash',1025.00,0.00,'paid','pay_BxWugUVC8xDJNrhKW8yznKb1',NULL,NULL,NULL,'2026-10-29 17:10:38','2026-10-29 17:09:41','2026-10-29 17:10:38','paymongo','cs_f754da571a5559d3cef318ca','pay_BxWugUVC8xDJNrhKW8yznKb1');
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pickup_slot_locks`
--

DROP TABLE IF EXISTS `pickup_slot_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pickup_slot_locks` (
  `pickup_date` date NOT NULL,
  `pickup_time` time NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`pickup_date`,`pickup_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pickup_slot_locks`
--

LOCK TABLES `pickup_slot_locks` WRITE;
/*!40000 ALTER TABLE `pickup_slot_locks` DISABLE KEYS */;
INSERT INTO `pickup_slot_locks` VALUES ('2026-10-21','09:30:00','2026-10-21 01:17:53'),('2026-10-21','11:30:00','2026-10-21 03:13:10'),('2026-10-21','17:45:00','2026-10-21 09:37:55'),('2026-10-22','11:00:00','2026-10-22 02:42:40'),('2026-10-22','11:15:00','2026-10-22 03:00:07'),('2026-10-22','11:30:00','2026-10-22 03:15:11'),('2026-10-22','12:00:00','2026-10-22 03:49:56'),('2026-10-22','12:15:00','2026-10-22 04:05:39'),('2026-10-22','12:30:00','2026-10-22 04:23:32'),('2026-10-22','12:45:00','2026-10-22 04:25:36'),('2026-10-22','13:00:00','2026-10-22 04:29:53'),('2026-10-22','13:45:00','2026-10-22 05:37:57'),('2026-10-22','15:00:00','2026-10-22 03:30:27'),('2026-10-22','19:00:00','2026-10-22 10:49:52'),('2026-10-23','07:30:00','2026-10-22 23:20:38'),('2026-10-23','08:00:00','2026-10-22 23:54:03'),('2026-10-23','08:15:00','2026-10-22 23:56:46'),('2026-10-23','08:30:00','2026-10-23 00:13:30'),('2026-10-23','13:30:00','2026-10-23 05:16:11'),('2026-10-25','11:00:00','2026-10-25 02:49:18'),('2026-10-25','11:15:00','2026-10-25 02:59:20'),('2026-10-26','00:00:01','2026-10-26 07:31:58'),('2026-10-26','08:45:00','2026-10-26 00:32:20'),('2026-10-26','09:15:00','2026-10-26 01:08:52'),('2026-10-26','09:45:00','2026-10-26 01:29:21'),('2026-10-26','17:00:00','2026-10-26 08:05:13'),('2026-10-26','19:15:00','2026-10-26 10:56:31'),('2026-10-27','00:00:01','2026-10-27 04:30:08'),('2026-10-28','00:00:01','2026-10-28 13:27:19'),('2026-10-28','07:00:00','2026-10-27 18:12:42'),('2026-10-28','19:00:00','2026-10-28 08:24:28'),('2026-10-29','00:00:01','2026-10-29 09:14:01'),('2026-10-29','14:45:00','2026-10-29 06:39:25'),('2026-10-29','17:15:00','2026-10-29 09:09:41');
/*!40000 ALTER TABLE `pickup_slot_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_addons`
--

DROP TABLE IF EXISTS `product_addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_addons` (
  `product_id` int unsigned NOT NULL,
  `addon_id` int NOT NULL,
  `is_recommended` tinyint(1) NOT NULL DEFAULT '1',
  `is_available` tinyint(1) NOT NULL DEFAULT '1',
  `default_quantity` decimal(8,3) NOT NULL DEFAULT '1.000',
  `sort_order` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`product_id`,`addon_id`),
  KEY `fk_pa_addon` (`addon_id`),
  CONSTRAINT `fk_pa_addon` FOREIGN KEY (`addon_id`) REFERENCES `addons` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pa_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_addons`
--

LOCK TABLES `product_addons` WRITE;
/*!40000 ALTER TABLE `product_addons` DISABLE KEYS */;
INSERT INTO `product_addons` VALUES (1,1,1,1,1.000,0),(1,2,1,1,1.000,0),(2,1,1,1,1.000,0),(2,2,1,1,1.000,0),(3,1,1,1,1.000,0),(3,2,1,1,1.000,0),(4,1,1,1,1.000,0),(4,2,1,1,1.000,0),(5,1,1,1,1.000,0),(5,2,1,1,1.000,0),(6,1,1,1,1.000,0),(6,2,1,1,1.000,0),(7,1,1,1,1.000,0),(7,2,1,1,1.000,0),(8,1,1,1,1.000,0),(8,2,1,1,1.000,0),(9,1,1,1,1.000,0),(9,2,1,1,1.000,0),(10,1,1,1,1.000,0),(10,2,1,1,1.000,0),(11,1,1,1,1.000,0),(11,2,1,1,1.000,0),(12,1,1,1,1.000,0),(12,2,1,1,1.000,0),(13,1,1,1,1.000,0),(13,2,1,1,1.000,0),(14,1,1,1,1.000,0),(14,2,1,1,1.000,0),(15,1,1,1,1.000,0),(15,2,1,1,1.000,0),(16,2,1,1,1.000,0),(17,1,1,1,1.000,0),(17,2,1,1,1.000,0),(18,1,1,1,1.000,0),(18,2,1,1,1.000,0),(19,1,1,1,1.000,0),(19,2,1,1,1.000,0),(20,1,1,1,1.000,0),(20,2,1,1,1.000,0),(21,1,1,1,1.000,0),(21,2,1,1,1.000,0),(22,1,1,1,1.000,0),(22,2,1,1,1.000,0),(23,1,1,1,1.000,0),(23,2,1,1,1.000,0),(24,1,1,1,1.000,0),(24,2,1,1,1.000,0),(25,1,1,1,1.000,0),(25,2,1,1,1.000,0),(26,1,1,1,1.000,0),(26,2,1,1,1.000,0),(27,1,1,1,1.000,0),(27,2,1,1,1.000,0),(28,2,1,1,1.000,0),(29,2,1,1,1.000,0),(30,1,1,1,1.000,0),(30,2,1,1,1.000,0),(31,2,1,1,1.000,0),(32,2,1,1,1.000,0),(34,3,1,1,1.000,0),(35,3,1,1,1.000,0),(36,3,1,1,1.000,0),(37,3,1,1,1.000,0),(38,3,1,1,1.000,0),(39,3,1,1,1.000,0),(40,3,1,1,1.000,0),(41,3,1,1,1.000,0),(42,1,1,1,1.000,0),(42,2,1,1,1.000,0),(42,3,1,1,1.000,0);
/*!40000 ALTER TABLE `product_addons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_ingredients`
--

DROP TABLE IF EXISTS `product_ingredients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_ingredients` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `size_label` varchar(30) NOT NULL DEFAULT '',
  `recipe_unit` varchar(20) DEFAULT NULL,
  `qty_per_unit` decimal(10,3) NOT NULL COMMENT 'amount consumed per 1 unit sold',
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `inventory_item_id` (`inventory_item_id`),
  KEY `idx_product_ingredients_variant` (`product_id`,`size_label`,`inventory_item_id`),
  CONSTRAINT `product_ingredients_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_ingredients_ibfk_2` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=397 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_ingredients`
--

LOCK TABLES `product_ingredients` WRITE;
/*!40000 ALTER TABLE `product_ingredients` DISABLE KEYS */;
INSERT INTO `product_ingredients` VALUES (1,1,3,'',NULL,0.018),(2,1,3,'22oz',NULL,0.025),(3,1,1,'',NULL,0.160),(4,1,1,'22oz',NULL,0.220),(5,1,9,'',NULL,0.025),(6,1,9,'22oz',NULL,0.034),(7,1,13,'',NULL,0.010),(8,1,13,'22oz',NULL,0.014),(9,2,3,'',NULL,0.018),(10,2,3,'22oz',NULL,0.025),(11,2,1,'',NULL,0.150),(12,2,1,'22oz',NULL,0.206),(13,2,10,'',NULL,0.015),(14,2,10,'22oz',NULL,0.021),(15,2,9,'',NULL,0.035),(16,2,9,'22oz',NULL,0.048),(21,4,3,'',NULL,0.018),(22,4,3,'22oz',NULL,0.025),(23,4,1,'',NULL,0.160),(24,4,1,'22oz',NULL,0.220),(25,4,15,'',NULL,0.020),(26,4,15,'22oz',NULL,0.028),(27,4,12,'',NULL,0.010),(28,4,12,'22oz',NULL,0.014),(29,5,3,'',NULL,0.018),(30,5,3,'22oz',NULL,0.025),(31,5,1,'',NULL,0.160),(32,5,1,'22oz',NULL,0.220),(33,5,18,'',NULL,0.010),(34,5,18,'22oz',NULL,0.014),(35,5,9,'',NULL,0.020),(36,5,9,'22oz',NULL,0.028),(37,6,3,'',NULL,0.018),(38,6,3,'22oz',NULL,0.025),(39,6,1,'',NULL,0.160),(40,6,1,'22oz',NULL,0.220),(41,6,14,'',NULL,0.020),(42,6,14,'22oz',NULL,0.028),(43,7,3,'',NULL,0.018),(44,7,3,'22oz',NULL,0.025),(45,8,3,'',NULL,0.018),(46,8,3,'22oz',NULL,0.025),(47,8,1,'',NULL,0.140),(48,8,1,'22oz',NULL,0.193),(49,9,3,'',NULL,0.018),(50,9,3,'22oz',NULL,0.025),(51,9,7,'',NULL,0.045),(52,9,7,'22oz',NULL,0.062),(53,9,8,'',NULL,0.055),(54,9,8,'22oz',NULL,0.076),(55,10,3,'',NULL,0.018),(56,10,3,'22oz',NULL,0.025),(57,10,1,'',NULL,0.160),(58,10,1,'22oz',NULL,0.220),(59,10,15,'',NULL,0.020),(60,10,15,'22oz',NULL,0.028),(61,11,3,'',NULL,0.018),(62,11,3,'22oz',NULL,0.025),(63,11,1,'',NULL,0.160),(64,11,1,'22oz',NULL,0.220),(65,11,16,'',NULL,0.020),(66,11,16,'22oz',NULL,0.028),(67,12,3,'',NULL,0.018),(68,12,3,'22oz',NULL,0.025),(69,12,1,'',NULL,0.180),(70,12,1,'22oz',NULL,0.248),(71,13,3,'',NULL,0.018),(72,13,3,'22oz',NULL,0.025),(73,13,1,'',NULL,0.150),(74,13,1,'22oz',NULL,0.206),(75,13,11,'',NULL,0.012),(76,13,11,'22oz',NULL,0.017),(77,13,14,'',NULL,0.010),(78,13,14,'22oz',NULL,0.014),(79,14,3,'',NULL,0.018),(80,14,3,'22oz',NULL,0.025),(81,14,1,'',NULL,0.160),(82,14,1,'22oz',NULL,0.220),(83,14,12,'',NULL,0.015),(84,14,12,'22oz',NULL,0.021),(85,15,3,'',NULL,0.018),(86,15,3,'22oz',NULL,0.025),(87,15,1,'',NULL,0.160),(88,15,1,'22oz',NULL,0.220),(89,15,10,'',NULL,0.015),(90,15,10,'22oz',NULL,0.021),(91,16,17,'',NULL,0.012),(92,16,17,'22oz',NULL,0.017),(93,16,1,'',NULL,0.180),(94,16,1,'22oz',NULL,0.248),(95,17,3,'',NULL,0.018),(96,17,3,'22oz',NULL,0.025),(97,17,1,'',NULL,0.180),(98,17,1,'22oz',NULL,0.248),(99,18,3,'',NULL,0.018),(100,18,3,'22oz',NULL,0.025),(101,18,26,'',NULL,0.160),(102,18,26,'22oz',NULL,0.220),(103,19,3,'',NULL,0.018),(104,19,3,'22oz',NULL,0.025),(105,19,1,'',NULL,0.160),(106,19,1,'22oz',NULL,0.220),(107,19,26,'',NULL,0.140),(108,19,26,'22oz',NULL,0.193),(109,20,3,'',NULL,0.018),(110,20,3,'22oz',NULL,0.025),(111,20,1,'',NULL,0.140),(112,20,1,'22oz',NULL,0.193),(113,20,7,'',NULL,0.035),(114,20,7,'22oz',NULL,0.048),(115,20,26,'',NULL,0.140),(116,20,26,'22oz',NULL,0.193),(117,21,3,'',NULL,0.018),(118,21,3,'22oz',NULL,0.025),(119,21,1,'',NULL,0.150),(120,21,1,'22oz',NULL,0.206),(121,21,15,'',NULL,0.020),(122,21,15,'22oz',NULL,0.028),(123,21,26,'',NULL,0.140),(124,21,26,'22oz',NULL,0.193),(125,22,3,'',NULL,0.018),(126,22,3,'22oz',NULL,0.025),(127,22,1,'',NULL,0.150),(128,22,1,'22oz',NULL,0.206),(129,22,10,'',NULL,0.015),(130,22,10,'22oz',NULL,0.021),(131,22,26,'',NULL,0.140),(132,22,26,'22oz',NULL,0.193),(133,23,3,'',NULL,0.018),(134,23,3,'22oz',NULL,0.025),(135,23,1,'',NULL,0.150),(136,23,1,'22oz',NULL,0.206),(137,23,16,'',NULL,0.020),(138,23,16,'22oz',NULL,0.028),(139,23,26,'',NULL,0.140),(140,23,26,'22oz',NULL,0.193),(141,24,3,'',NULL,0.018),(142,24,3,'22oz',NULL,0.025),(143,24,1,'',NULL,0.150),(144,24,1,'22oz',NULL,0.206),(145,24,11,'',NULL,0.012),(146,24,11,'22oz',NULL,0.017),(147,24,14,'',NULL,0.010),(148,24,14,'22oz',NULL,0.014),(149,24,26,'',NULL,0.140),(150,24,26,'22oz',NULL,0.193),(151,25,3,'',NULL,0.018),(152,25,3,'22oz',NULL,0.025),(153,25,1,'',NULL,0.160),(154,25,1,'22oz',NULL,0.220),(155,25,12,'',NULL,0.015),(156,25,12,'22oz',NULL,0.021),(157,25,26,'',NULL,0.140),(158,25,26,'22oz',NULL,0.193),(159,26,3,'',NULL,0.018),(160,26,3,'22oz',NULL,0.025),(161,26,1,'',NULL,0.150),(162,26,1,'22oz',NULL,0.206),(163,26,11,'',NULL,0.012),(164,26,11,'22oz',NULL,0.017),(165,26,14,'',NULL,0.010),(166,26,14,'22oz',NULL,0.014),(167,26,26,'',NULL,0.140),(168,26,26,'22oz',NULL,0.193),(169,27,3,'',NULL,0.018),(170,27,3,'22oz',NULL,0.025),(171,27,7,'',NULL,0.045),(172,27,7,'22oz',NULL,0.062),(173,27,8,'',NULL,0.055),(174,27,8,'22oz',NULL,0.076),(175,27,26,'',NULL,0.140),(176,27,26,'22oz',NULL,0.193),(177,28,17,'',NULL,0.012),(178,28,17,'22oz',NULL,0.017),(179,28,1,'',NULL,0.160),(180,28,1,'22oz',NULL,0.220),(181,28,16,'',NULL,0.012),(182,28,16,'22oz',NULL,0.017),(183,28,26,'',NULL,0.140),(184,28,26,'22oz',NULL,0.193),(185,29,17,'',NULL,0.012),(186,29,17,'22oz',NULL,0.017),(187,29,1,'',NULL,0.160),(188,29,1,'22oz',NULL,0.220),(189,29,9,'',NULL,0.025),(190,29,9,'22oz',NULL,0.034),(191,29,26,'',NULL,0.140),(192,29,26,'22oz',NULL,0.193),(193,30,17,'',NULL,0.010),(194,30,17,'22oz',NULL,0.014),(195,30,3,'',NULL,0.009),(196,30,3,'22oz',NULL,0.012),(197,30,1,'',NULL,0.150),(198,30,1,'22oz',NULL,0.206),(199,30,26,'',NULL,0.140),(200,30,26,'22oz',NULL,0.193),(201,31,17,'',NULL,0.012),(202,31,17,'22oz',NULL,0.017),(203,31,1,'',NULL,0.150),(204,31,1,'22oz',NULL,0.206),(205,31,23,'',NULL,0.025),(206,31,23,'22oz',NULL,0.034),(207,31,26,'',NULL,0.140),(208,31,26,'22oz',NULL,0.193),(209,32,17,'',NULL,0.012),(210,32,17,'22oz',NULL,0.017),(211,32,1,'',NULL,0.170),(212,32,1,'22oz',NULL,0.234),(213,32,26,'',NULL,0.140),(214,32,26,'22oz',NULL,0.193),(215,33,18,'',NULL,0.020),(216,33,18,'22oz',NULL,0.028),(217,33,1,'',NULL,0.180),(218,33,1,'22oz',NULL,0.248),(219,34,1,'',NULL,0.170),(220,34,1,'22oz',NULL,0.234),(221,34,9,'',NULL,0.025),(222,34,9,'22oz',NULL,0.034),(223,34,18,'',NULL,0.008),(224,34,18,'22oz',NULL,0.011),(225,35,20,'',NULL,0.004),(226,35,20,'22oz',NULL,0.006),(227,35,18,'',NULL,0.015),(228,35,18,'22oz',NULL,0.021),(229,35,1,'',NULL,0.150),(230,35,1,'22oz',NULL,0.206),(231,36,20,'',NULL,0.004),(232,36,20,'22oz',NULL,0.006),(233,36,1,'',NULL,0.150),(234,36,1,'22oz',NULL,0.206),(235,36,13,'',NULL,0.012),(236,36,13,'22oz',NULL,0.017),(237,37,20,'',NULL,0.004),(238,37,20,'22oz',NULL,0.006),(239,37,13,'',NULL,0.018),(240,37,13,'22oz',NULL,0.025),(241,38,24,'',NULL,0.025),(242,38,24,'22oz',NULL,0.034),(243,38,26,'',NULL,0.160),(244,38,26,'22oz',NULL,0.220),(245,39,23,'',NULL,0.025),(246,39,23,'22oz',NULL,0.034),(247,39,26,'',NULL,0.160),(248,39,26,'22oz',NULL,0.220),(249,40,13,'',NULL,0.020),(250,40,13,'22oz',NULL,0.028),(251,40,26,'',NULL,0.160),(252,40,26,'22oz',NULL,0.220),(253,41,13,'',NULL,0.015),(254,41,13,'22oz',NULL,0.021),(255,41,26,'',NULL,0.160),(256,41,26,'22oz',NULL,0.220),(257,1,27,'',NULL,1.000),(258,1,27,'22oz',NULL,0.000),(259,1,28,'22oz',NULL,1.000),(260,2,27,'',NULL,1.000),(261,2,27,'22oz',NULL,0.000),(262,2,28,'22oz',NULL,1.000),(266,4,27,'',NULL,1.000),(267,4,27,'22oz',NULL,0.000),(268,4,28,'22oz',NULL,1.000),(269,5,27,'',NULL,1.000),(270,5,27,'22oz',NULL,0.000),(271,5,28,'22oz',NULL,1.000),(272,6,27,'',NULL,1.000),(273,6,27,'22oz',NULL,0.000),(274,6,28,'22oz',NULL,1.000),(275,7,2,'',NULL,1.000),(276,7,2,'22oz',NULL,0.000),(277,7,28,'22oz',NULL,1.000),(278,8,2,'',NULL,1.000),(279,8,2,'22oz',NULL,0.000),(280,8,28,'22oz',NULL,1.000),(281,9,2,'',NULL,1.000),(282,9,2,'22oz',NULL,0.000),(283,9,28,'22oz',NULL,1.000),(284,10,2,'',NULL,1.000),(285,10,2,'22oz',NULL,0.000),(286,10,28,'22oz',NULL,1.000),(287,11,2,'',NULL,1.000),(288,11,2,'22oz',NULL,0.000),(289,11,28,'22oz',NULL,1.000),(290,12,2,'',NULL,1.000),(291,12,2,'22oz',NULL,0.000),(292,12,28,'22oz',NULL,1.000),(293,13,2,'',NULL,1.000),(294,13,2,'22oz',NULL,0.000),(295,13,28,'22oz',NULL,1.000),(296,14,2,'',NULL,1.000),(297,14,2,'22oz',NULL,0.000),(298,14,28,'22oz',NULL,1.000),(299,15,2,'',NULL,1.000),(300,15,2,'22oz',NULL,0.000),(301,15,28,'22oz',NULL,1.000),(302,16,2,'',NULL,1.000),(303,16,2,'22oz',NULL,0.000),(304,16,28,'22oz',NULL,1.000),(305,17,27,'',NULL,1.000),(306,17,27,'22oz',NULL,0.000),(307,17,28,'22oz',NULL,1.000),(308,18,27,'',NULL,1.000),(309,18,27,'22oz',NULL,0.000),(310,18,28,'22oz',NULL,1.000),(311,19,27,'',NULL,1.000),(312,19,27,'22oz',NULL,0.000),(313,19,28,'22oz',NULL,1.000),(314,20,27,'',NULL,1.000),(315,20,27,'22oz',NULL,0.000),(316,20,28,'22oz',NULL,1.000),(317,21,27,'',NULL,1.000),(318,21,27,'22oz',NULL,0.000),(319,21,28,'22oz',NULL,1.000),(320,22,27,'',NULL,1.000),(321,22,27,'22oz',NULL,0.000),(322,22,28,'22oz',NULL,1.000),(323,23,27,'',NULL,1.000),(324,23,27,'22oz',NULL,0.000),(325,23,28,'22oz',NULL,1.000),(326,24,27,'',NULL,1.000),(327,24,27,'22oz',NULL,0.000),(328,24,28,'22oz',NULL,1.000),(329,25,27,'',NULL,1.000),(330,25,27,'22oz',NULL,0.000),(331,25,28,'22oz',NULL,1.000),(332,26,27,'',NULL,1.000),(333,26,27,'22oz',NULL,0.000),(334,26,28,'22oz',NULL,1.000),(335,27,27,'',NULL,1.000),(336,27,27,'22oz',NULL,0.000),(337,27,28,'22oz',NULL,1.000),(338,28,27,'',NULL,1.000),(339,28,27,'22oz',NULL,0.000),(340,28,28,'22oz',NULL,1.000),(341,29,27,'',NULL,1.000),(342,29,27,'22oz',NULL,0.000),(343,29,28,'22oz',NULL,1.000),(344,30,27,'',NULL,1.000),(345,30,27,'22oz',NULL,0.000),(346,30,28,'22oz',NULL,1.000),(347,31,27,'',NULL,1.000),(348,31,27,'22oz',NULL,0.000),(349,31,28,'22oz',NULL,1.000),(350,32,27,'',NULL,1.000),(351,32,27,'22oz',NULL,0.000),(352,32,28,'22oz',NULL,1.000),(353,33,27,'',NULL,1.000),(354,33,27,'22oz',NULL,0.000),(355,33,28,'22oz',NULL,1.000),(356,34,27,'',NULL,1.000),(357,34,27,'22oz',NULL,0.000),(358,34,28,'22oz',NULL,1.000),(359,35,27,'',NULL,1.000),(360,35,27,'22oz',NULL,0.000),(361,35,28,'22oz',NULL,1.000),(362,36,27,'',NULL,1.000),(363,36,27,'22oz',NULL,0.000),(364,36,28,'22oz',NULL,1.000),(365,37,27,'',NULL,1.000),(366,37,27,'22oz',NULL,0.000),(367,37,28,'22oz',NULL,1.000),(368,38,27,'',NULL,1.000),(369,38,27,'22oz',NULL,0.000),(370,38,28,'22oz',NULL,1.000),(371,39,27,'',NULL,1.000),(372,39,27,'22oz',NULL,0.000),(373,39,28,'22oz',NULL,1.000),(374,40,27,'',NULL,1.000),(375,40,27,'22oz',NULL,0.000),(376,40,28,'22oz',NULL,1.000),(377,41,27,'',NULL,1.000),(378,41,27,'22oz',NULL,0.000),(379,41,28,'22oz',NULL,1.000),(384,42,1,'',NULL,0.100),(385,42,18,'',NULL,0.150),(386,42,26,'',NULL,0.100),(387,42,27,'',NULL,1.000),(388,3,1,'',NULL,0.180),(389,3,1,'22oz',NULL,0.248),(390,3,3,'',NULL,0.018),(391,3,3,'22oz',NULL,0.025),(392,3,27,'',NULL,1.000),(393,3,27,'22oz',NULL,0.000),(394,3,28,'22oz',NULL,1.000),(395,43,27,'',NULL,1.000),(396,43,14,'',NULL,0.180);
/*!40000 ALTER TABLE `product_ingredients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary view structure for view `product_rating_summary`
--

DROP TABLE IF EXISTS `product_rating_summary`;
/*!50001 DROP VIEW IF EXISTS `product_rating_summary`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `product_rating_summary` AS SELECT
 1 AS `product_id`,
 1 AS `product_name`,
 1 AS `image_path`,
 1 AS `category_name`,
 1 AS `total_ratings`,
 1 AS `avg_rating`,
 1 AS `five_star`,
 1 AS `four_star`,
 1 AS `three_star`,
 1 AS `two_star`,
 1 AS `one_star`,
 1 AS `total_sold`*/;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `product_ratings`
--

DROP TABLE IF EXISTS `product_ratings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_ratings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `feedback_id` int unsigned NOT NULL COMMENT 'Links to order_feedback.id',
  `order_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `student_id` int unsigned DEFAULT NULL,
  `faculty_id` int unsigned DEFAULT NULL,
  `rating` tinyint NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_order` (`product_id`,`order_id`),
  KEY `fk_pr_feedback` (`feedback_id`),
  KEY `fk_pr_order` (`order_id`),
  KEY `idx_pr_product` (`product_id`),
  KEY `idx_pr_student` (`student_id`),
  KEY `idx_pr_rating` (`rating`),
  KEY `fk_pr_faculty` (`faculty_id`),
  CONSTRAINT `fk_pr_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`),
  CONSTRAINT `fk_pr_feedback` FOREIGN KEY (`feedback_id`) REFERENCES `order_feedback` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_ratings`
--

LOCK TABLES `product_ratings` WRITE;
/*!40000 ALTER TABLE `product_ratings` DISABLE KEYS */;
INSERT INTO `product_ratings` VALUES (1,2,121,7,1,NULL,5,'2026-10-26 08:34:27'),(2,3,122,33,1,NULL,5,'2026-10-26 09:00:41'),(3,4,115,9,1,NULL,5,'2026-10-26 09:00:50'),(4,5,113,1,1,NULL,5,'2026-10-26 09:00:56'),(5,6,111,7,1,NULL,5,'2026-10-26 09:01:01'),(6,7,110,29,1,NULL,5,'2026-10-26 09:01:06'),(7,8,109,4,1,NULL,5,'2026-10-26 09:01:14'),(8,9,101,7,1,NULL,5,'2026-10-26 09:01:21'),(9,10,98,32,1,NULL,5,'2026-10-26 09:01:28'),(10,11,97,41,1,NULL,5,'2026-10-26 09:01:37'),(11,12,91,8,1,NULL,5,'2026-10-26 09:01:42'),(12,13,94,31,1,NULL,4,'2026-10-26 09:01:53'),(13,14,90,33,1,NULL,5,'2026-10-26 09:02:03'),(14,15,123,30,1,NULL,4,'2026-10-26 09:04:23'),(15,16,124,4,1,NULL,4,'2026-10-26 09:13:26'),(16,17,125,15,1,NULL,5,'2026-10-26 09:38:19'),(17,18,127,33,1,NULL,4,'2026-10-26 14:30:26'),(18,19,135,33,1,NULL,5,'2026-10-27 11:27:39'),(19,20,136,2,1,NULL,5,'2026-10-27 12:31:06'),(20,21,149,33,1,NULL,5,'2026-10-29 15:18:10'),(21,21,149,30,1,NULL,5,'2026-10-29 15:18:10'),(22,22,150,33,1,NULL,5,'2026-10-29 15:18:18'),(23,23,151,29,1,NULL,4,'2026-10-29 15:24:18');
/*!40000 ALTER TABLE `product_ratings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_sugar_recipes`
--

DROP TABLE IF EXISTS `product_sugar_recipes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_sugar_recipes` (
  `product_id` int unsigned NOT NULL,
  `size_label` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `inventory_item_id` int unsigned NOT NULL,
  `recipe_unit` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `full_sugar_qty` decimal(12,3) NOT NULL,
  `less_sugar_qty` decimal(12,3) NOT NULL,
  `half_sugar_qty` decimal(12,3) NOT NULL,
  `no_sugar_qty` decimal(12,3) NOT NULL DEFAULT '0.000',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`,`size_label`),
  KEY `idx_product_sugar_inventory_item` (`inventory_item_id`),
  CONSTRAINT `fk_product_sugar_recipe_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_product_sugar_recipe_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_sugar_recipes`
--

LOCK TABLES `product_sugar_recipes` WRITE;
/*!40000 ALTER TABLE `product_sugar_recipes` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_sugar_recipes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_sweetness_levels`
--

DROP TABLE IF EXISTS `product_sweetness_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_sweetness_levels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `size_label` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sweetness_percent` tinyint unsigned NOT NULL,
  `label` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` tinyint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_sweetness_level` (`product_id`,`size_label`,`sweetness_percent`),
  KEY `idx_product_sweetness_enabled` (`product_id`,`size_label`,`is_enabled`,`sort_order`),
  CONSTRAINT `fk_product_sweetness_level_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_sweetness_levels`
--

LOCK TABLES `product_sweetness_levels` WRITE;
/*!40000 ALTER TABLE `product_sweetness_levels` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_sweetness_levels` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_sweetness_recipes`
--

DROP TABLE IF EXISTS `product_sweetness_recipes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_sweetness_recipes` (
  `sweetness_level_id` int unsigned NOT NULL,
  `inventory_item_id` int unsigned NOT NULL,
  `recipe_unit` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dispense_label` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity_per_dispense` decimal(12,3) DEFAULT NULL,
  `quantity_per_drink` decimal(12,3) NOT NULL DEFAULT '0.000',
  PRIMARY KEY (`sweetness_level_id`,`inventory_item_id`),
  KEY `idx_product_sweetness_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_product_sweetness_recipe_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_product_sweetness_recipe_level` FOREIGN KEY (`sweetness_level_id`) REFERENCES `product_sweetness_levels` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_sweetness_recipes`
--

LOCK TABLES `product_sweetness_recipes` WRITE;
/*!40000 ALTER TABLE `product_sweetness_recipes` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_sweetness_recipes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int unsigned NOT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `has_sizes` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = show Small/Medium/Large size picker',
  `has_sugar` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = show sugar level picker',
  `has_addons` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = show add-ons checkboxes',
  `price` decimal(8,2) NOT NULL,
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT '1',
  `is_signature` tinyint(1) NOT NULL DEFAULT '0',
  `is_new_arrival` tinyint(1) NOT NULL DEFAULT '0',
  `spotlight_pinned` tinyint(1) NOT NULL DEFAULT '0',
  `spotlight_pinned_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_product_category` (`category_id`),
  KEY `idx_products_archived` (`archived_at`),
  KEY `idx_products_signature_menu` (`is_signature`,`is_available`,`archived_at`),
  KEY `idx_products_new_arrival_menu` (`is_new_arrival`,`is_available`,`created_at`),
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (1,2,'Salt Coffee Kluea','',1,1,0,145.00,'5b5668ceb80c88c0f5bfd8b48e055234.jpg',1,0,0,0,NULL,'2026-04-28 19:11:46','2026-04-28 19:11:46',NULL),(2,2,'Vanilla Cold Foam','',1,1,0,145.00,'8407445eb927a656b65b89cb95b9706e.jpg',1,0,0,0,NULL,'2026-04-28 19:11:46','2026-04-28 19:11:46',NULL),(3,2,'Barista Choice','',1,1,0,15500.00,NULL,1,0,0,0,NULL,'2026-04-28 19:11:46','2026-10-29 16:53:26',NULL),(4,2,'Chocolate Hazelnut','',1,1,0,145.00,'41c8abdc5525fa6aa505b3df6323d992.jpg',1,0,0,0,NULL,'2026-04-28 19:11:46','2026-10-28 21:28:11',NULL),(5,2,'Tiramisu Latte','',1,1,0,145.00,'f5f5588d1adb9db3e61af166a9137c69.webp',1,0,0,0,NULL,'2026-04-28 19:11:46','2026-04-28 19:11:46',NULL),(6,2,'Biscoff Latte','',1,1,0,155.00,'b12ca8f51705c25bc422d8c5db7250f0.jpg',1,0,0,0,NULL,'2026-04-28 19:11:46','2026-10-28 21:28:08',NULL),(7,3,'Americano','',1,1,0,75.00,'e872e618806fdd77b5dfcf94574304aa.webp',1,0,0,0,NULL,'2026-04-28 19:21:02','2026-04-28 19:21:02',NULL),(8,3,'Cappuccino','',1,1,0,85.00,'c78b9446ef02ee615ca2d7c6f06ada6f.jpg',1,0,0,0,NULL,'2026-04-28 19:21:55','2026-04-28 19:21:55',NULL),(9,3,'Vietnamese','',1,1,0,95.00,'91a778e2a35a18eaf43db18b6e1955ee.webp',1,0,0,0,NULL,'2026-04-28 19:22:52','2026-04-28 19:22:52',NULL),(10,3,'Hot Mocha','',1,1,0,105.00,'77e0db82181247ec1c2fbe194c50b52f.png',1,0,0,0,NULL,'2026-04-28 20:01:11','2026-04-28 20:01:11',NULL),(11,3,'White Mocha','',1,1,0,110.00,'f574da67b282aae975f29d9752da7baf.jpg',1,0,0,0,NULL,'2026-04-28 20:05:34','2026-04-28 20:05:45',NULL),(12,3,'Hot Salted Latte','',1,1,0,110.00,'1a987a0657182d0bc17adc1f8a0f27e0.jpg',1,0,0,0,NULL,'2026-04-28 20:06:40','2026-04-28 20:06:40',NULL),(13,3,'Hot Caramel Macchiato','',1,1,0,110.00,'5907369f84859e186588e84d540b2a3e.jpg',1,0,0,0,NULL,'2026-04-28 20:07:24','2026-04-28 20:07:24',NULL),(14,3,'Hot Hazelnut','',1,1,0,105.00,'b3b5152f12c144012ac9443fb0ddc7a2.webp',1,0,0,0,NULL,'2026-04-28 20:09:51','2026-04-28 20:09:51',NULL),(15,3,'Hot Vanilla','',1,1,0,105.00,'2352288ba9446ae7b8b2300e041b4c96.jpg',1,0,0,0,NULL,'2026-04-28 20:10:29','2026-04-28 20:10:29',NULL),(16,3,'Matcha','',1,1,0,120.00,'6124719ed39e98ce8c9423ab34960257.webp',1,0,0,0,NULL,'2026-04-28 20:12:01','2026-06-09 15:18:12',NULL),(17,4,'Flat White','',1,1,0,85.00,'39ad7d6d55f6a3433cafeb27ae472182.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:14:05',NULL),(18,4,'Iced Americano','',1,1,0,65.00,'afb1df4b4869433ac55afd910d7a861a.webp',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:13:47',NULL),(19,4,'Iced Latte','',1,1,0,95.00,'510b8e568ea333ea9ee29010cf4be9fb.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:14:17',NULL),(20,4,'Spanish Latte','',1,1,0,115.00,'706d8c0e0326d2bac68e1b8b0201a195.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-04-28 20:21:43',NULL),(21,4,'Iced Mocha','',1,1,0,125.00,'22ebfad9dae580d58ff8412dfb5824c6.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:16:48',NULL),(22,4,'Vanilla Iced','',1,1,0,115.00,'9c715a08505c00d7ef2409c8ff088249.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:14:50',NULL),(23,4,'White Mocha Latte','',1,1,0,125.00,'125b5bc50b05df32409e32af3814ca47.png',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:16:07',NULL),(24,4,'Caramel Macchiato','',1,1,0,125.00,'503311bfbbcf7428a7c234922aa4a4e9.jpg',1,0,0,0,NULL,'2026-04-28 20:21:43','2026-06-09 15:15:36',NULL),(25,4,'Hazelnut Latte','',1,1,0,125.00,'9b2f4c5477373c3592f31f895496901f.jpg',1,0,0,0,NULL,'2026-04-28 20:24:47','2026-06-09 15:15:23',NULL),(26,4,'Salted Caramel Latte','',1,1,0,125.00,'6c1cf7a7e6ab59bd7164dc9e73c52aec.jpg',1,0,0,0,NULL,'2026-04-28 20:25:10','2026-06-09 15:16:34',NULL),(27,4,'Vietnamese Ice','',1,1,0,120.00,'0ab9c6e6acd937e93bd6c9e9d8d57bf7.jpg',1,0,0,0,NULL,'2026-04-28 20:25:33','2026-06-09 15:15:07',NULL),(28,6,'White Matcha','',1,1,0,145.00,'10e3617bf156dc2ab3d26f10db31443b.jpg',1,0,0,0,NULL,'2026-04-28 22:05:03','2026-06-09 15:19:29',NULL),(29,6,'Matcha Sea Salt','',1,1,0,135.00,'4af41071142a32e1179632ef2cb32622.jpg',1,0,0,0,NULL,'2026-04-28 22:05:03','2026-06-09 15:20:18',NULL),(30,6,'Espresso Matcha','',1,1,0,135.00,'32eb31755222089f976b24c93eb4fbd2.jpg',1,0,0,0,NULL,'2026-04-28 22:05:03','2026-10-28 21:28:13',NULL),(31,6,'Strawberry Matcha','',1,1,0,145.00,'9d12e567f8ca4a8f9c5bcf5ae8db9e41.jpg',1,0,0,0,NULL,'2026-04-28 22:05:03','2026-04-28 22:05:03',NULL),(32,6,'Matcha Latte','',1,1,0,125.00,'916f11b41fa6e6d72daeb7516544aa80.webp',1,0,0,0,NULL,'2026-04-28 22:05:03','2026-06-09 15:19:44',NULL),(33,7,'Dark Chocolate','',1,1,0,105.00,'6ab6ec1dc71d89bd747e1ba4ad8b3fc5.jpg',1,0,0,0,NULL,'2026-04-28 22:07:09','2026-04-28 22:07:09',NULL),(34,8,'Cookies and Cream','',1,1,0,79.00,'da408520ce4194470dd746612e3a86d1.jpg',1,0,0,0,NULL,'2026-04-28 22:11:04','2026-04-28 22:11:04',NULL),(35,8,'Dark Chocolate','',1,1,0,79.00,'2c9c1d8f49cedd401eb540e83bfec567.jpg',1,0,0,0,NULL,'2026-04-28 22:11:04','2026-04-28 22:11:04',NULL),(36,8,'Okinawa','',1,1,0,79.00,'738599dbae4bdd3f37d20dfe6f7a3f00.webp',1,0,0,0,NULL,'2026-04-28 22:11:04','2026-04-28 22:11:04',NULL),(37,8,'Wintermelon','',1,1,0,79.00,'897cef8a82fb5c148346b1f40d2b0322.jpg',1,0,0,0,NULL,'2026-04-28 22:11:04','2026-04-28 22:11:04',NULL),(38,9,'Blueberry','',1,1,0,55.00,'13c8cc02dd90f85a391b4f2e02bfd786.jpg',1,0,0,0,NULL,'2026-04-28 22:14:23','2026-04-28 22:14:23',NULL),(39,9,'Strawberry','',1,1,0,55.00,'cfebedbde285a1874d77bafbe91422f6.jpg',1,0,0,0,NULL,'2026-04-28 22:14:23','2026-04-28 22:14:23',NULL),(40,9,'Green Apple','',1,1,0,55.00,'8bc2e1413e39e46e6ebca52c4a166d54.jpg',1,0,0,0,NULL,'2026-04-28 22:14:23','2026-04-28 22:14:23',NULL),(41,9,'Lychee','',1,1,0,55.00,'2698973bb550472079b9fcf46471b2d9.webp',1,0,0,0,NULL,'2026-04-28 22:14:23','2026-04-28 22:14:23',NULL),(42,2,'Rowee','',1,1,0,1000.00,'6cf9ad87c04487959e44e51f1dd4e61e.png',1,0,0,1,'2026-10-26 23:59:59','2026-10-26 15:29:38','2026-10-26 21:13:25','2026-10-26 21:13:25'),(43,9,'Eugene Drinks','ready to drink',1,0,0,40.00,'b4fe7d2df2cced957c0d08ef5f1dddde.png',1,0,0,1,NULL,'2026-10-29 16:50:32','2026-10-31 11:18:20','2026-10-31 11:18:20');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `refund_requests`
--

DROP TABLE IF EXISTS `refund_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refund_requests` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `admin_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `reviewed_by` int unsigned DEFAULT NULL COMMENT 'admin.id',
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_refund_order` (`order_id`),
  KEY `fk_refund_student` (`student_id`),
  KEY `fk_refund_admin` (`reviewed_by`),
  CONSTRAINT `fk_refund_admin` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`),
  CONSTRAINT `fk_refund_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `fk_refund_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `refund_requests`
--

LOCK TABLES `refund_requests` WRITE;
/*!40000 ALTER TABLE `refund_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `refund_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `registration_conflict_reports`
--

DROP TABLE IF EXISTS `registration_conflict_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `registration_conflict_reports` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_type` enum('student','faculty') COLLATE utf8mb4_unicode_ci NOT NULL,
  `school_id_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','resolved','dismissed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `account_id` int unsigned DEFAULT NULL,
  `reviewed_by` int unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `resolution_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conflict_status_created` (`status`,`created_at`),
  KEY `idx_conflict_claimed_id` (`user_type`,`school_id_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `registration_conflict_reports`
--

LOCK TABLES `registration_conflict_reports` WRITE;
/*!40000 ALTER TABLE `registration_conflict_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `registration_conflict_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `version` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `checksum` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES ('2026_09_26_add_spotlight_to_products.sql','fb0ae4352a8fdca74ddb212baeb59dad6fffcb6f6544a7e61fd6d12f2df829a0','2026-10-19 08:48:57'),('2026_09_29_add_supplier_to_inventory_log.sql','e93bf1c8f4dd9781820c826c7a26b25eacc615a705586d8d8a130d63b2d60ea5','2026-10-19 08:48:57'),('2026_10_06_add_recipient_to_payments.sql','90c49b966d7e9f4bfdd156b98990efece6a809630d03fac159edc9cc764d7cfc','2026-10-19 08:48:57'),('2026_10_08_add_shared_cash_drawer.sql','186710640b62d1818ba9283b17fcf4da4293a6a0f40ed922979425c8893f0335','2026-10-19 08:48:57'),('2026_10_08_require_two_cashier_handoff_confirmation.sql','c246a1909c46677ece15d7c96b72515c352b71718e3aaa161a5a4f5ecc2305e8','2026-10-19 08:48:57'),('2026_10_08_track_cashier_session_activity.sql','39dfd320bf26f3a6d841a7346bc453db3e3428e81b97c0b80caf8a1de50a55e5','2026-10-19 08:48:57'),('2026_10_09_add_product_recipes_and_order_deductions.sql','c006ebc87205607e865d5d88588fb20a90f0fb6c3206d2a1152f5f581b87a7be','2026-10-19 08:48:57'),('2026_10_11_add_inventory_reservations.sql','66ddaaab6b082f7644118c6fb1fb25c2c55d555d643abeab40b5edcc8c09b4df','2026-10-19 08:48:57'),('2026_10_11_add_loyalty_points.sql','9a6321c814e1f263d1b2b0f58e1bd95d01b36b5a3fb06742d3942fc6b9990341','2026-10-19 08:48:57'),('2026_10_19_add_addon_inventory_recipes.sql','2fcc0720a68cb86d5b5aca3abcab3bb522cfd23d7f392cb3a8e983422efb6c7c','2026-10-19 08:48:57'),('2026_10_20_harden_order_integrity.sql','27afd682bc45d884f77e6c83a1ea26b4c055ccdf867b4617229d9d7065c320d8','2026-10-19 08:49:03'),('2026_10_21_add_audited_drawer_reopen.sql','e7a3297a80b3361c782ece0358a51c15e63ebed3b46f5dc2f123074e57f381ee','2026-10-23 10:05:07'),('2026_10_21_admin_controls_drawer_open_and_reopen.sql','7b45980dd9933b8c50334ba3e32a785a6e30eb388bba01d6d8ccebc9977c9179','2026-10-23 10:05:07'),('2026_10_23_add_paymongo_gateway.sql','13c81db5e1b7724d046b3aff6c16de26256935a92879f06afeab28add3c6fb04','2026-10-23 10:05:07'),('2026_10_23_high_priority_improvements.sql','9bec7b5030fd5a6884f4d76afbf7aff4e0cffb87291d21cd623e10245eae8aaa','2026-10-23 10:05:13'),('2026_10_23_manage_inventory_categories.sql','e34297a738c6edbfe47e77c0c1a1adabef1f898c8cb264ad726129219c5d987d','2026-10-23 10:05:13'),('2026_10_25_add_registration_conflict_recovery.sql','aeed1239f0f35606a0e065c5f62b2e885a1f96b6fd729882b42b5bd9f665d1d2','2026-10-25 10:14:35'),('2026_10_25_admin_loyalty_drink_rewards.sql','267253d2d984274ba37ee697af6c871f8089f49eaab0aa29ceffbd2fb9595320','2026-10-25 19:33:12'),('2026_10_25_fix_cashier_duplicates_and_soft_delete.sql','4e8b8ddfffdbc121b2fb06fbd85cac9a9bd18931faa167f98743d7ade50d545c','2026-10-25 19:33:12'),('2026_10_25_repair_missing_payment_recipient_columns.sql','68e2234033e3f1d3a5245dd052159f809b1a4bdec9b41be32bdf265d0f3c00f2','2026-10-25 19:33:12'),('2026_10_26_archive_admin_records.sql','247986be0d70a2d692cba2f9120fcf91206729c6950733e0867d3b7935977dba','2026-10-26 21:11:16'),('2026_10_26_fix_feedback_faculty_support.sql','5f6809aed2393adabd4400b7e56f9d5ff5e5f7d1404cbb83511565e31f26a5af','2026-10-26 21:11:16'),('2026_10_28_add_asap_preparation_workload_limit.sql','b3b6c33c3928d1451877b7510e24b31b4ff1da0bd767e82ff24e49a64f18f9c0','2026-10-28 21:16:01'),('2026_10_28_add_inventory_cost_snapshots.sql','dc3f65f3cb8b7b2d169da31b9283ad603b15b5f03cc5601b37352a9c987f5ed6','2026-10-28 11:33:17'),('2026_10_28_add_order_cancellation_workflow.sql','908538a004f540ae76b4c132bf13c4abe3312aa47e3e1fb29f7700b939d1b3af','2026-10-28 01:06:42'),('2026_10_28_add_refund_destination_details.sql','0b1a19ec5b20b2e0169555e82395403c05a4094d9e5d51400a58feb2c3504261','2026-10-28 01:56:37'),('2026_10_28_add_walkin_preparation_tracking.sql','476e2ccaaf6fc1d671f29f4484744693b8c176e120004c56b9a079032868bd8c','2026-10-28 21:01:32'),('2026_10_29_set_default_asap_order_quantity_limit.sql','17c9b93aaf38e087728cded702edc08707fad0efd86b329d0b3830f65552a3e9','2026-11-11 12:33:11'),('2026_11_01_product_specific_addon_recommendations.sql','4b6d091c4d8b3d7039993ca1254cfb87b480364f0c9188b6c1f64ff8d8ff9410','2026-11-11 12:33:11'),('2026_11_02_backfill_addon_snapshot_subtotals.sql','c572dc7550cb3a553c6fab0aed4dafe70c001188bc8f2597dcce796cf3b17500','2026-11-11 12:33:11'),('2026_11_03_inventory_movement_stock_snapshots.sql','8dc64709680a5b851532597f1935d0c9d7805b989ab3748127ecd5cabe3908df','2026-11-11 12:33:11'),('2026_11_04_inventory_unit_conversions.sql','f1c689397c8d47ea15da983d348d4450d5e3a4ef8193b1d4a5476faf4bb04ffd','2026-11-11 12:33:11'),('2026_11_05_inventory_batches_fefo.sql','a4c9b6e14e7e6e30efaabb0856b2c7170a08ea467fb1cd121e77bd9a50542148','2026-11-11 12:33:12'),('2026_11_06_add_privilege_discount_breakdown.sql','fc1bb919edb019ca23dfc4ff669e10fdf57f479d2f92471e42609ae47e54b9f1','2026-11-11 12:33:12'),('2026_11_06_inventory_suppliers.sql','c2eb0b23b7830edcabea551954ca43a0428585317e9b8c15909072922d46ec3b','2026-11-11 12:33:12'),('2026_11_07_inventory_purchase_orders.sql','a57be778a7349112d52325bb9329b0a9ac3af21ae6e66af54019419c970a49bf','2026-11-11 12:33:12'),('2026_11_08_inventory_waste_tracking.sql','3e9b05dab0e15b454ca8af739339a1aee8e0d282a402a959252d596c4e7fc7f4','2026-11-11 12:33:12'),('2026_11_09_add_signature_and_new_arrival_flags.sql','9e03d7f1a40402398f94c7014f34e05435173bb33b0257de7a2d662f0ea67148','2026-11-11 12:33:13'),('2026_11_09_repair_missing_spotlight_product_columns.sql','6cde043d555ebf19498e0a7f0813a657d84afe8e89e6642946964f9313246a10','2026-11-11 12:33:59'),('2026_11_10_add_product_sugar_inventory_recipes.sql','2a8c0efdd4266cd2f1cbda2b6e20855ed26595aa187dfb1c6bdd5d611dbc775b','2026-12-01 13:25:45'),('2026_11_10_quantity_based_sweetness.sql','5a6016c625ad04f0ea5e41b00eb59d810bd672df13900c6749a69c76a41cbdbc','2026-12-01 13:25:46'),('2026_11_10_remove_unused_supplier_purchase_order_tables.sql','1c69f0bf9c638bdd21348cfc0cbc81de62151051e8b4bb1c20eaf3a1cfb10f2f','2026-11-11 12:34:00'),('2026_11_11_add_manual_gcash_proofs.sql','c2b63403fa9beafa320828e0f3ea68355d39875c7b7c95276d77ec250a3d8cd7','2026-12-01 13:25:46'),('2026_11_12_sweetener_dispense_measures.sql','268901098305956f423904ba4a91bca0bc52072e592530480cb07373bf1ae021','2026-12-01 13:25:46');
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `size_options`
--

DROP TABLE IF EXISTS `size_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `size_options` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(30) NOT NULL,
  `price_adjustment` decimal(8,2) NOT NULL DEFAULT '0.00',
  `sort_order` tinyint NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_size_options_archived` (`archived_at`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `size_options`
--

LOCK TABLES `size_options` WRITE;
/*!40000 ALTER TABLE `size_options` DISABLE KEYS */;
INSERT INTO `size_options` VALUES (1,'16oz',0.00,1,1,NULL),(2,'22oz',20.00,2,1,NULL);
/*!40000 ALTER TABLE `size_options` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `students` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_id_no` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `course` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT '0',
  `email_verified_at` datetime DEFAULT NULL,
  `registration_expires_at` datetime DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt hash',
  `id_declaration` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Student agreed to ID declaration',
  `privacy_notice_accepted_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `no_show_count` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id_no` (`student_id_no`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `students`
--

LOCK TABLES `students` WRITE;
/*!40000 ALTER TABLE `students` DISABLE KEYS */;
INSERT INTO `students` VALUES (1,'Jhulmar Bregonia','2316-02097C','BS Information Technology','zxc.jhulmar@gmail.com',1,'2026-04-28 19:55:58',NULL,'$2y$12$egtJRayCJT3zHqCWw.8jSOlD1Vsw43oiB.3k9NYoJARkg8LlVlURq',1,NULL,1,'2026-04-28 19:55:18','2026-04-28 19:55:58',0),(2,'Khit Dela Cruz','2216-00419C','BS Hospitality Management','delacruzkhitm@gmail.com',1,'2026-06-10 10:10:55',NULL,'$2y$12$.o.5on9GZjHu7DMk69rK8uDvYFXtftSo5gWnUZ44qUafi58B68A4C',1,NULL,1,'2026-06-10 10:09:28','2026-06-10 10:10:55',0),(3,'Gabriel Joseph N. De Ramos','2316-02173C','Infotech','gabrielj.deramos09@gmail.com',1,'2026-10-09 20:58:10',NULL,'$2y$12$aHYLhvh/rF/3AT2IbKfuRergdC4OJTnPzy1J40I2agUcXDu3/l2w2',1,NULL,1,'2026-10-09 20:57:03','2026-10-09 20:58:10',0),(4,'Expired registration','EXPIRED-4-2717D0E2','','expired-4-2717d0e2@invalid.local',0,NULL,NULL,'!expired!2717D0E2',1,NULL,0,'2026-10-22 18:24:05','2026-10-25 10:49:12',0),(5,'Kyla Arabella D. Harina','2316-02169C','','harina.ara.eccbsinfotech@gmail.com',1,'2026-10-22 18:26:09',NULL,'$2y$12$UmXR.sXfF4Gw2oZYre4cS.0sbEEdhejIbifELjI/c8KCzoRsLXpPy',1,NULL,1,'2026-10-22 18:25:37','2026-10-22 18:26:09',0);
/*!40000 ALTER TABLE `students` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'kapehan_db'
--

--
-- Dumping routines for database 'kapehan_db'
--

--
-- Final view structure for view `product_rating_summary`
--

/*!50001 DROP VIEW IF EXISTS `product_rating_summary`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `product_rating_summary` AS select `p`.`id` AS `product_id`,`p`.`name` AS `product_name`,`p`.`image_path` AS `image_path`,`c`.`name` AS `category_name`,count(`pr`.`id`) AS `total_ratings`,round(avg(`pr`.`rating`),2) AS `avg_rating`,sum((`pr`.`rating` = 5)) AS `five_star`,sum((`pr`.`rating` = 4)) AS `four_star`,sum((`pr`.`rating` = 3)) AS `three_star`,sum((`pr`.`rating` = 2)) AS `two_star`,sum((`pr`.`rating` = 1)) AS `one_star`,coalesce((select sum(`od`.`quantity`) from `order_details` `od` where (`od`.`product_id` = `p`.`id`)),0) AS `total_sold` from ((`products` `p` left join `categories` `c` on((`p`.`category_id` = `c`.`id`))) left join `product_ratings` `pr` on((`pr`.`product_id` = `p`.`id`))) group by `p`.`id`,`p`.`name`,`p`.`image_path`,`c`.`name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-01 13:29:28
