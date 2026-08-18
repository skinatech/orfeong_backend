--
-- Modificación de tabla para agregar fechaCierreGdExpediente en gdexpedientes
--
ALTER TABLE `gdExpedientes` ADD `fechaCierreGdExpediente` varchar(10) DEFAULT NULL COMMENT 'Fecha de cierre' AFTER `fechaProcesoGdExpediente`;

--
-- Se agrega parametro para  dias de cierre automatico de expedientes y notificación
--
INSERT INTO `ng_configs`(`module`, `name`, `value`) VALUES 
('configuracion', 'deadlineCloseExpedients', '3');
