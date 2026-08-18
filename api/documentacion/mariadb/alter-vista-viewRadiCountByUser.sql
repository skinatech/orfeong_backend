-- Script para actualziar vista viewRadiCountByUser, añadiendo condición para excluir radicados inactivos.
-- Este script no es necesario ejecutarlo si se ejecutó el estructura-2.0.sql actualizado con este mismo commit.

-- Se añade condición para excluir radicados inactivos
ALTER ALGORITHM = UNDEFINED DEFINER=`admin`@`%` SQL SECURITY DEFINER VIEW `viewRadiCountByUser` AS
 SELECT `U`.`id` AS `idUser`, `D`.`idGdTrdDependencia` AS `idGdTrdDependencia`, `D`.`nombreGdTrdDependencia` AS `nombreGdTrdDependencia`,
  `UD`.`idUserDetalles` AS `idUserDetalles`, `UD`.`nombreUserDetalles` AS `nombreUserDetalles`, `UD`.`apellidoUserDetalles` AS `apellidoUserDetalles`,
  count(`R`.`idRadiRadicado`) AS `countRadicados`,
  sum(case when `R`.`idCgTipoRadicado` = 1 then 1 else 0 end) AS `countSalida`,
  sum(case when `R`.`idCgTipoRadicado` = 2 then 1 else 0 end) AS `countEntrada`,
  sum(case when `R`.`idCgTipoRadicado` = 3 then 1 else 0 end) AS `countPqr`,
  sum(case when `R`.`idCgTipoRadicado` = 4 then 1 else 0 end) AS `countComunicacionInterna`,
  sum(case when `R`.`estadoRadiRadicado` not in (11,12) and `R`.`fechaVencimientoRadiRadicados` < curdate() then 1 else 0 end) AS `countVencidos`
 FROM ((((`radiRadicados` `R` join `radiResponsables` `S` on(`S`.`idRadiRadicado` = `R`.`idRadiRadicado`))
  join `gdTrdDependencias` `D` on(`D`.`idGdTrdDependencia` = `S`.`idDepeRadiResponsables`))
  join `user` `U` on(`U`.`id` = `S`.`idUsersRadiResponsables`))
  join `userDetalles` `UD` on(`UD`.`idUser` = `U`.`id`))
 WHERE `R`.`estadoRadiRadicado` <> 0
 GROUP BY `U`.`id`, `D`.`idGdTrdDependencia`, `D`.`nombreGdTrdDependencia`, `UD`.`idUserDetalles`, `UD`.`nombreUserDetalles`,
  `UD`.`apellidoUserDetalles` ORDER BY `D`.`idGdTrdDependencia` ASC, `UD`.`idUserDetalles` ASC ;