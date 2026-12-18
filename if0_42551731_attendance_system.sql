-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: sql206.infinityfree.com
-- Generation Time: Dec 07, 2026 at 09:50 AM
-- Server version: 11.8.10-MariaDB
-- PHP Version: 8.4.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `if0_42551731_attendance_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `semester` varchar(50) DEFAULT 'First Semester',
  `subject` varchar(20) NOT NULL,
  `term` enum('Prelim','Midterm','Final') NOT NULL DEFAULT 'Midterm',
  `attendance_status` enum('Present','Absent','Excuse') NOT NULL,
  `excuse_reason` varchar(255) DEFAULT NULL,
  `excuse_attachment` varchar(255) DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `time_marked` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `student_id`, `semester`, `subject`, `term`, `attendance_status`, `excuse_reason`, `excuse_attachment`, `attendance_date`, `time_marked`) VALUES
(103, 11, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:40:43'),
(104, 14, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:43:49'),
(105, 37, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:20'),
(106, 7, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:31'),
(107, 34, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:34'),
(108, 25, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:46'),
(109, 20, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:47'),
(110, 12, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:49'),
(111, 16, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:44:51'),
(112, 38, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:09'),
(113, 3, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:16'),
(114, 15, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:16'),
(115, 22, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:20'),
(116, 9, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:23'),
(117, 13, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:24'),
(118, 41, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:29'),
(119, 24, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:45:55'),
(120, 29, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:22'),
(121, 48, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:29'),
(122, 2, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:34'),
(123, 27, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:37'),
(124, 35, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:51'),
(125, 40, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:52'),
(126, 28, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:46:57'),
(127, 32, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:47:10'),
(128, 30, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:47:20'),
(129, 4, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:47:31'),
(130, 46, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:49:17'),
(131, 23, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:49:22'),
(132, 36, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:49:48'),
(133, 6, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:49:50'),
(134, 5, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:50:20'),
(135, 43, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:50:27'),
(136, 19, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:52:13'),
(137, 47, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 03:53:27'),
(138, 21, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 04:00:12'),
(139, 17, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 04:02:48'),
(140, 18, 'Second Semester', 'ITSP2C', 'Prelim', 'Present', NULL, NULL, '2026-12-01', '2026-12-01 04:04:30'),
(142, 8, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(143, 10, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(144, 26, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(145, 31, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(146, 33, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(147, 39, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(148, 42, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(149, 44, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(150, 45, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(151, 49, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(152, 50, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(153, 51, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 04:07:16'),
(154, 52, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 05:21:04'),
(155, 1, 'Second Semester', 'ITSP2C', 'Prelim', 'Absent', NULL, NULL, '2026-12-01', '2026-12-01 07:23:18'),
(156, 17, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:56:50'),
(157, 14, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:56:51'),
(158, 7, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:19'),
(159, 43, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:24'),
(160, 2, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:31'),
(161, 24, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:32'),
(162, 11, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:36'),
(163, 9, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:37'),
(164, 40, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:39'),
(165, 16, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:41'),
(166, 8, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:57:49'),
(167, 15, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:58:11'),
(168, 32, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:58:16'),
(169, 12, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:58:17'),
(170, 37, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:58:32'),
(171, 30, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:58:33'),
(172, 13, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:59:04'),
(173, 22, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:59:14'),
(174, 6, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:59:37'),
(175, 28, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:59:41'),
(176, 46, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 04:59:53'),
(177, 35, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:00:11'),
(178, 26, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:00:34'),
(179, 21, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:01:16'),
(180, 47, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:01:33'),
(181, 41, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:01:34'),
(182, 5, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:01:58'),
(183, 48, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:02:08'),
(184, 42, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:02:16'),
(185, 36, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:04:31'),
(186, 27, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:04:32'),
(187, 25, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:08:15'),
(188, 49, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:08:49'),
(189, 39, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:10:33'),
(190, 18, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:11:13'),
(191, 19, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:13:48'),
(192, 23, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:16:01'),
(193, 4, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:30:05'),
(194, 1, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:30:41'),
(195, 20, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:31:45'),
(196, 10, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:32:30'),
(197, 29, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:36:05'),
(198, 45, 'Second Semester', 'IAS102', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 05:38:14'),
(199, 38, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:42:08'),
(200, 44, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:44:52'),
(201, 52, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:52:06'),
(202, 34, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:52:32'),
(203, 31, 'Second Semester', 'IAS102', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:53:08'),
(204, 3, 'Second Semester', 'IAS102', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 05:54:17'),
(205, 33, 'Second Semester', 'IAS102', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 05:54:17'),
(206, 50, 'Second Semester', 'IAS102', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 05:54:17'),
(207, 51, 'Second Semester', 'IAS102', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 05:54:17'),
(208, 6, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:27'),
(209, 12, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:29'),
(210, 9, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:30'),
(211, 10, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:43'),
(212, 11, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:43'),
(213, 43, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:43'),
(214, 14, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:44'),
(215, 32, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:46'),
(216, 13, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:47'),
(217, 16, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:49'),
(218, 4, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:50'),
(219, 19, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:52'),
(220, 28, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:57'),
(221, 17, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:58'),
(222, 26, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:57:59'),
(223, 48, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:02'),
(224, 27, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:04'),
(225, 2, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:18'),
(226, 46, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:22'),
(227, 40, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:29'),
(228, 30, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:36'),
(229, 34, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:39'),
(230, 1, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:40'),
(231, 49, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:58:51'),
(232, 35, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:59:29'),
(233, 52, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:59:41'),
(234, 29, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 05:59:49'),
(235, 25, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:01:04'),
(236, 21, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:02:16'),
(237, 24, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:02:21'),
(238, 15, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:03:07'),
(239, 37, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:03:07'),
(240, 41, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:04:35'),
(241, 8, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:05:09'),
(242, 47, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:05:27'),
(243, 36, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:07:10'),
(244, 3, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:09:33'),
(245, 5, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:12:18'),
(246, 39, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:16:20'),
(247, 18, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:16:57'),
(248, 22, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:17:28'),
(249, 33, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:24:14'),
(250, 44, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:24:23'),
(251, 20, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:42:40'),
(252, 31, 'Second Semester', 'SP101', 'Prelim', 'Present', NULL, NULL, '2026-12-03', '2026-12-03 06:43:37'),
(253, 7, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(254, 23, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(255, 38, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(256, 42, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(257, 45, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(258, 50, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(259, 51, 'Second Semester', 'SP101', 'Prelim', 'Absent', NULL, NULL, '2026-12-03', '2026-12-03 06:44:52'),
(260, 48, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:33:53'),
(261, 40, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:04'),
(262, 4, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:08'),
(263, 38, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:17'),
(264, 19, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:19'),
(265, 27, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:20'),
(266, 22, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:23'),
(267, 7, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:26'),
(268, 12, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:26'),
(269, 13, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:29'),
(270, 1, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:34'),
(271, 14, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:43'),
(272, 21, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:49'),
(273, 24, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:49'),
(274, 51, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:34:57'),
(275, 43, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:38'),
(276, 3, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:39'),
(277, 28, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:45'),
(278, 30, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:48'),
(279, 32, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:48'),
(280, 6, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:35:57'),
(281, 41, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:36:24'),
(282, 37, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:36:28'),
(283, 5, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:36:35'),
(284, 25, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:36:39'),
(285, 36, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:37:16'),
(286, 29, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:37:26'),
(287, 39, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:37:42');
INSERT INTO `attendance` (`id`, `student_id`, `semester`, `subject`, `term`, `attendance_status`, `excuse_reason`, `excuse_attachment`, `attendance_date`, `time_marked`) VALUES
(288, 46, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:38:02'),
(289, 52, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:38:06'),
(290, 16, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:38:45'),
(291, 44, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:40:33'),
(292, 49, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:40:51'),
(293, 26, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:42:31'),
(294, 11, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:42:56'),
(295, 2, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:44:30'),
(296, 35, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:45:06'),
(297, 17, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:49:31'),
(298, 10, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 05:58:02'),
(299, 8, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(300, 9, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(301, 15, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(302, 18, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(303, 20, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(304, 23, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(305, 31, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(306, 33, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(307, 34, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(308, 42, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(309, 45, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(310, 47, 'Second Semester', 'SA101', 'Prelim', 'Absent', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(311, 50, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-05', '2026-12-05 06:04:22'),
(314, 34, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-31', '2026-12-05 06:25:53'),
(315, 50, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-31', '2026-12-05 06:26:27'),
(316, 20, 'Second Semester', 'SA101', 'Prelim', 'Present', NULL, NULL, '2026-12-31', '2026-12-05 06:27:24');

-- --------------------------------------------------------

--
-- Table structure for table `attendance_sessions`
--

CREATE TABLE `attendance_sessions` (
  `id` int(11) NOT NULL,
  `session_token` varchar(64) DEFAULT NULL,
  `semester` varchar(50) DEFAULT 'First Semester',
  `subject` varchar(20) NOT NULL,
  `term` enum('Prelim','Midterm','Final') NOT NULL DEFAULT 'Midterm',
  `session_date` date NOT NULL,
  `end_time` time NOT NULL,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendance_sessions`
