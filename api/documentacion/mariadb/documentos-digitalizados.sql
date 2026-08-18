INSERT INTO `rolesModulosoperaciones` (`idRolModuloOperacion`, `nombreRolModuloOperacion`, `classRolModuloOperacion`, `rutaRolModuloOperacion`, `ordenModuloOperacion`, `estadoRolModuloOperacion`, `creacionModuloOperaciones`) VALUES (13, 'Documentos Digitalizados', 'document_scanner', 'scannedDocuments', '12', '10', '2025-07-21 09:52:55');

INSERT INTO `rolesOperaciones` (`idRolOperacion`, `nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `creacionRolOperacion`, `idRolModuloOperacion`) VALUES (NULL, 'version1%gestionDocumental%documentos-digitalizados%index', 'Consulta documentos digitalizados', 'Documentos digitalizados', '10', '2025-07-21 09:31:40', '13');

INSERT INTO `cgEstados` (`id`, `componente`, `clave`, `texto`, `estado`) VALUES (NULL, 'documentoDigitalizadoArchivo', 'activo', 'Activo', '10'), (NULL, 'documentoDigitalizadoArchivo', 'inactivo', 'Inactivo', '0'), (NULL, 'documentoDigitalizadoArchivo', 'solicitudFtp', 'Solicitud de Ftp', '1'), (NULL, 'documentoDigitalizadoArchivo', 'validadoConErrores', 'Validado con errores', '4'), (NULL, 'documentoDigitalizadoArchivo', 'validadoSinErrores', 'Validado sin errores', '5'), (NULL, 'documentoDigitalizadoArchivo', 'ImportadoConErrores', 'Importado con errores', '6'), (NULL, 'documentoDigitalizadoArchivo', 'importadoSinErrores', 'Importado sin errores', '7'), (NULL, 'documentoDigitalizadoArchivo', 'documentoActualizado', 'Documento Actualizado', '11'), (NULL, 'documentoDigitalizadoArchivo', 'finalizar', 'Finalizado', '12');

INSERT INTO `rolesOperaciones` (`idRolOperacion`, `nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `creacionRolOperacion`, `idRolModuloOperacion`) VALUES (NULL, 'version1%gestionDocumental%consultas-fondo-acumulado%index', 'Consulta Fondo Acumulado', 'Documentos digitalizados', '10', '2025-07-21 09:31:40', '13');
--
-- Estructura de tabla para la tabla `documentosDigitalizados`
--

CREATE TABLE `documentosDigitalizados` (
  `idDocumentosDigitalizados` int(11) NOT NULL,
  `idArchivoPlano` int(11) NOT NULL,
  `idUser` int(11) NOT NULL,
  `numeroDocumentoCliente` int(12) NOT NULL,
  `nombreCliente` varchar(255) NOT NULL,
  `fechaInicial` datetime NOT NULL,
  `notas` varchar(500) NOT NULL,
  `serie` varchar(255) NOT NULL,
  `subserie` varchar(255) NOT NULL,
  `tipoDocumental` varchar(255) NOT NULL,
  `nombreGdExpediente` varchar(255) NOT NULL,
  `rutaArchivo` varchar(255) NOT NULL,
  `nombreArchivo` varchar(255) NOT NULL,
  `extensionArchivo` varchar(11) NOT NULL,
  `creacionDocumentoDigitalizado` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `documentosDigitalizados`
--
ALTER TABLE `documentosDigitalizados`
  ADD PRIMARY KEY (`idDocumentosDigitalizados`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `documentosDigitalizados`
--
ALTER TABLE `documentosDigitalizados`
  MODIFY `idDocumentosDigitalizados` int(11) NOT NULL AUTO_INCREMENT;



--
-- Estructura de tabla para la tabla `docsDigitalizadosArchivoPlano`
--

CREATE TABLE `docsDigitalizadosArchivoPlano` (
  `idArchivoPlano` int(11) NOT NULL,
  `nombreArchivoPlano` varchar(255) NOT NULL,
  `observacionArchivoPlano` varchar(500) NOT NULL,
  `rutaArchivoPlano` varchar(255) NOT NULL,
  `rutaArchivoErrores` varchar(255) NOT NULL,
  `nombreArchivoErrores` varchar(255) NOT NULL,
  `cantidadRegistros` int(11) NOT NULL,
  `fechaCarga` datetime NOT NULL DEFAULT current_timestamp(),
  `idUser` int(11) NOT NULL,
  `estado` int(11) NOT NULL DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `docsDigitalizadosArchivoPlano`
--
ALTER TABLE `docsDigitalizadosArchivoPlano`
ADD PRIMARY KEY (`idArchivoPlano`),
ADD KEY `idUser` (`idUser`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `docsDigitalizadosArchivoPlano`
--
ALTER TABLE `docsDigitalizadosArchivoPlano`
  MODIFY `idArchivoPlano` int(11) NOT NULL AUTO_INCREMENT;

  --
  -- Restricciones para tablas volcadas
  --

  --
  -- Filtros para la tabla `docsDigitalizadosArchivoPlano`
  --
  ALTER TABLE `docsDigitalizadosArchivoPlano`
    ADD CONSTRAINT `idUser` FOREIGN KEY (`idUser`) REFERENCES `user` (`id`);


    --
-- Estructura de tabla para la tabla `solicitudftp`
--

CREATE TABLE `solicitudFtp` (
  `idSolicitudFtp` int(11) NOT NULL,
  `usuarioFtp` varchar(255) NOT NULL,
  `claveUsuarioFtp` varchar(255) NOT NULL,
  `estadoSolicitudFtp` int(11) NOT NULL,
  `procesoSolicitado` int(11) NOT NULL,
  `rutaArchivo` varchar(255) NOT NULL,
  `creacionSolicitudFTp` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `solicitudftp`
--
ALTER TABLE `solicitudFtp`
  ADD PRIMARY KEY (`idSolicitudFtp`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `solicitudftp`
--
ALTER TABLE `solicitudFtp`
  MODIFY `idSolicitudFtp` int(11) NOT NULL AUTO_INCREMENT;


INSERT INTO `ng_configs` (`id`, `module`, `name`, `value`) VALUES (NULL, 'configuracion', 'ftpUser', 'orfeoftp')