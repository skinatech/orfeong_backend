--
-- Se agrega parametro para  dias de cierre automatico de expedientes y notificación
--
INSERT INTO `ng_configs`(`module`, `name`, `value`) VALUES 
('configuracion', 'flgCustomDocument', 'true');


--
-- Se agrega estado
--
INSERT INTO `cgestados`(`componente`, `clave`, `texto`, `estado`) VALUES 
('statusDocumentoPrincipalPqrs', 'DocumentoPrincipalPqrs', 'Documento Principal PQRS', 1);

INSERT INTO `cgestados`(`componente`, `clave`, `texto`, `estado`) VALUES 
('statusDocumentoPrincipalPqrs', 'DocumentoPrincipalPqrsFirmado', 'Documento Principal PQRS Firmado', 2);


--
-- Estructura de tabla para la tabla `gdFirmasMultiplesAnexos`
--
CREATE TABLE IF NOT EXISTS `gdFirmasMultiplesAnexos` (
  `idGdFirmaMultipleAnexos` int(11) NOT NULL,
  `idRadiDocumento` int(11) NOT NULL COMMENT 'Id del documento a firmar',
  `firmaGdFirmaMultipleAnexos` varchar(80) NOT NULL COMMENT 'Identificador {firma#}',
  `userGdFirmaMultipleAnexos` int(11) DEFAULT NULL COMMENT 'Usuario firmante',
  `estadoGdFirmaMultipleAnexos` int(11) NOT NULL DEFAULT 10 COMMENT 'Estado',
  `creacionGdFirmaMultipleAnexos` datetime NOT NULL DEFAULT current_timestamp() COMMENT 'Creación '
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

--
-- Indices de la tabla `gdFirmasMultiplesAnexos`
--
ALTER TABLE `gdFirmasMultiplesAnexos`
  ADD PRIMARY KEY (`idGdFirmaMultipleAnexos`),
  ADD KEY `idRadiDocumento` (`idRadiDocumento`);

--
-- AUTO_INCREMENT de la tabla `gdFirmasMultiplesAnexos`
--
ALTER TABLE `gdFirmasMultiplesAnexos`
  MODIFY `idGdFirmaMultipleAnexos` int(11) NOT NULL AUTO_INCREMENT;