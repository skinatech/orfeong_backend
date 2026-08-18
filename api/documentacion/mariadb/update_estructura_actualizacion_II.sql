-- Proyección de documento
-- Nota: el permiso debe coincidir con Yii::$app->controller->route real de
-- TransaccionesController::actionProyeccionDocumento(), que HelperValidatePermits::validateUserPermits()
-- transforma a 'version1%radicacion%transacciones%proyeccion-documento' (NO con el singular "transaccion%proyeccion"
-- que solo se usaba para decidir si el botón se muestra en el menú).
INSERT INTO rolesOperaciones (nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES ('version1%radicacion%transacciones%proyeccion-documento','Proyección de documento','Radicación estándar', 10, NOW(), 5);

INSERT INTO cgTransaccionesRadicados (rutaAccionCgTransaccionRadicado, descripcionCgTransaccionRadicado, titleCgTransaccionRadicado, iconCgTransaccionRadicado, actionCgTransaccionRadicado, estadoCgTransaccionRadicado, creacionCgTransaccionRadicado, mostrarBotonCgTransaccionRadicado)
VALUES ('version1%radicacion%transacciones%proyeccion-documento','Proyección del documento','Proyección del documento','view_compact','proyeccionDocumento', 10, NOW(), 10);

-- Crear proyeccion de documento
-- Nota: "crearDocumento" no tiene un endpoint propio; TransaccionesController::actionProyeccionDocumento()
-- es la acción real que crea el documento y usa esta transacción solo como etiqueta para el log de
-- auditoría (ver CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'crearDocumento'])
-- dentro de ese método). Por eso comparte la misma ruta que "proyeccionDocumento".
INSERT INTO `cgTransaccionesRadicados` (`idCgTransaccionRadicado`, `rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `creacionCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`)
VALUES (NULL, 'version1%radicacion%transacciones%proyeccion-documento', 'Crear Documento de Respuesta', 'Crear Documento', 'create', 'crearDocumento', '10', current_timestamp(), '10');

-- Editar proyeccion de documento
-- actionEditarDocumento() vive en TransaccionesController, no en RadicadosController
INSERT INTO `cgTransaccionesRadicados` (`idCgTransaccionRadicado`, `rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `creacionCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`)
VALUES (NULL, 'version1%radicacion%transacciones%editar-documento', 'Editar Documento de Respuesta', 'Editar Documento', 'edit', 'editarDocumento', '10', current_timestamp(), '10');

