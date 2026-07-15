-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jul 11, 2026 at 08:06 AM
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
-- Database: `school_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(11) NOT NULL,
  `class_name` varchar(100) NOT NULL,
  `teacher_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `classes`
--

INSERT INTO `classes` (`id`, `class_name`, `teacher_id`) VALUES
(2, 'Computer Science 101', 6),
(3, 'Chemistry 102', 2),
(4, 'Maths 208', 10),
(5, 'Physics 209', 13),
(6, 'Quran', 7),
(7, 'sindhi 890', 17);

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `student_id`, `class_id`) VALUES
(4, 1, 2),
(5, 5, 4),
(6, 12, 5),
(8, 9, 5),
(9, 1, 6),
(11, 1, 3);

-- --------------------------------------------------------

--
-- Table structure for table `grades`
--

CREATE TABLE `grades` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `grade` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `grades`
--

INSERT INTO `grades` (`id`, `student_id`, `class_id`, `grade`) VALUES
(7, 1, 2, 'A'),
(8, 5, 4, 'A'),
(9, 1, 3, 'A');

-- --------------------------------------------------------

--
-- Table structure for table `parent_student`
--

CREATE TABLE `parent_student` (
  `id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `parent_student`
--

INSERT INTO `parent_student` (`id`, `parent_id`, `student_id`) VALUES
(1, 4, 1),
(2, 4, 5),
(3, 8, 12),
(5, 15, 9);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','teacher','student','parent') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'Aashir', 'ahsan@gmail.com', '$2y$10$RVIbLi0LGMHs91Slc1N.eeBxCaiM7mXKpVVzJbtmXGDeYo4Khq7yu', 'student', '2026-07-10 07:29:28'),
(2, 'Saim', 'saim@gmail.com', '$2y$10$fEUdap/7yQPkWdxt8hOL0OZ8BdG/sFV.7v6yFC6.SPT5fBi9TvmRy', 'teacher', '2026-07-10 07:35:50'),
(3, 'Ahmed', 'ahmed@gmail.com', '$2y$10$gxS4L1xhRRr.f.zGV5Y6hO3AWN2y56kqf8QREIEO0SeguABuHg9fq', 'admin', '2026-07-10 07:36:41'),
(4, 'Tanveer', 'tanveer@gmail.com', '$2y$10$XcyVsm4jFeuHv8yQlReTB.XW6Iesu7Q0SH1MXbaRNinJ7WuZsXWo2', 'parent', '2026-07-10 07:37:28'),
(5, 'Alyan', 'alyan@gmail.com', '$2y$10$6ei3YYQ7XGggcN.Rjm5Qw.b7eY/WiUwpcnmaggaps2CBfQCYGcNRu', 'student', '2026-07-10 14:43:13'),
(6, 'ali', 'ali@gmail.com', '$2y$10$DdTSA6czhTFJ/2TFN6blNeCu0FtsHnVPX5KRNA81G9PBPOFoiQw1y', 'teacher', '2026-07-10 14:46:43'),
(7, 'Abid', 'abid@gmail.com', '$2y$10$mkMSx.ajTyHSHq1w1toUmuAZ9sSk/oJIwSAGRJMKoVD1loU1PAeNS', 'teacher', '2026-07-10 14:52:12'),
(8, 'Rashid', 'rashid@gmail.com', '$2y$10$tOYDs3/eTYeC4F/Yvx045./qYpKzBivFnQNHoldkCNwLdrf1HiFIu', 'parent', '2026-07-10 14:52:38'),
(9, 'sami', 'sami@gmail.com', '$2y$10$WD3LLi/wPE9k1va9pAngYeO2Z/0xvrDKazuPIU27jQ5gS0joIEHRu', 'student', '2026-07-10 14:53:02'),
(10, 'rohan', 'rohan@gmail.com', '$2y$10$OjKczkyAL/z1wc.h4FUgT.kGphD6bJLLbU2ag307kNq4z7qvPxXwm', 'teacher', '2026-07-10 14:53:53'),
(12, 'afeef', 'afeef@gmail.com', '$2y$10$kbBxGYotb1q9tA.A2AxboOy4q6/BmTBEa08Y5OP9keXq0KRSOTjpO', 'student', '2026-07-10 14:54:39'),
(13, 'shafay', 'shafay@gmail.com', '$2y$10$omBQP/x9oofjSxatqX6jC.h2TBKXjJy1J.FpzskeIYOQ9etAat8ni', 'teacher', '2026-07-10 14:55:35'),
(14, 'Basil', 'basil@gmail.com', '$2y$10$yYgWtcrTsVFfOvIw68SpJ.5uT4SaaOQdqStqgK5K3kkyhh/zjD0GK', 'parent', '2026-07-10 14:56:34'),
(15, 'Khurram', 'khurram@gmail.com', '$2y$10$Z/u4718znN8874k61rnhVOZvg0yWIP4bJEPggncmnNIlD.abzcm4e', 'parent', '2026-07-10 14:57:13'),
(16, 'wasi', 'wasi@gmail.com', '$2y$10$y4yiK9FrtBNWye7lsXtD2ehrtXC71OWEQ3i8o/QhkujimPPfk8GFy', 'student', '2026-07-10 15:01:29'),
(17, 'rafay', 'rafay@gmail.com', '$2y$10$/qGBKqwJ36FOrT9AWN1db.YQhtuKOgSPWBzP/Z25uQ1i6M4V7H98e', 'teacher', '2026-07-10 15:03:10');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `class_id` (`class_id`);

--
-- Indexes for table `grades`
--
ALTER TABLE `grades`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `class_id` (`class_id`);

--
-- Indexes for table `parent_student`
--
ALTER TABLE `parent_student`
  ADD PRIMARY KEY (`id`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `grades`
--
ALTER TABLE `grades`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `parent_student`
--
ALTER TABLE `parent_student`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `classes`
--
ALTER TABLE `classes`
  ADD CONSTRAINT `classes_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `enrollments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollments_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `grades`
--
ALTER TABLE `grades`
  ADD CONSTRAINT `grades_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `grades_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `parent_student`
--
ALTER TABLE `parent_student`
  ADD CONSTRAINT `parent_student_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `parent_student_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
-- on your live InfinityFree database) AFTER the tables above
-- already exist.
-- ==========================================================

-- Attendance table: one row per student, per class, per date
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    class_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('present','absent','late') NOT NULL,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
    UNIQUE KEY unique_attendance (student_id, class_id, attendance_date)
);

-- Email verification columns on users
ALTER TABLE users
    ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN verification_token VARCHAR(64) NULL;

-- IMPORTANT: mark all EXISTING accounts as already verified, so nobody
-- who already has a working account suddenly gets locked out. Only NEW
-- self-registrations from now on will start as unverified.
UPDATE users SET email_verified = 1;
ALTER TABLE grades ADD COLUMN grade_month VARCHAR(7) NOT NULL DEFAULT DATE_FORMAT(CURDATE(), '%Y-%m');