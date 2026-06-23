-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 23, 2026 at 10:58 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `aaafms`
--

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `coordinator_name` varchar(100) NOT NULL,
  `department` varchar(50) NOT NULL,
  `hall_name` varchar(100) NOT NULL,
  `floor` varchar(50) NOT NULL,
  `booking_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `reason` text NOT NULL,
  `hod_status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `admin_status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `user_id`, `coordinator_name`, `department`, `hall_name`, `floor`, `booking_date`, `start_time`, `end_time`, `reason`, `hod_status`, `admin_status`, `created_at`) VALUES
(1, 1006, 'Mr. M Karuppasamy', 'AI&DS', 'Sri Visveswaraya Hall (CSE)', 'Ground Floor', '2026-06-24', '15:15:00', '16:31:00', 'Event: meet | Details: college event', 'Approved', 'Approved', '2026-06-23 07:45:42');

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

CREATE TABLE `complaints` (
  `id` int(11) NOT NULL,
  `raised_by_uid` int(11) NOT NULL,
  `department` varchar(50) NOT NULL,
  `hall_name` varchar(100) NOT NULL,
  `damage_details` text NOT NULL,
  `status` enum('Open','Resolved') DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hall_stock`
--

CREATE TABLE `hall_stock` (
  `id` int(11) NOT NULL,
  `hall_name` varchar(100) NOT NULL,
  `projectors` int(11) DEFAULT 0,
  `mics` int(11) DEFAULT 0,
  `speakers` int(11) DEFAULT 0,
  `chairs` int(11) DEFAULT 0,
  `amplifiers` int(11) DEFAULT 0,
  `led_lights` int(11) DEFAULT 0,
  `sofa_chairs` int(11) DEFAULT 0,
  `acs` int(11) DEFAULT 0,
  `podiums` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `hall_stock`
--

INSERT INTO `hall_stock` (`id`, `hall_name`, `projectors`, `mics`, `speakers`, `chairs`, `amplifiers`, `led_lights`, `sofa_chairs`, `acs`, `podiums`) VALUES
(1, 'Sir Isaac Newton Hall (Civil)', 0, 0, 4, 0, 1, 10, 2, 0, 1),
(2, 'Kamarajar Auditorium (S&H)', 1, 3, 12, 1000, 2, 20, 10, 8, 1),
(3, 'Sir C.V. Raman Hall (AI&DS)', 1, 3, 4, 150, 1, 10, 2, 2, 1),
(4, 'Sri Visveswaraya Hall (CSE)', 1, 3, 4, 150, 1, 10, 2, 2, 1),
(5, 'Thomas Alva Edison Hall (ECE)', 1, 3, 4, 150, 1, 10, 2, 2, 1);

-- --------------------------------------------------------

--
-- Table structure for table `inventory`
--

CREATE TABLE `inventory` (
  `id` int(11) NOT NULL,
  `hall_name` varchar(100) NOT NULL,
  `ac_units` int(11) NOT NULL DEFAULT 0,
  `chairs` int(11) NOT NULL DEFAULT 0,
  `podiums` int(11) NOT NULL DEFAULT 0,
  `amplifiers` int(11) NOT NULL DEFAULT 0,
  `led_lights` int(11) NOT NULL DEFAULT 0,
  `speakers` int(11) NOT NULL DEFAULT 0,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory`
--

INSERT INTO `inventory` (`id`, `hall_name`, `ac_units`, `chairs`, `podiums`, `amplifiers`, `led_lights`, `speakers`, `last_updated`) VALUES
(1, 'Sri Visveswaraya Hall (CSE)', 4, 150, 1, 1, 12, 4, '2026-06-23 06:11:06'),
(2, 'Thomas Alva Edison Hall (ECE)', 4, 150, 1, 1, 12, 4, '2026-06-23 06:11:06'),
(3, 'Sir Isaac Newton Hall (Civil)', 2, 120, 1, 1, 8, 2, '2026-06-23 06:11:06'),
(4, 'Sir C.V. Raman Hall (AI&DS)', 4, 160, 1, 2, 16, 6, '2026-06-23 06:11:06'),
(5, 'Kamarajar Auditorium (S&H)', 10, 500, 2, 3, 40, 12, '2026-06-23 06:11:06');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_faults`
--

CREATE TABLE `maintenance_faults` (
  `id` int(11) NOT NULL,
  `reporter_name` varchar(100) NOT NULL,
  `hall_name` varchar(100) NOT NULL,
  `department` varchar(50) NOT NULL,
  `faulty_equipment` varchar(100) NOT NULL,
  `issue_reason` text NOT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `log_date` date NOT NULL,
  `log_time` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `maintenance_faults`
--

INSERT INTO `maintenance_faults` (`id`, `reporter_name`, `hall_name`, `department`, `faulty_equipment`, `issue_reason`, `status`, `log_date`, `log_time`) VALUES
(1, 'CSE HOD', 'Sri Visveswaraya Hall (CSE)', 'CSE', 'Projector Screen / Lens', 'broken', 'Pending', '2026-06-23', '10:30:01');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('user','hod','admin') NOT NULL,
  `department` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `name`, `password`, `email`, `role`, `department`) VALUES
(1006, '1006', 'Mr. M Karuppasamy', '123', 'karuppasamy@aaacet.ac.in', 'user', 'AI&DS'),
(2001, 'cse', 'CSE HOD', '123', 'hodcse@aaacet.ac.in', 'hod', 'CSE'),
(2002, 'ece', 'ECE HOD', '123', 'hodece@aaacet.ac.in', 'hod', 'ECE'),
(2003, 'civil', 'Civil HOD', '123', 'hodcivil@aaacet.ac.in', 'hod', 'Civil'),
(2004, 'aids', 'AI&DS HOD', '123', 'hodaids@aaacet.ac.in', 'hod', 'AI&DS'),
(2005, 'sh', 'S&H HOD', '123', 'hodsh@aaacet.ac.in', 'hod', 'S&H'),
(9999, 'admin', 'System Administrator', '123', 'admin@aaacet.ac.in', 'admin', 'ALL');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `complaints`
--
ALTER TABLE `complaints`
  ADD PRIMARY KEY (`id`),
  ADD KEY `raised_by_uid` (`raised_by_uid`);

--
-- Indexes for table `hall_stock`
--
ALTER TABLE `hall_stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `hall_name` (`hall_name`);

--
-- Indexes for table `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `hall_name` (`hall_name`);

--
-- Indexes for table `maintenance_faults`
--
ALTER TABLE `maintenance_faults`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `complaints`
--
ALTER TABLE `complaints`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hall_stock`
--
ALTER TABLE `hall_stock`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `inventory`
--
ALTER TABLE `inventory`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `maintenance_faults`
--
ALTER TABLE `maintenance_faults`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `complaints`
--
ALTER TABLE `complaints`
  ADD CONSTRAINT `complaints_ibfk_1` FOREIGN KEY (`raised_by_uid`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
