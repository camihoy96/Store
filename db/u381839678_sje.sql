-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 10, 2026 at 07:54 AM
-- Server version: 12.3.4-MariaDB-log
-- PHP Version: 7.2.34

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u381839678_sje`
--

-- --------------------------------------------------------

--
-- Table structure for table `breads`
--

CREATE TABLE `breads` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `breads`
--

INSERT INTO `breads` (`id`, `name`, `price`, `created_at`) VALUES
(2, 'Pandesal', 2.00, '2025-08-03 14:02:52'),
(4, 'Meat Bread', 15.00, '2025-08-03 14:04:07'),
(5, 'Pandecoco', 5.00, '2025-08-04 03:11:17'),
(6, 'Tinalay', 25.00, '2026-08-19 06:28:05');

-- --------------------------------------------------------

--
-- Table structure for table `bread_remain`
--

CREATE TABLE `bread_remain` (
  `id` int(11) NOT NULL,
  `bread_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `date_recorded` date NOT NULL,
  `recorded_by` int(11) NOT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bread_remain`
--

INSERT INTO `bread_remain` (`id`, `bread_id`, `quantity`, `price`, `date_recorded`, `recorded_by`, `recorded_at`) VALUES
(25, 4, 30, 15.00, '2025-08-04', 7, '2025-08-04 14:52:06'),
(28, 5, 30, 5.00, '2025-08-14', 7, '2025-08-14 14:39:55'),
(29, 2, 40, 2.00, '2025-08-14', 7, '2025-08-14 13:53:36'),
(30, 4, 25, 15.00, '2025-08-14', 7, '2025-08-14 14:39:10'),
(31, 4, 10, 15.00, '2025-08-25', 7, '2025-08-25 06:07:28'),
(33, 4, 20, 15.00, '2026-08-18', 7, '2026-08-18 02:46:10'),
(34, 4, 20, 15.00, '2026-08-18', 7, '2026-08-18 03:29:09'),
(36, 5, 20, 5.00, '2026-08-19', 7, '2026-08-19 09:43:39');

-- --------------------------------------------------------

--
-- Table structure for table `edit_deletion_log`
--

CREATE TABLE `edit_deletion_log` (
  `id` int(11) NOT NULL,
  `transaction_id` int(11) NOT NULL,
  `edit_id` int(11) NOT NULL,
  `deleted_by` int(11) NOT NULL,
  `deleted_at` datetime NOT NULL,
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `position` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `expired_products`
--

CREATE TABLE `expired_products` (
  `id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `seller_store` varchar(255) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `kg` decimal(10,2) DEFAULT 0.00,
  `initial_quantity` int(11) NOT NULL DEFAULT 0,
  `initial_kg` decimal(10,2) NOT NULL DEFAULT 0.00,
  `measurement_type` enum('pieces','kg') DEFAULT 'pieces',
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `expired_date` date DEFAULT NULL,
  `days_expired` int(11) DEFAULT NULL,
  `batch_date` datetime DEFAULT NULL,
  `moved_at` datetime DEFAULT current_timestamp(),
  `capital_type` enum('batch','unit') NOT NULL DEFAULT 'batch'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_audit`
--

CREATE TABLE `inventory_audit` (
  `id` int(11) NOT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `action` enum('restock','sold','expired_moved','expired_removed','batch_merged') DEFAULT NULL,
  `previous_quantity` int(11) DEFAULT 0,
  `new_quantity` int(11) DEFAULT 0,
  `previous_kg` decimal(10,2) DEFAULT 0.00,
  `new_kg` decimal(10,2) DEFAULT 0.00,
  `initial_quantity` decimal(10,2) DEFAULT NULL,
  `initial_kg` decimal(10,2) DEFAULT NULL,
  `seller_store` varchar(255) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `unit_selling_price` decimal(10,2) DEFAULT NULL,
  `unit_cost` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory_audit`
--