-- Permiso para editar-documento: faltaba por completo (ninguna fila en rolesOperaciones
-- coincidía con la ruta real de actionEditarDocumento())
INSERT INTO rolesOperaciones (nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES ('version1%radicacion%transacciones%editar-documento','Editar documento de respuesta','Radicación estándar', 10, NOW(), 5);

-- Habilitar ambos permisos nuevos para el rol administrador (idRol = 1)
INSERT INTO `rolesTiposOperaciones` (`idRol`, `idRolOperacion`) VALUES (
    '1',
    (SELECT idRolOperacion FROM rolesOperaciones WHERE nombreRolOperacion = 'version1%radicacion%transacciones%proyeccion-documento' LIMIT 1)
);

INSERT INTO `rolesTiposOperaciones` (`idRol`, `idRolOperacion`) VALUES (
    '1',
    (SELECT idRolOperacion FROM rolesOperaciones WHERE nombreRolOperacion = 'version1%radicacion%transacciones%editar-documento' LIMIT 1)
);

-- Permiso para consultar los datos de un documento principal proyectado/editado
-- (RadicadosController::actionGetDocumentDatosById()). No existía ninguna fila en
-- rolesOperaciones que coincidiera con esta ruta, por lo que la acción quedaba
-- expuesta sin validación de permisos.
INSERT INTO rolesOperaciones (nombreRolOperacion, aliasRolOperacion, moduloRolOperacion, estadoRolOperacion, creacionRolOperacion, idRolModuloOperacion)
VALUES ('version1%radicacion%radicados%get-document-datos-by-id','Consultar datos de documento principal','Radicación estándar', 10, NOW(), 5);

INSERT INTO `rolesTiposOperaciones` (`idRol`, `idRolOperacion`) VALUES (
    '1',
    (SELECT idRolOperacion FROM rolesOperaciones WHERE nombreRolOperacion = 'version1%radicacion%radicados%get-document-datos-by-id' LIMIT 1)
);

-- Asociar la transacción de proyección con el tipo de radicado de salida (idCgTipoRadicado = 1)
INSERT INTO cgTiposRadicadosTransacciones (
    idCgTiposRadicadosTransacciones,
    idCgTransaccionRadicado,
    idCgTipoRadicado,
    orderCgTipoRadicado
) VALUES (
    NULL,
    (SELECT idCgTransaccionRadicado FROM cgTransaccionesRadicados WHERE actionCgTransaccionRadicado = 'proyeccionDocumento' LIMIT 1),
    1,
    33
);


-- Respuesta rápida
-- actionQuickResponse() vive en RadicadosController, no en TransaccionesController
INSERT INTO `cgTransaccionesRadicados` (`idCgTransaccionRadicado`, `rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `creacionCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`) VALUES
(null, 'version1%radicacion%radicados%quick-response', 'Respuesta rapida', 'Respuesta rapida', 'badge', 'quickResponse', 10, '2026-03-26 01:00:00', 10);

INSERT INTO `rolesOperaciones` (`idRolOperacion`, `nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `creacionRolOperacion`, `idRolModuloOperacion`) VALUES
(null, 'version1%radicacion%radicados%quick-response', 'Respuesta Rapida', 'Radicación estándar', 10, '2025-12-28 00:00:00', 5);

-- Habilitar la operación para el rol administrador.
INSERT INTO `rolesTiposOperaciones` (`idRol`, `idRolOperacion`) VALUES (
    '1',
    (SELECT idRolOperacion FROM rolesOperaciones WHERE nombreRolOperacion = 'version1%radicacion%radicados%quick-response' LIMIT 1)
);

INSERT INTO `cgTransaccionesRadicados` (`idCgTransaccionRadicado`, `rutaAccionCgTransaccionRadicado`, `descripcionCgTransaccionRadicado`, `titleCgTransaccionRadicado`, `iconCgTransaccionRadicado`, `actionCgTransaccionRadicado`, `estadoCgTransaccionRadicado`, `creacionCgTransaccionRadicado`, `mostrarBotonCgTransaccionRadicado`) VALUES
(null, 'version1%radicacion%transacciones%send-reply-mail', 'Rebote/fallo el envío', 'Rebote/fallo en envío de correo electrónico', 'attachment', 'rebote', 10, '2026-01-15 11:10:45', 10);


-- Asociar la transacción de respuesta rápida con el tipo de radicado de salida (idCgTipoRadicado = 1)
INSERT INTO cgTiposRadicadosTransacciones (
    idCgTiposRadicadosTransacciones,
    idCgTransaccionRadicado,
    idCgTipoRadicado,
    orderCgTipoRadicado
) VALUES (
    NULL,
    (SELECT idCgTransaccionRadicado FROM cgTransaccionesRadicados WHERE actionCgTransaccionRadicado = 'quickResponse' LIMIT 1),
    1,
    42
);

-- Insertar operación para procesar la actualización masiva de usuarios
INSERT INTO `rolesOperaciones` (
    `idRolOperacion`,
    `nombreRolOperacion`,
    `aliasRolOperacion`,
    `moduloRolOperacion`,
    `estadoRolOperacion`,
    `creacionRolOperacion`,
    `idRolModuloOperacion`
) VALUES (
    NULL,
    'version1%user%bulk-update',
    'Actualización masiva de usuarios',
    'Administrar usuarios',
    10,
    NOW(),
    1
);

-- Crear tabla userInactivacion para instalaciones existentes
CREATE TABLE IF NOT EXISTS `userInactivacion` (
  `idUserInactivacion` INT(11) NOT NULL AUTO_INCREMENT COMMENT 'Identificador único de la tabla',
  `idUser` INT(11) NOT NULL COMMENT 'Identificador del usuario (FK a tabla user)',
  `fechaInicial` DATE NULL DEFAULT NULL COMMENT 'Fecha inicial de inactivación',
  `fechaFinal` DATE NULL DEFAULT NULL COMMENT 'Fecha final de inactivación',
  `motivoInactivacion` TEXT NULL DEFAULT NULL COMMENT 'Motivo de la inactivación del usuario',
  `status` TINYINT(1) NOT NULL DEFAULT 10 COMMENT 'Estado del registro: 0=Inactivo, 10=Activo',
  `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Fecha de creación del registro',
  `updatedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Fecha de última actualización',
  PRIMARY KEY (`idUserInactivacion`),
  INDEX `idx-userInactivacion-idUser` (`idUser` ASC),
  INDEX `idx-userInactivacion-status` (`status` ASC),
  INDEX `idx-userInactivacion-fechaInicial` (`fechaInicial` ASC),
  INDEX `idx-userInactivacion-fechaFinal` (`fechaFinal` ASC),
  CONSTRAINT `fk-userInactivacion-user`
    FOREIGN KEY (`idUser`)
    REFERENCES `user` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci COMMENT='Historial de inactivaciones de usuarios';

-- Estructura de tabla `RadiDocumentosPrincipalesDatos`
CREATE TABLE `RadiDocumentosPrincipalesDatos` (
  `idRadiDocumentoPrincipalDato` int(11) NOT NULL ,
  `idRadiRadicado` int(11) NOT NULL,
  `idRadiDocumentoPrincipal` int(11) NOT NULL,
  `idUser` int(11) NOT NULL,
  `idCgPlantilla` int(11) DEFAULT NULL,
  `tipoDocumento` enum('proyeccion','respuesta','respuestaRapida') NOT NULL,
  `encabezado` text DEFAULT NULL,
  `remitentes` text DEFAULT NULL,
  `asunto` text DEFAULT NULL,
  `cuerpo` text DEFAULT NULL,
  `proyectoRevisoAprobo` text DEFAULT NULL,
  `destinatario` text DEFAULT NULL,
  `direccionDestinatario` text DEFAULT NULL,
  `paisDestinatario` varchar(100) DEFAULT NULL,
  `departamentoDestinatario` varchar(100) DEFAULT NULL,
  `municipioDestinatario` varchar(100) DEFAULT NULL,
  `emailDestinatario` varchar(255) DEFAULT NULL,
  `fechaRadicado` date DEFAULT NULL,
  `rutaArchivo` varchar(500) DEFAULT NULL,
  `nombreArchivo` varchar(255) DEFAULT NULL,
  `tamanoArchivo` varchar(50) DEFAULT NULL,
  `estadoDocumento` varchar(50) DEFAULT NULL,
  `fechaCreacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `piePagina` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
ALTER TABLE `RadiDocumentosPrincipalesDatos` ADD PRIMARY KEY (`idRadiDocumentoPrincipalDato`);
ALTER TABLE `RadiDocumentosPrincipalesDatos` MODIFY `idRadiDocumentoPrincipalDato` int(11) NOT NULL AUTO_INCREMENT;

-- Variables nuevas para el proceso proyección del doocumento
INSERT INTO `cgPlantillaVariables` (`idCgPlantillaVariable`, `nombreCgPlantillaVariable`, `descripcionCgPlantillaVariable`, `estadoCgPlantillaVariable`, `creacionCgPlantillaVariable`) VALUES
(null, '${cuerpoRadicado}', 'Cuerpo que se añade a los oficios', 10, '2026-05-03 11:50:51'),
(null, '${clasificacionDocumento}', 'Clasificación del documento proyectado', 10, '2026-05-03 17:45:34');
