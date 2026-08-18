-- phpMyAdmin SQL Dump
-- version 4.9.5deb2
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost:3306
-- Tiempo de generación: 31-01-2023 a las 22:07:17
-- Versión del servidor: 10.3.34-MariaDB-0ubuntu0.20.04.1
-- Versión de PHP: 7.4.3

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `orfeong_db`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `CgMetadatos`
--

CREATE TABLE IF NOT EXISTS `cgMetadatos` (
  `idCgMetadatos` int(11) NOT NULL,
  `idEstrucutraCgMetadatos` int(11) NOT NULL COMMENT '1. De contenido, 2. De estructura, 3. De contexto',
  `nombreCgMetadatos` varchar(80) NOT NULL,
  `creacionCgMetadatos` datetime NOT NULL DEFAULT current_timestamp(),
  `estadoCgMetadatos` int(11) NOT NULL DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Indices de la tabla `cgMetadatos`
--
ALTER TABLE `cgMetadatos`
  ADD PRIMARY KEY (`idCgMetadatos`);

--
-- AUTO_INCREMENT de la tabla `cgMetadatos`
--
ALTER TABLE `cgMetadatos`
  MODIFY `idCgMetadatos` int(11) NOT NULL AUTO_INCREMENT;

INSERT INTO `cgMetadatos` (`idCgMetadatos`, `idEstrucutraCgMetadatos`, `nombreCgMetadatos`, `creacionCgMetadatos`, `estadoCgMetadatos`) VALUES
(1, 1, 'Tipo de informacion', '2024-06-20 22:59:20', 0),
(2, 1, 'Autor o emisor responsable', '2024-06-20 22:59:20', 0),
(3, 1, 'Fecha de creacion, transmisión y recepción', '2024-06-20 22:59:20', 0),
(4, 1, 'Tema o asunto administrativo', '2024-06-20 22:59:20', 0),
(5, 1, 'Tipo documental', '2024-06-20 22:59:20', 0),
(6, 1, 'Clasificacion de acceso (nivel de acceso)', '2024-06-20 22:59:20', 0),
(7, 1, 'Folio', '2024-06-20 22:59:20', 0),
(8, 1, 'Palabras clave', '2024-06-20 22:59:20', 0),
(9, 1, 'Titulo del documento', '2024-06-20 22:59:20', 0),
(10, 2, 'Descripción', '2024-06-20 22:59:20', 0),
(11, 2, 'Proceso administrativo', '2024-06-20 22:59:20', 0),
(12, 2, 'Unidad administrativa responsable', '2024-06-20 22:59:20', 0),
(13, 2, 'Ubicacion', '2024-06-20 22:59:20', 0),
(14, 2, 'Formato', '2024-06-20 22:59:20', 0),
(15, 2, 'Perfil Autorizado', '2024-06-20 22:59:20', 0),
(16, 2, 'Serie/Subserie documental', '2024-06-20 22:59:20', 0),
(17, 2, 'Estado', '2024-06-20 22:59:20', 0),
(18, 3, 'Juridico - Administrativo', '2024-06-20 22:59:20', 0),
(19, 3, 'Procedimental', '2024-06-20 22:59:20', 0),
(20, 3, 'Documental', '2024-06-20 22:59:20', 0),
(21, 3, 'Tecnologico', '2024-06-20 22:59:20', 0),
(22, 3, 'De procedencia', '2024-06-20 22:59:20', 0);

INSERT INTO `rolesOperaciones` (`idRolOperacion`, `nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `creacionRolOperacion`, `idRolModuloOperacion`) VALUES 
(1025, 'version1%configuracionApp%cg-metadata%index-all', 'Configuracion metadatos', 'Configuracion metadatos', 10, '2024-06-20 22:59:20', 3);


