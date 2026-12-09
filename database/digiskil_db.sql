-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 04:54 PM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.5.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `digiskil_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `role` varchar(20) DEFAULT NULL,
  `action` varchar(150) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`log_id`, `user_id`, `full_name`, `role`, `action`, `details`, `created_at`) VALUES
(1, 3, 'Admin', 'admin', 'Cleared activity logs', '', '2026-08-30 23:09:44'),
(2, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-05 12:23:57'),
(5, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-05 22:37:11'),
(6, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-05 22:37:19'),
(7, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-05 22:39:46'),
(9, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-06 22:21:01'),
(11, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-09 00:02:28'),
(12, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-13 20:45:03'),
(13, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-13 21:04:39'),
(18, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-13 21:08:49'),
(20, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-13 21:30:43'),
(21, 3, 'Admin', 'admin', 'Updated facilitator account', 'Nica Nobleza (ID 11)', '2026-09-13 21:54:22'),
(22, 3, 'Admin', 'admin', 'Updated facilitator account', 'Grace Arena (ID 12)', '2026-09-13 22:19:56'),
(24, 3, 'Admin', 'admin', 'Updated learner account', 'Grace Arena (ID 12)', '2026-09-13 23:03:45'),
(27, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-14 13:52:12'),
(36, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-14 22:07:13'),
(50, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-26 00:32:23'),
(51, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-26 14:24:57'),
(52, 3, 'Admin', 'admin', 'Suspended learner account', 'Learner: Grace Arena (ID 12)', '2026-09-26 15:21:39'),
(53, 3, 'Admin', 'admin', 'Activated learner account', 'Learner: Grace Arena (ID 12)', '2026-09-26 15:22:29'),
(54, 3, 'Admin', 'admin', 'Suspended learner account', 'Learner: Grace Arena (ID 12)', '2026-09-26 15:24:28'),
(55, 3, 'Admin', 'admin', 'Activated learner account', 'Learner: Grace Arena (ID 12)', '2026-09-26 15:24:54'),
(56, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 14:39:23'),
(57, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 14:40:51'),
(62, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 16:55:43'),
(63, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 16:56:02'),
(64, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 16:56:19'),
(65, 3, 'Admin', 'admin', 'Updated facilitator account', 'Edrian Paler (ID 13)', '2026-09-27 16:56:44'),
(66, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 16:56:57'),
(71, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 22:23:21'),
(72, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 22:23:26'),
(74, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 22:24:46'),
(75, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 22:24:48'),
(78, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-27 22:48:56'),
(79, 3, 'Admin', 'admin', 'Updated learner account', 'Edrian Paler (ID 13)', '2026-09-27 22:49:46'),
(80, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-27 22:49:53'),
(84, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-28 21:01:25'),
(85, 3, 'Admin', 'admin', 'Updated facilitator account', 'Edrian Paler (ID 13)', '2026-09-28 22:03:50'),
(86, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-28 22:04:00'),
(89, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-28 22:47:30'),
(90, 3, 'Admin', 'admin', 'Logged out', '', '2026-09-28 23:05:43'),
(96, 3, 'Admin', 'admin', 'Logged in', '', '2026-09-28 23:14:14'),
(97, 3, 'Admin', 'admin', 'Logged in', '', '2026-10-30 22:17:04'),
(98, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-09 02:25:33'),
(99, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-09 03:11:26'),
(100, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-09 03:17:09'),
(101, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-09 03:47:11'),
(109, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-09 04:23:09'),
(110, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-14 20:31:14'),
(111, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-14 21:00:01'),
(112, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-14 21:17:01'),
(113, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-15 06:29:40'),
(114, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-15 06:56:24'),
(116, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-16 16:13:34'),
(117, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-16 16:16:06'),
(120, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-16 16:17:53'),
(121, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-16 16:25:24'),
(124, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-16 16:30:03'),
(125, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-25 04:51:18'),
(126, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-25 04:51:53'),
(132, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-25 05:07:39'),
(133, 3, 'Admin', 'admin', 'Updated facilitator account', 'Grace Arena (ID 12)', '2026-11-25 05:08:09'),
(134, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-25 05:08:13'),
(138, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-28 14:07:24'),
(139, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #13 from \"Digital Communication and Everyday Online Services\"', '2026-11-28 14:07:59'),
(140, 3, 'Admin', 'admin', 'Deleted learner account', 'Learner: Marc Mosot (ID 14)', '2026-11-28 14:20:20'),
(141, 3, 'Admin', 'admin', 'Deleted facilitator account', 'Edrian Paler (ID 13)', '2026-11-28 14:29:37'),
(142, 3, 'Admin', 'admin', 'Deleted facilitator account', 'Grace Arena (ID 12)', '2026-11-28 14:29:48'),
(143, 3, 'Admin', 'admin', 'Deleted facilitator account', 'Nica Nobleza (ID 11)', '2026-11-28 14:29:56'),
(144, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-28 14:31:37'),
(145, 15, 'Maria Makiling', 'learner', 'Logged in', '', '2026-11-28 14:32:54'),
(146, 15, 'Maria Makiling', 'learner', 'Self-enrolled', 'Course \"Spotting Scams and Staying Safe Online\"', '2026-11-28 14:33:47'),
(147, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-28 14:34:21'),
(148, 3, 'Admin', 'admin', 'Approved offline course download', 'Spotting Scams and Staying Safe Online — request #1', '2026-11-28 14:45:52'),
(149, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-28 14:46:05'),
(150, 15, 'Maria Makiling', 'learner', 'Logged in', '', '2026-11-28 14:46:12'),
(151, 15, 'Maria Makiling', 'learner', 'Self-enrolled', 'Course \"Digital Communication and Everyday Online Services\"', '2026-11-28 14:46:57'),
(152, 15, 'Maria Makiling', 'learner', 'Logged in', '', '2026-11-28 15:11:32'),
(153, 15, 'Maria Makiling', 'learner', 'Logged out', '', '2026-11-28 15:11:55'),
(154, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-28 15:12:04'),
(155, 3, 'Admin', 'admin', 'Updated facilitator account', 'Maria Makiling (ID 15)', '2026-11-28 15:14:55'),
(156, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-28 15:14:58'),
(157, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-28 15:15:09'),
(158, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-28 15:19:11'),
(159, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-28 15:21:47'),
(160, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-28 15:21:54'),
(161, 3, 'Admin', 'admin', 'Archived course', 'Course #24', '2026-11-28 15:28:22'),
(162, 3, 'Admin', 'admin', 'Restored course', 'Course #24', '2026-11-28 15:44:02'),
(163, 3, 'Admin', 'admin', 'Deleted course', 'Course: gddv (ID 24)', '2026-11-28 15:44:12'),
(164, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 14:26:24'),
(165, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-29 14:35:59'),
(166, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-29 14:36:05'),
(167, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-29 14:41:10'),
(168, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-29 14:41:31'),
(169, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-29 21:17:29'),
(170, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 21:17:49'),
(171, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-29 21:18:39'),
(172, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-11-29 21:18:52'),
(173, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-29 21:19:01'),
(174, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-29 21:20:15'),
(175, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-29 21:20:19'),
(176, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 21:20:26'),
(177, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 21:40:41'),
(178, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 21:52:17'),
(179, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-29 21:57:18'),
(180, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-29 22:02:16'),
(181, 3, 'Admin', 'admin', 'Published course', 'Course #1', '2026-11-29 22:43:42'),
(182, 3, 'Admin', 'admin', 'Unpublished course', 'Course #1', '2026-11-29 22:46:17'),
(183, 3, 'Admin', 'admin', 'Published course', 'Course #1', '2026-11-29 22:46:22'),
(184, 3, 'Admin', 'admin', 'Enrolled learners', '1 learner(s) into \"Computer Fundamentals\"', '2026-11-29 22:46:37'),
(185, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-29 22:46:56'),
(186, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-29 22:47:06'),
(187, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-29 22:47:08'),
(188, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-29 22:47:34'),
(189, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #16 from \"Computer Fundamentals\"', '2026-11-29 22:50:44'),
(190, 16, 'Cardo Dalisay', 'learner', 'Self-enrolled', 'Course \"Computer Fundamentals\"', '2026-11-29 22:51:03'),
(191, 16, 'Cardo Dalisay', 'learner', 'Completed lesson', 'Lesson 1: Introduction to Computer Systems — Identify and explain the basic components and functions of a computer system', '2026-11-29 23:02:26'),
(192, 16, 'Cardo Dalisay', 'learner', 'Skill certificate issued', 'Identify and explain the basic components and functions of a computer system — DGS-2026-CB5A05', '2026-11-29 23:06:53'),
(193, 16, 'Cardo Dalisay', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:06:53'),
(194, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #16 from \"Computer Fundamentals\"', '2026-11-29 23:11:12'),
(195, 16, 'Cardo Dalisay', 'learner', 'Self-enrolled', 'Course \"Computer Fundamentals\"', '2026-11-29 23:15:46'),
(196, 16, 'Cardo Dalisay', 'learner', 'Attempted quiz', 'Identify and explain the basic components and functions of a computer system (25%)', '2026-11-29 23:31:51'),
(197, 16, 'Cardo Dalisay', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:32:24'),
(198, 16, 'Cardo Dalisay', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:32:59'),
(199, 16, 'Cardo Dalisay', 'learner', 'Attempted quiz', 'Identify and explain the basic components and functions of a computer system (25%)', '2026-11-29 23:43:04'),
(200, 16, 'Cardo Dalisay', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:43:29'),
(201, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-11-29 23:44:01'),
(202, 17, 'Pirena Magdalena', 'learner', 'Logged in', '', '2026-11-29 23:46:19'),
(203, 17, 'Pirena Magdalena', 'learner', 'Self-enrolled', 'Course \"Computer Fundamentals\"', '2026-11-29 23:46:28'),
(204, 17, 'Pirena Magdalena', 'learner', 'Completed lesson', 'Lesson 1: Introduction to Computer Systems — Identify and explain the basic components and functions of a computer system', '2026-11-29 23:56:48'),
(205, 17, 'Pirena Magdalena', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:57:26'),
(206, 17, 'Pirena Magdalena', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-29 23:57:38'),
(207, 17, 'Pirena Magdalena', 'learner', 'Logged in', '', '2026-11-29 23:58:19'),
(208, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-30 00:04:17'),
(209, 3, 'Admin', 'admin', 'Suspended learner account', 'Learner: Pirena Magdalena (ID 17)', '2026-11-30 00:04:55'),
(210, 3, 'Admin', 'admin', 'Activated learner account', 'Learner: Pirena Magdalena (ID 17)', '2026-11-30 00:05:03'),
(211, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #17 from \"Computer Fundamentals\"', '2026-11-30 00:05:16'),
(212, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-11-30 00:05:22'),
(213, 17, 'Pirena Magdalena', 'learner', 'Logged in', '', '2026-11-30 00:05:31'),
(214, 17, 'Pirena Magdalena', 'learner', 'Self-enrolled', 'Course \"Computer Fundamentals\"', '2026-11-30 00:05:44'),
(215, 17, 'Pirena Magdalena', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-30 00:06:15'),
(216, 17, 'Pirena Magdalena', 'learner', 'Passed quiz', 'Identify and explain the basic components and functions of a computer system (100%)', '2026-11-30 00:07:52'),
(217, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-30 00:09:59'),
(218, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-30 00:10:05'),
(219, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-30 00:10:48'),
(220, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-30 00:10:54'),
(221, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-30 00:25:55'),
(222, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-30 00:26:04'),
(223, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-30 00:26:11'),
(224, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-11-30 00:26:31'),
(225, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-11-30 00:28:20'),
(226, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-30 00:28:26'),
(227, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-11-30 00:29:05'),
(228, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-30 00:29:16'),
(229, 3, 'Admin', 'admin', 'Logged out', '', '2026-11-30 00:30:59'),
(230, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-11-30 00:31:07'),
(231, 17, 'Pirena Magdalena', 'learner', 'Completed lesson', 'Lesson 2: Using the Desktop and File Explorer — Perform basic computer and file-management tasks', '2026-11-30 00:32:22'),
(232, 17, 'Pirena Magdalena', 'learner', 'Passed quiz', 'Perform basic computer and file-management tasks (100%)', '2026-11-30 00:33:38'),
(233, 17, 'Pirena Magdalena', 'learner', 'Course certificate issued', 'Auto-issued DGS-2026-E238FF after whole-course completion', '2026-11-30 00:33:38'),
(234, 17, 'Pirena Magdalena', 'learner', 'Logged out', '', '2026-11-30 00:33:48'),
(235, 3, 'Admin', 'admin', 'Logged in', '', '2026-11-30 00:33:57'),
(236, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-01 03:42:17'),
(237, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-01 03:43:12'),
(238, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-01 03:43:20'),
(239, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-01 03:44:42'),
(240, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-01 03:44:49'),
(241, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-01 03:48:49'),
(242, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-01 03:48:58'),
(243, 3, 'Admin', 'admin', 'Published course', 'Course #1', '2026-12-01 03:49:40'),
(244, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-01 03:49:52'),
(245, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-01 03:50:00'),
(246, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-01 03:50:42'),
(247, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-01 03:50:48'),
(248, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-01 03:56:38'),
(249, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-01 03:56:44'),
(250, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-01 04:01:53'),
(251, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-01 04:02:03'),
(252, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-12-01 04:05:21'),
(253, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-01 04:05:29'),
(254, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-01 04:51:53'),
(255, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-01 04:52:01'),
(256, 16, 'Cardo Dalisay', 'learner', 'Self-enrolled', 'Course \"Digital Office Skills for Beginners\"', '2026-12-01 04:52:47'),
(257, 16, 'Cardo Dalisay', 'learner', 'Completed lesson', 'Parts of a Computer — Computer Basics and Files', '2026-12-01 04:54:05'),
(258, 16, 'Cardo Dalisay', 'learner', 'Completed lesson', 'Using the Mouse and Keyboard — Computer Basics and Files', '2026-12-01 04:54:42'),
(259, 16, 'Cardo Dalisay', 'learner', 'Passed quiz', 'Computer Basics and Files (80%)', '2026-12-01 04:55:11'),
(260, 16, 'Cardo Dalisay', 'learner', 'Course certificate issued', 'Auto-issued DGS-2026-0E7731 after whole-course completion', '2026-12-01 04:55:11'),
(261, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-12-01 04:55:33'),
(262, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-01 05:00:32'),
(263, 16, 'Cardo Dalisay', 'learner', 'Attempted quiz', 'Computer Basics and Files (20%)', '2026-12-01 05:01:00'),
(264, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-03 14:18:48'),
(265, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-03 14:19:16'),
(266, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-03 14:19:29'),
(267, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-12-03 14:27:46'),
(268, 18, 'Jeo Lee', 'learner', 'Logged in', '', '2026-12-03 14:28:53'),
(269, 18, 'Jeo Lee', 'learner', 'Self-enrolled', 'Course \"Digital Office Skills for Beginners\"', '2026-12-03 14:29:09'),
(270, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-03 14:29:29'),
(271, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #18 from \"Digital Office Skills for Beginners\"', '2026-12-03 14:32:52'),
(272, 3, 'Admin', 'admin', 'Removed enrollment', 'Learner #18 from \"Digital Office Skills for Beginners\"', '2026-12-03 14:35:48'),
(273, 18, 'Jeo Lee', 'learner', 'Logged out', '', '2026-12-03 14:45:32'),
(274, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-03 14:45:41'),
(275, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-03 14:45:54'),
(276, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-03 14:46:04'),
(277, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-03 15:18:32'),
(278, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-03 15:43:12'),
(279, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-03 15:43:41'),
(280, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-04 01:42:29'),
(281, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-04 02:56:27'),
(282, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-04 02:56:34'),
(283, 15, 'Maria Makiling', 'facilitator', 'Deleted course', 'Course: EMe (ID 4)', '2026-12-04 03:15:35'),
(284, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-04 03:15:39'),
(285, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-04 03:15:46'),
(286, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-04 03:17:14'),
(287, 16, 'Cardo Dalisay', 'learner', 'Logged out', '', '2026-12-04 03:52:36'),
(288, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-04 16:00:23'),
(289, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-04 16:58:39'),
(290, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-04 16:59:09'),
(291, 15, 'Maria Makiling', 'facilitator', 'Logged in', '', '2026-12-05 14:05:32'),
(292, 15, 'Maria Makiling', 'facilitator', 'Logged out', '', '2026-12-05 15:34:12'),
(293, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-05 15:34:23'),
(294, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-05 15:38:44'),
(295, 3, 'Admin', 'admin', 'Approved offline course download', 'Computer Fundamentals — request #1', '2026-12-05 15:38:50'),
(296, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-06 00:26:00'),
(297, 16, 'Cardo Dalisay', 'learner', 'Requested offline course download', 'Digital Office Skills for Beginners', '2026-12-06 00:26:32'),
(298, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-06 00:26:59'),
(299, 3, 'Admin', 'admin', 'Rejected offline course download', 'Digital Office Skills for Beginners — request #2', '2026-12-06 00:27:07'),
(300, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-07 03:11:56'),
(301, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-08 15:24:25'),
(302, 3, 'Admin', 'admin', 'Logged out', '', '2026-12-08 15:25:04'),
(303, 16, 'Cardo Dalisay', 'learner', 'Logged in', '', '2026-12-08 15:25:11'),
(304, 16, 'Cardo Dalisay', 'learner', 'Submitted feedback', '\"Difficulty of Navigation\"', '2026-12-08 15:27:17'),
(305, 3, 'Admin', 'admin', 'Logged in', '', '2026-12-08 15:27:49'),
(306, 3, 'Admin', 'admin', 'Marked feedback reviewed', 'Feedback ID 3', '2026-12-08 15:28:03');

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `announcement_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `audience` enum('all','learner','facilitator','selected') NOT NULL DEFAULT 'all',
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`announcement_id`, `title`, `message`, `audience`, `is_pinned`, `created_by`, `created_at`) VALUES
(1, 'New Learning Materials Available', 'New learning materials are now available in Kompyutech. Learners are encouraged to continue their lessons and complete the activities and assessments in their enrolled courses. Facilitators may also check the updated course materials and assist learners who need support.', 'all', 1, 3, '2026-12-03 06:38:01');

