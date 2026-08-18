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
-- Estructura de tabla para la tabla `nivelGeografico1`, `nivelGeografico2`, `nivelGeografico3`
--
ALTER TABLE `nivelGeografico1` ADD `homologacionNivelGeografico1` int(11) DEFAULT NULL COMMENT 'Guara el valor del pais del orfeo tradicional';
ALTER TABLE `nivelGeografico2` ADD `homologacionNivelGeografico2` int(11) DEFAULT NULL COMMENT 'Guarda el valor del departamento del orfeo tradicional';
ALTER TABLE `nivelGeografico3` ADD `homologacionNivelGeografico1` int(11) DEFAULT NULL COMMENT 'Guarda el valor del pais del orfeo tradicional';
ALTER TABLE `nivelGeografico3` ADD `homologacionNivelGeografico2` int(11) DEFAULT NULL COMMENT 'Guarda el valor del departamento del orfeo tradicional';
ALTER TABLE `nivelGeografico3` ADD `homologacionNivelGeografico3` int(11) DEFAULT NULL COMMENT 'Guarda el valor del municipio orfeo tradicional';

--
-- Estructura de tabla para la tabla `cgGrupoEtnicoPqrs`, `cgEscolaridadPqrs`, `cgProveedores`, `cgTiposRadicados`
--
ALTER TABLE `cgGrupoEtnicoPqrs` ADD `homologacionCgGrupoEtnicoPqrs` INT NULL COMMENT 'Homologación del codigo del grupo etnico en orfeo anterior' AFTER `creacionCgGrupoEtnicoPqrs`;
ALTER TABLE `cgEscolaridadPqrs` ADD `homologacionCgEscolaridadPqrs` INT NULL COMMENT 'Homologación del codigo de la escolaridad del orfeo anterior' AFTER `creacionCgEscolaridadPqrs`;
ALTER TABLE `cgProveedores` ADD `homologacionCgProveedores` INT NULL COMMENT 'Homologación del codigo de los proveedores de envio del orfeo anterior' AFTER `creacionCgProveedor`;
ALTER TABLE `roles` ADD `homologacionRoles` INT NULL COMMENT 'Homologación del codigo del rol de envio del orfeo anterior' AFTER `idRolNivelBusqueda`;

--
-- Estructura de tabla para la tabla `clientes`
--
ALTER TABLE `clientes` ADD `homologacionCodiCiuClientes` INT NULL COMMENT 'Homologación del codigo de la sgd_ciu_ciudadano, sgd_ciu_codigo' AFTER `codigoSap`; 
ALTER TABLE `clientes` ADD `homologacionCodiOemClientes` INT NULL COMMENT 'Homologación del codigo de la tabla sgd_oem_oempresas, sgd_oem_codigo' AFTER `homologacionCodiCiuClientes`; 
ALTER TABLE `clientes` ADD `homologacionCodiBogClientes` INT NULL COMMENT 'Homologación del codigo de la tabla bodega_empresa, identificador_empresa' AFTER `homologacionCodiOemClientes`;
INSERT INTO `clientes` (`idCliente`, `idTipoPersona`, `nombreCliente`, `segundoNombreCliente`, `primerApellidoCliente`, `segundoApellidoCliente`, `numeroDocumentoCliente`, `correoElectronicoCliente`, `direccionCliente`, `telefonoCliente`, `estadoCliente`, `creacionCliente`, `idNivelGeografico3`, `idNivelGeografico2`, `idNivelGeografico1`, `codigoSap`, `homologacionCodiCiuClientes`, `homologacionCodiOemClientes`, `homologacionCodiBogClientes`) VALUES 
(NULL, '1', 'sin remitente', NULL, 'orfeo anterior', NULL, '000111222', 'sinremitenteorfeoanterior@correo.com.co', 'sin información', NULL, '10', current_timestamp(), '1', '1', '1', NULL, NULL, NULL, NULL);

