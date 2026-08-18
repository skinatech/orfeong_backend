<style>
  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
  }
  th, td {
    border: 1px solid #000;
    padding: 5px;
    text-align: left;
  }
  h2 {
    text-align: center;
  }
</style>

<h2></h2>
<table>
  <tr>
    <td rowspan="3" style="width: 15%;"><img width="130px" src='<?= Yii::getAlias('@api/web/img/logoEntidad.png') ?>' /></td>
    <td style="text-align: center;">
      <strong><?= $dataCliente['nombreCliente'] ?? '' ?><strong><br>
      <strong><?= $dataCliente['nitCliente'] ?? '' ?></strong>
    </td>
  </tr>
  <tr>
    <td style="text-align: center;">
      <strong>NOMBRE DEL FORMATO<strong><br>
      <strong>REGISTRO DE COMUNICACIONES ENVIADAS</strong>
    </td>
  </tr>
  <tr>
    <td style="text-align: center;">
      <strong>PROCESO DE GESTIÓN DOCUMENTAL<strong>
    </td>
  </tr>
</table>

<table>
  <thead>
    <tr>
      <th rowspan="2" style="text-align: center;">Fecha Radicado</th>
      <th rowspan="2" style="text-align: center;">No. Radicado</th>
      <th colspan="2" style="text-align: center;">Remitente</th>
      <th colspan="2" style="text-align: center;">Destinatario</th>
      <th rowspan="2" style="text-align: center;">Asunto</th>
      <th rowspan="2" style="text-align: center;">Fecha/Hora Entrega</th>
      <th rowspan="2" style="text-align: center;">Firma Recibido</th>
    </tr>
    <tr>
        <th style="text-align: center;">Persona</th>
        <th style="text-align: center;">Dirección</th>
        <th style="text-align: center;">Persona</th>
        <th style="text-align: center;">Dirección</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($dataList as $registro): ?>
      <tr>
        <td><?= $registro['fecha_radicado'] ?></td>
        <td><?= $registro['numero_radicado'] ?></td>
        <td><?= $registro['remitente_persona'] ?></td>
        <td><?= $registro['remitente_direccion'] ?></td>
        <td><?= $registro['destinatario_persona'] ?></td>
        <td><?= $registro['destinatario_direccion'] ?></td>
        <td><?= $registro['asunto'] ?></td>
        <td width="11%"></td>
        <td width="11%"></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<br><br>
<table>
    <tr>
        <td><strong>FECHA DE ENTREGA:</strong></td>
        <td><strong><?= $info_entrega['fecha_entrega'] ?></strong></td>
        <td><strong>USUARIO QUE ENTREGA:</strong></td>
        <td><strong><?= $info_entrega['usuario_entrega'] ?></strong></td>
        <td><strong>DEPENDENCIA</strong></td>
        <td><strong><?= $info_entrega['dependencia_entrega'] ?></strong></td>
    </tr>
    <tr>
      <td colspan="6"><strong>Observaciones:</strong><br>&nbsp;<br>&nbsp;<br></td>
    </tr>
</table>