--

INSERT INTO `attendance_sessions` (`id`, `session_token`, `semester`, `subject`, `term`, `session_date`, `end_time`, `deleted_at`) VALUES
(2, NULL, 'Second Semester', 'ITSP2C', 'Prelim', '2026-12-01', '12:07:16', NULL),
(3, NULL, 'Second Semester', 'IAS102', 'Prelim', '2026-12-03', '13:54:17', NULL),
(4, NULL, 'Second Semester', 'SP101', 'Prelim', '2026-12-03', '14:44:52', NULL),
(5, NULL, 'Second Semester', 'SA101', 'Prelim', '2026-12-05', '14:00:00', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `id` int(11) NOT NULL,
  `semester_name` varchar(50) NOT NULL,
  `is_active` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`id`, `semester_name`, `is_active`) VALUES
(1, 'First Semester', 0),
(2, 'Second Semester', 1);

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('maintenance_end_time', '2026-12-01T13:00'),
('maintenance_mode', '0');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `student_id_number` varchar(50) DEFAULT NULL,
  `student_name` varchar(100) NOT NULL,
  `view_password` varchar(100) DEFAULT NULL,
  `account_status` enum('Active','Inactive') DEFAULT 'Active',
  `warning_level` int(11) DEFAULT 0,
  `warning_message` text DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `sem1_enrolled` tinyint(1) NOT NULL DEFAULT 1,
  `sem2_enrolled` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `student_id_number`, `student_name`, `view_password`, `account_status`, `warning_level`, `warning_message`, `deleted_at`, `sem1_enrolled`, `sem2_enrolled`) VALUES