--
-- Estructura de tabla para la tabla `cgGeneralBasesDatos`
--
ALTER TABLE `cgGeneralBasesDatos` ADD `versionCgGeneralBasesDatos` VARCHAR(3) NOT NULL COMMENT 'Indica la versión de orfeo que se esta manejando para la migración' AFTER `tipoCgGeneralBasesDatos`;
-- ALTER TABLE `cgGeneralBasesDatos` ADD `tipoCgGeneralBasesDatos` INT(2) NOT NULL COMMENT 'Perimte indicar si la conexión se va a realizar para el visor o para la migración 1= migración o 2 = visor' AFTER `estadoCgGeneralBasesDatos`;

--
-- Estructura de tabla para la tabla `gdTrdTiposDocumentales`, `gdTrd`
--
ALTER TABLE `gdTrdTiposDocumentales` ADD `homologacionGdTrdTiposDocumentales` INT NULL COMMENT 'Homologación del codigo del tabla tipos_documentales, identificador_empresa' AFTER `creacionTipoDocumental`;
ALTER TABLE `gdTrd` ADD `homologacionGdTrd` INT NULL COMMENT 'Homologación del codigo de la matriz de relación en orfeo anterior' AFTER `identificadorUnicoGdTrd`;

--
-- Estructura de tabla para la tabla `userDetalles`
--
ALTER TABLE `userDetalles` ADD `homologacionUser` INT NULL COMMENT 'Homologación del codigo de la tabla usuario, usua_codi del orfeo anterior' AFTER `estadoUserDetalles`;
ALTER TABLE `userDetalles` ADD `homologacionUserDepe` INT NULL COMMENT 'Homologación del codigo de la tabla usuario, usua_codi del orfeo anterior y se agrega el codigo de la dependencia asociado al código del usaurio' AFTER `homologacionUser`;
ALTER TABLE `userDetalles` CHANGE `homologacionUser` `homologacionUser` INT(11) NULL COMMENT 'Homologación del codigo de la tabla usuario, usua_codi del orfeo anterior';
INSERT INTO `user` (`id`, `username`, `auth_key`, `password_hash`, `password_reset_token`, `email`, `status`, `created_at`, `updated_at`, `fechaVenceToken`, `idRol`, `idUserTipo`, `accessToken`, `intentos`, `ldap`, `verification_token`, `idGdTrdDependencia`, `licenciaAceptada`) VALUES (4, 'usuario.anterior', 'I59IgrsRNTYXzZROLmZb9KdupAKcz-FH', '$2y$13$zaoTXoLDu6OP1F46x7VT4OldXmQ7kdtJk2gs6NLBqhTQbu/c7Emt.', 'U5B2T_WvCU8pbuiVgR7lbT-5r8A4oibY_1703253392', 'usaurionoexisteorfeoanterior@correo.com', 10, 1703253391, 1703253392, '2023-12-22 00:00:00', 4, 4, 'OaZAYou_uKVszrOvR4EfvMRdsMLM26os_1703253391', 0, 0, NULL, 8, 0);
INSERT INTO `userDetalles` (`idUserDetalles`, `idUser`, `nombreUserDetalles`, `apellidoUserDetalles`, `cargoUserDetalles`, `creacionUserDetalles`, `idTipoIdentificacion`, `documento`, `firma`, `estadoUserDetalles`, `homologacionUser`, `homologacionUserDepe`) VALUES (3, 4, 'Usuario no existe', 'Orfeo anterior', 'sin cargo', '2023-12-22 08:56:31', 1, '11223344', NULL, 10, NULL, NULL);

