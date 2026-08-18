-- Agregar el campo clasificacionRadiRadicado a la tabla radiRadicados en caso de que no exista
ALTER TABLE `radiRadicados` 
ADD COLUMN `clasificacionRadiRadicado` TINYINT(1) NULL DEFAULT 0 
COMMENT 'Clasificación del radicado: 0=Sin clasificación, 1=Reservado, 2=Clasificado' 
AFTER `tipoPermisoRadiRadicado`;

-- creacion de tabla de tarifa de envios
CREATE TABLE `cgEnvioTarifas` (
  `idCgEnvioTarifas` int(11) NOT NULL AUTO_INCREMENT,
  `idCgProveedor` int(11) NOT NULL COMMENT 'id del proveedor de envios de la tabla CgProveedores',
  `idCgEnvioServicios` int(11) NOT NULL COMMENT 'id del tipo de servicio de la tabla CgEnvioServicios',
  `minimoGramos` int(11) NOT NULL COMMENT 'minima cantidad del valor del envio',
  `maximoGramos` int(11) NOT NULL COMMENT 'maxima cantidad en gramos de la tarifa de envio',
  `destino` varchar(100) DEFAULT NULL,
  `tarifaEnvio` decimal(10,0) NOT NULL COMMENT 'valor de la tarifa',
  `estadoCgEnvioTarifas` int(11) NOT NULL DEFAULT 10 COMMENT 'estado de la tarifa de envio',
  `creacionCgEnvioTarifas` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`idCgEnvioTarifas`),
  KEY `fk_cgenviotarifas_cgenvioservicios` (`idCgEnvioServicios`) USING BTREE,
  KEY `CgEnvioTarifas_cgProveedores_FK` (`idCgProveedor`),
  CONSTRAINT `CgEnvioTarifas_cgEnvioServicios_FK` FOREIGN KEY (`idCgEnvioServicios`) REFERENCES `cgEnvioServicios` (`idCgEnvioServicio`),
  CONSTRAINT `CgEnvioTarifas_cgProveedores_FK` FOREIGN KEY (`idCgProveedor`) REFERENCES `cgProveedores` (`idCgProveedor`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- inserciones permisos de modulo tarifa de envio
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%change-status', 'Cambiar estado de la tarifa', 'Proveedores de envío', 10, '2025-10-09 08:10:07.000', 3);
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%update', 'Actualizar tarifa de envío', 'Proveedores de envío', 10, '2025-10-09 08:09:02.000', 3);
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%index-one', 'Consulta de tarifa de envío', 'Proveedores de envío', 10, '2025-10-09 08:08:03.000', 3);
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%create', 'Creación de tarifas de envío', 'Proveedores de envío', 10, '2025-10-09 08:08:03.000', 3);
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%view', 'Ver detalle de tarifas de envío', 'Proveedores de envío', 10, '2025-10-09 08:08:03.000', 3);
INSERT INTO rolesOperaciones
(idRolOperacion, nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES(null, 'version1%configuracionApp%cg-envio-tarifas%index', 'Consulta de tarifas de envío', 'Proveedores de envío', 10, '2025-10-09 08:04:53.000', 3);

-- cobertura de tarifas de envío para el proceso de radicación
-- modificar el tipo de columna 
ALTER TABLE cgEnvioTarifas CHANGE destino cobertura varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL;
ALTER TABLE cgEnvioTarifas MODIFY COLUMN cobertura INT NOT NULL COMMENT 'id de la cobertura de CgCObertura';

-- orfeong_db.cgCoberturas definition

CREATE TABLE `cgCoberturas` (
  `idCgCobertura` int(11) NOT NULL AUTO_INCREMENT,
  `nombreCgCobertura` varchar(100) NOT NULL,
  `creacionCgCobertura` datetime NOT NULL DEFAULT current_timestamp(),
  `estadoCgCobertura` int(11) NOT NULL DEFAULT 10,
  PRIMARY KEY (`idCgCobertura`),
  UNIQUE KEY `cgCoberturas_unique` (`nombreCgCobertura`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(1, 'NACIONAL', '2025-12-24 00:27:54.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(2, 'REGIONAL', '2025-12-24 00:28:04.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(3, 'TRAYECTO ESPECIAL 1', '2025-12-24 00:28:14.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(4, 'TRAYECTO ESPECIAL 2', '2025-12-24 00:28:26.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(5, 'TRAYECTO ESPECIAL 3', '2025-12-24 00:28:35.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(6, 'URBANO', '2025-12-24 00:28:44.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(7, 'ZONA 1', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(8, 'ZONA 2', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(9, 'ZONA 3', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(10, 'ZONA 4', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(11, 'ZONA 5', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(12, 'ZONA 6', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(13, 'ZONA 7', '2025-12-24 00:29:43.000', 10);
INSERT INTO cgCoberturas (idCgCobertura, nombreCgCobertura, creacionCgCobertura, estadoCgCobertura) VALUES(14, 'ZONA 8', '2025-12-24 00:29:43.000', 10);

-- relaccion entre cgEnvioServicios y CgCoberturas

CREATE TABLE `cgServiciosCoberturas` (
  `idCgEnVioServicio` int(11) NOT NULL,
  `idCgCobertura` int(11) NOT NULL,
  PRIMARY KEY (`idCgEnVioServicio`,`idCgCobertura`),
  KEY `cgServiciosTarifas_cgCoberturas_FK` (`idCgCobertura`),
  CONSTRAINT `cgServiciosTarifas_cgCoberturas_FK` FOREIGN KEY (`idCgCobertura`) REFERENCES `cgCoberturas` (`idCgCobertura`),
  CONSTRAINT `cgServiciosTarifas_cgEnvioServicios_FK` FOREIGN KEY (`idCgEnVioServicio`) REFERENCES `cgEnvioServicios` (`idCgEnvioServicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 1);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 2);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 3);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 4);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 5);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(5, 6);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 1);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 2);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 3);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 4);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 5);
INSERT INTO cgServiciosCoberturas (idCgEnVioServicio, idCgCobertura) VALUES(1, 6);

-- Foreign key
ALTER TABLE cgEnvioTarifas ADD CONSTRAINT cgEnvioTarifas_cgCoberturas_FK FOREIGN KEY (cobertura) REFERENCES cgCoberturas(idCgCobertura);



--
-- Permisos Generar planilla de correspondencia
--

INSERT INTO `cgTransaccionesRadicados` (`rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`) VALUES
('version1%radicacion%planillas-correspondencia%create', 'Generar planilla', 'Generar planilla', 'receipt_long', 'generateShippingForm', 10, 10);

INSERT INTO `rolesOperaciones` (`nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `idRolModuloOperacion`) VALUES
('version1%radicacion%planillas-correspondencia%create', 'Generar planilla', 'Radicación estándar', 10, 5),
('version1%radicacion%planillas-correspondencia%index', 'Consulta de planillas', 'Planillas de envío', 10, 6);

INSERT INTO `cgEstados` (`componente`, `clave`, `texto`, `estado`) VALUES
('statusTodoText', 'Espera', 'En espera', 209),
('statusTodoText', 'EnRevision', 'En revisión', 210),
('statusTodoText', 'PendienteRecibir', 'Pendiente por recibir', 212),
('statusTodoText', 'Aprobado', 'Aprobado', 213),
('statusTodoText', 'Eliminado', 'Eliminado', 214),
('statusTodoText', 'Enviado', 'Enviado', 215),
('statusTodoText', 'DevueltoExterno', 'Devuelto por Externo', 216),
('statusTodoText', 'PlanillaExterna', 'Planilla externa', 217);

--
-- Estructura de tabla para la tabla `planillasCorrespondencia`
--
CREATE TABLE `planillasCorrespondencia` (
  `idPlanillasCorrespondencia` int(11) NOT NULL AUTO_INCREMENT,
  `numeroPlanillasCorrespondencia` varchar(80) NOT NULL COMMENT 'numero de planilla asignado',
  `estadoPlanillasCorrespondencia` int(11) NOT NULL COMMENT 'estado de la planilla',
  `creacionPlanillasCorrespondencia` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'fecha de creación de la planilla',
  `userIdCreador` int(11) NOT NULL COMMENT 'Identificador de la tabla user pero asociado al usuario que esta creando la planilla',
  `userIdResponsable` int(11) DEFAULT NULL COMMENT 'Identificador de la tabla user haciedo referencia al usuario responsable de la planilla',
  `idDepeUserCreador` int(11) NOT NULL COMMENT 'identificador de la dependencia del usuario creador de la planilla',
  `idDepeUserResponsable` int(11) NOT NULL COMMENT 'Identificador de la dependencia del usuario responsable de la planilla',
  PRIMARY KEY (`idPlanillasCorrespondencia`),
  UNIQUE (`numeroPlanillasCorrespondencia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;


--
-- Estructura de tabla para la tabla `cgConsecutivosPlanillas`
--

CREATE TABLE `cgConsecutivosPlanillas` (
  `idCgConsecutivoPlanilla` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Clave primaria de la tabla cgConsecutivosPlanillas',
  `sistema` varchar(10) DEFAULT NULL COMMENT 'Identificador único del sistema',
  `anioCgConsecutivoPlanilla` int(11) NOT NULL COMMENT 'Año del consecutivo',
  `cgConsecutivoPlanilla` int(11) NOT NULL COMMENT 'Consecutivo de planilla',
  `creacionCgConsecutivoPlanilla` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha en que se creó la fila',
  PRIMARY KEY (`idCgConsecutivoPlanilla`),
  UNIQUE(`sistema`, `anioCgConsecutivoPlanilla`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Tabla que almacena los consecutivos de las planillas';


--
-- Estructura de tabla para la tabla `planillaRadiEnvios`
--
CREATE TABLE `planillaRadiEnvios` (
  `idPlanillaRadiEnvio` int(11) NOT NULL AUTO_INCREMENT,
  `idRadiEnvio` int(11) NOT NULL,
  `idPlanillaInterna` int(11) NOT NULL,
  `idPlanillaExterna` int(11) DEFAULT NULL,
  `creacionPlanillaRadiEnvios` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'fecha de creación',
  PRIMARY KEY (`idPlanillaRadiEnvio`),
  INDEX (`idPlanillaInterna`),
  INDEX (`idPlanillaExterna`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;


--
-- Estructura de tabla para la tabla `planillaDocumentos`
--
CREATE TABLE `planillaDocumentos` (
  `idPlanillaDocumento` int(11) NOT NULL AUTO_INCREMENT,
  `idPlanillaInterna` int(11) NOT NULL,
  `idPlanillaExterna` int(11) DEFAULT NULL,
  `descripcion` varchar(255) NOT NULL,
  `estadoPlanillaDocumentos` int(11) NOT NULL COMMENT 'estado del documento',
  `creacionPlanillaDocumento` datetime NOT NULL DEFAULT current_timestamp(),
  `tipoEnvio` varchar(30) NOT NULL COMMENT 'tipo de envio',
  `numeroContrato` varchar(40) NOT NULL COMMENT 'numero de contrato',
  `idCgEnvioServicio` int(11) DEFAULT NULL COMMENT 'identificador de la tabla cgEnviosServicios',
  `pesoEnvio` FLOAT(40) DEFAULT NULL COMMENT 'peso en kg del envio',
  `medidasEnvioAt` FLOAT(40) DEFAULT NULL COMMENT 'medida altura en cm del envio',
  `medidasEnvioAc` FLOAT(40) DEFAULT NULL COMMENT 'medida ancho en cm del envio',
  `medidasEnvioLg` FLOAT(40) DEFAULT NULL COMMENT 'medida largo en cm del envio',
  `nombreCliente` varchar(150) NOT NULL COMMENT 'nombre de destinatario',
  `direccionCliente` varchar(150) NOT NULL COMMENT 'dirección de destinatario',
  `idNivelGeografico3` int(11) NOT NULL COMMENT 'id de país de destinatario',
  `idNivelGeografico2` int(11) NOT NULL COMMENT 'id de departamento de destinatario',
  `idNivelGeografico1` int(11) NOT NULL COMMENT 'id de municipio de destinatario',
  `destino` varchar(20) DEFAULT NULL COMMENT 'tipo de destino',
  PRIMARY KEY (`idPlanillaDocumento`),
  INDEX (`idPlanillaInterna`),
  INDEX (`idPlanillaExterna`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;


--
-- Estructura de tabla para la tabla `planillaLog`
--

CREATE TABLE `planillaLog` (
  `idPlanillaLog` int(11) NOT NULL COMMENT 'identificador unico de la tabla',
  `idUser` int(11) NOT NULL COMMENT 'identificador del usuario que esta realizando la operación con la planilla',
  `idDependencia` int(11) NOT NULL COMMENT 'identificador de la dependencia perteneciente al usuario que esta realizando la operación con la planilla',
  `idPlanillasCorrespondencia` int(11) NOT NULL COMMENT 'identificador de la tabla de planillas',
  `operacion` varchar(30) NOT NULL COMMENT 'operación realizada',
  `fechaPlanillaLog` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'fecha en la que se realizo la operación de la planilla'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `planillaLog`
  ADD PRIMARY KEY (`idPlanillaLog`),
  ADD INDEX `idPlanillasCorrespondencia` (`idPlanillasCorrespondencia`);

ALTER TABLE `planillaLog`
  MODIFY `idPlanillaLog` int(11) NOT NULL AUTO_INCREMENT COMMENT 'identificador unico de la tabla';

ALTER TABLE `planillaLog` ADD `observacion` VARCHAR(500) NULL DEFAULT NULL COMMENT 'fecha en la que se realizo la operación de la planilla' AFTER `operacion`;

ALTER TABLE `gdTrdDependencias` ADD `isCorrespondencia` int(11) DEFAULT 0 COMMENT 'Indica si es dependencia de correspondencia o no para los envios fisicos';

-- Se añaden columnas de dirección en radiEnvios
ALTER TABLE `radiEnvios`
  ADD COLUMN IF NOT EXISTS `direccionCliente` VARCHAR(150) DEFAULT NULL COMMENT 'Dirección del destinatario',
  ADD COLUMN IF NOT EXISTS `idNivelGeografico3` INT(11) DEFAULT NULL COMMENT 'Municipio del destinatario',
  ADD COLUMN IF NOT EXISTS `idNivelGeografico2` INT(11) DEFAULT NULL COMMENT 'Departamento del destinatario',
  ADD COLUMN IF NOT EXISTS `idNivelGeografico1` INT(11) DEFAULT NULL COMMENT 'País del destinatario';

ALTER TABLE
  `radiEnvios`
ADD COLUMN
  `destino` VARCHAR(20) NULL;

ALTER TABLE
  `radiEnvios`
ADD COLUMN
  `tarifaEnvio` DECIMAL NULL;