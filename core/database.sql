-- MySQL dump 10.16  Distrib 10.1.32-MariaDB, for Win32 (AMD64)
--
-- Host: localhost    Database: cems_ustp
-- ------------------------------------------------------
-- Server version	10.1.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_role` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` enum('approval','release','user','penalty','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `action` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_id` int(11) DEFAULT NULL,
  `target_label` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_cat_time` (`category`,`created_at`),
  KEY `idx_audit_actor` (`actor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `borrowing_requests`
--

DROP TABLE IF EXISTS `borrowing_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `borrowing_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `request_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `borrow_type` enum('standard','temporary') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'standard',
  `user_id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT '1',
  `purpose` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `room_destination` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `borrow_date` datetime DEFAULT NULL,
  `expected_return_date` datetime NOT NULL,
  `actual_return_date` datetime DEFAULT NULL,
  `received_by` int(11) DEFAULT NULL,
  `status` enum('Pending','Faculty Approval','Approved','Rejected','Borrowed','Returned','Overdue','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `faculty_approval_status` enum('Pending','Approved','Rejected','N/A','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'N/A',
  `faculty_id` int(11) DEFAULT NULL,
  `faculty_remarks` text COLLATE utf8mb4_unicode_ci,
  `faculty_approval_date` datetime DEFAULT NULL,
  `custodian_id` int(11) DEFAULT NULL,
  `custodian_approval_status` enum('Pending','Approved','Rejected','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `custodian_remarks` text COLLATE utf8mb4_unicode_ci,
  `custodian_approval_date` datetime DEFAULT NULL,
  `released_serial` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `released_by` int(11) DEFAULT NULL,
  `released_at` datetime DEFAULT NULL,
  `condition_before` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `condition_after` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `damage_description` text COLLATE utf8mb4_unicode_ci,
  `damage_remarks` text COLLATE utf8mb4_unicode_ci,
  `penalty_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'No Penalty',
  `terms_accepted` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_code` (`request_code`),
  KEY `fk_br_faculty` (`faculty_id`),
  KEY `idx_br_custodian` (`custodian_id`),
  KEY `idx_br_released_by` (`released_by`),
  KEY `idx_br_received_by` (`received_by`),
  KEY `borrowing_requests_ibfk_1` (`user_id`),
  KEY `borrowing_requests_ibfk_2` (`equipment_id`),
  KEY `idx_br_status_due` (`status`,`expected_return_date`),
  CONSTRAINT `borrowing_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `borrowing_requests_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`),
  CONSTRAINT `fk_br_custodian` FOREIGN KEY (`custodian_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_br_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_br_received_by` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_br_released_by` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `borrowing_requests`
--

LOCK TABLES `borrowing_requests` WRITE;
/*!40000 ALTER TABLE `borrowing_requests` DISABLE KEYS */;
INSERT INTO `borrowing_requests` VALUES (1,'TXN-20261110-7678','temporary',16,3,1,'Classroom & Laboratory Session','CL - 1','2026-11-10 14:53:38','2026-11-10 14:53:38','2026-11-10 15:53:38','2026-11-10 14:56:47',20,'Returned','Approved',19,'Walk-in counter checkout: Student instructed/authorized by supervising faculty.','2026-11-10 14:53:38',20,'Approved',NULL,'2026-11-10 14:53:38','08765',20,'2026-11-10 14:53:38','Good','Good',NULL,NULL,'No Penalty',1,'2026-11-10 06:53:38'),(2,'TXN-20261110-9970','temporary',17,2,1,'Classroom & Laboratory Session','CL - 1','2026-11-10 15:20:37','2026-11-10 15:20:37','2026-11-10 16:20:37',NULL,NULL,'Overdue','N/A',NULL,NULL,NULL,20,'Approved',NULL,'2026-11-10 15:20:37','12345',20,'2026-11-10 15:20:37','Good',NULL,NULL,NULL,'No Penalty',1,'2026-11-10 07:20:37'),(3,'TXN-20261110-3753','temporary',17,3,1,'Classroom & Laboratory Session','AVR','2026-11-10 16:42:43','2026-11-10 16:42:43','2026-11-10 17:42:43',NULL,NULL,'Overdue','Approved',19,'Walk-in counter checkout: Student instructed/authorized by supervising faculty.','2026-11-10 16:42:43',20,'Approved',NULL,'2026-11-10 16:42:43','KY - 001',20,'2026-11-10 16:42:43','Good',NULL,'Late Return / Overdue Violation: Overdue',NULL,'Pending Assessment',1,'2026-11-10 08:42:43'),(4,'TXN-20261114-7943','standard',19,4,1,'Laboratory Activity','CL - 2','2026-11-14 18:24:05','2026-11-14 11:24:05','2026-11-14 17:00:00',NULL,NULL,'Pending','N/A',NULL,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'No Penalty',1,'2026-11-14 10:24:05'),(5,'TXN-20261114-8090','standard',16,1,1,'Thesis / Capstone Research','AVR','2026-11-14 18:25:52','2026-11-14 11:25:52','2026-11-14 19:00:00',NULL,NULL,'Cancelled','Cancelled',19,NULL,NULL,NULL,'Cancelled',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'No Penalty',1,'2026-11-14 10:25:52');
/*!40000 ALTER TABLE `borrowing_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `damage_loss_records`
--

DROP TABLE IF EXISTS `damage_loss_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `damage_loss_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `record_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `borrowing_request_id` int(11) NOT NULL,
  `violation_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT 'Damage / Loss Incident',
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `penalty_action` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT 'Property Office Assessment',
  `penalty_status` enum('No Penalty','Pending Assessment','Assessed','Settled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending Assessment',
  `resolution_notes` text COLLATE utf8mb4_unicode_ci,
  `resolved_at` datetime DEFAULT NULL,
  `recorded_by` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `record_code` (`record_code`),
  KEY `borrowing_request_id` (`borrowing_request_id`),
  KEY `idx_dlr_status` (`penalty_status`),
  CONSTRAINT `damage_loss_records_ibfk_1` FOREIGN KEY (`borrowing_request_id`) REFERENCES `borrowing_requests` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `damage_loss_records`
--

LOCK TABLES `damage_loss_records` WRITE;
/*!40000 ALTER TABLE `damage_loss_records` DISABLE KEYS */;
INSERT INTO `damage_loss_records` VALUES (1,'DLR-20261114-4634',3,'Late Return / Overdue Violation','Overdue','Warning / First Offense Notice','Pending Assessment','Notified',NULL,'Jimvy P. Salise','2026-11-14 09:44:36');
/*!40000 ALTER TABLE `damage_loss_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment`
--

DROP TABLE IF EXISTS `equipment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_quantity` int(11) NOT NULL DEFAULT '1',
  `available_quantity` int(11) NOT NULL DEFAULT '1',
  `condition_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'Good',
  `status` enum('Available','Unavailable','Under Maintenance') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Available',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `restriction` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT 'None',
  `location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_eq_active_status` (`is_active`,`status`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment`
--

LOCK TABLES `equipment` WRITE;
/*!40000 ALTER TABLE `equipment` DISABLE KEYS */;
INSERT INTO `equipment` VALUES (1,'PRJ - 001','Epson  Projector','Audio/Visual','Features: Built-in iProjection Moderator, 1.6x optical zoom, lamp life up to 17,000 hours in Eco mode.','uploads/equipment/PRJ-001_1794292440.webp',1,1,'Good','Available',1,'Faculty Approval Required for Students','','2026-11-10 06:34:00'),(2,'RMT - 001','AC Remote','Laboratory & Instrument','Comlab Remote','uploads/equipment/RMT-001_1794292535.jfif',1,0,'Good','Available',1,'None','','2026-11-10 06:35:35'),(3,'KY - 001','COMLAB 1 KEY','Facility and Keys','CL 1 KEY','uploads/equipment/KY-001_1794292578.webp',1,0,'Good','Available',1,'None','','2026-11-10 06:36:18'),(4,'KY - 002','COMLAB 2 KEY','Facility and Keys','CL 2 KEY','uploads/equipment/KY-002_1794292630.webp',1,1,'Good','Available',1,'None','','2026-11-10 06:37:10');
/*!40000 ALTER TABLE `equipment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_logs`
--

DROP TABLE IF EXISTS `inventory_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `equipment_id` int(11) NOT NULL,
  `action_type` enum('Stock In','Stock Out','Maintenance','Condition Update') COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity_changed` int(11) NOT NULL DEFAULT '0',
  `previous_quantity` int(11) NOT NULL DEFAULT '0',
  `new_quantity` int(11) NOT NULL DEFAULT '0',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `performed_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `equipment_id` (`equipment_id`),
  KEY `performed_by` (`performed_by`),
  CONSTRAINT `inventory_logs_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_logs_ibfk_2` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_logs`
--

LOCK TABLES `inventory_logs` WRITE;
/*!40000 ALTER TABLE `inventory_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `inventory_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `request_id` int(11) DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_request` (`request_id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`),
  KEY `idx_notif_user_unread` (`user_id`,`is_read`),
  CONSTRAINT `fk_notif_request` FOREIGN KEY (`request_id`) REFERENCES `borrowing_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,16,1,'Walk-in Equipment Released: TXN-20261110-7678','You have checked out 1x COMLAB 1 KEY for CL - 1. Return deadline: 1 hour(s).','released',1,'2026-11-10 06:53:38'),(2,19,1,'Walk-in Checkout Under Your Name: TXN-20261110-7678','Student Sheena Faith Deiparine checked out 1x COMLAB 1 KEY for CL - 1 under your instruction.','faculty_approved',0,'2026-11-10 06:53:38'),(3,16,1,'Approaching Return Deadline (TXN-20261110-7678)','Your borrowed COMLAB 1 KEY is due for return on Nov 10, 2026 3:53 PM. Please return on time to avoid overdue fines or suspension.','due_soon',1,'2026-11-10 06:54:29'),(4,20,1,'Due Soon Alert: TXN-20261110-7678','COMLAB 1 KEY borrowed by Sheena Faith Deiparine (2024301091) is due on Nov 10, 2026 3:53 PM.','custodian_due_soon',0,'2026-11-10 06:54:34'),(5,16,1,'Equipment Returned: TXN-20261110-7678','Return confirmed for COMLAB 1 KEY. Condition: Good. Penalty: No Penalty.','returned',1,'2026-11-10 06:56:47'),(6,17,2,'Walk-in Equipment Released: TXN-20261110-9970','You have checked out 1x AC Remote for CL - 1. Return deadline: 1 hour(s).','released',0,'2026-11-10 07:20:37'),(7,17,2,'Approaching Return Deadline (TXN-20261110-9970)','Your borrowed AC Remote is due for return on Nov 10, 2026 4:20 PM. Please return on time to avoid overdue fines or suspension.','due_soon',0,'2026-11-10 07:21:08'),(8,20,2,'Due Soon Alert: TXN-20261110-9970','AC Remote borrowed by Jedah Cabingas (2024305743) is due on Nov 10, 2026 4:20 PM.','custodian_due_soon',0,'2026-11-10 07:21:13'),(9,17,2,'OVERDUE ALARM: Return Required (TXN-20261110-9970)','Your borrowed AC Remote is past due (was due Nov 10, 2026 4:20 PM). Applicable institutional sanction: No Penalty. Please return immediately to the Property Custodian.','overdue',0,'2026-11-10 08:41:39'),(10,20,2,'OVERDUE ALARM: TXN-20261110-9970','AC Remote borrowed by Jedah Cabingas (2024305743) exceeded return date (Nov 10, 2026 4:20 PM). Recommended sanction: No Penalty.','custodian_overdue',0,'2026-11-10 08:41:39'),(11,17,3,'Walk-in Equipment Released: TXN-20261110-3753','You have checked out 1x COMLAB 1 KEY for AVR. Return deadline: 1 hour(s).','released',0,'2026-11-10 08:42:43'),(12,19,3,'Walk-in Checkout Under Your Name: TXN-20261110-3753','Student Jedah Cabingas checked out 1x COMLAB 1 KEY for AVR under your instruction.','faculty_approved',0,'2026-11-10 08:42:43'),(13,17,3,'Approaching Return Deadline (TXN-20261110-3753)','Your borrowed COMLAB 1 KEY is due for return on Nov 10, 2026 5:42 PM. Please return on time to avoid overdue fines or suspension.','due_soon',0,'2026-11-10 08:44:30'),(14,20,3,'Due Soon Alert: TXN-20261110-3753','COMLAB 1 KEY borrowed by Jedah Cabingas (2024305743) is due on Nov 10, 2026 5:42 PM.','custodian_due_soon',0,'2026-11-10 08:44:30'),(15,17,3,'OVERDUE ALARM: Return Required (TXN-20261110-3753)','Your borrowed COMLAB 1 KEY is past due (was due Nov 10, 2026 5:42 PM). Applicable institutional sanction: No Penalty. Please return immediately to the Property Custodian.','overdue',0,'2026-11-10 16:24:43'),(16,20,3,'OVERDUE ALARM: TXN-20261110-3753','COMLAB 1 KEY borrowed by Jedah Cabingas (2024305743) exceeded return date (Nov 10, 2026 5:42 PM). Recommended sanction: No Penalty.','custodian_overdue',0,'2026-11-10 16:24:47'),(17,17,2,'URGENT OVERDUE REMINDER (TXN-20261110-9970)','Custodian Reminder: Please return AC Remote immediately to the Property Office to avoid further sanctions.','overdue',0,'2026-11-12 04:22:40'),(18,17,3,'URGENT OVERDUE REMINDER (TXN-20261110-3753)','Custodian Reminder: Please return COMLAB 1 KEY immediately to the Property Office to avoid further sanctions.','overdue',0,'2026-11-12 04:29:19'),(19,17,2,'URGENT OVERDUE REMINDER (TXN-20261110-9970)','Custodian Reminder: Please return AC Remote immediately to the Property Office to avoid further sanctions.','overdue',0,'2026-11-12 04:44:29'),(20,5,2,'OVERDUE ALERT: TXN-20261110-9970','AC Remote borrowed by Jedah Cabingas (2024305743) exceeded return date (Nov 10, 2026 4:20 PM). Recommended sanction: Withholding of Semester Clearance.','admin_overdue',1,'2026-11-12 07:37:12'),(21,5,3,'OVERDUE ALERT: TXN-20261110-3753','COMLAB 1 KEY borrowed by Jedah Cabingas (2024305743) exceeded return date (Nov 10, 2026 5:42 PM). Recommended sanction: Withholding of Semester Clearance.','admin_overdue',1,'2026-11-12 07:37:12'),(22,17,3,'Penalty / Violation Notice (DLR-20261114-4634)','A Late Return / Overdue Violation record was logged for COMLAB 1 KEY (TXN-20261110-3753). Sanction: Warning / First Offense Notice | Status: Pending Assessment.','damage_recorded',0,'2026-11-14 09:44:36'),(23,20,4,'New Borrow Request: TXN-20261114-7943','Jalanie Hadji Malic requested 1x COMLAB 2 KEY. Ready for custodian review.','custodian_pending',0,'2026-11-14 10:24:05'),(24,19,4,'Request Submitted: TXN-20261114-7943','Your request for 1x COMLAB 2 KEY has been submitted. Status: Pending.','request_submitted',0,'2026-11-14 10:24:05'),(25,19,5,'New Endorsement Request: TXN-20261114-8090','Sheena Faith Deiparine requested 1x Epson  Projector for Thesis / Capstone Research. Requires your review.','faculty_pending',0,'2026-11-14 10:25:52'),(26,16,5,'Request Submitted: TXN-20261114-8090','Your request for 1x Epson  Projector has been submitted. Status: Awaiting Faculty Approval.','request_submitted',1,'2026-11-14 10:25:52'),(27,16,5,'Request Cancelled: TXN-20261114-8090','You cancelled your borrowing request (TXN-20261114-8090).','request_cancelled',1,'2026-11-17 07:42:03');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_by` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES ('academic_year','2025–2026','System Default','2026-11-10 06:51:16'),('allow_walkin_borrowing','1','System Default','2026-11-10 06:51:16'),('block_unsettled_penalty','1','System Default','2026-11-10 06:51:16'),('campus_name','USTP Jasaan Campus','System Default','2026-11-10 06:51:16'),('custodian_contact','0917-555-0192 | property.jasaan@ustp.edu.ph','System Default','2026-11-10 06:51:16'),('default_overdue_sanction','Warning / First Offense Notice','System Default','2026-11-10 06:51:16'),('designated_custodian','Roberto Tan','System Default','2026-11-10 06:51:16'),('enforce_faculty_approval','1','System Default','2026-11-10 06:51:16'),('max_active_requests','3','System Default','2026-11-10 06:51:16'),('max_borrow_hours','8','System Default','2026-11-10 06:51:16'),('office_hours','Mon–Fri 8:00 AM – 5:00 PM','System Default','2026-11-10 06:51:16'),('office_unit','Property & Supply Management Unit','System Default','2026-11-10 06:51:16'),('overdue_grace_minutes','15','System Default','2026-11-10 06:51:16'),('penalty_policy_notice','Borrowers are accountable for late returns, equipment damage, or loss. Violations are recorded by the Property Custodian and must be settled or cleared at the Property Office prior to clearance signing.','System Default','2026-11-10 06:51:16'),('semester','1st Semester','System Default','2026-11-10 06:51:16'),('walkin_max_hours','4','System Default','2026-11-10 06:51:16');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  `role` enum('student','faculty','custodian','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'student',
  `department` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `section` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year_level` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','deactivated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `profile_photo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `school_id` (`school_id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (5,'ADM-001','Jimvy P. Salise','jimvysalise@ustp.edu.ph','$2y$10$WBSkZyAVFqKYFUAkUuJFHeJ24taU2PKli21AuwVcsYYRNG5CZaBJK','admin','',NULL,NULL,'+639226789012','active',NULL,'2026-10-11 01:39:13'),(16,'2024301091','Sheena Faith Deiparine','deiparine.sheenafaith888@gmail.com','$2y$10$lY.PDP/Q25kN54uN.W4.2u0Z9KWDshSVx2mW1R33t/mEie0blfNZO','student','BS IT','A','3rd','+639388875484','active',NULL,'2026-11-10 06:05:17'),(17,'2024305743','Jedah Cabingas','chenjedah@gmail.com','$2y$10$pifPGdMejkY/uwo1ISH2ueOtHkbgPdwxvnwnudqb2mRkUhbpbbtRG','student','BS IT','A','3rd','','active',NULL,'2026-11-10 06:06:23'),(19,'FAC-001','Jalanie Hadji Malic','jalanie@gmail.com','$2y$10$5SwtHW43tfREKp9xGMcQceq8luu6vLrkErO.srVupNvr7Ed1ruDIS','faculty','BS IT',NULL,NULL,'','active',NULL,'2026-11-10 06:19:49'),(20,'CUST-001','Jhon Rey L. Raymundo','raymundo@ustp.edu.ph','$2y$10$Uyvfa/67zZRCs4FRJP0wY.7U9gZN4rXSih7kRnLh0g4LGCJHKB0o6','custodian','',NULL,NULL,'','active',NULL,'2026-11-10 06:30:19');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-17 15:56:00