--
-- Estructura de tabla para la tabla `cgMediosRecepcion`
--
ALTER TABLE `cgMediosRecepcion` ADD `homologacionCgMediosRecepcion` INT NULL COMMENT 'Homologación del codigo de la tabla medios recepción, mrec_codi del orfeo anterior' AFTER `creacionCgMedioRecepcion`;
ALTER TABLE `radiRadicados` CHANGE `descripcionAnexoRadiRadicado` `descripcionAnexoRadiRadicado` VARCHAR(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NULL DEFAULT NULL COMMENT 'Descripción del anexo';

--
-- Estructura de tabla para la tabla `cgTransaccionesRadicados`
--
ALTER TABLE `cgTransaccionesRadicados` ADD `homologacionCgTransaccionesRadicados` INT NULL COMMENT 'Homologación del codigo de la tabla transacciones del orfeo anterior, en este caso debe ser solo homologación no pueden haber transacciones nuevas' AFTER `mostrarBotonCgTransaccionRadicado`;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=2 where idCgTransaccionRadicado=15;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=11 where idCgTransaccionRadicado=16;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=14 where idCgTransaccionRadicado=22;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=9  where idCgTransaccionRadicado=23;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=25 where idCgTransaccionRadicado=24;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=26 where idCgTransaccionRadicado=26;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=27 where idCgTransaccionRadicado=27;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=29 where idCgTransaccionRadicado=29;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=8  where idCgTransaccionRadicado=30;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=16 where idCgTransaccionRadicado=31;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=12 where idCgTransaccionRadicado=33;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=90 where idCgTransaccionRadicado=36;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=28 where idCgTransaccionRadicado=37;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=13 where idCgTransaccionRadicado=38;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=40 where idCgTransaccionRadicado=45;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=57 where idCgTransaccionRadicado=46;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=53 where idCgTransaccionRadicado=48;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=52 where idCgTransaccionRadicado=54;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=58 where idCgTransaccionRadicado=55;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=42 where idCgTransaccionRadicado=78;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=22 where idCgTransaccionRadicado=100;
update cgTransaccionesRadicados set homologacionCgTransaccionesRadicados=65 where idCgTransaccionRadicado=101;
INSERT INTO `cgTransaccionesRadicados` (`idCgTransaccionRadicado`, `rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `creacionCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`, `homologacionCgTransaccionesRadicados`) VALUES
(null, 'version1%radicacion%transacciones%no-response-required', 'Recuperacion Radicado', 'Recuperacion Radicado', 'backspace', 'filedRecovery', 0, '2021-06-17 00:00:00', 0, 1),
(null, 'version1%radicacion%transacciones%no-response-required', 'Borrar Informado', 'Borrar Informado', 'backspace', 'deleteInformed', 0, '2021-06-17 00:00:00', 0, 7),
(null, 'version1%radicacion%transacciones%no-response-required', 'Movimiento entre Carpetas', 'Movimiento entre Carpetas', 'backspace', 'movementBetweenFolders', 0, '2021-06-17 00:00:00', 0, 10),
(null, 'version1%radicacion%transacciones%no-response-required', 'Sacar de la agenda', 'Sacar de la agenda', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 15),
(null, 'version1%radicacion%transacciones%no-response-required', 'Modificacion de Causal', 'Modificacion de Causal', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 17),
(null, 'version1%radicacion%transacciones%no-response-required', 'Modificacion del Sector', 'Modificacion del Sector', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 18),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambiar Tipo de Documento', 'Cambiar Tipo de Documento', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 19),
(null, 'version1%radicacion%transacciones%no-response-required', 'Crear Registro', 'Crear Registro', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 20),
(null, 'version1%radicacion%transacciones%no-response-required', 'Editar Registro', 'Editar Registro', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 21),
(null, 'version1%radicacion%transacciones%no-response-required', 'Digitalizacion - Modificacion', 'Digitalizacion - Modificacion', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 23),
(null, 'version1%radicacion%transacciones%no-response-required', 'Asociacion Imagen fax', 'Asociacion Imagen fax', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 24),
(null, 'version1%radicacion%transacciones%no-response-required', 'Radicacion Masiva', 'Radicacion Masiva', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 30),
(null, 'version1%radicacion%transacciones%no-response-required', 'Borrado de Anexo a radicado', 'Borrado de Anexo a radicado', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00',  0, 31),
(null, 'version1%radicacion%transacciones%no-response-required', 'Modificacion TRD', 'Modificacion TRD', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 32),
(null, 'version1%radicacion%transacciones%no-response-required', 'Eliminar TRD', 'Eliminar TRD', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 33),
(null, 'version1%radicacion%transacciones%no-response-required', 'Tipificacion de la decision', 'Tipificacion de la decision', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 35),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio en la Notificacion', 'Cambio en la Notificacion', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 36),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio de Estado del Documento', 'Cambio de Estado del Documento', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 37),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio Vinculacion Documento', 'Cambio Vinculacion Documento', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00',  0, 38),
(null, 'version1%radicacion%transacciones%no-response-required', 'Solicitud de Firma', 'Solicitud de Firma', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 39),
(null, 'version1%radicacion%transacciones%no-response-required', 'Eliminacion solicitud de Firma Digital', 'Eliminacion solicitud de Firma Digital', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 41),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio de Estado Expediente', 'Cambio de Estado Expediente', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 50),
(null, 'version1%radicacion%transacciones%no-response-required', 'Creacion Expediente', 'Creacion Expediente', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 51),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio Seguridad del Documento', 'Cambio Seguridad del Documento', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 54),
(null, 'version1%radicacion%transacciones%no-response-required', 'Creación Subexpediente', 'Creación Subexpediente', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 55),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio de Responsable', 'Cambio de Responsable', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 56),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio seguridad Expediente', 'Cambio seguridad Expediente', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 60),
(null, 'version1%radicacion%transacciones%no-response-required', 'Cambio de Etapa del Expediente', 'Cambio de Etapa del Expediente', 'backspace', 'noResponseRequired', 0, '2021-06-17 00:00:00', 0, 61);

--
-- Estructura de tabla para la tabla `radiLogRadicados`, `radiDocumentos`, `radiDocumentosPrincipales`
--
ALTER TABLE `radiLogRadicados` ADD `homologacionIdLogRadicados` INT NULL COMMENT 'Homologación del id hist_Eventos del radicado en el orfeo anterior' AFTER `observacionRadiLogRadicado`;
ALTER TABLE `radiDocumentos` ADD `homologacionIdRadiDocumentos` INT NULL COMMENT 'Homologación del id anexos del radicado en el orfeo anterior' AFTER `publicoPagina`;
ALTER TABLE `radiDocumentosPrincipales` ADD `homologacionIdRadiDocumentosPrincipales` INT NULL COMMENT 'Homologación del id anexos del radicado en el orfeo anterior' AFTER `paginas`;

--
-- Estructura de tabla para la tabla `gaPrestamos`
--
ALTER TABLE `gaPrestamos` ADD `homologacionPresId` INT NULL COMMENT 'Homologación del id Prestamo en el orfeo anterior' AFTER `observacionGaPrestamo`;
INSERT INTO `cgEstados` (`id`, `componente`, `clave`, `texto`, `estado`) VALUES (NULL, 'statusLoanRequirementText', 'OrfeoAnterior', 'Orfeo Anterior', '3');

--
-- Estructura de tabla para la tabla `gdExpedientes`
--
INSERT INTO `gdExpedientes` (`idGdExpediente`, `numeroGdExpediente`, `nombreGdExpediente`, `idUser`, `idGdTrdDependencia`, `idGdTrdSerie`, `idGdTrdSubserie`, `estadoGdExpediente`, `ubicacionGdExpediente`, `creacionGdExpediente`, `tiempoGestionGdExpedientes`, `tiempoCentralGdExpedientes`, `fechaProcesoGdExpediente`, `descripcionGdExpediente`, `numeracionGdExpediente`, `rutaCerrarGdExpediente`, `existeFisicamenteGdExpediente`) VALUES (NULL, '2000000000000001E', 'Expediente de migración Orfeo Anterior', '2', '2', '3', '3', '10', '1', current_timestamp(), '2023-12-28 16:52:34.000000', '2023-12-28 16:52:34.000000', '', 'Expediente que se creo para incluir los radicados que estan en la tabla de prestamos del orfeo anterior', '2', NULL, '0');

--
-- Estructura de tabla para la tabla `radiEnvios`
--
ALTER TABLE `radiEnvios` ADD `homologacionIdEnvios` INT NULL COMMENT 'Homologación del envio realizado al radicado en el orfeo anterior' AFTER `creacionRadiEnvio`;

--
-- Estructura de tabla para la tabla `radiRadicadoAnulado`
--
ALTER TABLE `radiRadicadoAnulado` ADD `homologacionIdAnulado` INT NULL COMMENT 'Homologación del envio realizado al radicado en el orfeo anterior' AFTER `creacionRadiRadicadoAnulado`;

--
-- Índices para tablas volcadas
--
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
