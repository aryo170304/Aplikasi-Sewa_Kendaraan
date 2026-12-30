-- phpMyAdmin SQL Dump
-- Database: `d2ftrans`
-- Updated schema & seed data for D2FTRANS (PHP, HTML, CSS, JSON)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

CREATE DATABASE IF NOT EXISTS `d2ftrans`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `d2ftrans`;

-- --------------------------------------------------------
-- Struktur dari tabel `users`
-- --------------------------------------------------------

DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `reservations`;
DROP TABLE IF EXISTS `user_sessions`;
DROP TABLE IF EXISTS `vehicles`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `phone` varchar(25) NOT NULL,
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`, `name`, `email`, `password`, `phone`, `role`, `created_at`) VALUES
(1, 'Admin D2FTRANS', 'admin@d2ftrans.test', 'password', '081234567890', 'admin', '2026-12-01 15:16:10'),
(2, 'dimas', 'kulodimas1734@gmail.com', '$2y$10$TXwtoeRESq4wzue1t6BaPu2DLAU2OAGy9BoopVio99qAJk6v5hjsC', '088212173724', 'customer', '2026-12-02 00:09:47');

-- --------------------------------------------------------
-- Struktur dari tabel `user_sessions`
-- --------------------------------------------------------

CREATE TABLE `user_sessions` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(10) UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `fk_sessions_user` (`user_id`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Struktur dari tabel `vehicles`
-- --------------------------------------------------------

CREATE TABLE `vehicles` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `plate_number` varchar(20) DEFAULT NULL,
  `type` enum('Mobil','Motor','Bus') NOT NULL,
  `seats` smallint(5) UNSIGNED NOT NULL,
  `transmission` varchar(30) NOT NULL,
  `price` decimal(12,2) NOT NULL,
  `image` text DEFAULT NULL,
  `popular` tinyint(1) NOT NULL DEFAULT 0,
  `availability` enum('available','unavailable') NOT NULL DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `vehicles` (`id`, `name`, `plate_number`, `type`, `seats`, `transmission`, `price`, `image`, `popular`, `availability`, `created_at`) VALUES
(1, 'Toyota Avanza', 'D 1420 FTR', 'Mobil', 7, 'Otomatis', 425000.00, 'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=900&q=80', 1, 'available', '2026-12-01 15:16:10'),
(2, 'Honda PCX 160', 'D 4812 PCX', 'Motor', 2, 'Otomatis', 125000.00, 'https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=900&q=80', 0, 'available', '2026-12-01 15:16:10'),
(3, 'Hiace Commuter', 'D 7710 HCE', 'Bus', 15, 'Manual', 1350000.00, 'https://images.unsplash.com/photo-1544620347-c4fd4a3d5957?auto=format&fit=crop&w=900&q=80', 1, 'available', '2026-12-01 15:16:10'),
(4, 'Honda Brio', 'D 1908 BRIO', 'Mobil', 5, 'Otomatis', 350000.00, 'https://images.unsplash.com/photo-1502877338535-766e1452684a?auto=format&fit=crop&w=900&q=80', 0, 'available', '2026-12-01 15:16:10'),
(5, 'Yamaha NMAX', 'D 3321 NMX', 'Motor', 2, 'Otomatis', 140000.00, 'https://images.unsplash.com/photo-1609630875171-b1321377ee65?auto=format&fit=crop&w=900&q=80', 0, 'available', '2026-12-01 15:16:10'),
(6, 'Medium Bus 33', 'D 8801 BUS', 'Bus', 33, 'Manual', 2450000.00, 'https://images.unsplash.com/photo-1494515843206-f3117d3f51b7?auto=format&fit=crop&w=900&q=80', 0, 'available', '2026-12-01 15:16:10');

-- --------------------------------------------------------
-- Struktur dari tabel `reservations`
-- --------------------------------------------------------

CREATE TABLE `reservations` (
  `id` varchar(20) NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `vehicle_id` int(10) UNSIGNED NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `pickup_location` varchar(150) NOT NULL,
  `notes` text DEFAULT NULL,
  `promo_code` varchar(30) DEFAULT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL,
  `status` enum('pending_payment','confirmed','cancelled','completed','rented','waiting_approval') NOT NULL DEFAULT 'pending_payment',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_reservations_user` (`user_id`),
  KEY `fk_reservations_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_reservations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_reservations_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Struktur dari tabel `payments`
-- --------------------------------------------------------

CREATE TABLE `payments` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `reservation_id` varchar(20) NOT NULL,
  `receipt_code` varchar(32) DEFAULT NULL,
  `method` varchar(50) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `status` enum('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_payments_reservation` (`reservation_id`),
  CONSTRAINT `fk_payments_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
