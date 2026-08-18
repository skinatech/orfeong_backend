<?php
/**
 * Vista PDF para evidencia visual de correo enviado
 */

$configNombreCliente = $pdf_data['configNombreCliente'] ?? 'Orfeo NG';

$estadoEnvio   = $pdf_data['estadoEnvio'] ?? 'EXITOSO';
$numeroRadicado = $pdf_data['numeroRadicado'] ?? '';
$fechaEnvio    = $pdf_data['fechaEnvio'] ?? '';
$usuarioEnvia  = $pdf_data['usuarioEnvia'] ?? '';
$dependencia   = $pdf_data['dependencia'] ?? '';
$remitente     = $pdf_data['remitente'] ?? '';
$destinatarios = $pdf_data['destinatarios'] ?? '';
$cc            = $pdf_data['cc'] ?? '';
$cco           = $pdf_data['cco'] ?? '';
$asunto        = $pdf_data['asunto'] ?? '';
$mensajeHtml   = $pdf_data['mensajeHtml'] ?? '';
$documentos    = $pdf_data['documentos'] ?? [];

$colorEstadoBg = '#e8f5e9';
$colorEstadoBorder = '#81c784';
$colorEstadoText = '#1b5e20';
?>

<div style="width: 100%; font-family: Arial, Helvetica, sans-serif; color: #222; font-size: 11px;">

    <!-- Encabezado -->
    <table style="width:100%; border-collapse: collapse; margin-bottom: 18px;">
        <tr>
            <td style="width: 35%; vertical-align: middle; text-align: left;">
                <img src="<?= Yii::getAlias('@api/web/img/logoEncabezado.png') ?>" style="width: 160px;">
            </td>
            <td style="width: 65%; vertical-align: middle; text-align: right;">
                <div style="font-size: 18px; font-weight: bold; color: #2c3e50; margin-bottom: 6px;">
                    EVIDENCIA DE ENVÍO DE CORREO ELECTRÓNICO
                </div>
                <div style="font-size: 10px; color: #666;">
                    Generado automáticamente por Orfeo NG
                </div>
            </td>
        </tr>
    </table>

    <!-- Estado -->
    <!-- <div style="
        width: 100%;
        padding: 10px 14px;
        margin-bottom: 18px;
        background-color: <?= $colorEstadoBg ?>;
        border: 1px solid <?= $colorEstadoBorder ?>;
        border-radius: 6px;
        color: <?= $colorEstadoText ?>;
        font-weight: bold;
        text-align: center;
    ">
        Estado del envío: <?= $estadoEnvio ?>
    </div> -->

    <!-- Datos del radicado -->
    <div style="
        border: 1px solid #d9dee3;
        border-radius: 6px;
        margin-bottom: 16px;
        overflow: hidden;
    ">
        <div style="
            background: #f4f6f8;
            border-bottom: 1px solid #d9dee3;
            padding: 10px 12px;
            font-size: 12px;
            font-weight: bold;
            color: #34495e;
        ">
            Información del radicado
        </div>

        <table style="width:100%; border-collapse: collapse;">
            <tr>
                <td style="width:30%; padding:8px 12px; background:#fafbfc; border-bottom:1px solid #eef1f4; font-weight:bold;">Número de radicado</td>
                <td style="padding:8px 12px; border-bottom:1px solid #eef1f4;"><?= $numeroRadicado ?></td>
            </tr>
            <tr>
                <td style="padding:8px 12px; background:#fafbfc; border-bottom:1px solid #eef1f4; font-weight:bold;">Fecha de envío</td>
                <td style="padding:8px 12px; border-bottom:1px solid #eef1f4;"><?= $fechaEnvio ?></td>
            </tr>
            <tr>
                <td style="padding:8px 12px; background:#fafbfc; border-bottom:1px solid #eef1f4; font-weight:bold;">Usuario que envía</td>
                <td style="padding:8px 12px; border-bottom:1px solid #eef1f4;"><?= $usuarioEnvia ?></td>
            </tr>
            <tr>
                <td style="padding:8px 12px; background:#fafbfc; font-weight:bold;">Dependencia</td>
                <td style="padding:8px 12px;"><?= $dependencia ?></td>
            </tr>
        </table>
    </div>

    <!-- Tarjeta correo -->
    <div style="
        border: 1px solid #cfd8dc;
        border-radius: 8px;
        overflow: hidden;
        margin-bottom: 18px;
    ">
        <div style="
            background: #ffffff;
            border-bottom: 1px solid #e5eaee;
            padding: 12px 14px;
        ">
            <div style="font-size: 15px; font-weight: bold; color: #202124; margin-bottom: 8px;">
                <?= $asunto ?>
            </div>

            <table style="width:100%; border-collapse: collapse; font-size: 10.5px; color: #444;">
                <tr>
                    <td style="width: 12%; padding: 3px 0; font-weight: bold; color: #5f6368;">De:</td>
                    <td style="padding: 3px 0;"><?= $remitente ?></td>
                </tr>
                <tr>
                    <td style="padding: 3px 0; font-weight: bold; color: #5f6368;">Para:</td>
                    <td style="padding: 3px 0;"><?= $destinatarios ?></td>
                </tr>

                <?php if (!empty($cc)) { ?>
                <tr>
                    <td style="padding: 3px 0; font-weight: bold; color: #5f6368;">CC:</td>
                    <td style="padding: 3px 0;"><?= $cc ?></td>
                </tr>
                <?php } ?>

                <?php if (!empty($cco)) { ?>
                <tr>
                    <td style="padding: 3px 0; font-weight: bold; color: #5f6368;">CCO:</td>
                    <td style="padding: 3px 0;"><?= $cco ?></td>
                </tr>
                <?php } ?>

                <tr>
                    <td style="padding: 3px 0; font-weight: bold; color: #5f6368;">Fecha:</td>
                    <td style="padding: 3px 0;"><?= $fechaEnvio ?></td>
                </tr>
            </table>
        </div>

        <!-- cuerpo -->
        <div style="
            background: #fcfcfd;
            padding: 18px 16px;
            min-height: 220px;
            border-top: 1px solid #f0f2f4;
            line-height: 1.6;
            font-size: 11px;
            color: #222;
        ">
            <?= !empty($mensajeHtml) ? $mensajeHtml : '<em>Sin contenido</em>' ?>
        </div>
    </div>

    <!-- Adjuntos -->
    <div style="
        border: 1px solid #d9dee3;
        border-radius: 6px;
        overflow: hidden;
        margin-bottom: 18px;
    ">
        <div style="
            background: #f4f6f8;
            border-bottom: 1px solid #d9dee3;
            padding: 10px 12px;
            font-size: 12px;
            font-weight: bold;
            color: #34495e;
        ">
            Documentos adjuntos
        </div>

        <?php if (!empty($documentos)) { ?>
            <table style="width:100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="width:10%; text-align:left; padding:8px 12px; border-bottom:1px solid #e5eaee; background:#fbfcfd;">No.</th>
                        <th style="text-align:left; padding:8px 12px; border-bottom:1px solid #e5eaee; background:#fbfcfd;">Nombre del documento</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($documentos as $i => $documento) { ?>
                    <tr>
                        <td style="padding:8px 12px; border-bottom:1px solid #eef1f4;"><?= $i + 1 ?></td>
                        <td style="padding:8px 12px; border-bottom:1px solid #eef1f4;"><?= $documento ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } else { ?>
            <div style="padding:12px; color:#666; background:#fff;">
                No se adjuntaron documentos.
            </div>
        <?php } ?>
    </div>

    <!-- Nota -->
    <div style="
        border: 1px solid #d6e4f0;
        background: #f4f9ff;
        border-radius: 6px;
        padding: 12px 14px;
        font-size: 10px;
        color: #546e7a;
    ">
        <div style="font-weight: bold; margin-bottom: 4px;">Trazabilidad del sistema</div>
        <div>
            Este documento constituye evidencia oficial del envío de correo electrónico generado automáticamente por Orfeo NG.
            El soporte queda asociado a la trazabilidad del radicado y al log de auditoría correspondiente.
        </div>
    </div>
</div>