-- --------------------------------------------------------

--
-- Table structure for table `announcement_recipients`
--

CREATE TABLE `announcement_recipients` (
  `announcement_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assessments`
--

CREATE TABLE `assessments` (
  `assessment_id` int(11) NOT NULL,
  `competency_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `assessment_type` enum('quiz','practical_simulation') DEFAULT 'quiz',
  `passing_score` int(11) DEFAULT 80,
  `max_attempts` int(11) DEFAULT 3,
  `instructions` text DEFAULT NULL,
  `retake_wait_minutes` int(11) NOT NULL DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `assessments`
--

INSERT INTO `assessments` (`assessment_id`, `competency_id`, `title`, `assessment_type`, `passing_score`, `max_attempts`, `instructions`, `retake_wait_minutes`) VALUES
(1, 1, 'Identify and explain the basic components and functions of a computer system Quiz', 'quiz', 80, 3, 'Answer all questions. You need 80% to pass.', 10),
(2, 2, 'Perform basic computer and file-management tasks Quiz', 'quiz', 80, 3, 'Answer all questions. You need 80% to pass.', 10),
(3, 4, 'Computer Basics and Files Quiz', 'quiz', 80, 3, 'Answer all questions. You need 80% to pass.', 10),
(4, 5, 'Simulation 1 Quiz', 'quiz', 80, 3, 'Answer all questions. You need 80% to pass.', 10);

-- --------------------------------------------------------

--
-- Table structure for table `assessment_attempts`
--

CREATE TABLE `assessment_attempts` (
  `attempt_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `assessment_id` int(11) NOT NULL,
  `score` decimal(5,2) NOT NULL,
  `passed` tinyint(1) DEFAULT 0,
  `attempted_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `assessment_attempts`
--

INSERT INTO `assessment_attempts` (`attempt_id`, `learner_id`, `assessment_id`, `score`, `passed`, `attempted_at`) VALUES
(1, 16, 3, 20.00, 0, '2026-11-30 21:01:00');

-- --------------------------------------------------------

--
-- Table structure for table `assessment_questions`
--

CREATE TABLE `assessment_questions` (
  `question_id` int(11) NOT NULL,
  `assessment_id` int(11) NOT NULL,
  `question_text` text NOT NULL,
  `question_type` enum('multiple_choice','true_false','short_answer') DEFAULT 'multiple_choice',
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `assessment_questions`
--

INSERT INTO `assessment_questions` (`question_id`, `assessment_id`, `question_text`, `question_type`, `display_order`) VALUES
(1, 1, '1. What is a computer?', 'multiple_choice', 1),
(2, 1, '2. Which of the following is an example of hardware?', 'multiple_choice', 2),
(3, 1, '3. What happens during processing?', 'multiple_choice', 3),
(4, 1, '4. Which sequence represents the basic operation of a computer?', 'multiple_choice', 4),
(5, 2, '1. What is the desktop?', 'multiple_choice', 1),
(6, 2, '2. What is File Explorer mainly used for?', 'multiple_choice', 2),
(7, 2, '3. What usually happens when you double-click a folder?', 'multiple_choice', 3),
(8, 2, '4. Which keyboard shortcut opens File Explorer in Windows?', 'multiple_choice', 4),
(9, 2, '5. What is the main purpose of a folder?', 'multiple_choice', 5),
(10, 1, 'What is the brain of the computer?', 'multiple_choice', 5),
(11, 1, 'A mouse is an input device.', 'true_false', 6),
(12, 1, 'Files are saved with the _____ extension in Word.', 'multiple_choice', 7),
(13, 1, 'Which key copies selected text?', 'multiple_choice', 8),
(14, 3, 'Which part of the computer shows what the computer is doing?', 'multiple_choice', 1),
(15, 3, 'Which part is used to type letters and numbers?', 'multiple_choice', 2),
(16, 3, 'A printer puts your document on paper.', 'true_false', 3),
(17, 3, 'A monitor is an input device.', 'true_false', 4),
(18, 3, 'The _____ holds the computer&#039;s brain and memory.', 'multiple_choice', 5),
(19, 4, 'Crush ko niya.', 'true_false', 1);

-- --------------------------------------------------------

--
-- Table structure for table `attempt_answers`
--

CREATE TABLE `attempt_answers` (
  `answer_id` int(11) NOT NULL,
  `attempt_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `selected_option_id` int(11) DEFAULT NULL,
  `is_correct` tinyint(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificates`
--

CREATE TABLE `certificates` (
  `certificate_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `competency_id` int(11) NOT NULL,
  `certificate_code` varchar(50) NOT NULL,
  `issued_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `competencies`
--

CREATE TABLE `competencies` (
  `competency_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `competencies`
--

INSERT INTO `competencies` (`competency_id`, `module_id`, `title`, `description`, `display_order`) VALUES
(1, 1, 'Identify and explain the basic components and functions of a computer system', '', 0),
(2, 1, 'Perform basic computer and file-management tasks', '', 0),
(4, 2, 'Computer Basics and Files', 'Learner can identify the main parts of a computer, use the mouse and keyboard, and organize files and folders.', 0),
(5, 3, 'Simulation 1', '', 0),
(6, 3, 'Simulation 2', '', 0),
(7, 3, 'Simulation 3', '', 0);

-- --------------------------------------------------------

--
-- Table structure for table `course_activity_logs`
--

CREATE TABLE `course_activity_logs` (
  `activity_id` int(11) NOT NULL,
  `module_id` int(11) DEFAULT NULL,
  `course_title` varchar(150) DEFAULT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) NOT NULL,
  `actor_username` varchar(150) DEFAULT NULL,
  `actor_role` varchar(40) DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `item_type` varchar(40) NOT NULL,
  `item_id` int(11) DEFAULT NULL,
  `item_title` varchar(255) DEFAULT NULL,
  `previous_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `course_activity_logs`
--

INSERT INTO `course_activity_logs` (`activity_id`, `module_id`, `course_title`, `actor_id`, `actor_name`, `actor_username`, `actor_role`, `action`, `item_type`, `item_id`, `item_title`, `previous_value`, `new_value`, `details`, `created_at`) VALUES
(1, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'course', NULL, 'Computer Fundamentals', '', '', 'Details updated', '2026-11-30 00:28:51'),
(2, 1, 'Computer Fundamentals', 3, 'Admin', 'admin', 'admin', 'edited', 'course', NULL, 'Computer Fundamentals', '', '', 'Details updated', '2026-11-30 00:29:30'),
(3, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'course', NULL, '', '', '', 'Unpublished - hidden from learners', '2026-11-30 00:32:46'),
(4, 24, 'gddv', 3, 'Admin', NULL, 'admin', 'added', 'course', NULL, 'gddv', NULL, NULL, 'Created as draft', '2026-11-28 15:24:56'),
(5, 24, 'gddv', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Archived by admin - hidden from everyone', '2026-11-28 15:28:22'),
(6, 24, 'gddv', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Restored by admin as a draft', '2026-11-28 15:44:02'),
(7, 24, NULL, 3, 'Admin', NULL, 'admin', 'removed', 'course', NULL, 'gddv', NULL, NULL, 'Permanently deleted by admin: gddv', '2026-11-28 15:44:12'),
(8, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'added', 'course', NULL, 'Computer Fundamentals', NULL, NULL, 'Created as draft', '2026-11-29 21:44:14'),
(9, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'added', 'skill', NULL, '2 skills', NULL, NULL, 'Added in bulk', '2026-11-29 21:45:34'),
(10, 1, 'Computer Fundamentals', 15, 'Maria Makiling', NULL, 'facilitator', 'edited', 'skill', NULL, 'Perform basic computer and file-management tasks', NULL, NULL, 'Details updated', '2026-11-29 21:58:10'),
(11, 1, 'Computer Fundamentals', 15, 'Maria Makiling', NULL, 'facilitator', 'edited', 'skill', NULL, 'Perform basic computer and file-management tasks', NULL, NULL, 'Details updated', '2026-11-29 21:58:27'),
(12, 1, 'Computer Fundamentals', 15, 'Maria Makiling', NULL, 'facilitator', 'added', 'skill', NULL, 'j', NULL, NULL, '', '2026-11-29 22:43:08'),
(13, 1, 'Computer Fundamentals', 15, 'Maria Makiling', NULL, 'facilitator', 'removed', 'skill', NULL, 'j', NULL, NULL, 'Also removed its 0 lesson(s) and quiz', '2026-11-29 22:43:29'),
(14, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Published - now visible to learners', '2026-11-29 22:43:42'),
(15, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Unpublished - hidden from learners', '2026-11-29 22:46:17'),
(16, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Published - now visible to learners', '2026-11-29 22:46:22'),
(17, 1, 'Computer Fundamentals', 15, 'Maria Makiling', NULL, 'facilitator', 'edited', 'course', NULL, 'Computer Fundamentals', NULL, NULL, 'Details updated', '2026-11-30 00:10:38'),
(19, 1, 'Computer Fundamentals', 3, 'Admin', 'admin', 'admin', 'published', 'publishing', NULL, '', '', 'published', 'Published - now visible to learners', '2026-12-01 03:49:40'),
(20, 1, 'Computer Fundamentals', 3, 'Admin', NULL, 'admin', 'edited', 'course', NULL, '', NULL, NULL, 'Published - now visible to learners', '2026-12-01 03:49:40'),
(21, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'maring', 'facilitator', 'imported', 'question', NULL, '4 questions (GIFT)', '', '', 'Quiz for skill \"Identify and explain the basic components and functions of a computer system\"; 3 unsupported skipped', '2026-12-01 04:21:34'),
(22, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'added', 'course', NULL, 'Digital Office Skills for Beginners', '', '', 'Created as draft', '2026-12-01 04:30:27'),
(23, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'added', 'skill', NULL, 'Computer Basics and Files', '', '', '', '2026-12-01 04:31:09'),
(24, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'added', 'lesson', NULL, 'Parts of a Computer', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:34:59'),
(25, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'added', 'lesson', NULL, 'Using the Mouse and Keyboard', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:36:52'),
(26, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'imported', 'question', NULL, '5 questions (GIFT)', '', '', 'Quiz for skill \"Computer Basics and Files\"', '2026-12-01 04:46:27'),
(27, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'lesson', NULL, 'Parts of a Computer', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:47:18'),
(28, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'lesson', NULL, 'Parts of a Computer', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:47:43'),
(29, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'lesson', NULL, 'Parts of a Computer', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:48:40'),
(30, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'edited', 'lesson', NULL, 'Parts of a Computer', '', '', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:51:36'),
(31, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'maring', 'facilitator', 'published', 'publishing', NULL, '', '', 'published', 'Published - now visible to learners', '2026-12-01 04:51:46'),
(32, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', NULL, 'facilitator', 'edited', 'course', NULL, '', NULL, NULL, 'Published - now visible to learners', '2026-12-01 04:51:46'),
(33, 2, 'Digital Office Skills for Beginners', 3, 'Admin', 'admin', 'admin', 'edited', 'course', NULL, 'Digital Office Skills for Beginners', '', '', 'Details saved (no changes)', '2026-12-03 14:30:17'),
(34, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'course', NULL, 'Simulation', '', '', 'Created as draft', '2026-12-04 01:44:29'),
(35, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'skill', NULL, '3 skills', '', '', 'Added in bulk', '2026-12-04 01:44:56'),
(36, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'lesson', 5, 'How to Identify fake news', '', 'How to Identify fake news', 'Lesson created.', '2026-12-04 01:46:59'),
(37, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'material', 2, 'Additional Reference', '', 'Additional Reference', 'Learning material added to lesson.', '2026-12-04 01:47:51'),
(38, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'quiz', 4, 'Simulation 1 Quiz', '', 'Simulation 1 Quiz', 'Quiz created automatically for competency.', '2026-12-04 01:47:56'),
(39, 3, 'Simulation', 3, 'Admin', 'admin', 'admin', 'added', 'question', 19, 'Crush ko niya.', '', 'Crush ko niya.', 'Question and answer options added.', '2026-12-04 01:53:14'),
(40, 4, 'EMe', 3, 'Admin', 'admin', 'admin', 'added', 'course', NULL, 'EMe', '', '', 'Created as draft', '2026-12-04 01:54:22'),
(41, 4, 'EMe', 3, 'Admin', 'admin', 'admin', 'added', 'skill', NULL, '2 skills', '', '', 'Added in bulk', '2026-12-04 01:54:33'),
(42, 4, NULL, 15, 'Maria Makiling', 'maring', 'facilitator', 'removed', 'course', NULL, 'EMe', '', '', 'Permanently deleted by admin: EMe', '2026-12-04 03:15:35');

-- --------------------------------------------------------

--
-- Table structure for table `course_change_log`
--

CREATE TABLE `course_change_log` (
  `log_id` int(11) NOT NULL,
  `module_id` int(11) DEFAULT NULL,
  `course_title` varchar(150) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) NOT NULL,
  `action` enum('added','edited','removed','moved','imported') NOT NULL,
  `item_type` enum('course','skill','lesson','material','quiz','question') NOT NULL,
  `item_title` varchar(255) DEFAULT NULL,
  `details` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `course_change_log`
--

INSERT INTO `course_change_log` (`log_id`, `module_id`, `course_title`, `user_id`, `user_name`, `action`, `item_type`, `item_title`, `details`, `created_at`) VALUES
(1, 24, 'gddv', 3, 'Admin', 'added', 'course', 'gddv', 'Created as draft', '2026-11-28 15:24:56'),
(2, 24, 'gddv', 3, 'Admin', 'edited', 'course', '', 'Archived by admin - hidden from everyone', '2026-11-28 15:28:22'),
(3, 24, 'gddv', 3, 'Admin', 'edited', 'course', '', 'Restored by admin as a draft', '2026-11-28 15:44:02'),
(4, 24, NULL, 3, 'Admin', 'removed', 'course', 'gddv', 'Permanently deleted by admin: gddv', '2026-11-28 15:44:12'),
(5, 1, 'Computer Fundamentals', 3, 'Admin', 'added', 'course', 'Computer Fundamentals', 'Created as draft', '2026-11-29 21:44:14'),
(6, 1, 'Computer Fundamentals', 3, 'Admin', 'added', 'skill', '2 skills', 'Added in bulk', '2026-11-29 21:45:34'),
(7, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'edited', 'skill', 'Perform basic computer and file-management tasks', 'Details updated', '2026-11-29 21:58:10'),
(8, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'edited', 'skill', 'Perform basic computer and file-management tasks', 'Details updated', '2026-11-29 21:58:27'),
(9, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'added', 'skill', 'j', '', '2026-11-29 22:43:08'),
(10, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'removed', 'skill', 'j', 'Also removed its 0 lesson(s) and quiz', '2026-11-29 22:43:29'),
(11, 1, 'Computer Fundamentals', 3, 'Admin', 'edited', 'course', '', 'Published - now visible to learners', '2026-11-29 22:43:42'),
(12, 1, 'Computer Fundamentals', 3, 'Admin', 'edited', 'course', '', 'Unpublished - hidden from learners', '2026-11-29 22:46:17'),
(13, 1, 'Computer Fundamentals', 3, 'Admin', 'edited', 'course', '', 'Published - now visible to learners', '2026-11-29 22:46:22'),
(14, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'edited', 'course', 'Computer Fundamentals', 'Details updated', '2026-11-30 00:10:38'),
(15, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'edited', 'course', 'Computer Fundamentals', 'Details updated', '2026-11-30 00:28:51'),
(16, 1, 'Computer Fundamentals', 3, 'Admin', 'edited', 'course', 'Computer Fundamentals', 'Details updated', '2026-11-30 00:29:30'),
(17, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'edited', 'course', '', 'Unpublished - hidden from learners', '2026-11-30 00:32:46'),
(18, 1, 'Computer Fundamentals', 3, 'Admin', 'edited', 'course', '', 'Published - now visible to learners', '2026-12-01 03:49:40'),
(19, 1, 'Computer Fundamentals', 15, 'Maria Makiling', 'imported', 'question', '4 questions (GIFT)', 'Quiz for skill \"Identify and explain the basic components and functions of a computer system\"; 3 unsupported skipped', '2026-12-01 04:21:34'),
(20, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'added', 'course', 'Digital Office Skills for Beginners', 'Created as draft', '2026-12-01 04:30:27'),
(21, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'added', 'skill', 'Computer Basics and Files', '', '2026-12-01 04:31:09'),
(22, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'added', 'lesson', 'Parts of a Computer', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:34:59'),
(23, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'added', 'lesson', 'Using the Mouse and Keyboard', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:36:52'),
(24, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'imported', 'question', '5 questions (GIFT)', 'Quiz for skill \"Computer Basics and Files\"', '2026-12-01 04:46:27'),
(25, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'edited', 'lesson', 'Parts of a Computer', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:47:18'),
(26, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'edited', 'lesson', 'Parts of a Computer', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:47:43'),
(27, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'edited', 'lesson', 'Parts of a Computer', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:48:40'),
(28, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'edited', 'lesson', 'Parts of a Computer', 'Skill \"Computer Basics and Files\"', '2026-12-01 04:51:36'),
(29, 2, 'Digital Office Skills for Beginners', 15, 'Maria Makiling', 'edited', 'course', '', 'Published - now visible to learners', '2026-12-01 04:51:46'),
(30, 2, 'Digital Office Skills for Beginners', 3, 'Admin', 'edited', 'course', 'Digital Office Skills for Beginners', 'Details saved (no changes)', '2026-12-03 14:30:17'),
(31, 3, 'Simulation', 3, 'Admin', 'added', 'course', 'Simulation', 'Created as draft', '2026-12-04 01:44:29'),
(32, 3, 'Simulation', 3, 'Admin', 'added', 'skill', '3 skills', 'Added in bulk', '2026-12-04 01:44:56'),
(33, 3, 'Simulation', 3, 'Admin', 'added', 'lesson', 'How to Identify fake news', 'Lesson created.', '2026-12-04 01:46:59'),
(34, 3, 'Simulation', 3, 'Admin', 'added', 'material', 'Additional Reference', 'Learning material added to lesson.', '2026-12-04 01:47:51'),
(35, 3, 'Simulation', 3, 'Admin', 'added', 'quiz', 'Simulation 1 Quiz', 'Quiz created automatically for competency.', '2026-12-04 01:47:56'),
(36, 3, 'Simulation', 3, 'Admin', 'added', 'question', 'Crush ko niya.', 'Question and answer options added.', '2026-12-04 01:53:14'),
(37, 4, 'EMe', 3, 'Admin', 'added', 'course', 'EMe', 'Created as draft', '2026-12-04 01:54:22'),
(38, 4, 'EMe', 3, 'Admin', 'added', 'skill', '2 skills', 'Added in bulk', '2026-12-04 01:54:33'),
(39, 4, NULL, 15, 'Maria Makiling', 'removed', 'course', 'EMe', 'Permanently deleted by admin: EMe', '2026-12-04 03:15:35');

-- --------------------------------------------------------

--
-- Table structure for table `course_readiness_state`
--

CREATE TABLE `course_readiness_state` (
  `module_id` int(11) NOT NULL,
  `is_ready` tinyint(1) NOT NULL DEFAULT 0,
  `checked_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `course_readiness_state`
--

INSERT INTO `course_readiness_state` (`module_id`, `is_ready`, `checked_at`) VALUES
(2, 1, '2026-12-01 04:51:36'),
(3, 0, '2026-12-04 01:53:14');

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `enrollment_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `enrolled_by` int(11) DEFAULT NULL,
  `enrolled_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`enrollment_id`, `module_id`, `learner_id`, `enrolled_by`, `enrolled_at`) VALUES
(3, 1, 16, NULL, '2026-11-29 23:15:46'),
(5, 1, 17, NULL, '2026-11-30 00:05:44'),
(6, 2, 16, NULL, '2026-12-01 04:52:46');

-- --------------------------------------------------------

--
-- Table structure for table `faqs`
--

CREATE TABLE `faqs` (
  `faq_id` int(11) NOT NULL,
  `question` varchar(255) NOT NULL,
  `answer` text NOT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `feedback`
--

CREATE TABLE `feedback` (
  `feedback_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','reviewed','resolved') NOT NULL DEFAULT 'new',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `feedback`
--

INSERT INTO `feedback` (`feedback_id`, `user_id`, `subject`, `message`, `status`, `created_at`) VALUES
(2, 18, 'Lisud man inyo', 'bati inyo content', 'resolved', '2026-12-03 06:44:35'),
(3, 16, 'Difficulty of Navigation', 'Lisud e navigate ang courses, maglibog ko aha mo click, mo proceed, chuchu', 'reviewed', '2026-12-08 07:27:17');

-- --------------------------------------------------------

--
-- Table structure for table `group_members`
--

CREATE TABLE `group_members` (
  `group_member_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `joined_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `learner_competency_progress`
--

CREATE TABLE `learner_competency_progress` (
  `progress_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `competency_id` int(11) NOT NULL,
  `status` enum('not_started','in_progress','mastered') DEFAULT 'not_started',
  `attempts_used` int(11) DEFAULT 0,
  `mastered_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `learner_competency_progress`
--

INSERT INTO `learner_competency_progress` (`progress_id`, `learner_id`, `competency_id`, `status`, `attempts_used`, `mastered_at`) VALUES
(18, 16, 1, 'mastered', 0, NULL),
(19, 16, 2, 'in_progress', 0, NULL),
(20, 17, 1, 'mastered', 0, NULL),
(21, 17, 2, 'mastered', 0, NULL),
(22, 16, 4, 'mastered', 0, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `learner_groups`
--

CREATE TABLE `learner_groups` (
  `group_id` int(11) NOT NULL,
  `facilitator_id` int(11) NOT NULL,
  `group_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `learner_lesson_progress`
--

CREATE TABLE `learner_lesson_progress` (
  `lesson_progress_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `completed_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `learner_lesson_progress`
--

INSERT INTO `learner_lesson_progress` (`lesson_progress_id`, `learner_id`, `lesson_id`, `completed_at`) VALUES
(41, 16, 1, '2026-11-29 23:02:26'),
(42, 17, 1, '2026-11-29 23:56:48'),
(43, 17, 2, '2026-11-30 00:32:22'),
(44, 16, 3, '2026-12-01 04:54:05'),
(45, 16, 4, '2026-12-01 04:54:42');

-- --------------------------------------------------------

--
-- Table structure for table `learner_module_progress`
--

CREATE TABLE `learner_module_progress` (
  `progress_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `status` enum('not_started','in_progress','completed') DEFAULT 'not_started',
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `learning_materials`
--

CREATE TABLE `learning_materials` (
  `material_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `material_type` enum('file','link') NOT NULL DEFAULT 'file',
  `file_path` varchar(255) DEFAULT NULL,
  `original_filename` varchar(255) DEFAULT NULL,
  `external_url` varchar(500) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `display_order` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `learning_materials`
--

INSERT INTO `learning_materials` (`material_id`, `lesson_id`, `title`, `description`, `material_type`, `file_path`, `original_filename`, `external_url`, `uploaded_by`, `display_order`, `created_at`) VALUES
(1, 2, 'Additional Learning Materials', '', 'link', NULL, NULL, 'https://youtu.be/mefdyE3rbrM?si=Ckw3k08Epj6t-zta', 3, 1, '2026-11-29 14:11:31'),
(2, 5, 'Additional Reference', '', 'file', 'mat_468a2ead36758e96.pdf', 'Group 3 - Use case, Class and Sequence Diagram Comments.pdf', '', 3, 1, '2026-12-03 17:47:51');

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `lesson_id` int(11) NOT NULL,
  `competency_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `content_type` enum('text','video','interactive','pdf') DEFAULT 'text',
  `content_body` text DEFAULT NULL,
  `media_url` varchar(255) DEFAULT NULL,
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`lesson_id`, `competency_id`, `title`, `content_type`, `content_body`, `media_url`, `display_order`) VALUES
(1, 1, 'Lesson 1: Introduction to Computer Systems', 'video', 'Learning Objective\r\nAfter completing this lesson, the learner should be able to:\r\nExplain what a computer system is and describe how its basic components work together to process information.\r\n\r\nWhat is a Computer?\r\nA computer is an electronic device that accepts data as input, processes that data, stores it, and produces useful information as output.\r\n\r\nComputers are designed to perform tasks quickly and accurately. They can be used for studying, working, communicating, creating documents, browsing the Internet, storing information, and many other activities.\r\n\r\nFor example, when you type your name using a keyboard, the computer receives the information, processes it, and displays your name on the screen.\r\nWhat is a Computer System?\r\nA computer system is more than just the physical computer.\r\n\r\nIt is a combination of different components that work together to perform tasks. These components generally include:\r\n- Hardware – the physical parts that you can see and touch.\r\n- Software – the programs and instructions that tell the computer what to do.\r\n- Data – the raw facts or information that the computer processes.\r\n- Users – the people who operate and interact with the computer.\r\nThese parts work together to make the computer useful.\r\nSimple Example\r\nWhen a student creates a school report:\r\n\r\nUser\r\n↓\r\nUses a keyboard to enter text\r\n↓\r\nComputer processes the input\r\n↓\r\nSoftware such as a word processor handles the document\r\n↓\r\nThe document is displayed on the monitor\r\n↓\r\nThe file can be stored on the computer\r\nHow Does a Computer Work?\r\nA simple way to understand how a computer works is:\r\n\r\nInput → Processing → Output\r\n1. Input\r\nInput is the data or instruction entered into the computer.\r\n\r\nExamples:\r\n- Typing using a keyboard\r\n- Clicking using a mouse\r\n- Speaking into a microphone\r\n- Scanning a document\r\n2. Processing\r\nProcessing happens when the computer works with the information it receives.\r\n\r\nThe CPU (Central Processing Unit) performs much of the processing required by the computer.\r\n\r\nFor example, when you use a calculator application and enter:\r\n\r\n25 + 15\r\n\r\nthe computer processes the numbers and performs the calculation.\r\n3. Output\r\nOutput is the result produced by the computer after processing.\r\n\r\nExamples include:\r\n- Text displayed on a monitor\r\n- Sound from speakers\r\n- A printed document\r\n- An image displayed on the screen\r\nSo, a simple example is:\r\n\r\nKeyboard → CPU → Monitor\r\n\r\nInput → Processing → Output\r\nWhere Does Storage Fit?\r\nComputers also need to store data and information so that it can be used later.\r\n\r\nExamples of storage include:\r\n- SSD\r\n- Hard disk drive (HDD)\r\n- USB flash drive\r\n- Memory card\r\nFor example, when you save a Word document, the document is stored so you can open and use it again later.\r\n\r\nA simple model is therefore:\r\n\r\nInput → Processing → Output\r\n**             ↓**\r\n**          Storage**\r\nHardware and Software\r\nA computer needs both hardware and software to function properly.\r\nHardware\r\nHardware refers to the physical components of a computer.\r\n\r\nExamples:\r\n- Monitor\r\n- Keyboard\r\n- Mouse\r\n- CPU\r\n- Speakers\r\n- Printer\r\n- SSD/HDD\r\nYou can physically touch hardware.\r\nSoftware\r\nSoftware refers to the programs and instructions that tell the hardware what to do.\r\n\r\nExamples:\r\n- Windows\r\n- Microsoft Word\r\n- Google Chrome\r\n- Calculator\r\n- Media players\r\nYou cannot physically touch software like you can touch a keyboard or monitor.\r\nEasy Way to Remember\r\nHardware = What you can touch\r\nSoftware = What tells the computer what to do\r\n\r\nWhy Do We Need Computers?\r\nComputers are useful because they can perform many tasks quickly and accurately. Computing devices can support activities such as schoolwork, entertainment, communication, and controlling other devices. This is also the focus of the educational material that uses your exact video as an introductory activity. cdn.c4k.io\r\n\r\nFor students, computers can be used to:\r\n- Create assignments and reports\r\n- Search for information\r\n- Attend online classes\r\n- Communicate with classmates\r\n- Store school files\r\n- Create presentations\r\n- Watch educational videos\r\n- Complete online activities', 'https://youtu.be/qfUZBKDh9BY?si=QnnWWmj55TA9mA6w', 1),
(2, 2, 'Lesson 2: Using the Desktop and File Explorer', 'text', 'Learning Objective\r\n\r\nAfter completing this lesson, you should be able to:\r\n\r\nIdentify the main parts of the computer desktop.\r\n\r\nOpen and use File Explorer.\r\n\r\nNavigate through drives, folders, and files.\r\n\r\nOpen and close files and folders.\r\n\r\nSelect and interact with files using the mouse.\r\n\r\n1. What is the Desktop?\r\n\r\nThe desktop is the main screen that appears after you log in to a computer. It provides access to programs, files, folders, and other features of the computer.\r\n\r\nThink of the desktop as your computer\'s main workspace. From here, you can open applications, access your files, change settings, and perform different tasks.\r\n\r\nThe appearance of a desktop may differ depending on the operating system. In Windows, some commonly used parts include the desktop icons, taskbar, Start button, and notification area.\r\n\r\n2. Common Parts of the Desktop\r\n\r\nDesktop Icons\r\n\r\nIcons are small pictures or symbols that represent applications, files, folders, or other items.\r\n\r\nFor example, an icon may represent:\r\n\r\nA folder\r\n\r\nA document\r\n\r\nA web browser\r\n\r\nThe Recycle Bin\r\n\r\nAn application\r\n\r\nYou can usually double-click an icon to open the item it represents.\r\n\r\nTaskbar\r\n\r\nThe taskbar is usually located at the bottom of the Windows desktop.\r\n\r\nIt provides quick access to:\r\n\r\nOpen applications\r\n\r\nPinned applications\r\n\r\nThe Start button\r\n\r\nSearch\r\n\r\nSystem and notification information\r\n\r\nThe taskbar helps you switch between programs and access commonly used applications.\r\n\r\nStart Button\r\n\r\nThe Start button provides access to applications, settings, search, and other features of the computer.\r\n\r\nYou can click the Start button to find and open programs installed on the computer.\r\n\r\nRecycle Bin\r\n\r\nThe Recycle Bin temporarily stores files and folders that have been deleted.\r\n\r\nIf a file was accidentally deleted and is still in the Recycle Bin, it may be possible to restore it.\r\n\r\n3. What is File Explorer?\r\n\r\nFile Explorer is a Windows application used to view, access, and manage files and folders stored on a computer.\r\n\r\nWith File Explorer, you can:\r\n\r\nOpen files and folders\r\n\r\nCreate folders\r\n\r\nRename files and folders\r\n\r\nCopy and move files\r\n\r\nDelete files\r\n\r\nSearch for files\r\n\r\nView different storage locations\r\n\r\nFile Explorer is one of the main tools you will use when managing files on a computer.\r\n\r\n4. How to Open File Explorer\r\n\r\nThere are several ways to open File Explorer.\r\n\r\nMethod 1: Using the Taskbar\r\n\r\nIf the File Explorer icon is available on the taskbar:\r\n\r\nLocate the File Explorer icon.\r\n\r\nClick the icon.\r\n\r\nFile Explorer will open.\r\n\r\nMethod 2: Using the Start Menu\r\n\r\nClick the Start button.\r\n\r\nSearch for File Explorer.\r\n\r\nSelect File Explorer from the search results.\r\n\r\nKeyboard Shortcut\r\n\r\nYou can also press:\r\n\r\nWindows key + E\r\n\r\nThis is a useful shortcut for quickly opening File Explorer.\r\n\r\n5. Understanding Files and Folders\r\n\r\nBefore using File Explorer, it is important to understand the difference between a file and a folder.\r\n\r\nFile\r\n\r\nA file is a digital item that contains information.\r\n\r\nExamples include:\r\n\r\nDocuments\r\n\r\nPhotos\r\n\r\nVideos\r\n\r\nMusic\r\n\r\nPresentations\r\n\r\nPDF files\r\n\r\nA file usually has a filename and may have a file extension that indicates its type.\r\n\r\nExamples:\r\n\r\nassignment.docx\r\n\r\npicture.jpg\r\n\r\nlesson.pdf\r\n\r\nFolder\r\n\r\nA folder is used to organize and store files.\r\n\r\nFor example:\r\n\r\nSchool Files\r\n├── Assignments\r\n├── Documents\r\n└── Images\r\n\r\nThe folder School Files contains other folders that help organize related files.\r\n\r\nEasy Way to Remember\r\n\r\nFile = contains information\r\nFolder = organizes files\r\n\r\n6. Understanding File Explorer Navigation\r\n\r\nWhen you open File Explorer, you can navigate to different locations on the computer.\r\n\r\nCommon locations include:\r\n\r\nDesktop\r\n\r\nDocuments\r\n\r\nDownloads\r\n\r\nPictures\r\n\r\nVideos\r\n\r\nThis PC\r\n\r\nUSB drives\r\n\r\nOther storage locations\r\n\r\nYou can click a folder to open it and view its contents.\r\n\r\nFor example:\r\n\r\nThis PC → Documents → School Files → Assignments\r\n\r\nEach step takes you deeper into the folder structure.\r\n\r\n7. Selecting Files and Folders\r\n\r\nYou can use the mouse to select items in File Explorer.\r\n\r\nSingle Click\r\n\r\nA single click selects an item.\r\n\r\nDouble Click\r\n\r\nA double click usually opens a file or folder.\r\n\r\nRight Click\r\n\r\nA right click displays a menu containing actions that can be performed on the selected item.\r\n\r\nFor example, right-clicking a file may provide options such as:\r\n\r\nOpen\r\n\r\nCopy\r\n\r\nRename\r\n\r\nDelete\r\n\r\nProperties\r\n\r\nThe available options may differ depending on the item selected.\r\n\r\n8. Opening and Closing Files\r\n\r\nTo open a file:\r\n\r\nOpen File Explorer.\r\n\r\nNavigate to the folder containing the file.\r\n\r\nLocate the file.\r\n\r\nDouble-click the file.\r\n\r\nThe computer will usually open the file using the appropriate application.\r\n\r\nFor example:\r\n\r\nassignment.docx → opens in a word-processing application.\r\n\r\nTo close the file, use the Close (X) button or the appropriate close command in the application.', '', 1),
(3, 4, 'Parts of a Computer', 'pdf', 'Lesson Goal\r\n\r\nAfter this lesson, you can name the main parts of a computer and say what each one does.\r\n\r\nMain Parts\r\n\r\nMonitor - the screen. It shows what the computer is doing.\r\nSystem unit (CPU case) - the box that holds the computer\'s \"brain\" and memory.\r\nKeyboard - used to type letters, numbers, and commands.\r\nMouse - used to point at and click things on the screen.\r\nPrinter - prints documents on paper.\r\n\r\nInput and Output\r\n\r\nInput devices send information into the computer (keyboard, mouse).\r\n\r\n Output devices show or give information out of the computer (monitor, printer).\r\n\r\nExample\r\n\r\nWhen you type your name, the keyboard is the input and the monitor shows the result as output.\r\n\r\nSummary\r\n\r\nKnow the monitor, system unit, keyboard, mouse, and printer, and whether each is input or output.', 'https://youtu.be/qfUZBKDh9BY?si=QnnWWmj55TA9mA6w', 1),
(4, 4, 'Using the Mouse and Keyboard', 'text', 'Lesson Goal\r\n\r\nAfter this lesson, you can use the mouse and keyboard with confidence.\r\n\r\nThe Mouse\r\n\r\nClick - press the left button once to select something.\r\nDouble-click - press the left button twice quickly to open something.\r\nRight-click - press the right button to show a menu of options.\r\nScroll - turn the wheel to move up and down a page.\r\n\r\nThe Keyboard\r\n\r\nSpacebar - makes a space between words.\r\nEnter - starts a new line.\r\nBackspace - erases the letter before the cursor.\r\nShift - hold it with a letter to make a CAPITAL letter.\r\nCaps Lock - keeps all letters capital until you press it again.\r\n\r\nUseful Shortcuts\r\n\r\nCtrl + C = Copy\r\nCtrl + V = Paste\r\nCtrl + Z = Undo\r\n\r\n\r\nTip\r\n\r\nSit up straight and keep your wrists relaxed. Take a short rest every 30 minutes.', '', 2),
(5, 5, 'How to Identify fake news', 'pdf', 'eme lungs', 'C:\\Users\\Nica T. Nobleza\\OneDrive\\Documents\\school files', 1);

-- --------------------------------------------------------

--
-- Table structure for table `modules`
--

CREATE TABLE `modules` (
  `module_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `image_url` varchar(255) DEFAULT NULL,
  `difficulty_level` enum('basic','intermediate','advanced') DEFAULT 'basic',
  `display_order` int(11) DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `status` enum('draft','published','archived') DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `modules`
--

INSERT INTO `modules` (`module_id`, `title`, `description`, `image_url`, `difficulty_level`, `display_order`, `created_by`, `status`, `created_at`) VALUES
(1, 'Computer Fundamentals', 'Covers basic computer operation, hardware/software concepts, file management, and proper computer use.', 'https://backendmain.goedu.ac/media/thumbnail/GoEdu-course-thumbnail-1_rPc4JNH.webp', 'intermediate', 0, 3, 'published', '2026-11-29 13:44:14'),
(2, 'Digital Office Skills for Beginners', 'A beginner course for learners with little or no computer experience. You will learn the parts of a computer, how to use the mouse and keyboard, how to organize files and folders, and how to create, format, save, and print a document in Microsoft Word.', 'uploads/courses/course_08fc50e982b2bdf8.png', 'basic', 0, 15, 'published', '2026-11-30 20:30:27'),
(3, 'Simulation', 'for testing only', 'uploads/courses/course_174e77229101da09.png', 'advanced', 0, 3, 'draft', '2026-12-03 17:44:29');

-- --------------------------------------------------------

--
-- Table structure for table `module_certificates`
--

CREATE TABLE `module_certificates` (
  `module_certificate_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `certificate_code` varchar(50) NOT NULL,
  `issued_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `module_certificates`
--

INSERT INTO `module_certificates` (`module_certificate_id`, `learner_id`, `module_id`, `certificate_code`, `issued_at`) VALUES
(1, 17, 1, 'DGS-2026-E238FF', '2026-11-29 16:33:38'),
(2, 16, 2, 'DGS-2026-0E7731', '2026-11-30 20:55:11');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `module_id` int(11) DEFAULT NULL,
  `title` varchar(180) NOT NULL DEFAULT 'Course update',
  `message` varchar(255) NOT NULL,
  `notification_type` varchar(50) NOT NULL DEFAULT 'course_update',
  `related_url` varchar(500) DEFAULT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `actor_name` varchar(150) DEFAULT NULL,
  `actor_role` varchar(40) DEFAULT NULL,
  `dedupe_key` varchar(190) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`notification_id`, `user_id`, `module_id`, `title`, `message`, `notification_type`, `related_url`, `actor_id`, `actor_name`, `actor_role`, `dedupe_key`, `is_read`, `created_at`) VALUES
(1, 3, 1, 'Edited course', 'Computer Fundamentals in Computer Fundamentals was edited by Maria Makiling (Facilitator).', 'course_course', 'manage_modules.php?edit=1', 15, 'Maria Makiling', 'facilitator', '1:course_course:edited:course:Computer Fundamentals:2026-11-29 17:28:51', 1, '2026-11-29 16:28:51'),
(2, 16, 1, 'Edited course', 'Course content you are enrolled in was updated.', 'course_course', 'modules.php', NULL, NULL, NULL, '1:course_course:edited:course:Computer Fundamentals:2026-11-29 17:28:51', 1, '2026-11-29 16:28:51'),
(3, 17, 1, 'Edited course', 'Course content you are enrolled in was updated.', 'course_course', 'modules.php', NULL, NULL, NULL, '1:course_course:edited:course:Computer Fundamentals:2026-11-29 17:28:51', 0, '2026-11-29 16:28:51'),
(5, 16, 1, 'Edited course', 'Course content you are enrolled in was updated.', 'course_course', 'modules.php', NULL, NULL, NULL, '1:course_course:edited:course:Computer Fundamentals:2026-11-29 17:29:30', 1, '2026-11-29 16:29:30'),
(6, 17, 1, 'Edited course', 'Course content you are enrolled in was updated.', 'course_course', 'modules.php', NULL, NULL, NULL, '1:course_course:edited:course:Computer Fundamentals:2026-11-29 17:29:30', 0, '2026-11-29 16:29:30'),
(7, 3, 1, 'Edited course', 'Computer Fundamentals was edited by Maria Makiling (Facilitator).', 'course_course', 'manage_modules.php?edit=1', 15, 'Maria Makiling', 'facilitator', '1:course_course:edited:course::2026-11-29 17:32:46', 1, '2026-11-29 16:32:46'),
(8, 15, 1, 'Course published', 'Computer Fundamentals has been successfully published. Updated by Admin (Admin).', 'course_published', 'courses.php', 3, 'Admin', 'admin', '1:published:9ac7cb253279b34807552b01d66bbd4bb8490b6b:14967234', 1, '2026-11-30 19:49:40'),
(9, 16, 1, 'Course published', 'Computer Fundamentals is now available.', 'course_published', 'modules.php', NULL, NULL, NULL, '1:published:9ac7cb253279b34807552b01d66bbd4bb8490b6b:14967234', 1, '2026-11-30 19:49:40'),
(10, 17, 1, 'Course published', 'Computer Fundamentals is now available.', 'course_published', 'modules.php', NULL, NULL, NULL, '1:published:9ac7cb253279b34807552b01d66bbd4bb8490b6b:14967234', 0, '2026-11-30 19:49:40'),
(11, 3, 1, 'Quiz questions updated', 'Quiz questions were imported into Computer Fundamentals. Updated by Maria Makiling (Facilitator).', 'course_question', 'manage_competencies.php?module_id=1', 15, 'Maria Makiling', 'facilitator', '1:question:d24620c01ab127adbc5de37f139ef81d295527c7:14967250', 1, '2026-11-30 20:21:34'),
(12, 16, 1, 'Quiz questions updated', 'Quiz questions in Computer Fundamentals were updated.', 'course_question', 'assessments.php', NULL, NULL, NULL, '1:question:d24620c01ab127adbc5de37f139ef81d295527c7:14967250', 1, '2026-11-30 20:21:34'),
(13, 17, 1, 'Quiz questions updated', 'Quiz questions in Computer Fundamentals were updated.', 'course_question', 'assessments.php', NULL, NULL, NULL, '1:question:d24620c01ab127adbc5de37f139ef81d295527c7:14967250', 0, '2026-11-30 20:21:34'),
(14, 3, 2, 'New course created', 'Digital Office Skills for Beginners was created as a draft. Updated by Maria Makiling (Facilitator).', 'course_course', 'manage_modules.php?edit=2', 15, 'Maria Makiling', 'facilitator', '2:course:c726882dd8a36283761a52edabf8e880ef6c42d5:14967255', 1, '2026-11-30 20:30:27'),
(15, 3, 2, 'Competency added', 'A new competency was added to Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_skill', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:skill:baeab32e403e29fb0928767b9f1518bdc2b819a2:14967255', 1, '2026-11-30 20:31:09'),
(16, 3, 2, 'Lesson added', 'Lesson \"Parts of a Computer\" was added to Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_lesson', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:lesson:ace302d2f7f777663301e16c8dfdf48d91bbf215:14967257', 1, '2026-11-30 20:34:59'),
(17, 3, 2, 'Lesson added', 'Lesson \"Using the Mouse and Keyboard\" was added to Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_lesson', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:lesson:6f68cc6dc063c56efd95d51d59acd14f42af4262:14967258', 1, '2026-11-30 20:36:52'),
(18, 3, 2, 'Quiz questions updated', 'Quiz questions were imported into Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_question', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:question:7815b4cd1c450de1d80ec20bbdaf755ec1e19162:14967263', 1, '2026-11-30 20:46:27'),
(19, 3, 2, 'Lesson updated', 'Lesson \"Parts of a Computer\" has been updated in Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_lesson', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:lesson:4e1671521174bbe9b9216f8dd59b76c5f65d391b:14967263', 1, '2026-11-30 20:47:18'),
(21, 3, 2, 'Lesson updated', 'Lesson \"Parts of a Computer\" has been updated in Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_lesson', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:lesson:4e1671521174bbe9b9216f8dd59b76c5f65d391b:14967264', 1, '2026-11-30 20:48:40'),
(22, 3, 2, 'Lesson updated', 'Lesson \"Parts of a Computer\" has been updated in Digital Office Skills for Beginners. Updated by Maria Makiling (Facilitator).', 'course_lesson', 'manage_competencies.php?module_id=2', 15, 'Maria Makiling', 'facilitator', '2:lesson:4e1671521174bbe9b9216f8dd59b76c5f65d391b:14967265', 1, '2026-11-30 20:51:36'),
(23, 3, 2, 'Ready to publish', 'Digital Office Skills for Beginners is now ready to publish. Updated by Maria Makiling (Facilitator).', 'course_ready', 'courses.php', 15, 'Maria Makiling', 'facilitator', '2:ready:0c8b49556a2c115ceb9e55f62f7fda4012068d61:14967265', 1, '2026-11-30 20:51:36'),
(24, 3, 2, 'Course published', 'Digital Office Skills for Beginners has been successfully published. Updated by Maria Makiling (Facilitator).', 'course_published', 'courses.php', 15, 'Maria Makiling', 'facilitator', '2:published:1de2b363aa9ebf0f53a9bb3e09756be373ad60bc:14967265', 1, '2026-11-30 20:51:47'),
(25, 15, 2, 'Course updated', 'Digital Office Skills for Beginners has been updated. Updated by Admin (Admin).', 'course_course', 'manage_modules.php?edit=2', 3, 'Admin', 'admin', '2:course:a9284515d4c704648ceeef32de93610a029cdb36:14968995', 0, '2026-12-03 06:30:17'),
(26, 3, NULL, 'New learner feedback', 'Jeo Lee sent feedback: \"Lisud man inyo\"', 'feedback', 'feedback.php?view=2', NULL, NULL, NULL, 'feedback_2_3', 1, '2026-12-03 06:44:35'),
(27, 15, NULL, 'New learner feedback', 'Jeo Lee sent feedback: \"Lisud man inyo\"', 'feedback', 'feedback.php?view=2', NULL, NULL, NULL, 'feedback_2_15', 0, '2026-12-03 06:44:35'),
(28, 15, 3, 'New course created', 'Simulation was created as a draft. Updated by Admin (Admin).', 'course_course', 'manage_modules.php?edit=3', 3, 'Admin', 'admin', '3:course:a1f74b9e16f8eb63271e43985bd60deae26ddf0f:14969332', 0, '2026-12-03 17:44:29'),
(29, 15, 3, 'Competency added', 'A new competency was added to Simulation. Updated by Admin (Admin).', 'course_skill', 'manage_competencies.php?module_id=3', 3, 'Admin', 'admin', '3:skill:0645687f98bd2d445c5910ed1d3eae85b4e05bd6:14969332', 0, '2026-12-03 17:44:56'),
(30, 15, 3, 'Lesson added', 'Lesson \"How to Identify fake news\" was added to Simulation. Updated by Admin (Admin).', 'course_lesson', 'manage_competencies.php?module_id=3', 3, 'Admin', 'admin', '3:lesson:b074ff2f762dd87e7c706a9a94e6ae3f8b988eca:14969333', 0, '2026-12-03 17:46:59'),
(31, 15, 3, 'Learning materials uploaded', 'New learning materials were uploaded to Simulation. Updated by Admin (Admin).', 'course_material', 'learning_materials.php', 3, 'Admin', 'admin', '3:material:da45d7f5878eacb673cec89f33bb0f37c81c579f:14969333', 0, '2026-12-03 17:47:51'),
(32, 15, 3, 'Quiz added', 'A new quiz was added to Simulation. Updated by Admin (Admin).', 'course_quiz', 'manage_competencies.php?module_id=3', 3, 'Admin', 'admin', '3:quiz:2916a195c214b0b3d7384d77bfd4b07d819042b7:14969333', 0, '2026-12-03 17:47:56'),
(33, 15, 3, 'Quiz questions updated', 'Quiz questions were updated in Simulation. Updated by Admin (Admin).', 'course_question', 'manage_competencies.php?module_id=3', 3, 'Admin', 'admin', '3:question:ad3f07d9618a6aa0e306dab7725f14a652ff5df2:14969336', 0, '2026-12-03 17:53:14'),
(34, 15, 4, 'New course created', 'EMe was created as a draft. Updated by Admin (Admin).', 'course_course', 'manage_modules.php?edit=4', 3, 'Admin', 'admin', '4:course:8b61bd59ca0f4f47d867ad4236c7d8d2a0742dc1:14969337', 0, '2026-12-03 17:54:22'),
(35, 15, 4, 'Competency added', 'A new competency was added to EMe. Updated by Admin (Admin).', 'course_skill', 'manage_competencies.php?module_id=4', 3, 'Admin', 'admin', '4:skill:311b0fa9e8f10e74560ec46ae74e5c00e4da5bac:14969337', 1, '2026-12-03 17:54:33'),
(36, 3, 4, 'Course deleted', 'Course \"EMe\" was permanently deleted. Updated by Maria Makiling (Facilitator).', 'course_course', 'courses.php', 15, 'Maria Makiling', 'facilitator', '4:course:9872d64782148c9be3b709451633c5edf831bf52:14969377', 0, '2026-12-03 19:15:35'),
(37, 3, 2, 'Offline download request', 'Cardo Dalisay requested offline access to \"Digital Office Skills for Beginners\". Review it in Offline Requests.', 'offline_request', 'offline_course_requests.php', 16, 'Cardo Dalisay', 'learner', 'offline_request:ba45da9edb6bbbf13690c20dc53f108c78bfaa82:14970733', 1, '2026-12-05 16:26:32'),
(38, 16, 2, 'Offline download declined', 'Your offline download request for \"Digital Office Skills for Beginners\" was declined.', 'offline_decision', 'modules.php', NULL, NULL, NULL, 'offline_decision:1024c5e88f87b917ac4f5690f02b5400ec2c9bee:14970733', 1, '2026-12-05 16:27:07'),
(39, 3, NULL, 'New learner feedback', 'Cardo Dalisay sent feedback: \"Difficulty of Navigation\"', 'feedback', 'feedback.php?view=3', NULL, NULL, NULL, 'feedback_3_3', 1, '2026-12-08 07:27:17'),
(40, 15, NULL, 'New learner feedback', 'Cardo Dalisay sent feedback: \"Difficulty of Navigation\"', 'feedback', 'feedback.php?view=3', NULL, NULL, NULL, 'feedback_3_15', 0, '2026-12-08 07:27:17'),
(41, 16, NULL, 'Feedback reviewed', 'Your feedback \"Difficulty of Navigation\" was marked reviewed.', 'feedback', 'feedback.php', NULL, NULL, NULL, 'feedback:05bf8cd0ca2b4587e897829765775d3f09728346:14972624', 0, '2026-12-08 07:28:03');

-- --------------------------------------------------------

--
-- Table structure for table `offline_course_requests`
--

CREATE TABLE `offline_course_requests` (
  `request_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewer_note` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `offline_course_requests`
--

INSERT INTO `offline_course_requests` (`request_id`, `module_id`, `learner_id`, `status`, `requested_at`, `reviewed_at`, `reviewed_by`, `reviewer_note`) VALUES
(1, 1, 16, 'approved', '2026-12-05 15:38:23', '2026-12-05 15:38:49', 3, ''),
(2, 2, 16, 'rejected', '2026-12-06 00:26:32', '2026-12-06 00:27:07', 3, '');

-- --------------------------------------------------------

--
-- Table structure for table `offline_sync_events`
--

CREATE TABLE `offline_sync_events` (
  `sync_uuid` varchar(64) NOT NULL,
  `learner_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `event_type` varchar(32) NOT NULL,
  `payload_json` mediumtext NOT NULL,
  `result_json` mediumtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `synced_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `practical_tasks`
--

CREATE TABLE `practical_tasks` (
  `task_id` int(11) NOT NULL,
  `assessment_id` int(11) NOT NULL,
  `task_instruction` varchar(255) NOT NULL,
  `expected_action` varchar(255) NOT NULL,
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `practice_questions`
--

CREATE TABLE `practice_questions` (
  `practice_question_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `question_text` text NOT NULL,
  `question_type` enum('multiple_choice','identification','arranging') NOT NULL DEFAULT 'multiple_choice',
  `display_order` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `practice_questions`
--

INSERT INTO `practice_questions` (`practice_question_id`, `lesson_id`, `question_text`, `question_type`, `display_order`, `created_at`) VALUES
(1, 3, 'Which part of the computer shows what the computer is doing?', 'multiple_choice', 1, '2026-12-01 04:39:41'),
(2, 3, 'Which part is used to type letters and numbers?', 'multiple_choice', 2, '2026-12-01 04:39:41'),
(3, 3, 'A printer puts your document on paper.', 'multiple_choice', 3, '2026-12-01 04:39:41'),
(4, 3, 'A monitor is an input device.', 'multiple_choice', 4, '2026-12-01 04:39:41'),
(5, 3, 'The _____ holds the computer&#039;s brain and memory.', 'multiple_choice', 5, '2026-12-01 04:39:41'),
(6, 4, 'Which part of the computer shows what the computer is doing?', 'multiple_choice', 1, '2026-12-01 04:43:02'),
(7, 4, 'Which part is used to type letters and numbers?', 'multiple_choice', 2, '2026-12-01 04:43:02'),
(8, 4, 'A printer puts your document on paper.', 'multiple_choice', 3, '2026-12-01 04:43:02'),
(9, 4, 'A monitor is an input device.', 'multiple_choice', 4, '2026-12-01 04:43:02'),
(10, 4, 'The _____ holds the computer&#039;s brain and memory.', 'multiple_choice', 5, '2026-12-01 04:43:02');

-- --------------------------------------------------------

--
-- Table structure for table `practice_question_options`
--

CREATE TABLE `practice_question_options` (
  `option_id` int(11) NOT NULL,
  `practice_question_id` int(11) NOT NULL,
  `option_text` varchar(255) NOT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT 0,
  `correct_order` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `practice_question_options`
--

INSERT INTO `practice_question_options` (`option_id`, `practice_question_id`, `option_text`, `is_correct`, `correct_order`) VALUES
(1, 1, 'Monitor', 1, NULL),
(2, 1, 'Keyboard', 0, NULL),
(3, 1, 'Mouse', 0, NULL),
(4, 2, 'Monitor', 0, NULL),
(5, 2, 'Keyboard', 1, NULL),
(6, 2, 'Printer', 0, NULL),
(7, 3, 'True', 1, NULL),
(8, 3, 'False', 0, NULL),
(9, 4, 'True', 0, NULL),
(10, 4, 'False', 1, NULL),
(11, 5, 'monitor', 0, NULL),
(12, 5, 'system unit', 1, NULL),
(13, 5, 'printer', 0, NULL),
(14, 6, 'Monitor', 1, NULL),
(15, 6, 'Keyboard', 0, NULL),
(16, 6, 'Mouse', 0, NULL),
(17, 7, 'Monitor', 0, NULL),
(18, 7, 'Keyboard', 1, NULL),
(19, 7, 'Printer', 0, NULL),
(20, 8, 'True', 1, NULL),
(21, 8, 'False', 0, NULL),
(22, 9, 'True', 0, NULL),
(23, 9, 'False', 1, NULL),
(24, 10, 'monitor', 0, NULL),
(25, 10, 'system unit', 1, NULL),
(26, 10, 'printer', 0, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `question_options`
--

CREATE TABLE `question_options` (
  `option_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `option_text` varchar(255) NOT NULL,
  `is_correct` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `question_options`
--

INSERT INTO `question_options` (`option_id`, `question_id`, `option_text`, `is_correct`) VALUES
(1, 1, 'A device used only for playing games', 0),
(2, 1, 'An electronic device that receives, processes, stores, and produces information', 1),
(3, 1, 'A device used only for accessing the Internet', 0),
(4, 1, 'A device used only for typing', 0),
(5, 2, 'Microsoft Word', 0),
(6, 2, 'Windows', 0),
(7, 2, 'Keyboard', 1),
(8, 2, 'Google Chrome', 0),
(9, 3, 'Data is entered into the computer', 0),
(10, 3, 'The computer works with the data it receives', 1),
(11, 3, 'The result is displayed or produced', 0),
(12, 3, 'The computer is turned off', 0),
(13, 4, 'Output → Input → Processing', 0),
(14, 4, 'Storage → Output → Input', 0),
(15, 4, 'Input → Processing → Output', 1),
(16, 4, 'Processing → Input → Storage', 0),
(17, 5, 'A physical table for a computer', 0),
(18, 5, 'The main workspace displayed after logging into a computer', 1),
(19, 5, 'A type of computer file', 0),
(20, 5, 'A storage device', 0),
(21, 6, 'Creating passwords', 0),
(22, 6, 'Managing files and folders', 1),
(23, 6, 'Browsing social media', 0),
(24, 6, 'Playing videos', 0),
(25, 7, 'The folder is deleted', 0),
(26, 7, 'The folder is renamed', 0),
(27, 7, 'The folder opens', 1),
(28, 7, 'The computer shuts down', 0),
(29, 8, 'Ctrl + E', 0),
(30, 8, 'Windows key + E', 1),
(31, 8, 'Alt + E', 0),
(32, 8, 'Shift + E', 0),
(33, 9, 'To organize files', 1),
(34, 9, 'To shut down the computer', 0),
(35, 9, 'To print documents', 0),
(36, 9, 'To connect to the Internet', 0),
(37, 10, 'CPU', 1),
(38, 10, 'Monitor', 0),
(39, 10, 'Mouse', 0),
(40, 11, 'True', 1),
(41, 11, 'False', 0),
(42, 12, '.exe', 0),
(43, 12, '.docx', 1),
(44, 12, '.mp3', 0),
(45, 13, 'Ctrl+V', 0),
(46, 13, 'Ctrl+C', 1),
(47, 13, 'Ctrl+X', 0),
(48, 14, 'Monitor', 1),
(49, 14, 'Keyboard', 0),
(50, 14, 'Mouse', 0),
(51, 15, 'Monitor', 0),
(52, 15, 'Keyboard', 1),
(53, 15, 'Printer', 0),
(54, 16, 'True', 1),
(55, 16, 'False', 0),
(56, 17, 'True', 0),
(57, 17, 'False', 1),
(58, 18, 'monitor', 0),
(59, 18, 'system unit', 1),
(60, 18, 'printer', 0),
(61, 19, 'True', 1),
(62, 19, 'False', 0);

-- --------------------------------------------------------

--
-- Table structure for table `support_requests`
--

CREATE TABLE `support_requests` (
  `request_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `status` enum('open','in_progress','resolved') DEFAULT 'open',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `resolved_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('learner','facilitator','admin') NOT NULL DEFAULT 'learner',
  `account_status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `contact_number` varchar(20) DEFAULT NULL,
  `community` varchar(150) DEFAULT NULL,
  `security_q1_answer` varchar(255) DEFAULT NULL,
  `security_q2_answer` varchar(255) DEFAULT NULL,
  `preferred_language` varchar(50) DEFAULT 'English',
  `status` enum('active','inactive','suspended') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `username`, `email`, `phone`, `password`, `role`, `account_status`, `is_verified`, `contact_number`, `community`, `security_q1_answer`, `security_q2_answer`, `preferred_language`, `status`, `created_at`, `updated_at`) VALUES
(3, 'Admin', 'admin', 'admin@digiskil.com', NULL, '$2b$10$tQI7w8F8oN/pEUC5o6.Kqez1murD47RadkvYcILFcVsZDZLEpmxSe', 'admin', 'active', 1, NULL, NULL, NULL, NULL, 'English', 'active', '2026-08-17 16:50:11', '2026-08-26 08:44:05'),
(15, 'Maria Makiling', 'maring', 'maria@gmail.com', NULL, '$2y$12$8rtZ25nsLfHnOuKglS3F4uxCAax4GrtS/JH16QB50TSe.0QdZ//R2', 'facilitator', 'active', 1, NULL, 'Rizal', '$2y$12$U9e1G7Tv9ua/3Ruo9Q7v0uCXrY1jWaFN0Qyr1xf7L19JVQAVMPBJe', '$2y$12$5XJur9bHen5FiwS6ek7B.eQTCI6OYGrmU7SeLSn3TbFkXoRWwOyfu', 'English', 'active', '2026-11-28 06:32:44', '2026-11-28 07:14:55'),
(16, 'Cardo Dalisay', 'carding', 'cardo@gmail.com', NULL, '$2y$12$YKNW1s.6aW.G1KVaQl929etq2wuVm.oOXum5J6Jr9f0LLCLfLp7VO', 'learner', 'active', 1, NULL, 'Quaipo', '$2y$12$giSRSP0V62XB5.uYZtdhg.55SJjG3h2ayA059qQp6WtgbcQQ8pj7O', '$2y$12$bHMlCfD1akXxJoEa/REAp.qCKUED79TIrBTiZwQTH6cBcmRdG1ave', 'English', 'active', '2026-11-28 07:18:56', '2026-11-28 07:18:56'),
(17, 'Pirena Magdalena', 'piren', 'piren@gmail.com', NULL, '$2y$12$8ERBNqyHm4kw.dJYbS.A4OehR.4RSY/dY55qJy61TUFJF/RI9ZsPe', 'learner', 'active', 1, NULL, 'Hathor', '$2y$12$0HUwkopyHDdkmO3ZF9okIe4EvTyBGhG6yCaXBvLbNra4vi2b1sDzu', '$2y$12$qu7J6chjmdec5wfGHMNCy.w0mmiokmoa6e40P7VcvHZ/FiHqrhkzu', 'English', 'active', '2026-11-29 15:45:05', '2026-11-29 16:05:03'),
(18, 'Jeo Lee', 'jeolee', 'pbb@gmail.com', NULL, '$2y$12$jLKqqXgPlrCmrKxnMDpAZu1BOeiOIGbLVw5QnrYwjQBayiBjaOdJW', 'learner', 'active', 1, NULL, 'pbb', '$2y$12$ie8IGyNawerHVheroUTAleXnC/zWCD7xITrUJf1ZmrICQyS9TavQC', '$2y$12$Kp.7aX0ruh64I50xRlVA1u8MqaWAh5nw5ewR6TvQ1Jy/TaTxeTlt2', 'English', 'active', '2026-12-03 06:28:38', '2026-12-03 06:28:38');

-- --------------------------------------------------------

--
-- Table structure for table `youtube_video_cache`
--

CREATE TABLE `youtube_video_cache` (
  `video_id` varchar(20) NOT NULL,
  `title` varchar(255) NOT NULL,
  `channel` varchar(150) DEFAULT NULL,
  `thumbnail_url` varchar(255) DEFAULT NULL,
  `duration_seconds` int(11) NOT NULL DEFAULT 0,
  `embeddable` tinyint(1) NOT NULL DEFAULT 1,
  `privacy_status` varchar(20) DEFAULT NULL,
  `is_live` tinyint(1) NOT NULL DEFAULT 0,
  `fetched_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `youtube_video_cache`
--

INSERT INTO `youtube_video_cache` (`video_id`, `title`, `channel`, `thumbnail_url`, `duration_seconds`, `embeddable`, `privacy_status`, `is_live`, `fetched_at`) VALUES
('qfUZBKDh9BY', 'Introduction To Computer System | Beginners Complete Introduction To Computer System', 'Learn Computer Science', 'https://i.ytimg.com/vi/qfUZBKDh9BY/mqdefault.jpg', 602, 1, 'public', 0, '2026-12-07 03:12:36');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`announcement_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `announcement_recipients`
--
ALTER TABLE `announcement_recipients`
  ADD PRIMARY KEY (`announcement_id`,`learner_id`),
  ADD KEY `idx_ar_learner` (`learner_id`);

--
-- Indexes for table `assessments`
--
ALTER TABLE `assessments`
  ADD PRIMARY KEY (`assessment_id`),
  ADD KEY `competency_id` (`competency_id`);

--
-- Indexes for table `assessment_attempts`
--
ALTER TABLE `assessment_attempts`
  ADD PRIMARY KEY (`attempt_id`),
  ADD KEY `learner_id` (`learner_id`),
  ADD KEY `assessment_id` (`assessment_id`);

--
-- Indexes for table `assessment_questions`
--
ALTER TABLE `assessment_questions`
  ADD PRIMARY KEY (`question_id`),
  ADD KEY `assessment_id` (`assessment_id`);

--
-- Indexes for table `attempt_answers`
--
ALTER TABLE `attempt_answers`
  ADD PRIMARY KEY (`answer_id`),
  ADD KEY `attempt_id` (`attempt_id`),
  ADD KEY `question_id` (`question_id`),
  ADD KEY `selected_option_id` (`selected_option_id`);

--
-- Indexes for table `certificates`
--
ALTER TABLE `certificates`
  ADD PRIMARY KEY (`certificate_id`),
  ADD UNIQUE KEY `certificate_code` (`certificate_code`),
  ADD UNIQUE KEY `unique_certificate` (`learner_id`,`competency_id`),
  ADD KEY `competency_id` (`competency_id`);

--
-- Indexes for table `competencies`
--
ALTER TABLE `competencies`
  ADD PRIMARY KEY (`competency_id`),
  ADD KEY `module_id` (`module_id`);

--
-- Indexes for table `course_activity_logs`
--
ALTER TABLE `course_activity_logs`
  ADD PRIMARY KEY (`activity_id`),
  ADD KEY `idx_course_activity_module` (`module_id`),
  ADD KEY `idx_course_activity_created` (`created_at`);

--
-- Indexes for table `course_change_log`
--
ALTER TABLE `course_change_log`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_ccl_module` (`module_id`),
  ADD KEY `idx_ccl_created` (`created_at`);

--
-- Indexes for table `course_readiness_state`
--
ALTER TABLE `course_readiness_state`
  ADD PRIMARY KEY (`module_id`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD UNIQUE KEY `uq_enrollment` (`module_id`,`learner_id`),
  ADD KEY `idx_enrollment_learner` (`learner_id`);

--
-- Indexes for table `faqs`
--
ALTER TABLE `faqs`
  ADD PRIMARY KEY (`faq_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `feedback`
--
ALTER TABLE `feedback`
  ADD PRIMARY KEY (`feedback_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `group_members`
--
ALTER TABLE `group_members`
  ADD PRIMARY KEY (`group_member_id`),
  ADD UNIQUE KEY `unique_membership` (`group_id`,`learner_id`),
  ADD KEY `learner_id` (`learner_id`);

--
-- Indexes for table `learner_competency_progress`
--
ALTER TABLE `learner_competency_progress`
  ADD PRIMARY KEY (`progress_id`),
  ADD UNIQUE KEY `unique_learner_competency` (`learner_id`,`competency_id`),
  ADD KEY `competency_id` (`competency_id`);

--
-- Indexes for table `learner_groups`
--
ALTER TABLE `learner_groups`
  ADD PRIMARY KEY (`group_id`),
  ADD KEY `facilitator_id` (`facilitator_id`);

--
-- Indexes for table `learner_lesson_progress`
--
ALTER TABLE `learner_lesson_progress`
  ADD PRIMARY KEY (`lesson_progress_id`),
  ADD UNIQUE KEY `uniq_learner_lesson` (`learner_id`,`lesson_id`),
  ADD KEY `idx_lesson_id` (`lesson_id`);

--
-- Indexes for table `learner_module_progress`
--
ALTER TABLE `learner_module_progress`
  ADD PRIMARY KEY (`progress_id`),
  ADD UNIQUE KEY `unique_learner_module` (`learner_id`,`module_id`),
  ADD KEY `module_id` (`module_id`);

--
-- Indexes for table `learning_materials`
--
ALTER TABLE `learning_materials`
  ADD PRIMARY KEY (`material_id`),
  ADD KEY `fk_learning_materials_lesson` (`lesson_id`),
  ADD KEY `fk_learning_materials_uploaded_by` (`uploaded_by`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`lesson_id`),
  ADD KEY `competency_id` (`competency_id`);

--
-- Indexes for table `modules`
--
ALTER TABLE `modules`
  ADD PRIMARY KEY (`module_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `module_certificates`
--
ALTER TABLE `module_certificates`
  ADD PRIMARY KEY (`module_certificate_id`),
  ADD UNIQUE KEY `certificate_code` (`certificate_code`),
  ADD UNIQUE KEY `unique_module_certificate` (`learner_id`,`module_id`),
  ADD KEY `module_id` (`module_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD UNIQUE KEY `uq_notifications_dedupe` (`user_id`,`dedupe_key`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `offline_course_requests`
--
ALTER TABLE `offline_course_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD UNIQUE KEY `uq_offline_request_module_learner` (`module_id`,`learner_id`),
  ADD KEY `idx_offline_request_status` (`status`),
  ADD KEY `idx_offline_request_learner` (`learner_id`);

--
-- Indexes for table `offline_sync_events`
--
ALTER TABLE `offline_sync_events`
  ADD PRIMARY KEY (`sync_uuid`),
  ADD KEY `idx_offline_sync_learner` (`learner_id`),
  ADD KEY `idx_offline_sync_module` (`module_id`);

--
-- Indexes for table `practical_tasks`
--
ALTER TABLE `practical_tasks`
  ADD PRIMARY KEY (`task_id`),
  ADD KEY `assessment_id` (`assessment_id`);

--
-- Indexes for table `practice_questions`
--
ALTER TABLE `practice_questions`
  ADD PRIMARY KEY (`practice_question_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `practice_question_options`
--
ALTER TABLE `practice_question_options`
  ADD PRIMARY KEY (`option_id`),
  ADD KEY `practice_question_id` (`practice_question_id`);

--
-- Indexes for table `question_options`
--
ALTER TABLE `question_options`
  ADD PRIMARY KEY (`option_id`),
  ADD KEY `question_id` (`question_id`);

--
-- Indexes for table `support_requests`
--
ALTER TABLE `support_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `phone` (`phone`),
  ADD UNIQUE KEY `uniq_username` (`username`);

--
-- Indexes for table `youtube_video_cache`
--
ALTER TABLE `youtube_video_cache`
  ADD PRIMARY KEY (`video_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=307;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `announcement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `assessments`
--
ALTER TABLE `assessments`
  MODIFY `assessment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `assessment_attempts`
--
ALTER TABLE `assessment_attempts`
  MODIFY `attempt_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `assessment_questions`
--
ALTER TABLE `assessment_questions`
  MODIFY `question_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `attempt_answers`
--
ALTER TABLE `attempt_answers`
  MODIFY `answer_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `certificates`
--
ALTER TABLE `certificates`
  MODIFY `certificate_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `competencies`
--
ALTER TABLE `competencies`
  MODIFY `competency_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `course_activity_logs`
--
ALTER TABLE `course_activity_logs`
  MODIFY `activity_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT for table `course_change_log`
--
ALTER TABLE `course_change_log`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `enrollment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `faqs`
--
ALTER TABLE `faqs`
  MODIFY `faq_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `feedback`
--
ALTER TABLE `feedback`
  MODIFY `feedback_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `group_members`
--
ALTER TABLE `group_members`
  MODIFY `group_member_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `learner_competency_progress`
--
ALTER TABLE `learner_competency_progress`
  MODIFY `progress_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `learner_groups`
--
ALTER TABLE `learner_groups`
  MODIFY `group_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `learner_lesson_progress`
--
ALTER TABLE `learner_lesson_progress`
  MODIFY `lesson_progress_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=46;

--
-- AUTO_INCREMENT for table `learner_module_progress`
--
ALTER TABLE `learner_module_progress`
  MODIFY `progress_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `learning_materials`
--
ALTER TABLE `learning_materials`
  MODIFY `material_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `lesson_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `modules`
--
ALTER TABLE `modules`
  MODIFY `module_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `module_certificates`
--
ALTER TABLE `module_certificates`
  MODIFY `module_certificate_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;

--
-- AUTO_INCREMENT for table `offline_course_requests`
--
ALTER TABLE `offline_course_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `practical_tasks`
--
ALTER TABLE `practical_tasks`
  MODIFY `task_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `practice_questions`
--
ALTER TABLE `practice_questions`
  MODIFY `practice_question_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `practice_question_options`
--
ALTER TABLE `practice_question_options`
  MODIFY `option_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `question_options`
--
ALTER TABLE `question_options`
  MODIFY `option_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=63;

--
-- AUTO_INCREMENT for table `support_requests`
--
ALTER TABLE `support_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `announcement_recipients`
--
ALTER TABLE `announcement_recipients`
  ADD CONSTRAINT `fk_ar_announcement` FOREIGN KEY (`announcement_id`) REFERENCES `announcements` (`announcement_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ar_learner` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `assessments`
--
ALTER TABLE `assessments`
  ADD CONSTRAINT `assessments_ibfk_1` FOREIGN KEY (`competency_id`) REFERENCES `competencies` (`competency_id`) ON DELETE CASCADE;

--
-- Constraints for table `assessment_attempts`
--
ALTER TABLE `assessment_attempts`
  ADD CONSTRAINT `assessment_attempts_ibfk_1` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `assessment_attempts_ibfk_2` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`assessment_id`) ON DELETE CASCADE;

--
-- Constraints for table `assessment_questions`
--
ALTER TABLE `assessment_questions`
  ADD CONSTRAINT `assessment_questions_ibfk_1` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`assessment_id`) ON DELETE CASCADE;

--
-- Constraints for table `attempt_answers`
--
ALTER TABLE `attempt_answers`
  ADD CONSTRAINT `attempt_answers_ibfk_1` FOREIGN KEY (`attempt_id`) REFERENCES `assessment_attempts` (`attempt_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attempt_answers_ibfk_2` FOREIGN KEY (`question_id`) REFERENCES `assessment_questions` (`question_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attempt_answers_ibfk_3` FOREIGN KEY (`selected_option_id`) REFERENCES `question_options` (`option_id`) ON DELETE SET NULL;

--
-- Constraints for table `certificates`
--
ALTER TABLE `certificates`
  ADD CONSTRAINT `certificates_ibfk_1` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `certificates_ibfk_2` FOREIGN KEY (`competency_id`) REFERENCES `competencies` (`competency_id`) ON DELETE CASCADE;

--
-- Constraints for table `competencies`
--
ALTER TABLE `competencies`
  ADD CONSTRAINT `competencies_ibfk_1` FOREIGN KEY (`module_id`) REFERENCES `modules` (`module_id`) ON DELETE CASCADE;

--
-- Constraints for table `course_readiness_state`
--
ALTER TABLE `course_readiness_state`
  ADD CONSTRAINT `fk_readiness_module` FOREIGN KEY (`module_id`) REFERENCES `modules` (`module_id`) ON DELETE CASCADE;

--
-- Constraints for table `faqs`
--
ALTER TABLE `faqs`
  ADD CONSTRAINT `faqs_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `feedback`
--
ALTER TABLE `feedback`
  ADD CONSTRAINT `feedback_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `group_members`
--
ALTER TABLE `group_members`
  ADD CONSTRAINT `group_members_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `learner_groups` (`group_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_members_ibfk_2` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `learner_competency_progress`
--
ALTER TABLE `learner_competency_progress`
  ADD CONSTRAINT `learner_competency_progress_ibfk_1` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `learner_competency_progress_ibfk_2` FOREIGN KEY (`competency_id`) REFERENCES `competencies` (`competency_id`) ON DELETE CASCADE;

--
-- Constraints for table `learner_groups`
--
ALTER TABLE `learner_groups`
  ADD CONSTRAINT `learner_groups_ibfk_1` FOREIGN KEY (`facilitator_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `learner_module_progress`
--
ALTER TABLE `learner_module_progress`
  ADD CONSTRAINT `learner_module_progress_ibfk_1` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `learner_module_progress_ibfk_2` FOREIGN KEY (`module_id`) REFERENCES `modules` (`module_id`) ON DELETE CASCADE;

--
-- Constraints for table `learning_materials`
--
ALTER TABLE `learning_materials`
  ADD CONSTRAINT `fk_learning_materials_lesson` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`lesson_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_learning_materials_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `lessons`
--
ALTER TABLE `lessons`
  ADD CONSTRAINT `lessons_ibfk_1` FOREIGN KEY (`competency_id`) REFERENCES `competencies` (`competency_id`) ON DELETE CASCADE;

--
-- Constraints for table `modules`
--
ALTER TABLE `modules`
  ADD CONSTRAINT `modules_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `module_certificates`
--
ALTER TABLE `module_certificates`
  ADD CONSTRAINT `module_certificates_ibfk_1` FOREIGN KEY (`learner_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `module_certificates_ibfk_2` FOREIGN KEY (`module_id`) REFERENCES `modules` (`module_id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `practical_tasks`
--
ALTER TABLE `practical_tasks`
  ADD CONSTRAINT `practical_tasks_ibfk_1` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`assessment_id`) ON DELETE CASCADE;

--
-- Constraints for table `practice_questions`
--
ALTER TABLE `practice_questions`
  ADD CONSTRAINT `practice_questions_ibfk_1` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`lesson_id`) ON DELETE CASCADE;

--
-- Constraints for table `practice_question_options`
--
ALTER TABLE `practice_question_options`
  ADD CONSTRAINT `practice_question_options_ibfk_1` FOREIGN KEY (`practice_question_id`) REFERENCES `practice_questions` (`practice_question_id`) ON DELETE CASCADE;

--
-- Constraints for table `question_options`
--
ALTER TABLE `question_options`
  ADD CONSTRAINT `question_options_ibfk_1` FOREIGN KEY (`question_id`) REFERENCES `assessment_questions` (`question_id`) ON DELETE CASCADE;

--
-- Constraints for table `support_requests`
--
ALTER TABLE `support_requests`
  ADD CONSTRAINT `support_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
