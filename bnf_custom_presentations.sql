-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Jun 14, 2026 at 02:45 AM
-- Server version: 12.1.2-MariaDB
-- PHP Version: 8.5.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bnf`
--

-- --------------------------------------------------------

--
-- Table structure for table `bnf_custom_presentations`
--

CREATE TABLE `bnf_custom_presentations` (
  `id` int(10) UNSIGNED NOT NULL,
  `YEAR_MONTH` varchar(7) NOT NULL,
  `BNF_CHAPTER` varchar(64) NOT NULL,
  `BNF_CHAPTER_CODE` varchar(2) NOT NULL,
  `BNF_SECTION` varchar(80) NOT NULL,
  `BNF_SECTION_CODE` varchar(4) NOT NULL,
  `BNF_PARAGRAPH` varchar(80) NOT NULL,
  `BNF_PARAGRAPH_CODE` varchar(6) NOT NULL,
  `BNF_SUBPARAGRAPH` varchar(80) NOT NULL,
  `BNF_SUBPARAGRAPH_CODE` varchar(7) NOT NULL,
  `BNF_CHEMICAL_SUBSTANCE` varchar(80) NOT NULL,
  `BNF_CHEMICAL_SUBSTANCE_CODE` varchar(9) NOT NULL,
  `BNF_PRODUCT` varchar(128) NOT NULL,
  `BNF_PRODUCT_CODE` varchar(11) NOT NULL,
  `BNF_PRESENTATION` varchar(128) NOT NULL,
  `BNF_PRESENTATION_CODE` varchar(15) NOT NULL,
  `source_label` varchar(32) NOT NULL DEFAULT 'ခဆလ(၁)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `Manufacturer` varchar(128) DEFAULT NULL,
  `Country` varchar(80) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bnf_custom_presentations`
--

INSERT INTO `bnf_custom_presentations` (`id`, `YEAR_MONTH`, `BNF_CHAPTER`, `BNF_CHAPTER_CODE`, `BNF_SECTION`, `BNF_SECTION_CODE`, `BNF_PARAGRAPH`, `BNF_PARAGRAPH_CODE`, `BNF_SUBPARAGRAPH`, `BNF_SUBPARAGRAPH_CODE`, `BNF_CHEMICAL_SUBSTANCE`, `BNF_CHEMICAL_SUBSTANCE_CODE`, `BNF_PRODUCT`, `BNF_PRODUCT_CODE`, `BNF_PRESENTATION`, `BNF_PRESENTATION_CODE`, `source_label`, `created_at`, `updated_at`, `Manufacturer`, `Country`) VALUES
(1, '2026-05', 'Skin', '13', 'Skin cleansers,antiseptics and desloughing agents', '1311', 'Oxidisers and dyes', '131106', 'Oxidisers and dyes', '1311060', 'Hydrogen peroxide', '1311060I0', 'Hydrogen peroxide (Topical Cleanser)', '1311060I0AA', 'Hydrogen peroxide 7% solution', '1311060I0AALC07', 'Custom', '2026-06-13 10:21:53', '2026-06-13 10:21:53', NULL, NULL),
(2, '2026-05', 'Skin', '13', 'Skin cleansers,antiseptics and desloughing agents', '1311', 'Oxidisers and dyes', '131106', 'Oxidisers and dyes', '1311060', 'Hydrogen peroxide', '1311060I0', 'Hydrogen peroxide (Topical Cleanser)', '1311060I0AA', 'Hydrogen peroxide 5.5%', '1311060I0AALC55', 'ခဆလ(၁)', '2026-06-13 10:24:22', '2026-06-13 23:53:53', '', '');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bnf_custom_presentations`
--
ALTER TABLE `bnf_custom_presentations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_custom_presentation_code` (`BNF_PRESENTATION_CODE`),
  ADD KEY `idx_custom_substance` (`BNF_CHEMICAL_SUBSTANCE_CODE`),
  ADD KEY `idx_custom_product` (`BNF_PRODUCT_CODE`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `bnf_custom_presentations`
--
ALTER TABLE `bnf_custom_presentations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