(1, '240118137', 'APA-AP, CHARITIE OREVILLO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(2, '240103369', 'AURE, KIER ANTIPASADO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(3, '240106259', 'BACCAY, JOHNLEE ROJAS', '123456', 'Active', 0, NULL, NULL, 1, 0),
(4, '240108688', 'BALDEVINO, IVAN LOPEZ', '123456', 'Active', 0, NULL, NULL, 1, 0),
(5, '240106258', 'BATALLER, JOHN CARLO ORTILLADA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(6, '240100222', 'BIEN, MARK NEIL MANZO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(7, '240110364', 'CALAPRE, MARVIN BERNANTE', '123456', 'Active', 0, NULL, NULL, 1, 0),
(8, '240105470', 'CAÃ‘ETE, EDMARK BILLEZA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(9, '22018789', 'CANETE, ARVIE GANALON', '123456', 'Active', 0, NULL, NULL, 1, 0),
(10, '250100040', 'CASTULO, RENZ VAN SUANGCO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(11, '230105627', 'CINCO, NASH VERIAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(12, '240114493', 'CLARIDAD, CHRISTIAN JAY MALTO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(13, '240109228', 'DEL ROSARIO, JASMIN CRAGE CENTENO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(14, '240115059', 'DORDINES, JOHN RAYMART GAOR', '123456', 'Active', 0, NULL, NULL, 1, 0),
(15, '240105518', 'DULATRE, JAYVEE GOLTIANO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(16, '240101154', 'FRANCISCO, NICOLE ZORBETO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(17, '240105451', 'GABULE, ROY IGNACIO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(18, '240104470', 'GAJELLOMA, CLENT BILAD', '123456', 'Active', 0, NULL, NULL, 1, 0),
(19, '240110062', 'GALARIDO, DWAYNE COSTELO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(20, '240102182', 'GIGANTE, ANGELO YUAN OCTAT', '123456', 'Active', 0, NULL, NULL, 1, 0),
(21, '240103879', 'GIMPAYA, JOHN KENNETH COLOMEDA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(22, '240107855', 'GOMEZ, BERNADETTE AMLANE', '123456', 'Active', 0, NULL, NULL, 1, 0),
(23, '240115034', 'GUZMAN, ANGELINE ORANZ', '123456', 'Active', 0, NULL, NULL, 1, 0),
(24, '240104951', 'JALAYAHAY, DAISY BERMAS', '123456', 'Active', 0, NULL, NULL, 1, 0),
(25, '240103392', 'JERUSALEM, VANESSA PERAJA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(26, '240107982', 'JOVEN, ERWIN MIKKO R', '123456', 'Active', 0, NULL, NULL, 1, 0),
(27, '240108786', 'LARIOQUE, CARL VINCENT LUROPAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(28, '240108785', 'LIGON, RAMVIN CAÃ‘ETE', '123456', 'Active', 0, NULL, NULL, 1, 0),
(29, '240107796', 'MADELO, JUSTINE ABESIA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(30, '240106432', 'MANLUNAS, KENETH PALMA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(31, '240113066', 'MARIGONDON, JUAN MIGUEL GABISAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(32, '240108821', 'MATUCOL, RAUL JR. T.', '123456', 'Active', 0, NULL, NULL, 1, 0),
(33, '240107891', 'MIÃ‘ANO, ANGELO NGALONGALO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(34, '240108404', 'MONTEREY, JOSHUA CASES', '123456', 'Active', 0, NULL, NULL, 1, 0),
(35, '240108189', 'NACION, JORDAN MORTA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(36, '240104708', 'NOBO, JERWIN OLALO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(37, '240105580', 'RAMONIDA, MANNY HEDRAGA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(38, '240112619', 'RAMOS, IAN JHAY YMASA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(39, '240107438', 'RIÃ‘O, JAMESON MELCHOR', '123456', 'Active', 0, NULL, NULL, 1, 0),
(40, '240111275', 'SALIGUMBA, ABRAHIM V.', '123456', 'Active', 0, NULL, NULL, 1, 0),
(41, '240110713', 'SAMPIANO, JENNY ABARCA', '123456', 'Active', 0, NULL, NULL, 1, 0),
(42, '240106420', 'SANTOS, CHRISTIAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(43, '240109559', 'SAYGO, MARK DANIEL ROSALEJOS', '123456', 'Active', 0, NULL, NULL, 1, 0),
(44, '240102253', 'SORIANO, JUSTIN LEE BACATAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(45, '240110061', 'SORILLA, JAMES DAVID CAMACHO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(46, '240115320', 'SUMAGAYSAY, ANNALEE TAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(47, '240101862', 'TAMAYO, JUSTINE CAPISTRANO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(48, '240108787', 'TOLENTINO, PAUL CRISTAN DARACAN', '123456', 'Active', 0, NULL, NULL, 1, 0),
(49, '240109525', 'TURLA, FRANCOIS BAINTO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(50, '240100930', 'VILLEGAS, SOFIA MEE SOLASCO', '123456', 'Active', 0, NULL, NULL, 1, 0),
(51, '240110258', 'ZAIDE, VIRGILIO JUNIOR', '123456', 'Active', 0, NULL, NULL, 1, 0),
(52, '240113404', 'ASTILLO, FLORDELIZA L.', '$2y$12$rh0JCz6DH2BGo9AZP1Kj3enrhrrmH03OklMD4C4.R0ZcS9.4sG9Iu', 'Active', 0, NULL, NULL, 1, 0);

-- --------------------------------------------------------

--
-- Table structure for table `student_warnings`
--

CREATE TABLE `student_warnings` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `warning_level` int(11) NOT NULL,
  `warning_subject` varchar(50) NOT NULL,
  `warning_message` text NOT NULL,
  `warning_date` date NOT NULL,
  `warning_time` time NOT NULL,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `student_warnings`
--

INSERT INTO `student_warnings` (`id`, `student_id`, `warning_level`, `warning_subject`, `warning_message`, `warning_date`, `warning_time`, `deleted_at`) VALUES
(1, 45, 1, 'IAS102', 'FIRST WARNING â€” ATTENDANCE VIOLATION\r\n\r\nSubject: IAS102\r\nDate: December 3, 2026\r\nTime: 1:38 PM\r\n\r\nThis serves as your official First Warning regarding attendance verification for the online class session.\r\n\r\nPlease be reminded that submitting attendance without being physically present and actively participating violates institutional policy. Attendance logs are subject to audit.\r\n\r\nKindly ensure strict compliance moving forward.', '2026-12-03', '13:38:00', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `subject_name` varchar(150) DEFAULT NULL,
  `subject_code` varchar(50) NOT NULL,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `semester_id`, `subject_name`, `subject_code`, `deleted_at`) VALUES
(1, 2, 'Web Security', 'ITSP2C', NULL),
(3, 2, 'Information Assurance and Security 2', 'IAS102', NULL),
(4, 2, 'Social and Professional Issues', 'SP101', NULL),
(5, 2, 'Technopreneurship', 'TEC101', NULL),
(6, 2, 'Business Process Management in IT', 'BPM101', NULL),
(7, 2, 'System Administration And Maintenance', 'SA101', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `term_settings`
--

CREATE TABLE `term_settings` (
  `term_name` varchar(20) NOT NULL,
  `is_visible` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `term_settings`
--

INSERT INTO `term_settings` (`term_name`, `is_visible`, `is_active`) VALUES
('Final', 0, 0),
('Midterm', 0, 0),
('Prelim', 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `name` varchar(100) NOT NULL,
  `role` enum('admin') DEFAULT 'admin',
  `profile_photo` varchar(255) DEFAULT NULL,
  `last_active` datetime DEFAULT current_timestamp(),
  `is_online` tinyint(4) DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `profile_photo`, `last_active`, `is_online`, `deleted_at`) VALUES
(4, 'Admin', '$2y$12$FRA9mnMbeNQ3Sag0PqueCeMHxHBnNMm/dH8D8JrVJD8p0qOV89NFG', 'Admin', 'admin', 'uploads/profiles/admin_4_1787667496.jpg', '2026-12-05 15:18:48', 0, NULL),
(8, 'Nash', '$2y$12$PfkV/iB2p0iBu.DUb235aOqmgEAQM9vBVyg8qPncW4fo4sp9BsP8m', 'Secretary', 'admin', 'uploads/profiles/admin_8_1795437916.jpeg', '2026-12-05 14:25:40', 0, NULL),
(9, 'Nicole', '$2y$12$oXc0Gvj.aqrc04FX8smxvugBuqVKehpYmkEx6TxNgeeT4p9OF7vSe', 'Mayor', 'admin', NULL, '2026-11-23 22:33:56', 0, NULL),
(10, 'Abrahim', '$2y$12$3.NqnPgANG8Oby55GO0WveUqYCEC0su8hQYlwjpaV5gShzpndsu6S', 'Vice Mayor', 'admin', NULL, '2026-11-23 20:14:25', 0, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_name` (`student_name`);

--
-- Indexes for table `student_warnings`
--
ALTER TABLE `student_warnings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `semester_id` (`semester_id`);

--
-- Indexes for table `term_settings`
--
ALTER TABLE `term_settings`
  ADD PRIMARY KEY (`term_name`);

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
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=317;

--
-- AUTO_INCREMENT for table `attendance_sessions`
--
ALTER TABLE `attendance_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=53;

--
-- AUTO_INCREMENT for table `student_warnings`
--
ALTER TABLE `student_warnings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `subjects`
--
ALTER TABLE `subjects`
  ADD CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