INSERT INTO `inventory_audit` (`id`, `batch_id`, `product_id`, `action`, `previous_quantity`, `new_quantity`, `previous_kg`, `new_kg`, `initial_quantity`, `initial_kg`, `seller_store`, `purchase_price`, `notes`, `created_at`, `unit_selling_price`, `unit_cost`) VALUES
(4, 1, 1, 'restock', 0, 24, 0.00, 0.00, NULL, NULL, 'Metro Supermarket', 65.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(6, 3, 3, 'restock', 0, 18, 0.00, 0.00, NULL, NULL, 'SM Hypermarket', 75.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(7, 4, 4, 'restock', 0, 48, 0.00, 0.00, NULL, NULL, 'Puregold', 55.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(8, 5, 5, 'restock', 0, 30, 0.00, 0.00, NULL, NULL, 'Puregold', 95.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(9, 6, 6, 'restock', 0, 60, 0.00, 0.00, NULL, NULL, 'SM Hypermarket', 35.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(19, 16, 16, 'restock', 0, 0, 0.00, 1.00, NULL, NULL, 'SM Hypermarket', 150.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(20, 17, 17, 'restock', 0, 0, 0.00, 1.00, NULL, NULL, 'Metro Supermarket', 185.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(21, 18, 18, 'restock', 0, 0, 0.00, 1.00, NULL, NULL, 'SM Hypermarket', 130.00, 'Initial product creation', '2026-09-08 14:41:08', NULL, NULL),
(24, 4, 1, 'expired_moved', 24, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-07-15', '2026-09-08 14:41:11', NULL, NULL),
(26, 6, 3, 'expired_moved', 18, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-05-12', '2026-09-08 14:41:11', NULL, NULL),
(27, 7, 4, 'expired_moved', 48, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-06-20', '2026-09-08 14:41:11', NULL, NULL),
(28, 8, 5, 'expired_moved', 30, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-08-18', '2026-09-08 14:41:11', NULL, NULL),
(29, 19, 16, 'expired_moved', 0, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-04-22', '2026-09-08 14:41:11', NULL, NULL),
(30, 20, 17, 'expired_moved', 0, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-03-25', '2026-09-08 14:41:11', NULL, NULL),
(31, 21, 18, 'expired_moved', 0, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-07-25', '2026-09-08 14:41:11', NULL, NULL),
(32, 9, 6, 'expired_moved', 60, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-09-25', '2026-10-26 23:07:42', NULL, NULL),
(33, 24, 24, 'restock', 0, 15, 0.00, 0.00, NULL, NULL, 'n/a', 19815.00, 'Initial product creation', '2026-10-26 20:31:01', NULL, NULL),
(34, 25, 25, 'restock', 0, 150, 0.00, 0.00, NULL, NULL, 'n/a', 186000.00, 'Initial product creation', '2026-10-26 20:32:52', NULL, NULL),
(35, 26, 26, 'restock', 0, 70, 0.00, 0.00, NULL, NULL, 'n/a', 85400.00, 'Initial product creation', '2026-10-26 20:34:37', NULL, NULL),
(36, 27, 27, 'restock', 0, 70, 0.00, 0.00, NULL, NULL, 'n/a', 81970.00, 'Initial product creation', '2026-10-26 20:36:29', NULL, NULL),
(37, 28, 28, 'restock', 0, 60, 0.00, 0.00, NULL, NULL, 'n/a', 70260.00, 'Initial product creation', '2026-10-26 20:37:24', NULL, NULL),
(38, 29, 29, 'restock', 0, 50, 0.00, 0.00, NULL, NULL, 'n/a', 55000.00, 'Initial product creation', '2026-10-26 20:38:23', NULL, NULL),
(39, 30, 30, 'restock', 0, 50, 0.00, 0.00, NULL, NULL, 'n/a', 107500.00, 'Initial product creation', '2026-10-26 20:40:28', NULL, NULL),
(40, 31, 31, 'restock', 0, 20, 0.00, 0.00, NULL, NULL, 'n/a', 30000.00, 'Initial product creation', '2026-10-26 20:41:27', NULL, NULL),
(41, 32, 32, 'restock', 0, 24, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:44:10', NULL, NULL),
(42, 33, 33, 'restock', 0, 24, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:45:19', NULL, NULL),
(43, 34, 34, 'restock', 0, 24, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:46:07', NULL, NULL),
(44, 35, 35, 'restock', 0, 12, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:47:25', NULL, NULL),
(45, 36, 36, 'restock', 0, 24, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:48:20', NULL, NULL),
(48, 39, 39, 'restock', 0, 2, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:52:35', NULL, NULL),
(49, 40, 40, 'restock', 0, 1, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:53:30', NULL, NULL),
(50, 41, 41, 'restock', 0, 1, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:54:05', NULL, NULL),
(51, 42, 42, 'restock', 0, 12, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:55:24', NULL, NULL),
(52, 43, 43, 'restock', 0, 23, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:56:18', NULL, NULL),
(53, 44, 44, 'restock', 0, 1, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:56:57', NULL, NULL),
(54, 45, 45, 'restock', 0, 1, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 20:57:35', NULL, NULL),
(55, 46, 46, 'restock', 0, 5, 0.00, 0.00, NULL, NULL, 'n/a', 100.00, 'Initial product creation', '2026-10-26 21:02:39', NULL, NULL),
(56, 47, 47, 'restock', 0, 300, 0.00, 0.00, NULL, NULL, 'n/a', 2000.00, 'Initial product creation', '2026-10-27 07:07:53', NULL, NULL),
(57, 48, 35, 'restock', 0, 12, 0.00, 0.00, NULL, NULL, '', 732.00, 'New stock arrival', '2026-10-27 07:33:17', NULL, NULL),
(58, 49, 48, 'expired_moved', 36, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Expired batch moved to expired_products. Expiry: 2026-10-31', '2026-11-02 22:53:46', NULL, NULL),
(59, 50, 49, 'restock', 0, 0, 0.00, 1.00, NULL, NULL, 'n/a', 1240.00, 'Initial product creation', '2026-11-04 23:10:38', NULL, NULL),
(60, 51, 50, 'restock', 0, 5, 0.00, 0.00, NULL, NULL, 'n/a', 1215.00, 'Initial product creation', '2026-11-04 23:16:01', NULL, NULL),
(61, 52, 51, 'restock', 0, 100, 0.00, 0.00, NULL, NULL, 'n/a', 273.00, 'Initial product creation', '2026-11-04 23:18:44', NULL, NULL),
(62, 53, 52, 'restock', 0, 50, 0.00, 0.00, NULL, NULL, 'n/a', 550.00, 'Initial product creation', '2026-11-04 23:20:51', NULL, NULL),
(63, 54, 53, 'restock', 0, 20, 0.00, 0.00, NULL, NULL, 'n/a', 2230.00, 'Initial product creation', '2026-11-04 23:22:55', NULL, NULL),
(64, 55, 54, 'restock', 0, 70, 0.00, 0.00, NULL, NULL, 'n/a', 1100.00, 'Initial product creation', '2026-11-05 08:43:45', NULL, NULL),
(65, 31, 31, 'sold', 5, 12, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 5 pieces', '2026-11-17 00:24:44', NULL, NULL),
(66, 56, 61, 'restock', 0, 60, 0.00, 0.00, NULL, NULL, 'MLDNI', 153900.00, 'Initial product creation', '2026-11-17 00:31:56', NULL, NULL),
(67, 57, 62, 'restock', 0, 50, 0.00, 0.00, NULL, NULL, 'MLDNI', 54000.00, 'Initial product creation', '2026-11-17 00:36:37', NULL, NULL),
(68, 58, 58, 'restock', 0, 25, 0.00, 0.00, NULL, NULL, 'MLDNI', 32475.00, 'New stock arrival', '2026-11-17 00:42:38', NULL, NULL),
(69, 54, 53, 'sold', 10, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 10 pieces', '2026-11-18 03:44:12', NULL, NULL),
(72, 60, 53, 'restock', 0, 30, 0.00, 0.00, NULL, NULL, 'n/a', 50000.00, 'New stock arrival', '2026-11-18 09:26:53', NULL, NULL),
(73, 60, 53, 'sold', 30, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 30 pieces', '2026-11-18 12:46:13', NULL, NULL),
(74, 53, 52, 'sold', 38, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 38 pieces', '2026-11-18 12:49:31', NULL, NULL),
(75, 52, 51, 'sold', 74, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 74 pieces', '2026-11-18 12:50:31', NULL, NULL),
(76, 55, 54, 'sold', 74, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 74 pieces', '2026-11-18 12:51:03', NULL, NULL),
(77, 56, 61, 'sold', 50, 43, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 7 pieces', '2026-11-18 12:52:01', NULL, NULL),
(78, 51, 50, 'sold', 1, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 1 pieces', '2026-11-18 12:57:36', NULL, NULL),
(79, 28, 28, 'sold', 40, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 40 pieces', '2026-11-18 12:58:38', NULL, NULL),
(80, 24, 24, 'sold', 6, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 6 pieces', '2026-11-18 12:58:56', NULL, NULL),
(81, 26, 26, 'sold', 55, 51, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 4 pieces', '2026-11-18 12:59:30', NULL, NULL),
(82, 26, 26, 'sold', 51, 4, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 47 pieces', '2026-11-18 13:00:05', NULL, NULL),
(83, 31, 31, 'sold', 12, 11, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 1 pieces', '2026-11-18 13:01:26', NULL, NULL),
(84, 25, 25, 'sold', 41, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 41 pieces', '2026-11-18 13:01:50', NULL, NULL),
(85, 27, 27, 'sold', 59, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 59 pieces', '2026-11-18 13:02:31', NULL, NULL),
(86, 57, 62, 'sold', 47, 46, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 1 pieces', '2026-11-18 13:04:53', NULL, NULL),
(87, 29, 29, 'sold', 65, 50, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 15 pieces', '2026-11-18 13:06:30', NULL, NULL),
(88, 61, 30, 'restock', 0, 48, 0.00, 0.00, NULL, NULL, 'MLDNI', 2165.00, 'New stock arrival', '2026-11-18 13:08:30', NULL, NULL),
(89, 30, 30, 'sold', 47, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 47 pieces', '2026-11-18 13:10:27', NULL, NULL),
(90, 62, 61, 'restock', 0, 1, 0.00, 0.00, NULL, NULL, 'MLDNI', 2565.00, 'New stock arrival', '2026-11-18 13:12:23', NULL, NULL),
(91, 63, 54, 'restock', 0, 43, 0.00, 0.00, NULL, NULL, 'MLDNI', 1115.00, 'New stock arrival', '2026-11-18 13:13:51', NULL, NULL),
(92, 64, 54, 'restock', 0, 43, 0.00, 0.00, NULL, NULL, 'MLDNI', 1115.00, 'New stock arrival', '2026-11-18 13:13:54', NULL, NULL),
(93, 63, 54, 'sold', 43, 0, 0.00, 0.00, NULL, NULL, NULL, NULL, 'Sold 43 pieces', '2026-11-18 13:14:36', NULL, NULL),
(94, 65, 52, 'restock', 0, 10, 0.00, 0.00, NULL, NULL, 'MLDNI', 550.00, 'New stock arrival', '2026-11-18 13:17:37', NULL, NULL),
(105, 61, 30, 'sold', 45, 43, 0.00, 0.00, 48.00, 0.00, NULL, NULL, 'Sold 2 pieces', '2026-11-21 22:36:17', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `new_user`
--

CREATE TABLE `new_user` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `type` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `new_user`
--

INSERT INTO `new_user` (`id`, `username`, `fullname`, `type`, `email`, `password`, `created_at`) VALUES
(7, 'st4nger', 'St4nger Dev', 'admin', 'st4nger@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '2025-07-09 08:09:33'),
(14, 'admin', 'Administrator', 'admin', 'admin@gmail.com', '$2y$10$fgBOT8gq/4vuuoItfb2asOztW4OrYBeTht6YAnBvLsCAsL4tgYTYC', '2026-10-27 01:17:47'),
(15, 'sjericetrading', 'Samantha Diago', 'cashier', 'Samanthalorainediago@gmail.com', '$2y$10$sdf19ZHCPLHwY.xNSXxuZe3JqlBC526kqLcsx/bZAWovq9xm2BW6i', '2026-10-27 04:10:01'),
(16, 'earven28', 'earven espinosa', 'admin', 'earvenespinosa28@gmail.com', '$2y$10$/QlbPBo0SJIH5jswgimSEOee8jI5CoY72KXcbIw5iIDMdOj0htvce', '2026-10-27 04:32:43'),
(17, 'edrian06', 'edrian sasing', 'cashier', 'edrianestopa@gmail.com', '$2y$10$ay6ijqLydfhTTeWmp/Vps.Rl8Cc4SB.ZbTKtou19lYv.JlN/KxcSK', '2026-11-05 05:08:02');

-- --------------------------------------------------------

--
-- Table structure for table `payment_methods`
--

CREATE TABLE `payment_methods` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `provider` varchar(50) NOT NULL,
  `qr_code_path` varchar(255) DEFAULT NULL,
  `account_name` varchar(100) DEFAULT NULL,
  `account_number` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `display_order` int(11) DEFAULT 0,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payment_methods`
--

INSERT INTO `payment_methods` (`id`, `name`, `provider`, `qr_code_path`, `account_name`, `account_number`, `is_active`, `display_order`, `description`, `created_at`, `updated_at`) VALUES
(4, 'E-wallet', 'GCash', 'qr/gcash_1775288893.png', '', '', 1, 1, '', '2026-04-04 07:48:13', '2026-11-05 04:48:25'),
(5, 'Bank Transfer', 'Metro Bank', '', 'earven espinosa', '1103110941790', 1, 4, '', '2026-10-28 00:47:07', '2026-10-28 00:47:07'),
(6, 'Bank Transfer', 'BPI', '', 'earven espinosa', '9499362886', 1, 2, '', '2026-10-28 00:50:05', '2026-10-28 00:50:05'),
(7, 'E-wallet', 'Maya', '', '', '', 1, 0, '', '2026-11-05 04:47:57', '2026-11-05 04:47:57');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `seller_store` varchar(100) DEFAULT NULL,
  `expiry_date` varchar(10) DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `pieces` int(11) DEFAULT 0,
  `kg` decimal(10,2) DEFAULT NULL,
  `measurement_type` varchar(50) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `capital_type` enum('batch','unit') NOT NULL DEFAULT 'batch',
  `image_path` varchar(255) DEFAULT NULL,
  `date_added` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `code`, `name`, `category`, `price`, `brand`, `seller_store`, `expiry_date`, `purchase_date`, `pieces`, `kg`, `measurement_type`, `purchase_price`, `capital_type`, `image_path`, `date_added`, `updated_at`) VALUES
(24, 'P1', 'Masterchef Hasmin25kg', 'goods', 1385.00, 'hasmin', 'n/a', NULL, '2026-10-26', 0, 0.00, 'pieces', 1250.00, 'unit', NULL, '2026-10-26 20:31:01', '2026-11-18 12:58:56'),
(25, 'P2', 'Tokayo Japanica 25kg', 'goods', 1310.00, 'N/A', 'n/a', NULL, '2026-10-26', 0, 0.00, 'pieces', 1240.00, 'unit', NULL, '2026-10-26 20:32:52', '2026-11-18 13:01:50'),
(26, 'P3', 'Masterchef Denurado25kg', 'goods', 0.00, 'hasmin', '', NULL, NULL, 0, 0.00, 'pieces', 0.00, 'batch', NULL, '2026-10-26 20:34:37', '2026-11-21 08:30:03'),
(27, 'P4', 'Top Seller Denurado 2kg', 'goods', 1285.00, 'N/A', 'n/a', NULL, '2026-10-26', 0, 0.00, 'pieces', 81970.00, 'batch', NULL, '2026-10-26 20:36:29', '2026-11-18 13:02:31'),
(28, 'P5', 'Only 1 Denurado 2kg', 'goods', 1285.00, 'N/A', 'n/a', NULL, '2026-10-26', 0, 0.00, 'pieces', 70260.00, 'batch', NULL, '2026-10-26 20:37:24', '2026-11-18 12:58:38'),
(29, 'P6', 'Carlos Uno 25kg', 'goods', 1180.00, 'N/A', 'MLDNI', NULL, '2026-11-16', 3, 0.00, 'pieces', 1115.00, 'unit', NULL, '2026-10-26 20:38:23', '2026-12-09 08:22:34'),
(30, 'P7', 'Carlos Uno 50kg', 'goods', 2315.00, 'N/A', 'MLDNI', NULL, '2026-11-18', 27, 0.00, 'pieces', 2165.00, 'unit', NULL, '2026-10-26 20:40:28', '2026-12-08 04:17:54'),
(31, 'P8', 'Radiance Mais', 'goods', 1660.00, 'N/A', 'n/a', NULL, '2026-10-26', 9, 0.00, 'pieces', 1500.00, 'unit', NULL, '2026-10-26 20:41:27', '2026-12-08 04:17:54'),
(32, 'P9', 'Coke Sakto', 'Soft Drinks', 20.00, 'N/A', 'n/a', NULL, '2026-10-26', 24, 0.00, 'pieces', 264.00, 'batch', NULL, '2026-10-26 20:44:10', '2026-11-05 13:00:37'),
(33, 'P10', 'Sprite 190ML', 'Soft Drinks', 20.00, 'N/A', 'n/a', NULL, '2026-10-26', 24, 0.00, 'pieces', 132.00, 'batch', NULL, '2026-10-26 20:45:19', '2026-11-05 13:00:37'),
(34, 'P11', 'Royal 190ML', 'Soft Drinks', 20.00, 'N/A', 'n/a', NULL, '2026-10-26', 10, 0.00, 'pieces', 132.00, 'batch', NULL, '2026-10-26 20:46:07', '2026-11-18 10:08:19'),
(35, 'P12', 'Coke 1.5L', 'Soft Drinks', 100.00, 'N/A', 'n/a', NULL, '2026-10-26', 11, 0.00, 'pieces', 100.00, 'batch', NULL, '2026-10-26 20:47:25', '2026-11-05 13:06:31'),
(36, 'P13', 'Wilkins Pure 330ML', 'Soft Drinks', 15.00, 'N/A', 'n/a', NULL, '2026-10-26', 24, 0.00, 'pieces', 216.00, 'batch', NULL, '2026-10-26 20:48:20', '2026-11-05 13:00:37'),
(39, 'P16', 'Mojito 700ML', 'Alcohol', 190.00, 'N/A', 'n/a', NULL, '2026-10-26', 2, 0.00, 'pieces', 269.00, 'batch', NULL, '2026-10-26 20:52:35', '2026-11-05 13:00:37'),
(40, 'P17', 'Tanduay 750ML', 'Alcohol', 210.00, 'N/A', 'n/a', NULL, '2026-10-26', 2, 0.00, 'pieces', 312.00, 'batch', NULL, '2026-10-26 20:53:30', '2026-11-05 13:00:37'),
(41, 'P18', 'Tanduay 375ML', 'Alcohol', 120.00, 'N/A', 'n/a', NULL, '2026-10-26', 3, 0.00, 'pieces', 240.75, 'batch', NULL, '2026-10-26 20:54:05', '2026-11-05 13:00:37'),
(42, 'P19', 'San Miguel Beer 1L', 'Alcohol', 135.00, 'N/A', 'n/a', NULL, '2026-10-26', 12, 0.00, 'pieces', 1244.00, 'batch', NULL, '2026-10-26 20:55:24', '2026-11-05 13:00:37'),
(43, 'P20', 'Red Horse 1L', 'Alcohol', 140.00, 'N/A', 'n/a', NULL, '2026-10-26', 22, 0.00, 'pieces', 2600.00, 'batch', NULL, '2026-10-26 20:56:18', '2026-12-06 01:05:14'),
(44, 'P21', 'Emperador CLVB 1.5L', 'Alcohol', 250.00, 'N/A', 'n/a', NULL, '2026-11-07', 1, 0.00, 'pieces', 200.00, 'unit', NULL, '2026-10-26 20:56:57', '2026-11-18 01:17:12'),
(45, 'P22', 'Emperador CLVB 1L', 'Alcohol', 190.00, 'N/A', 'n/a', NULL, '2026-10-26', 1, 0.00, 'pieces', 145.00, 'unit', NULL, '2026-10-26 20:57:35', '2026-11-18 01:16:40'),
(46, 'P23', 'Egg', 'goods', 10.00, 'N/A', 'n/a', NULL, '2026-10-26', 289, 0.00, 'pieces', 2000.00, 'batch', NULL, '2026-10-26 21:02:39', '2026-11-26 02:45:41'),
(47, 'P24', 'egg per tray', 'goods', 240.00, 'n/a', 'n/a', NULL, '2026-10-27', 2, 0.00, 'pieces', 200.00, 'unit', NULL, '2026-10-27 07:07:53', '2026-12-07 09:09:57'),
(48, 'P25', 'Egg', 'goods', 10.00, 'n/a', 'tiange', '2026-10-31', '2026-10-30', 36, 0.00, 'pieces', 240.00, 'batch', NULL, '2026-10-30 08:59:28', '2026-11-05 13:00:37'),
(49, 'P26', 'Buko Pandan', 'goods', 0.00, 'N/A', '', NULL, NULL, 0, 0.00, 'kg', 0.00, 'batch', NULL, '2026-11-04 23:10:38', '2026-11-17 02:00:00'),
(50, 'P27', 'Amigo Oro', 'goods', 1295.00, 'N/A', 'n/a', NULL, '2026-11-02', 0, 0.00, 'pieces', 1215.00, 'unit', NULL, '2026-11-04 23:16:01', '2026-11-18 12:57:36'),
(51, 'P28', 'White Rose 5kg', 'goods', 290.00, 'N/A', 'n/a', NULL, '2026-11-02', 0, 0.00, 'pieces', 273.00, 'unit', NULL, '2026-11-04 23:18:44', '2026-11-18 12:50:31'),
(52, 'P29', 'White Rose 10kg', 'goods', 570.00, 'n/a', 'MLDNI', NULL, '2026-11-18', 1, 0.00, 'pieces', 550.00, 'unit', NULL, '2026-11-04 23:20:51', '2026-11-30 08:54:03'),
(53, 'P30', 'Pao Pao denorado 50kg', 'goods', 2500.00, 'n/a', 'n/a', NULL, '2026-11-18', 0, 0.00, 'pieces', 50000.00, 'batch', NULL, '2026-11-04 23:22:55', '2026-11-18 12:46:13'),
(54, 'P31', 'Don Ramon 25kg', 'goods', 1180.00, 'N/A', 'MLDNI', NULL, '2026-11-18', 10, 0.00, 'pieces', 1115.00, 'unit', NULL, '2026-11-05 08:43:45', '2026-12-09 08:29:04'),
(58, 'P34', 'DON Ramon50kg', 'goods', 2315.00, 'N/A', 'MLDNI', NULL, '2026-11-16', 12, 0.00, 'pieces', 2165.00, 'unit', NULL, '2026-11-16 09:36:26', '2026-12-07 09:09:57'),
(61, 'P37', 'Tokayo 50kg', 'goods', 2685.00, 'N/A', 'MLDNI', NULL, '2026-11-16', 14, 0.00, 'pieces', 2565.00, 'unit', NULL, '2026-11-17 00:31:56', '2026-12-08 09:23:14'),
(62, 'P38', 'Carlos uno25kg yellow', 'goods', 1165.00, 'N/A', 'MLDNI', NULL, '2026-11-16', 27, 0.00, 'pieces', 1080.00, 'unit', NULL, '2026-11-17 00:36:37', '2026-12-10 05:52:03');

-- --------------------------------------------------------

--
-- Table structure for table `product_batches`
--

CREATE TABLE `product_batches` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `seller_store` varchar(255) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `capital_type` enum('batch','unit') NOT NULL DEFAULT 'batch',
  `price` decimal(10,2) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `initial_quantity` decimal(10,2) DEFAULT NULL,
  `kg` decimal(10,2) DEFAULT 0.00,
  `initial_kg` decimal(10,2) DEFAULT NULL,
  `measurement_type` enum('pieces','kg') DEFAULT 'pieces',
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `batch_date` datetime DEFAULT current_timestamp(),
  `status` enum('active','expired','soldout') DEFAULT 'active',
  `image_path` varchar(255) DEFAULT NULL,
  `soldout_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `product_batches`
--

INSERT INTO `product_batches` (`id`, `product_id`, `code`, `name`, `category`, `brand`, `seller_store`, `purchase_price`, `capital_type`, `price`, `quantity`, `initial_quantity`, `kg`, `initial_kg`, `measurement_type`, `purchase_date`, `expiry_date`, `batch_date`, `status`, `image_path`, `soldout_at`) VALUES
(4, 1, 'P001', 'Coca-Cola 1.5L', 'Beverages', 'Coca-Cola', 'Metro Supermarket', 65.00, 'batch', 85.00, 24, 24.00, 0.00, 0.00, 'pieces', '2026-01-15', '2026-07-15', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(6, 3, 'P003', 'Orange Juice 1L', 'Beverages', 'Minute Maid', 'SM Hypermarket', 75.00, 'batch', 95.00, 18, 18.00, 0.00, 0.00, 'pieces', '2026-01-12', '2026-05-12', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(7, 4, 'P004', 'Potato Chips BBQ 160g', 'Snacks', 'Lay\'s', 'Puregold', 55.00, 'batch', 75.00, 48, 48.00, 0.00, 0.00, 'pieces', '2026-01-20', '2026-06-20', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(8, 5, 'P005', 'Biscuit Assorted 500g', 'Snacks', 'Rebisco', 'Puregold', 95.00, 'batch', 120.00, 30, 30.00, 0.00, 0.00, 'pieces', '2026-01-18', '2026-08-18', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(9, 6, 'P006', 'Cup Noodles Chicken', 'Instant Food', 'Nissin', 'SM Hypermarket', 35.00, 'batch', 45.00, 60, 60.00, 0.00, 0.00, 'pieces', '2026-01-25', '2026-09-25', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(19, 16, 'P016', 'Hotdog Regular 1kg', 'Frozen Goods', 'Tender Juicy', 'SM Hypermarket', 150.00, 'batch', 180.00, 0, 0.00, 1.00, 1.00, 'kg', '2026-01-22', '2026-04-22', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(20, 17, 'P017', 'Chicken Whole 1kg', 'Frozen Goods', 'Magnolia', 'Metro Supermarket', 185.00, 'batch', 220.00, 0, 0.00, 1.00, 1.00, 'kg', '2026-01-25', '2026-03-25', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(21, 18, 'P018', 'French Fries 1kg', 'Frozen Goods', 'McCain', 'SM Hypermarket', 130.00, 'batch', 160.00, 0, 0.00, 1.00, 1.00, 'kg', '2026-01-25', '2026-07-25', '2026-09-08 14:41:08', 'expired', NULL, NULL),
(24, 24, 'P1', 'Masterchef Hasmin25kg', 'goods', 'hasmin', 'n/a', 1250.00, 'unit', 1385.00, 0, 6.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:31:01', 'soldout', NULL, '2026-11-18 12:58:56'),
(25, 25, 'P2', 'Tokayo Japanica 25kg', 'goods', 'N/A', 'n/a', 1240.00, 'unit', 1310.00, 0, 57.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:32:52', 'soldout', NULL, '2026-11-18 13:01:50'),
(26, 26, 'P3', 'Masterchef Denurado25kg', 'goods', 'hasmin', 'n/a', 1250.00, 'unit', 1330.00, 0, 98.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:34:37', '', NULL, NULL),
(27, 27, 'P4', 'Top Seller Denurado 2kg', 'goods', 'N/A', 'n/a', 81970.00, 'batch', 1285.00, 0, 59.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:36:29', 'soldout', NULL, '2026-11-18 13:02:31'),
(28, 28, 'P5', 'Only 1 Denurado 2kg', 'goods', 'N/A', 'n/a', 70260.00, 'batch', 1285.00, 0, 40.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:37:24', 'soldout', NULL, '2026-11-18 12:58:38'),
(29, 29, 'P6', 'Carlos Uno 25kg', 'goods', 'N/A', 'MLDNI', 1115.00, 'unit', 1180.00, 3, 47.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-10-26 20:38:23', 'active', NULL, NULL),
(30, 30, 'P7', 'Carlos Uno 50kg', 'goods', 'N/A', 'MLDNI', 2165.00, 'unit', 2315.00, 0, 25.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-10-26 20:40:28', 'soldout', NULL, '2026-11-18 13:10:27'),
(31, 31, 'P8', 'Radiance Mais', 'goods', 'N/A', 'n/a', 1500.00, 'unit', 1660.00, 9, 18.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:41:27', 'active', NULL, NULL),
(32, 32, 'P9', 'Coke Sakto', 'Soft Drinks', 'N/A', 'n/a', 264.00, 'batch', 20.00, 18, 23.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:44:10', 'active', NULL, NULL),
(33, 33, 'P10', 'Sprite 190ML', 'Soft Drinks', 'N/A', 'n/a', 132.00, 'batch', 20.00, 24, 24.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:45:19', 'active', NULL, NULL),
(34, 34, 'P11', 'Royal 190ML', 'Soft Drinks', 'N/A', 'n/a', 132.00, 'batch', 20.00, 10, 12.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:46:07', 'active', NULL, NULL),
(35, 35, 'P12', 'Coke 1.5L', 'Soft Drinks', 'N/A', 'n/a', 100.00, 'batch', 100.00, 10, 11.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:47:25', 'active', NULL, NULL),
(36, 36, 'P13', 'Wilkins Pure 330ML', 'Soft Drinks', 'N/A', 'n/a', 216.00, 'batch', 15.00, 24, 24.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:48:20', 'active', NULL, NULL),
(39, 39, 'P16', 'Mojito 700ML', 'Alcohol', 'N/A', 'n/a', 269.00, 'batch', 190.00, 2, 2.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:52:35', 'active', NULL, NULL),
(40, 40, 'P17', 'Tanduay 750ML', 'Alcohol', 'N/A', 'n/a', 312.00, 'batch', 210.00, 2, 2.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:53:30', 'active', NULL, NULL),
(41, 41, 'P18', 'Tanduay 375ML', 'Alcohol', 'N/A', 'n/a', 240.75, 'batch', 120.00, 3, 3.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:54:05', 'active', NULL, NULL),
(42, 42, 'P19', 'San Miguel Beer 1L', 'Alcohol', 'N/A', 'n/a', 1244.00, 'batch', 135.00, 12, 12.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:55:24', 'active', NULL, NULL),
(43, 43, 'P20', 'Red Horse 1L', 'Alcohol', 'N/A', 'n/a', 2600.00, 'batch', 140.00, 22, 23.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:56:18', 'active', NULL, NULL),
(44, 44, 'P21', 'Emperador CLVB 1.5L', 'Alcohol', 'N/A', 'n/a', 200.00, 'unit', 250.00, 1, 1.00, 0.00, 0.00, 'pieces', '2026-11-07', NULL, '2026-10-26 20:56:57', 'active', NULL, NULL),
(45, 45, 'P22', 'Emperador CLVB 1L', 'Alcohol', 'N/A', 'n/a', 145.00, 'unit', 190.00, 1, 1.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 20:57:35', 'active', NULL, NULL),
(46, 46, 'P23', 'Egg', 'goods', 'N/A', 'n/a', 2000.00, 'batch', 10.00, 289, 295.00, 0.00, 0.00, 'pieces', '2026-10-26', NULL, '2026-10-26 21:02:39', 'active', NULL, NULL),
(47, 47, 'P24', 'egg per tray', 'goods', 'n/a', 'n/a', 200.00, 'unit', 240.00, 2, 295.00, 0.00, 0.00, 'pieces', '2026-10-27', NULL, '2026-10-27 07:07:53', 'active', NULL, NULL),
(48, 35, 'P12', 'Coke 1.5L', 'Soft Drinks', 'N/A', '', 732.00, 'batch', 85.00, 12, 12.00, 0.00, 0.00, 'pieces', '2026-10-27', NULL, '2026-10-27 07:33:17', 'active', NULL, NULL),
(49, 48, 'P25', 'Egg', 'goods', 'n/a', 'tiange', 240.00, 'batch', 10.00, 36, 36.00, 0.00, 0.00, 'pieces', '2026-10-30', '2026-10-31', '2026-11-02 22:35:29', 'expired', NULL, NULL),
(50, 49, 'P26', 'Buko Pandan', 'goods', 'N/A', 'n/a', 1240.00, 'batch', 1320.00, 0, 0.00, 0.00, 1.00, 'kg', '2026-11-02', NULL, '2026-11-04 23:10:38', '', NULL, NULL),
(51, 50, 'P27', 'Amigo Oro', 'goods', 'N/A', 'n/a', 1215.00, 'unit', 1295.00, 0, 5.00, 0.00, 0.00, 'pieces', '2026-11-02', NULL, '2026-11-04 23:16:01', 'soldout', NULL, '2026-11-18 12:57:36'),
(52, 51, 'P28', 'White Rose 5kg', 'goods', 'N/A', 'n/a', 273.00, 'unit', 290.00, 0, 100.00, 0.00, 0.00, 'pieces', '2026-11-02', NULL, '2026-11-04 23:18:44', 'soldout', NULL, '2026-11-18 12:50:31'),
(53, 52, 'P29', 'White Rose 10kg', 'goods', 'n/a', 'n/a', 550.00, 'unit', 570.00, 0, 50.00, 0.00, 0.00, 'pieces', '2026-11-02', NULL, '2026-11-04 23:20:51', 'soldout', NULL, '2026-11-18 12:49:31'),
(54, 53, 'P30', 'Pao Pao denorado 50kg', 'goods', 'n/a', 'n/a', 2230.00, 'unit', 2370.00, 0, 20.00, 0.00, 0.00, 'pieces', '2026-11-02', NULL, '2026-11-04 23:22:55', 'soldout', NULL, '2026-11-18 03:44:12'),
(55, 54, 'P31', 'Don Ramon 25kg', 'goods', 'N/A', 'MLDNI', 1115.00, 'unit', 1180.00, 0, 70.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-11-05 08:43:45', 'soldout', NULL, '2026-11-18 12:51:03'),
(56, 61, 'P37', 'Tokayo 50kg', 'goods', 'N/A', 'MLDNI', 2565.00, 'unit', 2685.00, 12, 60.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-11-17 00:31:56', 'active', NULL, NULL),
(57, 62, 'P38', 'Carlos uno25kg yellow', 'goods', 'N/A', 'MLDNI', 1080.00, 'unit', 1165.00, 27, 50.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-11-17 00:36:37', 'active', NULL, NULL),
(58, 58, 'P34', 'DON Ramon50kg', 'goods', 'N/A', 'MLDNI', 2165.00, 'unit', 2315.00, 12, 25.00, 0.00, 0.00, 'pieces', '2026-11-16', NULL, '2026-11-17 00:42:38', 'active', NULL, NULL),
(60, 53, 'P30', 'Pao Pao denorado 50kg', 'goods', 'n/a', 'n/a', 50000.00, 'batch', 2500.00, 0, 30.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 09:26:53', 'soldout', NULL, '2026-11-18 12:46:13'),
(61, 30, 'P7', 'Carlos Uno 50kg', 'goods', 'N/A', 'MLDNI', 2165.00, 'unit', 2315.00, 27, 48.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 13:08:30', 'active', NULL, NULL),
(62, 61, 'P37', 'Tokayo 50kg', 'goods', 'N/A', 'MLDNI', 2565.00, 'unit', 2685.00, 2, 1.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 13:12:23', 'active', NULL, NULL),
(63, 54, 'P31', 'Don Ramon 25kg', 'goods', 'N/A', 'MLDNI', 1115.00, 'unit', 1180.00, 0, 43.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 13:13:51', 'soldout', NULL, '2026-11-18 13:14:36'),
(64, 54, 'P31', 'Don Ramon 25kg', 'goods', 'N/A', 'MLDNI', 1115.00, 'unit', 1180.00, 10, 43.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 13:13:54', 'active', NULL, NULL),
(65, 52, 'P29', 'White Rose 10kg', 'goods', 'n/a', 'MLDNI', 550.00, 'unit', 570.00, 1, 10.00, 0.00, 0.00, 'pieces', '2026-11-18', NULL, '2026-11-18 13:17:37', 'active', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `registration_keys`
--

CREATE TABLE `registration_keys` (
  `id` int(11) NOT NULL,
  `reg_key` varchar(255) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `registration_keys`
--

INSERT INTO `registration_keys` (`id`, `reg_key`, `updated_at`) VALUES
(1, 'POS', '2026-08-19 06:51:01');

-- --------------------------------------------------------

--
-- Table structure for table `reserved_items`
--

CREATE TABLE `reserved_items` (
  `id` int(11) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `seller_store` varchar(100) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `quantity` decimal(10,2) DEFAULT 0.00,
  `unit` varchar(10) DEFAULT 'pcs',
  `image_path` varchar(255) DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `date_added` datetime DEFAULT current_timestamp(),
  `measurement_type` varchar(250) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reserved_items`
--

INSERT INTO `reserved_items` (`id`, `code`, `name`, `price`, `category`, `brand`, `seller_store`, `purchase_price`, `quantity`, `unit`, `image_path`, `purchase_date`, `expiry_date`, `date_added`, `measurement_type`) VALUES
(4, 'R202611190554174399', 'Tokayo 50kg', NULL, 'goods', 'N/A', 'MLDNI', 2685.00, 10.00, 'pcs', NULL, '2026-11-19', NULL, '2026-11-19 05:54:17', 'pieces'),
(5, 'R202611190558044509', 'Buko Pandan', NULL, 'goods', 'N/A', 'El haggadol', 1320.00, 10.00, 'pcs', NULL, '2026-11-19', NULL, '2026-11-19 05:58:04', 'pieces'),
(6, 'R202611261200512658', 'White Rose 10kg', NULL, 'Goods', 'N/A', 'Bacolod ', 570.00, 3.00, 'pcs', NULL, '2026-11-26', NULL, '2026-11-26 12:00:51', 'pieces');

-- --------------------------------------------------------

--
-- Table structure for table `restock_requests`
--

CREATE TABLE `restock_requests` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `seller_store` varchar(255) NOT NULL,
  `purchase_price` decimal(10,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `quantity` int(11) DEFAULT 0,
  `kg` decimal(10,2) DEFAULT 0.00,
  `measurement_type` enum('pieces','kg') DEFAULT 'pieces',
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `requested_at` datetime DEFAULT current_timestamp(),
  `approved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sync_log`
--

CREATE TABLE `sync_log` (
  `id` int(11) NOT NULL,
  `synced_at` datetime DEFAULT current_timestamp(),
  `origin` varchar(255) DEFAULT NULL,
  `transactions` int(11) DEFAULT 0,
  `products` int(11) DEFAULT 0,
  `users` int(11) DEFAULT 0,
  `product_batches` int(11) DEFAULT 0,
  `expired_products` int(11) DEFAULT 0,
  `restock_requests` int(11) DEFAULT 0,
  `inventory_audit` int(11) DEFAULT 0,
  `edit_deletion_log` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sync_log`
--

INSERT INTO `sync_log` (`id`, `synced_at`, `origin`, `transactions`, `products`, `users`, `product_batches`, `expired_products`, `restock_requests`, `inventory_audit`, `edit_deletion_log`) VALUES
(1, '2026-11-19 05:22:25', 'my-kul-web2165.main-hosting.eu', 31, 4, 0, 10, 0, 0, 30, 0);

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_type` varchar(50) DEFAULT 'text',
  `description` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `setting_key`, `setting_value`, `setting_type`, `description`, `updated_at`, `updated_by`) VALUES
(1, 'business_name', 'SJE', 'text', 'Business name displayed throughout the system', '2026-10-28 00:33:31', NULL),
(2, 'business_subtitle', 'RICE TRADING', 'text', 'Subtitle/System name', '2026-10-26 10:18:50', NULL),
(3, 'business_address', 'San Miguel Purok 2, Bacong Negros Oriental', 'text', 'Business address', '2026-10-26 10:18:50', NULL),
(4, 'business_phone', '09451638283', 'text', 'Business contact number', '2026-10-26 10:18:50', NULL),
(5, 'receipt_footer', 'Thank you for your purchase!', 'text', 'Footer text printed on receipts', '2026-03-29 07:34:53', NULL),
(6, 'currency_symbol', '₱', 'text', 'Currency symbol', '2026-03-29 07:34:53', NULL),
(7, 'tax_rate', '0', 'decimal', 'Tax rate percentage', '2026-03-29 07:34:53', NULL),
(8, 'low_stock_threshold_pieces', '5', 'number', 'Low stock threshold for pieces', '2026-11-02 08:00:48', NULL),
(9, 'low_stock_threshold_kg', '5', 'decimal', 'Low stock threshold for kilograms', '2026-11-02 08:00:48', NULL),
(10, 'auto_print_receipt', '1', 'boolean', 'Automatically print receipt after payment', '2026-10-26 10:18:50', NULL),
(11, 'receipt_width', '57', 'number', 'Receipt print width in mm', '2026-11-02 08:00:48', NULL),
(12, 'enable_ewallet', '1', 'boolean', 'Enable e-wallet payments', '2026-03-29 07:34:53', NULL),
(13, 'enable_cash', '1', 'boolean', 'Enable cash payments', '2026-03-29 07:34:53', NULL),
(27, 'logo_path', 'image/logo_1794835232.png', 'text', NULL, '2026-11-16 13:20:32', NULL),
(156, 'enable_custom_product', '1', 'text', NULL, '2026-08-27 07:36:59', NULL),
(157, 'custom_product_label', '➕ Add Custom Product', 'text', NULL, '2026-08-27 07:29:14', NULL),
(173, 'enable_bread_type', '0', 'text', NULL, '2026-08-27 07:43:03', NULL),
(190, 'custom_name_label', 'Custom Name', 'text', NULL, '2026-08-27 07:40:31', NULL),
(191, 'bread_type_label', 'Others', 'text', NULL, '2026-08-27 07:40:31', NULL),
(192, 'price_label', 'Price', 'text', NULL, '2026-08-27 07:40:31', NULL),
(193, 'qty_label', 'Qty', 'text', NULL, '2026-08-27 07:40:31', NULL),
(194, 'unit_label', 'Unit', 'text', NULL, '2026-08-27 07:40:31', NULL),
(195, 'add_button_label', 'Add ?', 'text', NULL, '2026-08-27 07:40:31', NULL),
(243, 'theme_bg_color', '#111318', 'text', NULL, '2026-09-04 03:42:39', NULL),
(244, 'theme_card_color', '#1e2330', 'text', NULL, '2026-09-04 03:42:39', NULL),
(245, 'theme_accent_color', '#ff8800', 'text', NULL, '2026-09-04 03:42:39', NULL),
(246, 'logo_pill_bg_color', '#00ff11', 'text', NULL, '2026-09-08 06:10:42', NULL),
(247, 'logo_pill_text_color', '#000000', 'text', NULL, '2026-09-08 02:34:01', NULL),
(312, 'last_sync_transactions_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(313, 'last_sync_products_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(314, 'last_sync_voided', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(338, 'receipt_printable', '48', 'text', NULL, '2026-11-02 08:00:48', NULL),
(339, 'receipt_font_size', '10', 'text', NULL, '2026-11-02 08:00:48', NULL),
(342, 'last_sync_new_user_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(343, 'last_sync_product_batches_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(344, 'last_sync_expired_products_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(345, 'last_sync_restock_requests_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(346, 'last_sync_inventory_audit_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(347, 'last_sync_edit_deletion_log_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(348, 'last_sync_at', '2026-11-19 05:22:25', 'text', NULL, '2026-11-19 05:22:25', NULL),
(363, 'last_download_products_at', '2026-11-16 12:14:22', 'text', NULL, '2026-11-16 12:14:22', NULL),
(364, 'last_download_new_user_at', '2026-11-16 12:14:22', 'text', NULL, '2026-11-16 12:14:22', NULL),
(365, 'last_download_payment_methods_at', '2026-11-16 12:14:22', 'text', NULL, '2026-11-16 12:14:22', NULL),
(366, 'last_download_at', '2026-11-16 12:14:22', 'text', NULL, '2026-11-16 12:14:22', NULL),
(929, 'enable_admin_registration', '0', 'text', NULL, '2026-12-09 07:49:24', NULL),
(955, 'report_bcc_email', 'earvenespinosa28@gmail.com', 'text', NULL, '2026-12-10 06:52:59', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `transactions`
--

CREATE TABLE `transactions` (
  `id` int(11) NOT NULL,
  `cashier_name` varchar(100) DEFAULT NULL,
  `date` date DEFAULT NULL,
  `time` time DEFAULT NULL,
  `total` decimal(10,2) DEFAULT NULL,
  `paid` decimal(10,2) DEFAULT NULL,
  `change_due` decimal(10,2) DEFAULT NULL,
  `items` text DEFAULT NULL,
  `original_items` text DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  `voided_by` varchar(100) DEFAULT NULL,
  `edited_by` varchar(100) DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `void_reason` text DEFAULT NULL,
  `edit_remarks` text DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT 'Cash',
  `reference_no` varchar(100) DEFAULT NULL,
  `split_cash_amount` decimal(10,2) DEFAULT NULL,
  `split_wallet_amount` decimal(10,2) DEFAULT NULL,
  `split_wallet_provider` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transactions`
--

INSERT INTO `transactions` (`id`, `cashier_name`, `date`, `time`, `total`, `paid`, `change_due`, `items`, `original_items`, `status`, `voided_by`, `edited_by`, `voided_at`, `edited_at`, `void_reason`, `edit_remarks`, `payment_method`, `reference_no`, `split_cash_amount`, `split_wallet_amount`, `split_wallet_provider`) VALUES
(131, 'Samantha Diago', '2026-10-28', '13:19:14', 2770.00, 2770.00, 0.00, '[{\"id\": \"24\", \"name\": \"Masterchef Hasmin25kg\", \"qty\": 2, \"price\": 1385, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2770.00\", \"cogs\": 2440.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(132, 'Samantha Diago', '2026-10-28', '13:20:29', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(133, 'Samantha Diago', '2026-10-28', '13:46:48', 1310.00, 2000.00, 690.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(134, 'Samantha Diago', '2026-10-28', '14:44:48', 1170.00, 1170.00, 0.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1100.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(135, 'Samantha Diago', '2026-10-28', '17:13:14', 1385.00, 1500.00, 115.00, '[{\"id\": \"24\", \"name\": \"Masterchef Hasmin25kg\", \"qty\": 1, \"price\": 1385, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1385.00\", \"cogs\": 1220.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(136, 'Samantha Diago', '2026-10-28', '17:32:15', 2770.00, 2770.00, 0.00, '[{\"id\": \"24\", \"name\": \"Masterchef Hasmin25kg\", \"qty\": 2, \"price\": 1385, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2770.00\", \"cogs\": 2440.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '55225633', NULL, NULL, NULL),
(137, 'Samantha Diago', '2026-10-28', '18:40:54', 1330.00, 1350.00, 20.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(138, 'Samantha Diago', '2026-10-29', '08:58:51', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(139, 'Samantha Diago', '2026-10-29', '08:59:20', 1385.00, 1390.00, 5.00, '[{\"id\": \"24\", \"name\": \"Masterchef Hasmin25kg\", \"qty\": 1, \"price\": 1385, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1385.00\", \"cogs\": 1220.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(140, 'Samantha Diago', '2026-10-29', '10:36:14', 1310.00, 1500.00, 190.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(141, 'Samantha Diago', '2026-10-29', '15:44:39', 1170.00, 1170.00, 0.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1100.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(142, 'Samantha Diago', '2026-10-29', '15:45:36', 1285.00, 1285.00, 0.00, '[{\"id\": \"28\", \"name\": \"Only 1 Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(143, 'Samantha Diago', '2026-10-29', '18:25:22', 1285.00, 1290.00, 5.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(144, 'Samantha Diago', '2026-10-29', '18:29:45', 1285.00, 1300.00, 15.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(145, 'Samantha Diago', '2026-10-29', '23:52:45', 57250.00, 57250.00, 0.00, '[{\"id\": \"30\", \"name\": \"Carlos Uno 50kg\", \"qty\": 25, \"price\": 2290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"57250.00\", \"cogs\": 53750.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(146, 'Samantha Diago', '2026-10-29', '23:53:51', 23130.00, 23130.00, 0.00, '[{\"id\": \"28\", \"name\": \"Only 1 Denurado 2kg\", \"qty\": 18, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"23130.00\", \"cogs\": 21078.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(147, 'Samantha Diago', '2026-10-29', '23:56:45', 116820.00, 116820.00, 0.00, '[{\"id\": \"custom-1793289363786\", \"name\": \"Don Ramon50kg\", \"qty\": 50, \"price\": 2270, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"113500.00\", \"cogs\": 108250.00}, {\"id\": \"31\", \"name\": \"Radiance Mais\", \"qty\": 2, \"price\": 1660, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3320.00\", \"cogs\": 3000.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(148, 'Samantha Diago', '2026-10-30', '10:14:48', 1310.00, 1500.00, 190.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(149, 'Samantha Diago', '2026-10-30', '10:56:04', 3930.00, 3930.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 3, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3930.00\", \"cogs\": 3720.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '55225633', NULL, NULL, NULL),
(150, 'Samantha Diago', '2026-10-30', '11:36:53', 2340.00, 2340.00, 0.00, '[{\"id\": \"custom-1793330376423\", \"name\": \"don ramon 25kg\", \"qty\": 2, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2340.00\", \"cogs\": 2230.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '482256', NULL, NULL, NULL),
(151, 'Samantha Diago', '2026-10-30', '15:28:59', 2620.00, 2620.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 2, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2620.00\", \"cogs\": 2480.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(152, 'Samantha Diago', '2026-10-30', '15:29:53', 2340.00, 2340.00, 0.00, '[{\"id\": \"custom-1793345379570\", \"name\": \"don ramon 25kg\", \"qty\": 2, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2340.00\", \"cogs\": 2230.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(153, 'Samantha Diago', '2026-10-30', '15:52:40', 1285.00, 1500.00, 215.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(154, 'Samantha Diago', '2026-10-30', '15:56:29', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793346980086\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(155, 'Samantha Diago', '2026-10-30', '17:34:30', 1285.00, 2000.00, 715.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(156, 'Samantha Diago', '2026-10-30', '18:04:50', 1170.00, 1200.00, 30.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1100.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(157, 'Samantha Diago', '2026-10-31', '16:09:42', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793434169281\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(158, 'Samantha Diago', '2026-10-31', '16:11:55', 2340.00, 2340.00, 0.00, '[{\"id\": \"custom-1793434213898\", \"name\": \"don ramon 25kg\", \"qty\": 2, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2340.00\", \"cogs\": 2230.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '5046736164635', NULL, NULL, NULL),
(159, 'Samantha Diago', '2026-10-31', '16:26:39', 5240.00, 5240.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 4, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"5240.00\", \"cogs\": 4960.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(160, 'Samantha Diago', '2026-10-31', '16:27:09', 5320.00, 5320.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 4, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"5320.00\", \"cogs\": 4880.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(161, 'Samantha Diago', '2026-10-31', '16:27:53', 5850.00, 5850.00, 0.00, '[{\"id\": \"custom-1793435262026\", \"name\": \"don ramon 25kg\", \"qty\": 5, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"5850.00\", \"cogs\": 5575.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(162, 'Samantha Diago', '2026-10-31', '16:29:22', 2340.00, 2340.00, 0.00, '[{\"id\": \"custom-1793435307123\", \"name\": \"don ramon 25kg\", \"qty\": 2, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2340.00\", \"cogs\": 2230.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'BN-20261031-45756850', NULL, NULL, NULL),
(163, 'Samantha Diago', '2026-10-31', '16:29:54', 1285.00, 1285.00, 0.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(164, 'Samantha Diago', '2026-10-31', '16:30:31', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793435419715\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(165, 'Samantha Diago', '2026-10-31', '16:47:29', 1285.00, 1500.00, 215.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(166, 'Samantha Diago', '2026-10-31', '17:59:17', 1170.00, 1200.00, 30.00, '[{\"id\": \"custom-1793440746425\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(167, 'Samantha Diago', '2026-10-31', '18:47:52', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(168, 'Samantha Diago', '2026-10-31', '18:48:15', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(169, 'Samantha Diago', '2026-10-31', '19:26:19', 1310.00, 1500.00, 190.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(170, 'Samantha Diago', '2026-11-01', '17:50:43', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(171, 'Samantha Diago', '2026-11-01', '17:53:16', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793526783750\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(172, 'Samantha Diago', '2026-11-01', '17:53:56', 3855.00, 3855.00, 0.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 3, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3855.00\", \"cogs\": 3513.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(173, 'Samantha Diago', '2026-11-01', '17:56:59', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793527007994\", \"name\": \"don ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(174, 'Samantha Diago', '2026-11-01', '17:57:48', 1285.00, 1285.00, 0.00, '[{\"id\": \"28\", \"name\": \"Only 1 Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(175, 'Samantha Diago', '2026-11-01', '22:52:04', 13100.00, 13100.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 10, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"13100.00\", \"cogs\": 12400.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '8046786751223', NULL, NULL, NULL),
(176, 'Samantha Diago', '2026-11-02', '10:41:10', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(177, 'Samantha Diago', '2026-11-02', '12:13:32', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(178, 'Samantha Diago', '2026-11-02', '12:13:59', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(179, 'Samantha Diago', '2026-11-02', '12:14:41', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(180, 'Samantha Diago', '2026-11-02', '12:15:15', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793592906252\", \"name\": \"don ramon\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(181, 'Samantha Diago', '2026-11-02', '12:55:29', 1285.00, 1500.00, 215.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(182, 'Samantha Diago', '2026-11-02', '13:15:55', 2620.00, 3000.00, 380.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 2, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2620.00\", \"cogs\": 2480.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(183, 'Samantha Diago', '2026-11-02', '13:16:52', 20.00, 20.00, 0.00, '[{\"id\": \"32\", \"name\": \"Coke Sakto\", \"qty\": 1, \"price\": 20, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"20.00\", \"cogs\": 11.00}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(184, 'Samantha Diago', '2026-11-02', '22:03:16', 3930.00, 3930.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 3, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3930.00\", \"cogs\": 3720.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(185, 'Samantha Diago', '2026-11-02', '22:09:04', 1250.00, 1250.00, 0.00, '[{\"id\": \"47\", \"name\": \"egg per tray\", \"qty\": 5, \"price\": 250, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1250.00\", \"cogs\": 1000.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '6046799028976', NULL, NULL, NULL),
(186, 'Samantha Diago', '2026-11-02', '22:09:44', 50.00, 50.00, 0.00, '[{\"id\": \"46\", \"name\": \"Egg\", \"qty\": 5, \"price\": 10, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"50.00\", \"cogs\": 33.35, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(187, 'Samantha Diago', '2026-11-03', '11:20:32', 1285.00, 1285.00, 0.00, '[{\"id\": \"27\", \"name\": \"Top Seller Denurado 2kg\", \"qty\": 1, \"price\": 1285, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1285.00\", \"cogs\": 1171.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(188, 'Samantha Diago', '2026-11-03', '17:42:56', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(189, 'Samantha Diago', '2026-11-03', '17:43:21', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(190, 'Samantha Diago', '2026-11-03', '17:43:42', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(191, 'Samantha Diago', '2026-11-03', '18:09:06', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(192, 'Samantha Diago', '2026-11-03', '18:09:33', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(193, 'Samantha Diago', '2026-11-03', '19:08:42', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(194, 'Samantha Diago', '2026-11-04', '08:50:54', 1310.00, 1350.00, 40.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(195, 'Samantha Diago', '2026-11-04', '08:51:41', 1170.00, 1500.00, 330.00, '[{\"id\": \"custom-1793753489538\", \"name\": \"don ramon\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(196, 'Samantha Diago', '2026-11-04', '10:21:53', 580.00, 1000.00, 420.00, '[{\"id\": \"custom-1793758903468\", \"name\": \"white rose 5kg\", \"qty\": 2, \"price\": 290, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"580.00\", \"cogs\": 546.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(197, 'Samantha Diago', '2026-11-04', '10:24:03', 1330.00, 1400.00, 70.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(198, 'Samantha Diago', '2026-11-04', '10:27:27', 1170.00, 1200.00, 30.00, '[{\"id\": \"custom-1793759237227\", \"name\": \"don ramon25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(199, 'Samantha Diago', '2026-11-04', '18:51:19', 570.00, 1000.00, 430.00, '[{\"id\": \"custom-1793789470198\", \"name\": \"white rose10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(200, 'Samantha Diago', '2026-11-04', '18:56:04', 7580.00, 7580.00, 0.00, '[{\"id\": \"custom-1793789692780\", \"name\": \"paopao50kg\", \"qty\": 1, \"price\": 2370, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2370.00\", \"cogs\": 2230.00, \"unit_cost\": 0}, {\"id\": \"custom-1793789725188\", \"name\": \"amigo oro\", \"qty\": 2, \"price\": 1295, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"2590.00\", \"cogs\": 2430.00, \"unit_cost\": 0}, {\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 2, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2620.00\", \"cogs\": 2480.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(201, 'Samantha Diago', '2026-11-04', '18:56:48', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(202, 'Samantha Diago', '2026-11-04', '18:57:22', 1170.00, 1170.00, 0.00, '[{\"id\": \"custom-1793789834374\", \"name\": \"don ramon\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(203, 'Samantha Diago', '2026-11-04', '18:58:17', 1320.00, 1320.00, 0.00, '[{\"id\": \"custom-1793789887130\", \"name\": \"buko pandan\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(204, 'Samantha Diago', '2026-11-04', '18:58:46', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(205, 'Samantha Diago', '2026-11-04', '18:59:22', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(206, 'Samantha Diago', '2026-11-04', '18:59:59', 290.00, 290.00, 0.00, '[{\"id\": \"custom-1793789991847\", \"name\": \"white rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(207, 'Samantha Diago', '2026-11-04', '22:42:07', 20200.00, 20200.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 8, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"10480.00\", \"cogs\": 9920.00, \"unit_cost\": 0}, {\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 6, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"7980.00\", \"cogs\": 7320.00, \"unit_cost\": 0}, {\"id\": \"custom-1793803263830\", \"name\": \"white rose 5kg\", \"qty\": 6, \"price\": 290, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1740.00\", \"cogs\": 1638.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '2046861722412', NULL, NULL, NULL),
(208, 'Samantha Diago', '2026-11-04', '22:47:46', 159220.00, 159220.00, 0.00, '[{\"id\": \"custom-1793803394221\", \"name\": \"amigo oro\", \"qty\": 9, \"price\": 1290, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"11610.00\", \"cogs\": 10935.00, \"unit_cost\": 0}, {\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 38, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"50540.00\", \"cogs\": 46360.00, \"unit_cost\": 0}, {\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 30, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"39300.00\", \"cogs\": 37200.00, \"unit_cost\": 0}, {\"id\": \"custom-1793803490882\", \"name\": \"Paopao 50kg\", \"qty\": 10, \"price\": 2365, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"23650.00\", \"cogs\": 22300.00, \"unit_cost\": 0}, {\"id\": \"custom-1793803533022\", \"name\": \"Buko pandan\", \"qty\": 10, \"price\": 1315, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"13150.00\", \"cogs\": 12400.00, \"unit_cost\": 0}, {\"id\": \"custom-1793803613135\", \"name\": \"Don ramon\", \"qty\": 18, \"price\": 1165, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"20970.00\", \"cogs\": 20070.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(209, 'Samantha Diago', '2026-11-04', '22:51:15', 13180.00, 13180.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 6, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"7860.00\", \"cogs\": 7440.00, \"unit_cost\": 0}, {\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 4, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"5320.00\", \"cogs\": 4880.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'ITO261104074453013', NULL, NULL, NULL),
(210, 'Samantha Diago', '2026-11-04', '22:53:22', 12325.00, 12325.00, 0.00, '[{\"id\": \"custom-1793803935168\", \"name\": \"Amigo oro\", \"qty\": 5, \"price\": 1295, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"6475.00\", \"cogs\": 6075.00, \"unit_cost\": 0}, {\"id\": \"custom-1793803964872\", \"name\": \"Don ramon\", \"qty\": 5, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"5850.00\", \"cogs\": 5575.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(211, 'Samantha Diago', '2026-11-04', '22:55:43', 12470.00, 12470.00, 0.00, '[{\"id\": \"custom-1793804046827\", \"name\": \"Don ramon\", \"qty\": 5, \"price\": 1170, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"5850.00\", \"cogs\": 5575.00, \"unit_cost\": 0}, {\"id\": \"custom-1793804075472\", \"name\": \"Buko pandan\", \"qty\": 3, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"3960.00\", \"cogs\": 3720.00, \"unit_cost\": 0}, {\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 2, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2660.00\", \"cogs\": 2440.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'ITO261104063531027', NULL, NULL, NULL),
(212, 'Samantha Diago', '2026-11-05', '08:36:02', 3930.00, 3930.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 3, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3930.00\", \"cogs\": 3720.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(213, 'Samantha Diago', '2026-11-05', '08:36:36', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(214, 'Samantha Diago', '2026-11-05', '08:45:09', 1170.00, 1170.00, 0.00, '[{\"id\": \"54\", \"name\": \"Don Ramon\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(215, 'Samantha Diago', '2026-11-05', '09:02:57', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(216, 'Samantha Diago', '2026-11-05', '09:06:42', 1170.00, 1170.00, 0.00, '[{\"id\": \"54\", \"name\": \"Don Ramon\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(217, 'Samantha Diago', '2026-11-05', '10:29:35', 1310.00, 1500.00, 190.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(218, 'Samantha Diago', '2026-11-05', '11:43:38', 85.00, 100.00, 15.00, '[{\"id\": \"35\", \"name\": \"Coke 1.5L\", \"qty\": 1, \"price\": 85, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"85.00\", \"cogs\": 61.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(219, 'Samantha Diago', '2026-11-05', '11:50:29', 5250.00, 5250.00, 0.00, '[{\"id\": \"50\", \"name\": \"Amigo Oro\", \"qty\": 2, \"price\": 1295, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2590.00\", \"cogs\": 2430.00, \"unit_cost\": 243}, {\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 2, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2660.00\", \"cogs\": 2440.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Maya', '603599', NULL, NULL, NULL),
(221, 'edrian sasing', '2026-11-05', '14:12:30', 1170.00, 2000.00, 830.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(222, 'edrian sasing', '2026-11-05', '14:22:26', 290.00, 1000.00, 710.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(223, 'edrian sasing', '2026-11-05', '16:40:56', 2620.00, 3000.00, 380.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 2, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2620.00\", \"cogs\": 2480.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(224, 'edrian sasing', '2026-11-05', '18:10:16', 2620.00, 3000.00, 380.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 2, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2620.00\", \"cogs\": 2480.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(225, 'edrian sasing', '2026-11-05', '18:41:16', 1310.00, 1510.00, 200.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(226, 'edrian sasing', '2026-11-05', '18:57:34', 2660.00, 2660.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 2, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2660.00\", \"cogs\": 2440.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(227, 'edrian sasing', '2026-11-05', '18:58:27', 1170.00, 1170.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1170,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1170.00\",\"cogs\":15.71,\"unit_cost\":15.7143}]', '[]', 'voided', 'admin', NULL, '2026-11-05 22:28:44', NULL, 'duplicate input entered twice', '[2026-11-05 14:28:44] Entire transaction voided. Reason: duplicate input entered twice\n', 'Cash', '', NULL, NULL, NULL),
(228, 'edrian sasing', '2026-11-05', '18:59:18', 1310.00, 1310.00, 0.00, '[{\"id\":\"25\",\"name\":\"Tokayo Japanica 25kg\",\"qty\":1,\"price\":1310,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1310.00\",\"cogs\":21.75,\"unit_cost\":21.7544}]', '[]', 'voided', 'admin', NULL, '2026-11-05 22:25:45', NULL, 'duplicate input entered twice', '[2026-11-05 14:25:45] Entire transaction voided. Reason: duplicate input entered twice\n', 'Cash', '', NULL, NULL, NULL),
(229, 'edrian sasing', '2026-11-05', '18:59:53', 1310.00, 1310.00, 0.00, '[{\"id\":\"25\",\"name\":\"Tokayo Japanica 25kg\",\"qty\":1,\"price\":1310,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1310.00\",\"cogs\":21.75,\"unit_cost\":21.7544}]', '[]', 'voided', 'admin', NULL, '2026-11-05 22:19:09', NULL, 'duplicate', '[2026-11-05 14:19:09] Entire transaction voided. Reason: duplicate\n', 'Cash', '', NULL, NULL, NULL),
(230, 'edrian sasing', '2026-11-05', '19:00:47', 1310.00, 1310.00, 0.00, '[{\"id\":\"25\",\"name\":\"Tokayo Japanica 25kg\",\"qty\":1,\"price\":1310,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1310.00\",\"cogs\":21.75,\"unit_cost\":21.7544}]', NULL, 'voided', 'Administrator', NULL, '2026-11-05 21:44:47', NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(231, 'edrian sasing', '2026-11-06', '11:13:17', 10.00, 10.00, 0.00, '[{\"id\":\"46\",\"name\":\"Egg\",\"qty\":1,\"price\":10,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"10.00\",\"cogs\":6.78,\"unit_cost\":6.7797}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(232, 'edrian sasing', '2026-11-06', '13:22:41', 20.00, 20.00, 0.00, '[{\"id\":\"32\",\"name\":\"Coke Sakto\",\"qty\":1,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":11.48,\"unit_cost\":11.4783}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(233, 'edrian sasing', '2026-11-06', '17:30:18', 9530.00, 9530.00, 0.00, '[{\"id\":\"26\",\"name\":\"Masterchef Denurado25kg\",\"qty\":5,\"price\":1330,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"6650.00\",\"cogs\":63.78,\"unit_cost\":12.7551},{\"id\":\"custom-1793957257330\",\"name\":\"buko pandan 25 kg\",\"qty\":2,\"price\":1320,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"2640.00\",\"cogs\":0,\"unit_cost\":0},{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":1,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"240.00\",\"cogs\":0.68,\"unit_cost\":0.678}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(234, 'edrian sasing', '2026-11-06', '17:30:52', 1330.00, 2000.00, 670.00, '[{\"id\":\"26\",\"name\":\"Masterchef Denurado25kg\",\"qty\":1,\"price\":1330,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1330.00\",\"cogs\":12.76,\"unit_cost\":12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(235, 'edrian sasing', '2026-11-06', '17:33:58', 1310.00, 1310.00, 0.00, '[{\"id\":\"25\",\"name\":\"Tokayo Japanica 25kg\",\"qty\":1,\"price\":1310,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1310.00\",\"cogs\":21.75,\"unit_cost\":21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(236, 'edrian sasing', '2026-11-06', '18:05:25', 1330.00, 1500.00, 170.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(237, 'edrian sasing', '2026-11-06', '18:55:43', 570.00, 570.00, 0.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(238, 'edrian sasing', '2026-11-06', '18:59:18', 2370.00, 2570.00, 200.00, '[{\"id\": \"53\", \"name\": \"Pao Pao denorado 50kg\", \"qty\": 1, \"price\": 2370, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2370.00\", \"cogs\": 2230.00, \"unit_cost\": 111.5}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(239, 'edrian sasing', '2026-11-07', '08:47:05', 290.00, 500.00, 210.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(240, 'edrian sasing', '2026-11-07', '08:48:34', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(241, 'edrian sasing', '2026-11-07', '09:42:11', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(242, 'edrian sasing', '2026-11-07', '13:32:36', 1320.00, 1400.00, 80.00, '[{\"id\": \"custom-1794029544859\", \"name\": \"buko panda 25kl\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(243, 'edrian sasing', '2026-11-07', '15:41:46', 1295.00, 1300.00, 5.00, '[{\"id\": \"50\", \"name\": \"Amigo Oro\", \"qty\": 1, \"price\": 1295, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1295.00\", \"cogs\": 1215.00, \"unit_cost\": 243}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(244, 'edrian sasing', '2026-11-07', '16:08:26', 1310.00, 2000.00, 690.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(245, 'edrian sasing', '2026-11-07', '16:26:55', 1310.00, 1510.00, 200.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(246, 'edrian sasing', '2026-11-07', '16:29:20', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(247, 'edrian sasing', '2026-11-07', '17:22:27', 1660.00, 1660.00, 0.00, '[{\"id\": \"31\", \"name\": \"Radiance Mais\", \"qty\": 1, \"price\": 1660, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1660.00\", \"cogs\": 1500.00, \"unit_cost\": 83.3333}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(248, 'edrian sasing', '2026-11-07', '17:51:58', 580.00, 600.00, 20.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 2, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"580.00\", \"cogs\": 546.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(249, 'edrian sasing', '2026-11-07', '18:10:11', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(250, 'edrian sasing', '2026-11-08', '10:46:03', 2370.00, 2370.00, 0.00, '[{\"id\": \"53\", \"name\": \"Pao Pao denorado 50kg\", \"qty\": 1, \"price\": 2370, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2370.00\", \"cogs\": 2230.00, \"unit_cost\": 111.5}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(251, 'edrian sasing', '2026-11-08', '13:45:58', 2625.00, 2625.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}, {\"id\": \"50\", \"name\": \"Amigo Oro\", \"qty\": 1, \"price\": 1295, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1295.00\", \"cogs\": 1215.00, \"unit_cost\": 243}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(252, 'edrian sasing', '2026-11-08', '14:09:01', 1170.00, 1200.00, 30.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(253, 'edrian sasing', '2026-11-08', '14:57:59', 1310.00, 1420.00, 110.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(254, 'edrian sasing', '2026-11-08', '17:01:19', 20.00, 20.00, 0.00, '[{\"id\":\"32\",\"name\":\"Coke Sakto\",\"qty\":1,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":11.48,\"unit_cost\":11.4783}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(255, 'edrian sasing', '2026-11-08', '17:12:30', 1170.00, 1500.00, 330.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(256, 'edrian sasing', '2026-11-09', '09:56:12', 1190.00, 1200.00, 10.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1170,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1170.00\",\"cogs\":15.71,\"unit_cost\":15.7143},{\"id\":\"32\",\"name\":\"Coke Sakto\",\"qty\":1,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":11.48,\"unit_cost\":11.4783}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(257, 'edrian sasing', '2026-11-09', '10:06:47', 16050.00, 16050.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 5, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"6550.00\", \"cogs\": 6200.00, \"unit_cost\": 21.7544}, {\"id\": \"custom-1794189890530\", \"name\": \"buko pandan 25kls\", \"qty\": 5, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"6600.00\", \"cogs\": 6200.00, \"unit_cost\": 0}, {\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 10, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2900.00\", \"cogs\": 2730.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(258, 'edrian sasing', '2026-11-09', '15:31:56', 1310.00, 1310.00, 0.00, '[{\"id\": \"25\", \"name\": \"Tokayo Japanica 25kg\", \"qty\": 1, \"price\": 1310, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1310.00\", \"cogs\": 1240.00, \"unit_cost\": 21.7544}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'BPI', '1631315514658', NULL, NULL, NULL),
(259, 'edrian sasing', '2026-11-09', '16:07:58', 1170.00, 2000.00, 830.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(260, 'edrian sasing', '2026-11-09', '16:38:36', 1170.00, 1500.00, 330.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(261, 'edrian sasing', '2026-11-09', '17:27:47', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL);
INSERT INTO `transactions` (`id`, `cashier_name`, `date`, `time`, `total`, `paid`, `change_due`, `items`, `original_items`, `status`, `voided_by`, `edited_by`, `voided_at`, `edited_at`, `void_reason`, `edit_remarks`, `payment_method`, `reference_no`, `split_cash_amount`, `split_wallet_amount`, `split_wallet_provider`) VALUES
(262, 'edrian sasing', '2026-11-09', '18:06:58', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(263, 'edrian sasing', '2026-11-09', '18:10:34', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(264, 'edrian sasing', '2026-11-09', '19:17:34', 1330.00, 1500.00, 170.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(265, 'edrian sasing', '2026-11-09', '19:23:35', 1170.00, 1170.00, 0.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '9047071368516', NULL, NULL, NULL),
(266, 'edrian sasing', '2026-11-09', '19:25:35', 240.00, 240.00, 0.00, '[{\"id\": \"47\", \"name\": \"egg per tray\", \"qty\": 1, \"price\": 240, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"240.00\", \"cogs\": 200.00, \"unit_cost\": 0.678}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(267, 'edrian sasing', '2026-11-10', '08:27:12', 1170.00, 1200.00, 30.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(268, 'edrian sasing', '2026-11-10', '10:02:10', 570.00, 1000.00, 430.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(269, 'edrian sasing', '2026-11-10', '16:19:40', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'BPI', '1631416535974', NULL, NULL, NULL),
(270, 'edrian sasing', '2026-11-10', '16:30:22', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(271, 'edrian sasing', '2026-11-10', '16:57:22', 570.00, 1000.00, 430.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(272, 'edrian sasing', '2026-11-10', '17:04:09', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(273, 'edrian sasing', '2026-11-10', '17:22:27', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '4047102614404', NULL, NULL, NULL),
(274, 'edrian sasing', '2026-11-10', '17:25:32', 2490.00, 2490.00, 0.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}, {\"id\": \"custom-1794302687126\", \"name\": \"BUKO PANDAN 25KLS\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(275, 'edrian sasing', '2026-11-10', '17:28:53', 1170.00, 2000.00, 830.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(276, 'edrian sasing', '2026-11-11', '08:41:48', 1170.00, 1200.00, 30.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(277, 'edrian sasing', '2026-11-11', '08:56:05', 1170.00, 1200.00, 30.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(278, 'edrian sasing', '2026-11-11', '11:23:47', 2500.00, 2500.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}, {\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1170, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1170.00\", \"cogs\": 1115.00, \"unit_cost\": 15.7143}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(279, 'edrian sasing', '2026-11-11', '11:55:18', 2370.00, 2500.00, 130.00, '[{\"id\": \"53\", \"name\": \"Pao Pao denorado 50kg\", \"qty\": 1, \"price\": 2370, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2370.00\", \"cogs\": 2230.00, \"unit_cost\": 111.5}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(280, 'edrian sasing', '2026-11-11', '18:28:30', 290.00, 1000.00, 710.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(281, 'edrian sasing', '2026-11-11', '18:56:05', 2650.00, 3000.00, 350.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}, {\"id\": \"custom-1794394554562\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(282, 'edrian sasing', '2026-11-11', '18:59:35', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(283, 'edrian sasing', '2026-11-11', '19:00:40', 2650.00, 2650.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}, {\"id\": \"custom-1794394823300\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(284, 'edrian sasing', '2026-11-11', '19:01:20', 100.00, 100.00, 0.00, '[{\"id\": \"35\", \"name\": \"Coke 1.5L\", \"qty\": 1, \"price\": 100, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"100.00\", \"cogs\": 61.00, \"unit_cost\": 9.0909}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(285, 'edrian sasing', '2026-11-12', '06:47:05', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(286, 'edrian sasing', '2026-11-12', '06:47:55', 290.00, 290.00, 0.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(287, 'edrian sasing', '2026-11-12', '10:21:15', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(288, 'edrian sasing', '2026-11-12', '12:10:40', 1330.00, 1500.00, 170.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(289, 'edrian sasing', '2026-11-12', '12:11:52', 20.00, 20.00, 0.00, '[{\"id\":\"32\",\"name\":\"Coke Sakto\",\"qty\":1,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":11.48,\"unit_cost\":11.4783}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(290, 'edrian sasing', '2026-11-12', '12:59:28', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(291, 'edrian sasing', '2026-11-12', '13:01:17', 20.00, 20.00, 0.00, '[{\"id\":\"32\",\"name\":\"Coke Sakto\",\"qty\":1,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":11.48,\"unit_cost\":11.4783}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(292, 'edrian sasing', '2026-11-12', '13:02:06', 570.00, 600.00, 30.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(293, 'edrian sasing', '2026-11-12', '17:35:48', 290.00, 1000.00, 710.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(294, 'edrian sasing', '2026-11-12', '17:51:31', 1320.00, 1320.00, 0.00, '[{\"id\": \"custom-1794477082646\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(295, 'edrian sasing', '2026-11-12', '19:07:37', 1320.00, 1320.00, 0.00, '[{\"id\": \"custom-1794481647454\", \"name\": \"buko pandan  25kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(296, 'edrian sasing', '2026-11-13', '08:20:14', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(297, 'edrian sasing', '2026-11-13', '09:19:39', 570.00, 1000.00, 430.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(298, 'edrian sasing', '2026-11-13', '09:31:00', 290.00, 1000.00, 710.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(299, 'edrian sasing', '2026-11-13', '09:37:44', 1320.00, 1320.00, 0.00, '[{\"id\": \"custom-1794533856546\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(300, 'edrian sasing', '2026-11-13', '12:35:08', 11850.00, 11850.00, 0.00, '[{\"id\": \"53\", \"name\": \"Pao Pao denorado 50kg\", \"qty\": 5, \"price\": 2370, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"11850.00\", \"cogs\": 11150.00, \"unit_cost\": 111.5}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(301, 'edrian sasing', '2026-11-13', '19:11:30', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(302, 'edrian sasing', '2026-11-14', '07:33:43', 2660.00, 3000.00, 340.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 2, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2660.00\", \"cogs\": 2440.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(303, 'edrian sasing', '2026-11-14', '07:48:10', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(304, 'edrian sasing', '2026-11-14', '11:28:38', 1140.00, 2000.00, 860.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 2, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1140.00\", \"cogs\": 1100.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(305, 'edrian sasing', '2026-11-14', '14:50:05', 1330.00, 1530.00, 200.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(306, 'edrian sasing', '2026-11-14', '16:23:24', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(307, 'edrian sasing', '2026-11-14', '17:20:19', 1890.00, 2000.00, 110.00, '[{\"id\": \"custom-1794648000669\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}, {\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(308, 'edrian sasing', '2026-11-14', '17:54:09', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(309, 'edrian sasing', '2026-11-14', '18:02:33', 1320.00, 1550.00, 230.00, '[{\"id\": \"custom-1794650542712\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(310, 'edrian sasing', '2026-11-14', '18:33:11', 2680.00, 2680.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}, {\"id\": \"custom-1794652275281\", \"name\": \"buko pandan 25 kg\", \"qty\": 1, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1320.00\", \"cogs\": 1240.00, \"unit_cost\": 0}, {\"id\": \"custom-1794652291451\", \"name\": \"delivery fee\", \"qty\": 1, \"price\": 30, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"30.00\", \"cogs\": 0.00, \"unit_cost\": 0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(311, 'edrian sasing', '2026-11-15', '08:23:49', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(312, 'edrian sasing', '2026-11-15', '12:53:11', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(313, 'edrian sasing', '2026-11-15', '14:29:12', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(314, 'edrian sasing', '2026-11-15', '17:36:13', 1140.00, 1500.00, 360.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 2, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1140.00\", \"cogs\": 1100.00, \"unit_cost\": 11}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(315, 'edrian sasing', '2026-11-15', '17:41:31', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(316, 'edrian sasing', '2026-11-15', '18:13:09', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '8047 299 879570', NULL, NULL, NULL),
(317, 'edrian sasing', '2026-11-15', '19:46:02', 290.00, 290.00, 0.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(318, 'edrian sasing', '2026-11-16', '11:44:08', 290.00, 300.00, 10.00, '[{\"id\": \"51\", \"name\": \"White Rose 5kg\", \"qty\": 1, \"price\": 290, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"290.00\", \"cogs\": 273.00, \"unit_cost\": 2.73}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(319, 'edrian sasing', '2026-11-16', '17:28:52', 1330.00, 1330.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(320, 'edrian sasing', '2026-11-16', '17:43:41', 570.00, 570.00, 0.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(321, 'edrian sasing', '2026-11-16', '17:50:46', 570.00, 570.00, 0.00, '[{\"id\": \"52\", \"name\": \"White Rose 10kg\", \"qty\": 1, \"price\": 570, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"570.00\", \"cogs\": 550.00, \"unit_cost\": 11}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(322, 'edrian sasing', '2026-11-16', '17:52:13', 1330.00, 2000.00, 670.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 1, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1330.00\", \"cogs\": 1220.00, \"unit_cost\": 12.7551}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(323, 'edrian sasing', '2026-11-16', '18:18:45', 1180.00, 1200.00, 20.00, '[{\"id\": \"custom-1794824314855\", \"name\": \"carlos uno yellow\", \"qty\": 1, \"price\": 1180, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"1180.00\", \"cogs\": 1080.00, \"unit_cost\": 0}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(325, 'edrian sasing', '2026-11-17', '10:00:00', 1320.00, 1320.00, 0.00, '[{\"id\":\"49\",\"name\":\"Buko Pandan\",\"qty\":1,\"price\":1320,\"measurement_type\":\"kg\",\"unit\":\"kg\",\"total\":\"1320.00\",\"cogs\":1240,\"unit_cost\":1240}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(326, 'edrian sasing', '2026-11-17', '10:00:35', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(327, 'edrian sasing', '2026-11-17', '10:01:03', 1180.00, 1180.00, 0.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 1, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1180.00\", \"cogs\": 1100.00, \"unit_cost\": 2372.3404}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(328, 'edrian sasing', '2026-11-17', '10:32:40', 1180.00, 1500.00, 320.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 1, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"1180.00\", \"cogs\": 1115.00, \"unit_cost\": 1433.5714}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(329, 'edrian sasing', '2026-11-17', '15:35:28', 7050.00, 7500.00, 450.00, '[{\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 4, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"4720.00\", \"cogs\": 4460.00, \"unit_cost\": 1433.5714}, {\"id\": \"62\", \"name\": \"Carlos uno25kg yellow\", \"qty\": 2, \"price\": 1165, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"2330.00\", \"cogs\": 2160.00, \"unit_cost\": 1080}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(330, 'Samantha Diago', '2026-11-17', '15:36:19', 17700.00, 17700.00, 0.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 15, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"17700.00\", \"cogs\": 16500.00, \"unit_cost\": 2372.3404}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Metro Bank', '4899760328160', NULL, NULL, NULL),
(331, 'Samantha Diago', '2026-11-17', '15:47:03', 24470.00, 24470.00, 0.00, '[{\"id\": \"26\", \"name\": \"Masterchef Denurado25kg\", \"qty\": 3, \"price\": 1330, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"3990.00\", \"cogs\": 3660.00, \"unit_cost\": 12.7551}, {\"id\": \"54\", \"name\": \"Don Ramon 25kg\", \"qty\": 7, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"8260.00\", \"cogs\": 7805.00, \"unit_cost\": 1433.5714}, {\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 7, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"8260.00\", \"cogs\": 7700.00, \"unit_cost\": 2372.3404}, {\"id\": \"custom-1794901371842\", \"name\": \"buko pandan\", \"qty\": 3, \"price\": 1320, \"measurement_type\": \"pcs\", \"unit\": \"pcs\", \"total\": \"3960.00\", \"cogs\": 3360.00, \"unit_cost\": 0}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'ITO261117072109025', NULL, NULL, NULL),
(332, 'Samantha Diago', '2026-11-17', '15:58:58', 14070.00, 14070.00, 0.00, '[{\"id\": \"29\", \"name\": \"Carlos Uno 25kg\", \"qty\": 8, \"price\": 1180, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"9440.00\", \"cogs\": 8640.00, \"unit_cost\": 2372.3404}, {\"id\": \"30\", \"name\": \"Carlos Uno 50kg\", \"qty\": 2, \"price\": 2315, \"measurement_type\": \"pieces\", \"unit\": \"pcs\", \"total\": \"4630.00\", \"cogs\": 4300.00, \"unit_cost\": 4330}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '5047343752501', NULL, NULL, NULL),
(333, 'Samantha Diago', '2026-11-17', '16:01:19', 4630.00, 4630.00, 0.00, '[{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":2,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4630.00\",\"cogs\":2598,\"unit_cost\":1299}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Metro Bank', '4843271653603', NULL, NULL, NULL),
(334, 'Samantha Diago', '2026-11-17', '16:04:01', 5960.00, 5960.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":4330,\"unit_cost\":4330},{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":1299,\"unit_cost\":1299},{\"id\":\"26\",\"name\":\"Masterchef Denurado25kg\",\"qty\":1,\"price\":1330,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1330.00\",\"cogs\":12.76,\"unit_cost\":12.7551}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(335, 'edrian sasing', '2026-11-17', '16:19:40', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(338, 'Administrator', '2026-11-18', '17:27:30', 2500.00, 3000.00, 500.00, '[{\"id\":\"53\",\"name\":\"Pao Pao denorado 50kg\",\"qty\":1,\"price\":2500,\"unit\":\"pcs\",\"status\":\"\",\"measurement_type\":\"pieces\"}]', '[]', 'voided', 'admin', 'admin', '2026-11-18 09:28:40', '2026-11-18 09:28:22', 'testing only', '[2026-11-18 09:28:22] Edit reason: testing only\n[2026-11-18 09:28:40] Entire transaction voided. Reason: testing only\n', 'Cash', NULL, NULL, NULL, NULL),
(339, 'Administrator', '2026-11-18', '17:29:40', 2500.00, 3000.00, 500.00, '[{\"id\":\"53\",\"name\":\"Pao Pao denorado 50kg\",\"qty\":1,\"price\":2500,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2500.00\",\"cogs\":1666.67,\"unit_cost\":1666.6667}]', '[]', 'voided', 'admin', NULL, '2026-11-18 09:30:21', NULL, 'testing only', '[2026-11-18 09:30:21] Entire transaction voided. Reason: testing only\n', 'Cash', NULL, NULL, NULL, NULL),
(340, 'edrian sasing', '2026-11-18', '18:02:23', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '5047411972591', NULL, NULL, NULL),
(341, 'edrian sasing', '2026-11-18', '18:05:44', 4705.00, 5000.00, 295.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115},{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115},{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(342, 'edrian sasing', '2026-11-18', '18:07:37', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(343, 'edrian sasing', '2026-11-18', '18:08:19', 40.00, 40.00, 0.00, '[{\"id\":\"34\",\"name\":\"Royal 190ML\",\"qty\":2,\"price\":20,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"40.00\",\"cogs\":22,\"unit_cost\":11}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(344, 'edrian sasing', '2026-11-18', '19:46:23', 1320.00, 1320.00, 0.00, '[{\"id\":\"custom-1795002376987\",\"name\":\"buko pandanc 25kls\",\"qty\":1,\"price\":1320,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"1320.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(345, 'edrian sasing', '2026-11-18', '20:06:08', 3990.00, 3990.00, 0.00, '[{\"id\":\"custom-1795003559101\",\"name\":\"white rose 5kls\",\"qty\":14,\"price\":285,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"3990.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(346, 'edrian sasing', '2026-11-18', '20:20:46', 18795.00, 18795.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":7,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"18795.00\",\"cogs\":17955,\"unit_cost\":2565}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '4047367176728', NULL, NULL, NULL),
(347, 'edrian sasing', '2026-11-18', '20:25:46', 4720.00, 4720.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115},{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(348, 'St4nger Dev', '2026-11-18', '20:47:15', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', '[]', 'voided', 'st4nger', NULL, '2026-11-18 12:47:49', NULL, 'testing only', '[2026-11-18 12:47:49] Entire transaction voided. Reason: testing only\n', 'Cash', NULL, NULL, NULL, NULL),
(349, 'St4nger Dev', '2026-11-18', '20:49:36', 18795.00, 19000.00, 205.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":7,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"18795.00\",\"cogs\":17955,\"unit_cost\":2565}]', '[]', 'voided', 'st4nger', NULL, '2026-11-18 12:51:40', NULL, 'testing only', '[2026-11-18 12:51:40] Entire transaction voided. Reason: testing only\n', 'Cash', NULL, NULL, NULL, NULL),
(350, 'edrian sasing', '2026-11-19', '08:39:14', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(351, 'edrian sasing', '2026-11-19', '08:40:03', 2315.00, 2315.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(352, 'edrian sasing', '2026-11-19', '08:58:26', 1330.00, 1330.00, 0.00, '[{\"id\":\"26\",\"name\":\"Masterchef Denurado25kg\",\"qty\":1,\"price\":1330,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1330.00\",\"cogs\":1250,\"unit_cost\":1250}]', NULL, 'completed', NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', NULL, NULL, NULL, NULL),
(353, 'edrian sasing', '2026-11-19', '14:42:43', 4630.00, 4630.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":2,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4630.00\",\"cogs\":4330,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '2047403532667', NULL, NULL, NULL),
(354, 'edrian sasing', '2026-11-19', '15:30:22', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(355, 'edrian sasing', '2026-11-19', '17:41:10', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(356, 'edrian sasing', '2026-11-19', '19:01:14', 1165.00, 1165.00, 0.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(357, 'edrian sasing', '2026-11-20', '11:56:01', 240.00, 240.00, 0.00, '[{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":1,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"240.00\",\"cogs\":200,\"unit_cost\":200}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Maya', '5047411972591', NULL, NULL, NULL),
(358, 'edrian sasing', '2026-11-20', '14:29:43', 2360.00, 2500.00, 140.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(359, 'edrian sasing', '2026-11-20', '17:03:47', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(360, 'edrian sasing', '2026-11-20', '17:12:38', 1180.00, 1500.00, 320.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(361, 'edrian sasing', '2026-11-20', '18:44:30', 1180.00, 1200.00, 20.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(362, 'edrian sasing', '2026-11-20', '18:49:34', 570.00, 600.00, 30.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(363, 'edrian sasing', '2026-11-21', '11:22:07', 2360.00, 2360.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(364, 'edrian sasing', '2026-11-21', '11:22:51', 570.00, 570.00, 0.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(365, 'edrian sasing', '2026-11-21', '12:36:42', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1795235791781\",\"name\":\"christmas rice 5kg\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(366, 'edrian sasing', '2026-11-21', '14:28:58', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(367, 'edrian sasing', '2026-11-21', '15:24:07', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(368, 'edrian sasing', '2026-11-21', '16:30:03', 33385.00, 33385.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":15,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"17700.00\",\"cogs\":16725,\"unit_cost\":1115},{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":7,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"8155.00\",\"cogs\":7560,\"unit_cost\":1080},{\"id\":\"26\",\"name\":\"Masterchef Denurado25kg\",\"qty\":3,\"price\":1330,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"3990.00\",\"cogs\":3750,\"unit_cost\":1250},{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":3,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"3540.00\",\"cogs\":3345,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '5047 519 422336', NULL, NULL, NULL),
(369, 'edrian sasing', '2026-11-21', '17:00:42', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(370, 'edrian sasing', '2026-11-21', '18:32:54', 7375.00, 8000.00, 625.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":2,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2330.00\",\"cogs\":2160,\"unit_cost\":1080},{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115},{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(371, 'edrian sasing', '2026-11-22', '07:39:13', 1180.00, 1200.00, 20.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(372, 'edrian sasing', '2026-11-22', '10:04:48', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(373, 'edrian sasing', '2026-11-22', '11:48:03', 5390.00, 5390.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":2,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"5370.00\",\"cogs\":5130,\"unit_cost\":2565},{\"id\":\"custom-1795319268717\",\"name\":\"CHAGRE\",\"qty\":1,\"price\":20,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"20.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(374, 'edrian sasing', '2026-11-22', '12:22:33', 570.00, 1000.00, 430.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(375, 'edrian sasing', '2026-11-22', '16:04:00', 1180.00, 1200.00, 20.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(376, 'edrian sasing', '2026-11-22', '16:23:01', 1165.00, 2000.00, 835.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(377, 'edrian sasing', '2026-11-22', '18:10:13', 2360.00, 2400.00, 40.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(378, 'edrian sasing', '2026-11-23', '07:49:21', 2315.00, 2320.00, 5.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(379, 'edrian sasing', '2026-11-23', '18:41:20', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(380, 'edrian sasing', '2026-11-24', '08:28:07', 1165.00, 2000.00, 835.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(381, 'edrian sasing', '2026-11-24', '13:29:04', 570.00, 1000.00, 430.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(382, 'edrian sasing', '2026-11-24', '17:07:56', 290.00, 300.00, 10.00, '[{\"id\":\"custom-1795511260945\",\"name\":\"xmas 5kl\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(383, 'edrian sasing', '2026-11-24', '18:26:13', 1180.00, 1200.00, 20.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(384, 'edrian sasing', '2026-11-25', '09:32:30', 3850.00, 3900.00, 50.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565},{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(385, 'edrian sasing', '2026-11-25', '09:34:19', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(386, 'edrian sasing', '2026-11-25', '10:06:29', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(387, 'edrian sasing', '2026-11-25', '10:31:00', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'QRI-11252026014890', NULL, NULL, NULL),
(388, 'edrian sasing', '2026-11-25', '13:29:11', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', '[]', 'voided', 'edrian06', NULL, '2026-11-25 05:31:01', NULL, 'DOUBLE TRANSACTION', '[2026-11-25 05:31:01] Entire transaction voided. Reason: DOUBLE TRANSACTION\n', 'Cash', '', NULL, NULL, NULL),
(389, 'edrian sasing', '2026-11-25', '13:33:26', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '00017624', NULL, NULL, NULL),
(390, 'edrian sasing', '2026-11-26', '10:45:41', 2735.00, 3000.00, 265.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565},{\"id\":\"46\",\"name\":\"Egg\",\"qty\":5,\"price\":10,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"50.00\",\"cogs\":33.9,\"unit_cost\":6.7797}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(391, 'edrian sasing', '2026-11-26', '12:39:39', 2315.00, 2315.00, 0.00, '[{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Metro Bank', 'R18127800707', NULL, NULL, NULL),
(392, 'edrian sasing', '2026-11-26', '14:05:32', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL);
INSERT INTO `transactions` (`id`, `cashier_name`, `date`, `time`, `total`, `paid`, `change_due`, `items`, `original_items`, `status`, `voided_by`, `edited_by`, `voided_at`, `edited_at`, `void_reason`, `edit_remarks`, `payment_method`, `reference_no`, `split_cash_amount`, `split_wallet_amount`, `split_wallet_provider`) VALUES
(393, 'edrian sasing', '2026-11-26', '16:46:46', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(394, 'edrian sasing', '2026-11-26', '17:18:00', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(395, 'edrian sasing', '2026-11-26', '19:14:28', 4720.00, 4720.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":4,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4720.00\",\"cogs\":4460,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '9047709755011', NULL, NULL, NULL),
(396, 'edrian sasing', '2026-11-27', '07:37:58', 570.00, 600.00, 30.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(397, 'edrian sasing', '2026-11-27', '12:58:16', 240.00, 240.00, 0.00, '[{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":1,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"240.00\",\"cogs\":200,\"unit_cost\":200}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', 'ITO261127045413022', NULL, NULL, NULL),
(398, 'edrian sasing', '2026-11-27', '15:15:42', 860.00, 860.00, 0.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550},{\"id\":\"custom-1795763629927\",\"name\":\"xmas\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '0047739008059', NULL, NULL, NULL),
(399, 'edrian sasing', '2026-11-27', '16:05:55', 1180.00, 2000.00, 820.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(400, 'edrian sasing', '2026-11-27', '16:40:38', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', '[]', 'voided', 'edrian06', NULL, '2026-11-27 08:43:53', NULL, 'double input', '[2026-11-27 08:43:53] Entire transaction voided. Reason: double input\n', 'Cash', '', NULL, NULL, NULL),
(401, 'edrian sasing', '2026-11-27', '18:43:27', 570.00, 570.00, 0.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(402, 'edrian sasing', '2026-11-27', '19:07:40', 1320.00, 1520.00, 200.00, '[{\"id\":\"custom-1795777640021\",\"name\":\"Buko Pandan 25kls\",\"qty\":1,\"price\":1320,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"1320.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(403, 'edrian sasing', '2026-11-28', '09:21:00', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(404, 'edrian sasing', '2026-11-28', '15:36:15', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(405, 'edrian sasing', '2026-11-29', '09:45:41', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(406, 'edrian sasing', '2026-11-29', '09:46:29', 570.00, 570.00, 0.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(407, 'edrian sasing', '2026-11-29', '15:19:18', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(408, 'edrian sasing', '2026-11-29', '16:46:02', 1180.00, 1200.00, 20.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(409, 'edrian sasing', '2026-11-29', '23:38:18', 42735.00, 42735.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":11,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"29535.00\",\"cogs\":28215,\"unit_cost\":2565},{\"id\":\"custom-1795966592585\",\"name\":\"buko pandan 25kg\",\"qty\":10,\"price\":1320,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"13200.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(410, 'edrian sasing', '2026-11-29', '23:41:20', 13890.00, 13890.00, 0.00, '[{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":6,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"13890.00\",\"cogs\":12990,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '9047833270410', NULL, NULL, NULL),
(411, 'edrian sasing', '2026-11-29', '23:42:25', 13890.00, 13890.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":6,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"13890.00\",\"cogs\":12990,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '3047814297007', NULL, NULL, NULL),
(412, 'edrian sasing', '2026-11-30', '10:24:06', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(413, 'edrian sasing', '2026-11-30', '11:25:00', 290.00, 300.00, 10.00, '[{\"id\":\"custom-1796009090821\",\"name\":\"xmas\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(414, 'edrian sasing', '2026-11-30', '13:37:30', 7150.00, 7150.00, 0.00, '[{\"id\":\"custom-1796017033722\",\"name\":\"xmas 5kl\",\"qty\":25,\"price\":286,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"7150.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(415, 'edrian sasing', '2026-11-30', '14:45:31', 2375.00, 2375.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115},{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080},{\"id\":\"custom-1796021116173\",\"name\":\"payment\",\"qty\":1,\"price\":30,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"30.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(416, 'edrian sasing', '2026-11-30', '14:50:03', 3060.00, 3060.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165},{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":3,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"720.00\",\"cogs\":600,\"unit_cost\":200},{\"id\":\"custom-1796021376510\",\"name\":\"delivery charged\",\"qty\":1,\"price\":25,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"25.00\",\"cogs\":0,\"unit_cost\":0}]', '[]', 'voided', 'edrian06', NULL, '2026-11-30 08:37:55', NULL, 'it should be gcash payment', '[2026-11-30 08:37:55] Entire transaction voided. Reason: it should be gcash payment\n', 'Cash', '', NULL, NULL, NULL),
(417, 'edrian sasing', '2026-11-30', '15:35:45', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(418, 'edrian sasing', '2026-11-30', '16:04:24', 2360.00, 2400.00, 40.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(419, 'edrian sasing', '2026-11-30', '16:54:03', 570.00, 570.00, 0.00, '[{\"id\":\"52\",\"name\":\"White Rose 10kg\",\"qty\":1,\"price\":570,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"570.00\",\"cogs\":550,\"unit_cost\":550}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(420, 'edrian sasing', '2026-11-30', '18:42:58', 2360.00, 2360.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":2,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2360.00\",\"cogs\":2230,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '20478637201814', NULL, NULL, NULL),
(421, 'edrian sasing', '2026-11-30', '18:45:29', 3060.00, 3060.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165},{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":3,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"720.00\",\"cogs\":600,\"unit_cost\":200},{\"id\":\"custom-1796035497696\",\"name\":\"delivery fee\",\"qty\":1,\"price\":25,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"25.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '7047857115978', NULL, NULL, NULL),
(422, 'edrian sasing', '2026-12-01', '09:37:58', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(423, 'edrian sasing', '2026-12-01', '10:04:41', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(424, 'edrian sasing', '2026-12-01', '16:56:07', 1180.00, 2000.00, 820.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(425, 'edrian sasing', '2026-12-02', '09:48:10', 5000.00, 5000.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565},{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(426, 'edrian sasing', '2026-12-02', '15:41:25', 2685.00, 2700.00, 15.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(427, 'edrian sasing', '2026-12-02', '16:19:57', 290.00, 1000.00, 710.00, '[{\"id\":\"custom-1796199591763\",\"name\":\"xmas 5kl\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(428, 'edrian sasing', '2026-12-02', '17:56:03', 580.00, 1000.00, 420.00, '[{\"id\":\"custom-1796205354937\",\"name\":\"xmas  5kls\",\"qty\":2,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"580.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(429, 'edrian sasing', '2026-12-03', '09:34:12', 12775.00, 12775.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":3,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"8055.00\",\"cogs\":7695,\"unit_cost\":2565},{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":4,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4720.00\",\"cogs\":4460,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(430, 'edrian sasing', '2026-12-03', '10:24:07', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(431, 'edrian sasing', '2026-12-03', '10:51:46', 1180.00, 2000.00, 820.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(432, 'edrian sasing', '2026-12-03', '18:35:34', 2315.00, 2500.00, 185.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(433, 'edrian sasing', '2026-12-03', '20:01:48', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1796299262059\",\"name\":\"xmas 5kl\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(434, 'edrian sasing', '2026-12-04', '08:23:12', 2315.00, 3000.00, 685.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(435, 'edrian sasing', '2026-12-04', '13:50:05', 1180.00, 1200.00, 20.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(436, 'edrian sasing', '2026-12-04', '15:38:47', 5370.00, 5500.00, 130.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":2,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"5370.00\",\"cogs\":5130,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(437, 'edrian sasing', '2026-12-04', '16:45:57', 1180.00, 2000.00, 820.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(438, 'edrian sasing', '2026-12-04', '17:02:06', 1180.00, 1200.00, 20.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(439, 'edrian sasing', '2026-12-04', '17:36:26', 580.00, 1000.00, 420.00, '[{\"id\":\"custom-1796376979874\",\"name\":\"xmas 5kl\",\"qty\":2,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"580.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(440, 'edrian sasing', '2026-12-05', '13:25:01', 1165.00, 1165.00, 0.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(441, 'edrian sasing', '2026-12-05', '13:26:11', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1796448360588\",\"name\":\"xmas 5kls\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(442, 'edrian sasing', '2026-12-05', '14:23:14', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(443, 'edrian sasing', '2026-12-05', '16:14:45', 1180.00, 1500.00, 320.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(444, 'edrian sasing', '2026-12-05', '18:18:56', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(445, 'edrian sasing', '2026-12-05', '19:28:56', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(446, 'edrian sasing', '2026-12-05', '20:35:46', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Metro Bank', 'ITO2611204131848012', NULL, NULL, NULL),
(447, 'edrian sasing', '2026-12-06', '09:04:54', 2895.00, 3000.00, 105.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165},{\"id\":\"custom-1796519049417\",\"name\":\"xmas\",\"qty\":2,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"580.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(448, 'edrian sasing', '2026-12-06', '09:05:14', 140.00, 140.00, 0.00, '[{\"id\":\"43\",\"name\":\"Red Horse 1L\",\"qty\":1,\"price\":140,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"140.00\",\"cogs\":113.04,\"unit_cost\":113.0435}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(449, 'edrian sasing', '2026-12-06', '09:32:26', 1180.00, 1500.00, 320.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(450, 'edrian sasing', '2026-12-06', '09:37:36', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '777344', NULL, NULL, NULL),
(451, 'edrian sasing', '2026-12-06', '09:38:17', 580.00, 600.00, 20.00, '[{\"id\":\"custom-1796521077024\",\"name\":\"xmas 5kls\",\"qty\":2,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"580.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(452, 'edrian sasing', '2026-12-06', '11:27:41', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1796527585500\",\"name\":\"xmas 5klz\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '1048088748', NULL, NULL, NULL),
(453, 'edrian sasing', '2026-12-06', '17:38:24', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(454, 'edrian sasing', '2026-12-06', '17:39:06', 1165.00, 1180.00, 15.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(455, 'edrian sasing', '2026-12-06', '18:34:33', 10920.00, 10920.00, 0.00, '[{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":2,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4630.00\",\"cogs\":4330,\"unit_cost\":2165},{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":2,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4630.00\",\"cogs\":4330,\"unit_cost\":2165},{\"id\":\"31\",\"name\":\"Radiance Mais\",\"qty\":1,\"price\":1660,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1660.00\",\"cogs\":1500,\"unit_cost\":1500}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(456, 'edrian sasing', '2026-12-06', '20:35:23', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '5048103105420', NULL, NULL, NULL),
(457, 'edrian sasing', '2026-12-06', '20:38:02', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', '[]', 'voided', 'edrian06', NULL, '2026-12-06 12:55:52', NULL, 'DOULE INPUT', '[2026-12-06 12:55:52] Entire transaction voided. Reason: DOULE INPUT\n', 'Cash', '', NULL, NULL, NULL),
(458, 'edrian sasing', '2026-12-07', '12:38:19', 870.00, 870.00, 0.00, '[{\"id\":\"custom-1796618294317\",\"name\":\"XMAS 5 KILOS\",\"qty\":3,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"870.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(459, 'edrian sasing', '2026-12-07', '17:09:57', 3035.00, 3035.00, 0.00, '[{\"id\":\"58\",\"name\":\"DON Ramon50kg\",\"qty\":1,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2315.00\",\"cogs\":2165,\"unit_cost\":2165},{\"id\":\"47\",\"name\":\"egg per tray\",\"qty\":3,\"price\":240,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"720.00\",\"cogs\":600,\"unit_cost\":200}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '9048082942738', NULL, NULL, NULL),
(460, 'edrian sasing', '2026-12-07', '17:57:33', 2685.00, 2685.00, 0.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(461, 'edrian sasing', '2026-12-07', '18:48:24', 1180.00, 1200.00, 20.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(462, 'edrian sasing', '2026-12-08', '08:52:29', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1796691137936\",\"name\":\"CHRISTMAS RICE\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(463, 'edrian sasing', '2026-12-08', '09:02:48', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(464, 'edrian sasing', '2026-12-08', '11:55:06', 5685.00, 5685.00, 0.00, '[{\"id\":\"custom-1796702049225\",\"name\":\"CARLOS 5KILO\",\"qty\":12,\"price\":250,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"3000.00\",\"cogs\":0,\"unit_cost\":0},{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(465, 'edrian sasing', '2026-12-08', '12:17:54', 12090.00, 12090.00, 0.00, '[{\"id\":\"30\",\"name\":\"Carlos Uno 50kg\",\"qty\":2,\"price\":2315,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"4630.00\",\"cogs\":4330,\"unit_cost\":2165},{\"id\":\"31\",\"name\":\"Radiance Mais\",\"qty\":1,\"price\":1660,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1660.00\",\"cogs\":1500,\"unit_cost\":1500},{\"id\":\"custom-1796703444600\",\"name\":\"CHRISTTMAS 5KG\",\"qty\":20,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"5800.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(466, 'edrian sasing', '2026-12-08', '15:28:06', 1165.00, 1200.00, 35.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(467, 'edrian sasing', '2026-12-08', '16:34:03', 290.00, 290.00, 0.00, '[{\"id\":\"custom-1796718833041\",\"name\":\"CHRISTMAS 5KL\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(468, 'edrian sasing', '2026-12-08', '16:58:24', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'GCash', '7048176720665', NULL, NULL, NULL),
(469, 'edrian sasing', '2026-12-08', '17:02:07', 1450.00, 1450.00, 0.00, '[{\"id\":\"custom-1796720493459\",\"name\":\"CHRISTMAS 5KL\",\"qty\":5,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"1450.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(470, 'edrian sasing', '2026-12-08', '17:23:14', 2685.00, 3000.00, 315.00, '[{\"id\":\"61\",\"name\":\"Tokayo 50kg\",\"qty\":1,\"price\":2685,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"2685.00\",\"cogs\":2565,\"unit_cost\":2565}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(471, 'edrian sasing', '2026-12-08', '17:30:34', 290.00, 500.00, 210.00, '[{\"id\":\"custom-1796722199291\",\"name\":\"CHRISTMAS 5KL\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(472, 'edrian sasing', '2026-12-09', '11:46:53', 290.00, 1000.00, 710.00, '[{\"id\":\"custom-1796788008419\",\"name\":\"CHRISTMAS\",\"qty\":1,\"price\":290,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"290.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(473, 'edrian sasing', '2026-12-09', '14:09:38', 1180.00, 1180.00, 0.00, '[{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(474, 'edrian sasing', '2026-12-09', '16:22:34', 1180.00, 1180.00, 0.00, '[{\"id\":\"29\",\"name\":\"Carlos Uno 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(475, 'edrian sasing', '2026-12-09', '16:29:04', 3645.00, 3645.00, 0.00, '[{\"id\":\"custom-1796804735431\",\"name\":\"CHRISTMAS CARLOS YELLOW\",\"qty\":5,\"price\":250,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"1250.00\",\"cogs\":0,\"unit_cost\":0},{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080},{\"id\":\"54\",\"name\":\"Don Ramon 25kg\",\"qty\":1,\"price\":1180,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1180.00\",\"cogs\":1115,\"unit_cost\":1115},{\"id\":\"custom-1796804890796\",\"name\":\"DELIVERY FEE\",\"qty\":1,\"price\":50,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"50.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Metro Bank', '780745', NULL, NULL, NULL),
(476, 'edrian sasing', '2026-12-10', '13:49:47', 560.00, 560.00, 0.00, '[{\"id\":\"custom-1796881781476\",\"name\":\"CHRISTMAS\",\"qty\":2,\"price\":280,\"measurement_type\":\"pcs\",\"unit\":\"pcs\",\"total\":\"560.00\",\"cogs\":0,\"unit_cost\":0}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL),
(477, 'edrian sasing', '2026-12-10', '13:52:03', 1165.00, 1165.00, 0.00, '[{\"id\":\"62\",\"name\":\"Carlos uno25kg yellow\",\"qty\":1,\"price\":1165,\"measurement_type\":\"pieces\",\"unit\":\"pcs\",\"total\":\"1165.00\",\"cogs\":1080,\"unit_cost\":1080}]', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cash', '', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `fullname` varchar(100) DEFAULT NULL,
  `role` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `type` varchar(50) NOT NULL DEFAULT 'User'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `fullname`, `role`, `created_at`, `type`) VALUES
(1, 'ECWS', '$2y$10$cPoaONuIU6qP0C8BPToeQeMNPa1rnhVlKHDWgexhowoQy11LApPA6', 'Engineering and Civil Works', 'admin', '2025-07-04 05:41:47', 'admin');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `breads`
--
ALTER TABLE `breads`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `bread_remain`
--
ALTER TABLE `bread_remain`
  ADD PRIMARY KEY (`id`),
  ADD KEY `bread_id` (`bread_id`),
  ADD KEY `date_recorded` (`date_recorded`);

--
-- Indexes for table `edit_deletion_log`
--
ALTER TABLE `edit_deletion_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `transaction_id` (`transaction_id`),
  ADD KEY `deleted_by` (`deleted_by`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `expired_products`
--
ALTER TABLE `expired_products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_batch` (`batch_id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_expiry_date` (`expiry_date`);

--
-- Indexes for table `inventory_audit`
--
ALTER TABLE `inventory_audit`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `new_user`
--
ALTER TABLE `new_user`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `fullname` (`fullname`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `payment_methods`
--
ALTER TABLE `payment_methods`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_active` (`is_active`),
  ADD KEY `idx_provider` (`provider`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `product_batches`
--
ALTER TABLE `product_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_expiry_date` (`expiry_date`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `registration_keys`
--
ALTER TABLE `registration_keys`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `reserved_items`
--
ALTER TABLE `reserved_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `restock_requests`
--
ALTER TABLE `restock_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `sync_log`
--
ALTER TABLE `sync_log`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`),
  ADD KEY `idx_key` (`setting_key`);

--
-- Indexes for table `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `breads`
--
ALTER TABLE `breads`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `bread_remain`
--
ALTER TABLE `bread_remain`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `edit_deletion_log`
--
ALTER TABLE `edit_deletion_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expired_products`
--
ALTER TABLE `expired_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `inventory_audit`
--
ALTER TABLE `inventory_audit`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=106;

--
-- AUTO_INCREMENT for table `new_user`
--
ALTER TABLE `new_user`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `payment_methods`
--
ALTER TABLE `payment_methods`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=67;

--
-- AUTO_INCREMENT for table `product_batches`
--
ALTER TABLE `product_batches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=73;

--
-- AUTO_INCREMENT for table `registration_keys`
--
ALTER TABLE `registration_keys`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `reserved_items`
--
ALTER TABLE `reserved_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `restock_requests`
--
ALTER TABLE `restock_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sync_log`
--
ALTER TABLE `sync_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1028;

--
-- AUTO_INCREMENT for table `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=478;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bread_remain`
--
ALTER TABLE `bread_remain`
  ADD CONSTRAINT `bread_remain_ibfk_1` FOREIGN KEY (`bread_id`) REFERENCES `breads` (`id`);

--
-- Constraints for table `edit_deletion_log`
--
ALTER TABLE `edit_deletion_log`
  ADD CONSTRAINT `edit_deletion_log_ibfk_1` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`),
  ADD CONSTRAINT `edit_deletion_log_ibfk_2` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
