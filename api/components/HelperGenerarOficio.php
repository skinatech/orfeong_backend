<?php

/**
 * Que es este módulo o Archivo
 *
 * Descripcion Larga
 *
 * @category     Gestion Documental
 * @package      Orfeo NG 
 * @subpackage   XXXX 
 * @author       Skina Technologies SAS (http://www.skinatech.com)
 * @license      Mixta <https://orfeolibre.org/inicio/licencia-de-orfeo-ng/>
 * @license      ./LICENSE.txt
 * @link         http://www.orfeolibre.org
 * @since        Archivo disponible desde la version 1.0.0
 *
 * @copyright    2023 Skina Technologies SAS
 */

namespace api\components;

use Yii;

use api\models\CgPlantillas;
use api\models\CgRegionales;
use api\models\CgTransaccionesRadicados;
use api\models\Clientes;
use api\models\GdExpedientesInclusion;
use api\models\GdTrdDependencias;
use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\RadiDocumentos;
use api\models\RadiDocumentosPrincipales;
use api\models\RadiEnvios;
use api\models\RadiInformadoCliente;
use api\models\RadiInformados;
use api\models\RadiLogRadicados;
use api\models\RadiRadicados;
use api\models\RadiRadicadosAsociados;
use api\models\RadiRadicadosDetalle;
use api\models\RadiRemitentes;
use api\models\RadiResponsables;
use api\models\User;
use api\models\UserDetalles;

use yii\web\NotFoundHttpException;

use Picqer\Barcode\BarcodeGeneratorPNG;
use api\models\CgEstados;

use api\models\RadiDocumentosPrincipalesDatos;

/**
 * Clase de utilidad para la generación de documentos oficiales (oficios o respuestas) a partir de plantillas de Word.
 * 
 * Esta clase permite procesar plantillas de documentos en formato .docx, reemplazar variables dinámicas
 * según los datos del radicado y generar un archivo PDF final. Los documentos se almacenan en rutas
 * configuradas y se registran en la base de datos como documentos principales asociados al radicado.
 * 
 * Soporta múltiples variables contextuales como remitentes, fechas, resoluciones, expedientes, etc.,
 * y se integra con herramientas como LibreOffice o `unoconvert` para conversión a PDF.
 * 
 * @author Raul Casas
 * @package app\helpers
 */
class HelperGenerarOficio
{   
    /**
     * Genera un documento principal (oficio) a partir de una plantilla asociada a un radicado.
     * 
     * Este método:
     * - Obtiene la plantilla asociada al detalle del radicado.
     * - Copia la plantilla a una ubicación temporal.
     * - Reemplaza el contenido HTML del cuerpo del radicado y otras variables del documento.
     * - Convierte el documento a PDF usando LibreOffice o unoconvert.
     * - Guarda el PDF en una ruta estructurada por año y dependencia.
     * - Registra el documento en la tabla `RadiDocumentosPrincipales`.
     * 
     * @param RadiRadicados           $modelRadicado                Modelo del radicado principal.
     * @param RadiRadicadosDetalle    $modelRadiRadicadosDetalle   Detalle del radicado que contiene la plantilla y el cuerpo.
     * @return bool|array Devuelve `true` si el documento se guardó correctamente, o un array con errores si falla.
     * @throws \yii\web\NotFoundHttpException Si la plantilla no existe o no se encuentra el archivo físico.
     */
    public static function generarDocumentoPrincipal($modelRadicado, $modelRadiRadicadosDetalle)
    {
        $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $errores = [];

        $modelPlantilla = self::getPlantilla($modelRadiRadicadosDetalle->idCgPlantilla);

        if (!is_file($modelPlantilla->rutaCgPlantilla)) {
            $errores[] = 'No se Encontro el archivo en ' . $modelPlantilla->rutaCgPlantilla;
            return $errores;
        }

        $nombreArchivo = 'OFICIO-' . $modelRadicado->numeroRadiRadicado;
        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $rutaCompletaTemporalMa =  $rutaTemporal . $nombreArchivo . '_ma.' . $modelPlantilla->extencionCgPlantilla;
        $rutaCompletaTemporal =  $rutaTemporal . $nombreArchivo . '.' . $modelPlantilla->extencionCgPlantilla;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;

        copy($modelPlantilla->rutaCgPlantilla, $rutaCompletaTemporalMa);
        
        if (!is_file($rutaCompletaTemporalMa)) {
            $errores[] = 'No se realizo la copia del archivo ' . $$rutaCompletaTemporalMa;
            return $errores;
        }

        $templateProcessor = new HelperTemplateProcessor($rutaCompletaTemporalMa);
        switch ($modelRadicado->clasificacionRadiRadicado) {
            case 0:
                $clasificacion = 'INFORMACIÓN PÚBLICA (SIN CLASIFICACIÓN)';
                break;
            case 2:
                $clasificacion = 'INFORMACIÓN CLASIFICADA';
                break;
            case 1:
                $clasificacion = 'INFORMACIÓN RESERVADA';
                break;
            default:
                $clasificacion = 'INFORMACIÓN PÚBLICA (SIN CLASIFICACIÓN)';
        }

        $templateProcessor->setValue(
            'clasificacionDocumento',
            $clasificacion
        );

        $templateProcessor->setHtmlValue('cuerpoRadicado', $modelRadiRadicadosDetalle->cuerpoRadicado);

        $variables = $templateProcessor->getVariables();
        $structure_word = [];

        foreach ($variables as $variable) {
            $structure_word[trim($variable)] = '';
        }

        $structure_word = self::matchTemplateOficio($structure_word, $modelRadicado->idRadiRadicado, $templateProcessor);
        $templateProcessor->saveAs($rutaCompletaTemporal);
        
        $rutaPdfCombinacion = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia
            . "/";
        
        $command = 'which unoconvert';
        $output = null;
        $return_var = null;
        exec($command, $output, $return_var);
        if ($return_var === 0) {
             exec("unoconvert --convert-to pdf {$rutaCompletaTemporal} {$rutaPdfTemporal}");
        } else {
            error_log(exec('soffice --headless --convert-to pdf  ' . $rutaCompletaTemporal . '  --outdir ' . $rutaTemporal ));
        }     
        
        $filesize = '0 KB';

        if (file_exists($rutaPdfTemporal)) {
            $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';
            copy($rutaPdfTemporal, $rutaPdfCombinacion . $filePdf);
        }

        $radiDocumentosPrincipal = RadiDocumentosPrincipales::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado, 'nombreRadiDocumentoPrincipal' => $nombreArchivo]);
        if ($radiDocumentosPrincipal) {
            return $radiDocumentosPrincipal;
        }else{
            $modelRadiDocumentosPrincipales = new RadiDocumentosPrincipales();
            $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
            $modelRadiDocumentosPrincipales->idUser = Yii::$app->user->identity->id;
            $modelRadiDocumentosPrincipales->nombreRadiDocumentoPrincipal = $nombreArchivo;
            $modelRadiDocumentosPrincipales->rutaRadiDocumentoPrincipal = $rutaPdfCombinacion . $filePdf;
            $modelRadiDocumentosPrincipales->extensionRadiDocumentoPrincipal = 'pdf';
            $modelRadiDocumentosPrincipales->imagenPrincipalRadiDocumento = 0;
            $modelRadiDocumentosPrincipales->estadoRadiDocumentoPrincipal = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Combinado');
            $modelRadiDocumentosPrincipales->tamanoRadiDocumentoPrincipal = $filesize;
            $modelRadiDocumentosPrincipales->publicoPagina = 0;

            if (!$modelRadiDocumentosPrincipales->save()) {
                error_log(json_encode($modelRadiDocumentosPrincipales->getErrors()));
            }

            return $modelRadiDocumentosPrincipales->save();
        }
       
    }

    /**
     * Genera una respuesta oficial a un radicado utilizando una plantilla personalizada y un cuerpo HTML.
     * 
     * Este método es similar a `generarDocumentoPrincipal`, pero recibe directamente el cuerpo HTML
     * y el ID de la plantilla en lugar de depender del modelo de detalle.
     * 
     * Retorna un array estructurado indicando éxito o fallo, incluyendo nombre del archivo en caso de éxito.
     * 
     * @param RadiRadicados $modelRadicado    Modelo del radicado al que se responde.
     * @param int           $idCgPlantilla    ID de la plantilla de Word a usar.
     * @param string        $cuerpoHtml       Contenido HTML del cuerpo del oficio de respuesta.
     * 
     * @return array Arreglo con las siguientes claves:
     *               - 'status' (bool): Indica si la operación fue exitosa.
     *               - 'nombreArchivo' (string, opcional): Nombre del archivo PDF generado.
     *               - 'errores' (array, opcional): Errores de validación si el modelo no se guarda.
     * 
     * @throws \yii\web\NotFoundHttpException Si la plantilla no existe o el archivo no se encuentra.
     */
    public static function generarRespuesta($modelRadicado, $idCgPlantilla, $cuerpoHtml, $nuevoDestinatario, $asunto = null)
    {

        $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $errores = [];

        $modelPlantilla = self::getPlantilla($idCgPlantilla);

        if (!is_file($modelPlantilla->rutaCgPlantilla)) {
            throw new NotFoundHttpException('No se encontro la plantilla ' . $modelPlantilla->rutaCgPlantilla);
            $errores[] = 'No se Encontro el archivo en ' . $modelPlantilla->rutaCgPlantilla;
            return $errores;
        }

        $nombreArchivo = 'RESPUESTA_OFICIO-' . $modelRadicado->numeroRadiRadicado;
        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $rutaCompletaTemporal =  $rutaTemporal . $nombreArchivo . '.' . $modelPlantilla->extencionCgPlantilla;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;


        copy($modelPlantilla->rutaCgPlantilla, $rutaCompletaTemporal);

        if (!is_file($rutaCompletaTemporal)) {
            $errores[] = 'No se realizo la copia del archivo ' . $rutaCompletaTemporal;
            return $errores;
        }

        $templateProcessor = new HelperTemplateProcessor($rutaCompletaTemporal);
        $templateProcessor->setHtmlValue('cuerpoRadicado', $cuerpoHtml);
        switch ($modelRadicado->clasificacionRadiRadicado) {
            case 0:
                $clasificacion = 'INFORMACIÓN PÚBLICA (SIN CLASIFICACIÓN)';
                break;
            case 2:
                $clasificacion = 'INFORMACIÓN CLASIFICADA';
                break;
            case 1:
                $clasificacion = 'INFORMACIÓN RESERVADA';
                break;
            default:
                $clasificacion = 'INFORMACIÓN PÚBLICA (SIN CLASIFICACIÓN)';
        }

        $templateProcessor->setValue(
            'clasificacionDocumento',
            strtoupper($clasificacion)
        );

        $variables = $templateProcessor->getVariables();

        $structure_word = [];

        foreach ($variables as $variable) {
            $structure_word[trim($variable)] = '';
        }

        $structure_word = self::matchTemplateOficio($structure_word, $modelRadicado->idRadiRadicado, $templateProcessor, $nuevoDestinatario);

        $templateProcessor->saveAs($rutaCompletaTemporal);

        $rutaPdfCombinacion = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia
            . "/";

        $command = 'which unoconvert';
        $output = null;
        $return_var = null;
        exec($command, $output, $return_var);
        if ($return_var === 0) {
             exec("unoconvert --convert-to pdf {$rutaCompletaTemporal} {$rutaPdfTemporal}");
        } else {
            // exec('soffice --headless --convert-to pdf  ' . $rutaCompletaTemporal . '  --outdir ' . $rutaTemporal );
            //$sofficePath = '"C:\\Program Files\\LibreOffice\\program\\soffice.exe"';
            //exec($sofficePath . ' --headless --convert-to pdf --outdir ' . $rutaTemporal . ' ' . $rutaCompletaTemporal);
        }  
        
        $filesize = '0 KB';

        if (file_exists($rutaPdfTemporal)) {
            $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';
            copy($rutaPdfTemporal, $rutaPdfCombinacion . $filePdf);
        }

        $modelRadiDocumentosPrincipales = new RadiDocumentosPrincipales();
        $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
        $modelRadiDocumentosPrincipales->idUser = Yii::$app->user->identity->id;
        $modelRadiDocumentosPrincipales->nombreRadiDocumentoPrincipal = $nombreArchivo;
        $modelRadiDocumentosPrincipales->rutaRadiDocumentoPrincipal = $rutaPdfCombinacion . $filePdf;
        $modelRadiDocumentosPrincipales->extensionRadiDocumentoPrincipal = 'pdf';
        $modelRadiDocumentosPrincipales->imagenPrincipalRadiDocumento = 0;
        $modelRadiDocumentosPrincipales->estadoRadiDocumentoPrincipal = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Cargado');
        $modelRadiDocumentosPrincipales->tamanoRadiDocumentoPrincipal = $filesize;
        $modelRadiDocumentosPrincipales->publicoPagina = 0;

        if (!$modelRadiDocumentosPrincipales->save()) {
            error_log(json_encode($modelRadiDocumentosPrincipales->getErrors()));
        }
        if($modelRadiDocumentosPrincipales->save()){
            return [
                'status' => true,
                'nombreArchivo' => $nombreArchivo,
                'idRadiDocumentoPrincipal' => $modelRadiDocumentosPrincipales->idradiDocumentoPrincipal,
                'rutaArchivo' => $modelRadiDocumentosPrincipales->rutaRadiDocumentoPrincipal,
                'tamanoArchivo' => $modelRadiDocumentosPrincipales->tamanoRadiDocumentoPrincipal,
            ];
        }else{
            return [
                'status' => false,
                'errores' => $modelRadiDocumentosPrincipales->getErrors()
            ];
        }
        
    }

    /**
     * Procesa y reemplaza las variables presentes en una plantilla de Word con datos reales del radicado.
     * 
     * Recibe un array inicial de variables (extraídas del documento) y, para cada una, busca su valor
     * en la base de datos o en el contexto actual del usuario y el radicado. Soporta más de 50 variables,
     * incluyendo fechas formateadas, nombres, cargos, remitentes, dependencias, expedientes, etc.
     * 
     * También gestiona casos especiales como códigos de barras (generados dinámicamente) y formateo de nombres.
     * 
     * @param array           $structure_word  Array asociativo con las variables del documento (clave vacía).
     * @param int             $idRadiRadicado  ID del radicado para el cual se procesa la plantilla.
     * @param TemplateProcessorInterface $templateProcessor Instancia del procesador de plantilla (ej. HelperTemplateProcessor).
     * 
     * @return array El mismo array `$structure_word` actualizado con los valores reales asignados a cada variable.
     * 
     * @see HelperTemplateProcessor
     * @see BarcodeGeneratorPNG
     */
    public static function matchTemplateOficio($structure_word, $idRadiRadicado, $templateProcessor, $nuevoDestinatario = null)
    {

        $radiRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();
        $radiResponsable = RadiResponsables::findOne(['idRadiRadicado' => $radiRadicado->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
        # Se realiza la consulta para obtener todos los remitentes que tiene un radicado.
        $modelRemitente = RadiRemitentes::findAll(['idRadiRadicado' => $radiRadicado->idRadiRadicado]);
        // detalle radicado
        $modelRadiRadicadosDetalle = RadiRadicadosDetalle::findOne(['idRadiRadicado' => $radiRadicado->idRadiRadicado]);

        $HelperConsecutivo = new HelperConsecutivo();


        foreach ($structure_word as $key => $value) {

            switch ($key) {
                case 'numeroRadicado':
                    /** Validar si se generó un nuevo radicado en el proceso */
                    $structure_word[$key] = $HelperConsecutivo->numeroRadicadoXTipoRadicadoConsultando($radiRadicado->numeroRadiRadicado);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;
                case 'consecutivo':
                    $structure_word[$key] = $HelperConsecutivo->extraerConsecutivo($radiRadicado->numeroRadiRadicado);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;
                case 'fechaRadicacion':
                    $fechaFormatoDB =  date("d-m-Y", strtotime($radiRadicado->creacionRadiRadicado));

                    # formato fecha
                    $dia = Yii::t('app', 'days')[date('w', strtotime($fechaFormatoDB))];
                    $mes = Yii::t('app', 'months')[date('n', strtotime($fechaFormatoDB))];

                    $explode = explode("-", $fechaFormatoDB);
                    $explodedia = explode(' ', $explode[0]);
                    if ($explodedia) {
                        $fechaRadExp = $explodedia[0];
                        $horaRadExp = isset($explodedia[1]) ? $explodedia[1] : '';
                    } else {
                        $fechaRadExp = '';
                        $horaRadExp = '';
                    }
                    $structure_word[$key] = $fechaRadExp . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2] . ' ' . $horaRadExp;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroresolucion':
                    if ($radiRadicado->radiRadicadosResoluciones) {
                        $structure_word[$key] = $radiRadicado->radiRadicadosResoluciones->numeroRadiRadicadoResolucion;
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'fecharesolucion':
                    if ($radiRadicado->radiRadicadosResoluciones) {
                        $structure_word[$key] = $radiRadicado->radiRadicadosResoluciones->fechaRadiRadicadoResolucion;
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'valorresolucion':
                    if ($radiRadicado->radiRadicadosResoluciones) {
                        $structure_word[$key] = $radiRadicado->radiRadicadosResoluciones->valorRadiRadicadoResolucion;
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'departamentoMunicipio':
                    if (!empty($nuevoDestinatario) && !empty($nuevoDestinatario['municipio']) && !empty($nuevoDestinatario['departamento'])) { 
                        $structure_word[$key] = $nuevoDestinatario['municipio'] . ' - ' . $nuevoDestinatario['departamento']; 
                        $templateProcessor->setValue($key, $structure_word[$key]); 
                    }
                    else{
                        $dataGeografico = [];
                        foreach ($modelRemitente as $dataRemitente) {

                            if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {

                                $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                                # Departamento
                                $nivelGeografico2 = NivelGeografico2::findOne(['nivelGeografico2' => $clientes->idNivelGeografico2]);

                                # Municipio
                                $nivelGeografico3 = NivelGeografico3::findOne(['nivelGeografico3' => $clientes->idNivelGeografico3]);

                                # Array del departamento con el municipio del cliente
                                $dataGeografico[] = $nivelGeografico3->nomNivelGeografico3 . ' - ' . $nivelGeografico2->nomNivelGeografico2;
                            } else {

                                # Se obtiene la información del usuario o funcionario
                                $modelUser = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                                $idMunicipio = $modelUser->gdTrdDependencia->cgRegional->idNivelGeografico3;

                                # Municipio
                                $nivelGeografico3 = NivelGeografico3::findOne(['nivelGeografico3' => $idMunicipio]);

                                # Departamento
                                $nivelGeografico2 = NivelGeografico2::findOne(['nivelGeografico2' => $nivelGeografico3->idNivelGeografico2]);

                                # Array del departamento con el municipio del funcionario
                                $dataGeografico[] = $nivelGeografico3->nomNivelGeografico3 . ' - ' . $nivelGeografico2->nomNivelGeografico2;
                            }
                        }

                        $structure_word[$key] = implode(", ", $dataGeografico);
                        $templateProcessor->setValue($key, $structure_word[$key]);    
                    }
                    break;

                case 'remitente':
                    if (!empty($nuevoDestinatario) && !empty($nuevoDestinatario['nombre'])) { 
                        $structure_word[$key] = ucfirst($nuevoDestinatario['nombre']);
                        $templateProcessor->setValue($key, $structure_word[$key]); 
                    }
                    else {
                        $nombreRemitente = [];
                        foreach ($modelRemitente as $dataRemitente) {

                            if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                                $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                                // formatea nombre del remitente
                                $nombreRemitente[] = self::formatName($clientes->getFullName());
                                // $nombreRemitente[] = $clientes->getFullName();

                            } else {
                                $funcionario = UserDetalles::findOne(['idUser' => $dataRemitente->idRadiPersona]);

                                // formatea nombre del remitente
                                $nombreRemitente[] = self::formatName($funcionario->nombreUserDetalles . ' ' . $funcionario->apellidoUserDetalles);
                                // $nombreRemitente[] = $funcionario->nombreUserDetalles.' '.$funcionario->apellidoUserDetalles;
                            }
                        }


                        $strNombreRemitente = implode(", ", $nombreRemitente);
                        $strNombreRemitente = ucfirst($strNombreRemitente);

                        $structure_word[$key] = $strNombreRemitente;
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'direccion':
                    if (!empty($nuevoDestinatario) && !empty($nuevoDestinatario['direccion'])) { 
                        $structure_word[$key] = ucfirst($nuevoDestinatario['direccion']);
                        $templateProcessor->setValue($key, $structure_word[$key]); 
                    }else{
                        $direccion = [];
                        foreach ($modelRemitente as $dataRemitente) {

                            if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                                $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                                $direccion[] = $clientes->direccionCliente;
                            } else {

                                # Se obtiene la información del usuario o funcionario
                                $modelUser = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                                $direccion[] = $modelUser->gdTrdDependencia->nombreGdTrdDependencia;
                            }
                        }

                        $structure_word[$key] = implode(", ", $direccion);
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'asunto':
                    $structure_word[$key] = $radiRadicado->asuntoRadiRadicado;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'fechaRespuesta':

                    $fechaFormatoDB =  date("d-m-Y");
                    # formato fecha
                    $dia = Yii::t('app', 'days')[date('w', strtotime($fechaFormatoDB))];
                    $mes = Yii::t('app', 'months')[date('n', strtotime($fechaFormatoDB))];

                    $explode = explode("-", $fechaFormatoDB);

                    $structure_word[$key] = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'cargo':
                    $userDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
                    $structure_word[$key] = $userDetalles['cargoUserDetalles'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'usuarioCreador':
                    $userDetalles = $radiResponsable->userIdTramitador->userDetalles;
                    $structure_word[$key] = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'voBoRadicado':

                    $transaccionVoBo = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'vobo']);
                    $voBoRadicado = RadiLogRadicados::findOne([
                        'idRadiRadicado' => $idRadiRadicado,
                        'idTransaccion' => $transaccionVoBo['idCgTransaccionRadicado']
                    ]);

                    if (isset($voBoRadicado)) {
                        $responsable = $voBoRadicado->user->userDetalles;
                        $structure_word[$key] = $responsable['nombreUserDetalles'] . ' ' . $responsable['apellidoUserDetalles'];
                    }
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'folios':
                    $structure_word[$key] = $radiRadicado['foliosRadiRadicado'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'copia':

                    $informados_array = [];
                    $RadiInformados = RadiInformados::findAll(['idRadiRadicado' => $radiRadicado['idRadiRadicado']]);

                    foreach ($RadiInformados as $value) {

                        $userDetalles = $value->user->userDetalles;
                        $informados_array[] = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
                    }

                    $radiInformadoCliente = RadiInformadoCliente::find()
                        ->select(['idCliente'])
                        ->where(['idRadiRadicado' => $radiRadicado['idRadiRadicado']])
                        ->groupBy(['idCliente'])
                        ->all();

                    foreach ($radiInformadoCliente as $value) {

                        $clienteInfo = Clientes::find()->where(['idCliente' => $value['idCliente']])->one();
                        $informados_array[] = $clienteInfo['nombreCliente'];
                    }

                    $structure_word[$key] =  implode(", ", $informados_array);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                 case 'email':
                    if (!empty($nuevoDestinatario) && !empty($nuevoDestinatario['email'])) { 
                        $structure_word[$key] = ucfirst($nuevoDestinatario['email']);
                        $templateProcessor->setValue($key, $structure_word[$key]); 
                    }else{
                        $User = User::findOne(['id' => Yii::$app->user->identity->id]);
                        $structure_word[$key] = $User['email'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'dependenciaCreador':
                    $structure_word[$key] = $radiResponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'codDependenciaCreador':
                    $structure_word[$key] = $radiResponsable->idTrdDepeUserTramitador0->codigoGdTrdDependencia;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'documento':
                    $documento = [];
                    foreach ($modelRemitente as $dataRemitente) {

                        if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                            $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                            $documento[] = $clientes->numeroDocumentoCliente;
                        } else {
                            $userDetalles = UserDetalles::findOne(['idUser' => $dataRemitente->idRadiPersona]);
                            $documento[] = $userDetalles->documento;
                        }
                    }

                    $structure_word[$key] = implode(", ", $documento);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'username':
                    $userDetalles = User::findOne(['id' => Yii::$app->user->identity->id]);
                    $structure_word[$key] = $userDetalles['username'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'telefono':
                    $telefono = [];
                    foreach ($modelRemitente as $dataRemitente) {

                        if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {

                            $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                            $telefono[] =  $clientes['telefonoCliente'];
                        }
                    }

                    $structure_word[$key] = implode(", ", $telefono);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'tipoPersona':
                    $structure_word[$key] =  $radiRadicado->radiRemitentes->idTipoPersona0['tipoPersona'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'tipoDocumental':
                    $structure_word[$key] =  $radiRadicado->trdTipoDocumental['nombreTipoDocumental'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroExpediente':

                    $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                    if (isset($GdExpedientesInclusion)) {

                        $structure_word[$key] = $GdExpedientesInclusion->gdExpediente['numeroGdExpediente'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'nombreExpediente':

                    $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                    if (isset($GdExpedientesInclusion)) {
                        $structure_word[$key] = $GdExpedientesInclusion->gdExpediente['nombreGdExpediente'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'serie':

                    if ($radiRadicado->idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                        $serie = GdTrdSeries::find()->where(['idGdTrdSerie' => $radiRadicado->idGdTrdSerie])->one();
                        if ($serie != null) {
                            $structure_word[$key] = $serie->nombreGdTrdSerie;
                        }
                    } else {
                        $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                        if (isset($GdExpedientesInclusion)) {
                            $structure_word[$key] = $GdExpedientesInclusion->gdExpediente->gdTrdSerie['nombreGdTrdSerie'];
                        }
                    }
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'codSerie':

                    if ($radiRadicado->idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                        $serie = GdTrdSeries::find()->where(['idGdTrdSerie' => $radiRadicado->idGdTrdSerie])->one();
                        if ($serie != null) {
                            $structure_word[$key] = $serie->codigoGdTrdSerie;
                        }
                    } else {
                        $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                        if (isset($GdExpedientesInclusion)) {
                            $structure_word[$key] = $GdExpedientesInclusion->gdExpediente->gdTrdSerie['codigoGdTrdSerie'];
                        }
                    }
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'subserie':

                    if ($radiRadicado->idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                        $subserie = GdTrdSubseries::find()->where(['idGdTrdSubserie' => $radiRadicado->idGdTrdSubserie])->one();
                        if ($subserie != null) {
                            $structure_word[$key] = $subserie->nombreGdTrdSubserie;
                        }
                    } else {
                        $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                        if (isset($GdExpedientesInclusion)) {
                            $structure_word[$key] = $GdExpedientesInclusion->gdExpediente->gdTrdSubserie['nombreGdTrdSubserie'];
                        }
                    }
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'codSubserie':

                    if ($radiRadicado->idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                        $subserie = GdTrdSubseries::find()->where(['idGdTrdSubserie' => $radiRadicado->idGdTrdSubserie])->one();
                        if ($subserie != null) {
                            $structure_word[$key] = $subserie->codigoGdTrdSubserie;
                        }
                    } else {
                        $GdExpedientesInclusion = GdExpedientesInclusion::findOne(['idRadiRadicado' => $idRadiRadicado]);
                        if (isset($GdExpedientesInclusion)) {
                            $structure_word[$key] = $GdExpedientesInclusion->gdExpediente->gdTrdSubserie['codigoGdTrdSubserie'];
                        }
                    }
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'radicadoAsociado':
                    $asociados_array = [];
                    $radiRadicadosAsociados = RadiRadicadosAsociados::findAll(['idRadiCreado' => $radiRadicado['idRadiRadicado']]);

                    foreach ($radiRadicadosAsociados as $value) {
                        $asociados_array[] =  $value->idRadiAsociado0['numeroRadiRadicado'] . '-' . $value->idRadiAsociado0['asuntoRadiRadicado'];
                    }

                    $structure_word[$key] =  implode(", ", $asociados_array);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroRadicadoPadre':
                    $numeroRadicadoPadre_array = [];
                    $radiRadicadosAsociados = RadiRadicadosAsociados::findOne([
                        'idRadiCreado' => $radiRadicado['idRadiRadicado']
                    ]);

                    if ($radiRadicadosAsociados !== null) {
                        $numeroRadicadoPadre_array[] = $radiRadicadosAsociados->idRadiAsociado0['numeroRadiRadicado'];
                    } else {
                        $numeroRadicadoPadre_array[] = '';
                    }

                    $structure_word[$key] = implode(", ", $numeroRadicadoPadre_array);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;
                    
                case 'medioRecepcion':
                    $structure_word[$key] =  $radiRadicado->cgMedioRecepcion['nombreCgMedioRecepcion'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'fechaVencimiento':
                    $fechaFormatoDB =  date("d-m-Y", strtotime($radiRadicado->fechaVencimientoRadiRadicados));

                    # formato fecha
                    $dia = Yii::t('app', 'days')[date('w', strtotime($fechaFormatoDB))];
                    $mes = Yii::t('app', 'months')[date('n', strtotime($fechaFormatoDB))];

                    $explode = explode("-", $fechaFormatoDB);

                    $structure_word[$key] = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'usuarioTramitador':
                    $usuarioTramitador =   $radiResponsable->userIdTramitador->userDetalles;
                    $structure_word[$key] = $usuarioTramitador['nombreUserDetalles'] . ' ' . $usuarioTramitador['apellidoUserDetalles'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'dependenciaTramitador':
                    $structure_word[$key] = $radiResponsable->idTrdDepeUserTramitador0['nombreGdTrdDependencia'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'codDependenciaTramitador':
                    $structure_word[$key] = $radiResponsable->idTrdDepeUserTramitador0['codigoGdTrdDependencia'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroGuia':
                    $numeroGuia = RadiEnvios::findOne(['idRadiRadicado' => $radiRadicado['idRadiRadicado']]);
                    if (isset($numeroGuia)) {
                        $structure_word[$key] = $numeroGuia['numeroGuiaRadiEnvio'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'empresaMensajeria':
                    $RadiEnvios = RadiEnvios::findOne(['idRadiRadicado' => $radiRadicado['idRadiRadicado']]);
                    if (isset($RadiEnvios)) {
                        $structure_word[$key] = $RadiEnvios->idCgProveedores0['nombreCgProveedor'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'usuarioSolicitudAnulacion':

                    $transaccionVoBo = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'annulationRequest']);
                    $annulationRequest = RadiLogRadicados::findOne([
                        'idRadiRadicado' => $idRadiRadicado,
                        'idTransaccion' => $transaccionVoBo['idCgTransaccionRadicado']
                    ]);

                    if (isset($annulationRequest)) {
                        $responsable = $annulationRequest->user->userDetalles;
                        $structure_word[$key] = $responsable['nombreUserDetalles'] . ' ' . $responsable['apellidoUserDetalles'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }

                    break;

                case 'usuarioAnulacion':

                    $transaccionVoBo = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'anulation']);
                    $anulation = RadiLogRadicados::findOne([
                        'idRadiRadicado' => $idRadiRadicado,
                        'idTransaccion' => $transaccionVoBo['idCgTransaccionRadicado']
                    ]);

                    if (isset($anulation)) {
                        $responsable = $anulation->user->userDetalles;
                        $structure_word[$key] = $responsable['nombreUserDetalles'] . ' ' . $responsable['apellidoUserDetalles'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'usuarioEnvioCorrespondencia':
                    $RadiEnvios = RadiEnvios::findOne(['idRadiRadicado' => $radiRadicado['idRadiRadicado']]);
                    if (isset($RadiEnvios)) {
                        $structure_word[$key] = $RadiEnvios->idUser0->userDetalles['nombreUserDetalles'] . ' ' . $RadiEnvios->idUser0->userDetalles['apellidoUserDetalles'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'tipoRadicado':
                    $structure_word[$key] =  $radiRadicado->cgTipoRadicado['nombreCgTipoRadicado'];
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'rutaElectronica':
                    $structure_word[$key] =  '';
                    break;

                case 'cantidadAnexos':
                    /** Validar si se generó un nuevo radicado en el proceso */
                    $structure_word[$key] = (int) RadiDocumentos::find()->where(['idRadiRadicado' => $radiRadicado->idRadiRadicado])->count();
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'ciudadRegionalDepeUser':

                    $ciudadUserLogued = '';
                    $deteUserLogued = GdTrdDependencias::find()->select(['idCgRegional'])->where(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia])->one();
                    if ($deteUserLogued != null) {
                        $regionalUserLogued = CgRegionales::find()->select(['idNivelGeografico3'])->where(['idCgRegional' => $deteUserLogued->idCgRegional])->one();
                        if ($regionalUserLogued != null) {
                            $regionalUserLogued = NivelGeografico3::find()->select(['nomNivelGeografico3'])->where(['nivelGeografico3' => $regionalUserLogued->idNivelGeografico3])->one();
                            $ciudadUserLogued = $regionalUserLogued->nomNivelGeografico3;
                        }
                    }

                    $structure_word[$key] = $ciudadUserLogued;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                /** Espacio para la personalización del cliente */
                case 'numeroFactura':
                    $structure_word[$key] = $radiRadicado->numeroFactura;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'fechaDocumentoOriginal':
                    $structure_word[$key] = $radiRadicado->fechaDocumentoRadiRadicado;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'valorFactura':
                    $structure_word[$key] = $radiRadicado->valorFactura;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroContrato':
                    $structure_word[$key] = $radiRadicado->numeroContrato;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;
                /* Correo del remitente destinatario SSB*/

                case 'emailClientDest':
                    $emailClientDest = [];
                    foreach ($modelRemitente as $dataRemitente) {

                        if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {

                            $clientes = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                            $emailClientDest[] =  $clientes['correoElectronicoCliente'];
                        }
                    }
                    $structure_word[$key] = implode(", ", $emailClientDest);
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'codigoBarrasRadicado':
                    $pathBarcode = Yii::getAlias('@webroot') . '/' . Yii::$app->params['routeDownloads'] . '/barcodeCorrespondence_' . $radiRadicado->numeroRadiRadicado . '.png';
                    $barcode = new BarcodeGeneratorPNG();
                    /** Se modifica tipo, medidas estandar y color para que se genere corectamente */
                    $barcode = $barcode->getBarcode($radiRadicado->numeroRadiRadicado, $barcode::TYPE_CODE_128, 2, 30, [1, 0, 0]);
                    file_put_contents($pathBarcode, $barcode);
                    list($widthBarcode, $heightBarcode) = getimagesize($pathBarcode);
                    $templateProcessor->setImageValue('codigoBarrasRadicado', array('path' => $pathBarcode, 'width' => $widthBarcode, 'height' => $heightBarcode, 'ratio' => false));
                    break;

                case 'cuerpoRadicado':
                    
                    break;

                case 'numeroResolucion':
                    $structure_word[$key] = $modelRadiRadicadosDetalle->numeroResolucion;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'numeroDocumento':
                    foreach ($modelRemitente as $dataRemitente) {
                        $userDetalles = UserDetalles::findOne(['idUser' => $dataRemitente->idRadiPersona]);
                        $structure_word[$key] = $userDetalles['documento'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'cargoRemitente':
                    foreach ($modelRemitente as $dataRemitente) {
                        $userDetalles = UserDetalles::findOne(['idUser' => $dataRemitente->idRadiPersona]);
                        $structure_word[$key] = $userDetalles['cargoUserDetalles'];
                        $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

                case 'dependenciaRemitente':
                    foreach ($modelRemitente as $dataRemitente) {
                    $modelUser = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                    $structure_word[$key] = $modelUser->gdTrdDependencia->nombreGdTrdDependencia;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    }
                    break;

               case 'firma#1':
                    foreach ($modelRemitente as $dataRemitente) {

                        $userDetalles = UserDetalles::findOne([
                            'idUser' => $dataRemitente->idRadiPersona
                        ]);
                        
                        if (!$userDetalles || empty($userDetalles->firma)) {
                            Yii::warning('Firma no encontrada para el usuario ' . $dataRemitente->idRadiPersona);
                            break;
                        }

                        $firmaPath = 'C:/xampp/htdocs/ng_backend/api/web/usuarios/img/1065852096.png';

                        if (!file_exists($firmaPath)) {
                            Yii::error('Archivo de firma no existe: ' . $firmaPath);
                            break;
                        }

                        // Tamaño controlado para Word (recomendado)
                        $templateProcessor->setImageValue('firma#1', [
                            'path'   => $firmaPath,
                            'width'  => 150, // px
                            'height' => 60,  // px
                            'ratio'  => true
                        ]);

                        break; // Solo una firma
                    }
                    break;

                case 'fechaCreacion':
                    $structure_word[$key] =  date('Y-m-d H:i:s');
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'estado':
                    $structure_word[$key] =  'Solicitada';
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'clasificacionDocumento':
                    switch ($radiRadicado->clasificacionRadiRadicado) {
                        case 0:
                            $clasificacion = 'INFORMACIÓN PÚBLICA';
                            break;
                        case 2:
                            $clasificacion = 'INFORMACIÓN CLASIFICADA';
                            break;
                        case 1:
                            $clasificacion = 'INFORMACIÓN RESERVADA';
                            break;
                        default:
                            $clasificacion = 'INFORMACIÓN PÚBLICA';
                    }
                    $structure_word[$key] = $clasificacion;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    break;

                case 'clasificacion':
                    
                    switch ($radiRadicado->clasificacionRadiRadicado) {
                        case 0:
                            $clasificacion = 'INFORMACIÓN PÚBLICA';
                            break;
                        case 1:
                            $clasificacion = 'INFORMACIÓN RESERVADA';
                            break;
                        case 2:
                            $clasificacion = 'INFORMACIÓN CLASIFICADA';
                            break;
                        default:
                            $clasificacion = 'INFORMACIÓN PÚBLICA';
                    }

                    $structure_word[$key] = $clasificacion;
                    $templateProcessor->setValue($key, $structure_word[$key]);
                    
                    break;
                    /** Fin Espacio para la personalización del cliente */

                default:
                    //$structure_word['indefinida'][] = $key;
                    break;
            }
        }

        return $structure_word;
    }

    /**
     * Formatea un nombre completo respetando reglas de capitalización para nombres propios en español.
     * 
     * Convierte a mayúscula la primera letra de cada palabra, excepto conectores comunes como:
     * 'de', 'la', 'y', 'del', etc., que se mantienen en minúscula.
     * 
     * @param string $name Nombre o cadena de texto a formatear.
     * 
     * @return string Nombre formateado según las reglas establecidas.
     * 
     * @example formatName("juan de la cruz") → "Juan de la Cruz"
     */
    private static function formatName($name)
    {
        // Lista de conectores que no deben ser capitalizados
        $lowercaseWords = ['de', 'la', 'a', 'y', 'o', 'el', 'los', 'las', 'del', 'al'];

        // Separa el nombre en palabras
        // $words = explode(' ', strtolower($name));
        $words = preg_split('/\s+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $key => $word) {
            if (!in_array($word, $lowercaseWords)) {
                // Capitaliza la primera letra de cada palabra, excepto los conectores
                $words[$key] = ucfirst($word);
            }
        }

        // Une las palabras nuevamente en una sola cadena
        return implode(' ', $words);
    }

    /**
     * Obtiene el modelo de plantilla de documento a partir de su ID.
     * 
     * Valida que la plantilla exista en la base de datos. Si no, lanza una excepción `NotFoundHttpException`.
     * @param int $idCgPlantilla ID de la plantilla a recuperar.
     * @return CgPlantillas Modelo de la plantilla encontrada.
     * @throws \yii\web\NotFoundHttpException Si no se encuentra la plantilla.
     */
    private static function getPlantilla($idCgPlantilla)
    {
        //obtener la plantilla
        $modelPlantilla = CgPlantillas::findOne(['idCgPlantilla' => $idCgPlantilla]);
            
        //si no existe plantilla lanzar la excepción
        if (empty($modelPlantilla)) {
            throw new NotFoundHttpException('No se encuentra la plantilla en base de datos');
        }

        return $modelPlantilla;
    }

    /**
     * Basado en el metodo generarRespuesta
     * @see HelperGenerarOficio::generarRespuesta()
     */
    public static function generarRespuestaRapida($cuerpoHtml, $modelRadicado)
    {

        // obtener dependencia
        $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        /** @var array errores */
        $errores = [];

        $modelPlantilla = self::getPlantilla(yii::$app->params['idCgPlantilla']['respuestaRapidaOficio']);

        if (!is_file($modelPlantilla->rutaCgPlantilla)) {
            throw new NotFoundHttpException('No se encontró la plantilla ' . $modelPlantilla->rutaCgPlantilla);
        }

        // el nombre se deberia generar con el radicado de salida generado
        $nombreArchivo = 'RESPUESTA_RAPIDA_OFICIO-' . $modelRadicado->numeroRadiRadicado;
        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $extDocx = 'docx';
        $rutaDocxTemporal =  $rutaTemporal . $nombreArchivo . '.' . $extDocx;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;
        
        // Copiar plantilla base
        copy($modelPlantilla->rutaCgPlantilla, $rutaDocxTemporal);

        $templateProcessor = new HelperTemplateProcessor($rutaDocxTemporal);
        $templateProcessor->setHtmlValue('numeroRadicado', $modelRadicado->numeroRadiRadicado ?? '');
        $templateProcessor->setHtmlValue('asunto', $modelRadicado->asuntoRadiRadicado ?? '');
        $templateProcessor->setHtmlValue('cuerpoRadicado', $cuerpoHtml ?? '');
        $templateProcessor->setHtmlValue('fechaRadicacion', date('Y/m/d', strtotime($modelRadicado->creacionRadiRadicado)) ?? '');

        $templateProcessor->saveAs($rutaDocxTemporal);

        $command = 'which unoconvert';
        $output = null;
        $return_var = null;
        exec($command, $output, $return_var);
        if ($return_var === 0) {
            exec("unoconvert --convert-to pdf {$rutaDocxTemporal} {$rutaPdfTemporal}");
        } else {
            // conversion local a pdf, para propositos de pruebas locales
            //self::convToPdfLibOf($rutaDocxTemporal, $rutaTemporal);
            //windows
            exec("\"C:\\Program Files\\LibreOffice\\program\\soffice.exe\" --headless --convert-to pdf --outdir {$rutaTemporal} {$rutaDocxTemporal}");
        }

        // guardar el pdf en la bodega
        /** @var string ruta de la bodega para el pdf */
        $rutaPdfBodega = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia
            . "/";

        $filesize = '0 KB';

        if (file_exists($rutaPdfTemporal)) {
            $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';
            copy($rutaPdfTemporal, $rutaPdfBodega . $filePdf);
        }

        /** @var string ruta completa del pdf de la bodega */
        $rutaPdfBodComp = $rutaPdfBodega . $filePdf;

        // asociar el pdf con el radicado
        $modelRadiDocumentosPrincipales = new RadiDocumentosPrincipales();
        $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
        $modelRadiDocumentosPrincipales->idUser = Yii::$app->user->identity->id;
        $modelRadiDocumentosPrincipales->nombreRadiDocumentoPrincipal = $nombreArchivo;
        $modelRadiDocumentosPrincipales->rutaRadiDocumentoPrincipal = $rutaPdfBodComp;
        $modelRadiDocumentosPrincipales->extensionRadiDocumentoPrincipal = 'pdf';
        $modelRadiDocumentosPrincipales->imagenPrincipalRadiDocumento = 0;
        $modelRadiDocumentosPrincipales->estadoRadiDocumentoPrincipal = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Cargado');
        $modelRadiDocumentosPrincipales->tamanoRadiDocumentoPrincipal = $filesize;
        $modelRadiDocumentosPrincipales->publicoPagina = 0;

        // guardar el record
        if (!$modelRadiDocumentosPrincipales->save()) {
            error_log(json_encode($modelRadiDocumentosPrincipales->getErrors()));
            $errores[] = "Error al guardar el documento principal";
        }

        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'quickResponse']);
            
        #Si el radicado esta incluido en un expediente, se agrega el documento recién subido al índice

        /***    Log de Radicados  ***/
        $workflowResponse = HelperLog::logAddFiling(
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
            $modelRadiDocumentosPrincipales->idRadiRadicado, //Id radicado
            $idTransacion->idCgTransaccionRadicado,
            Yii::$app->params['eventosLogTextRadicado']['FileUpload'] . ', con el nombre de: ' . $modelRadiDocumentosPrincipales->nombreRadiDocumentoPrincipal,
            $modelRadiDocumentosPrincipales,
            array() //No validar estos campos
        );
        if ($workflowResponse !== true) {
            return [
                'status' => false,
                'data' => [],
                'errors' => ['error' => [$workflowResponse]],
            ];
        }
        /***  Fin  Log de Radicados  ***/
        
        if(empty($errors)){
            $result = [
                'success' => true,
                'message' => 'Pdf generado',
                'data' => [
                    'rutaPdfTemporal' => $rutaPdfBodComp,
                    'nombreArchivo' => $nombreArchivo,
                    'fileSize' => $filesize
                ],
            ];
        } else {
            $result = [
                'success' => false,
                'message' => 'No se pudo generar el pdf',
                'data' => [
                    'rutaPdfTemporal' => $rutaPdfBodComp,
                    "errors" => $errors
                ],
            ];
        }

        return $result;        
    }

    /**
     * Genera un documento de Word básico con un texto de ejemplo.
     *
     * @param string $rutaDocxTemporal Ruta donde se guardará el documento generado
     * @return void
     */
    public static function generarNuevoDocx($rutaDocxTemporal) {
        // Crear un nuevo documento PhpWord
        $phpWord = new \PhpOffice\PhpWord\PhpWord();

        // Crear una nueva sección en el documento
        $section = $phpWord->addSection();

        // agregar variable para el radicado
        $section->addText('Radicado No. ${numeroRadiRadicado}');
        
        // Agregar variable
        $section->addText('${cuerpoRadicado}');

        // Guardar el documento
        $objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        $objWriter->save($rutaDocxTemporal);

        return true;
    }

    /**
     * Funcion para convertir un archivo a pdf con libre office
     * para propositos de pruebas en el ambiente local
     */
    public static function convToPdfLibOf($fileToConvert, $outDir)
    {
        // Crear directorio temporal para el perfil de LibreOffice
        $profileDir = '/tmp/libreoffice_profile_' . uniqid();
        mkdir($profileDir, 0755, true);

        // comando para hacer la conversion
        $commandLibOf = 'libreoffice --headless ' .
            '-env:UserInstallation=file://%s ' .
            '--convert-to pdf ' .
            '--outdir %s %s';

        // reemplazar comodines
        $commandLibOf = sprintf(
            $commandLibOf,
            $profileDir,
            $outDir,
            $fileToConvert
        );

        $outputLibOf = [];
        exec($commandLibOf, $outputLibOf, $returnVarLibOf);

        // Limpieza
        exec("rm -rf {$profileDir}");
    }

    /**
     * Setear el texto de clasificación para marca de agua
     */
    public static function setTextClasificacionRadicado($clasificacionRadicado)
    {
        $textVal = [
            0 => '',
            1 => 'RESERVADO',
            2 => 'CLASIFICADO'
        ];

        if(empty($textVal[$clasificacionRadicado])){
            return '';
        }
        return $textVal[$clasificacionRadicado];
    }

    /**
     * Genera la proyección de un documento oficial en PDF usando una plantilla DOCX
     * y los campos enviados desde el formulario Angular.
     *
     * @param RadiRadicados $modelRadicado   Modelo del radicado.
     * @param int           $idCgPlantilla   ID de la plantilla a usar.
     * @param array         $formData        Datos del formulario (encabezado, remitentes, asunto, cuerpo, proyectoRevisoAprobo, clasificacion, fechaRadicado).
     * @return array
     */
    public static function generarProyeccion($modelRadicado, $idCgPlantilla, $formData)
    {
        $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $modelPlantilla = self::getPlantilla($idCgPlantilla);

        if (!is_file($modelPlantilla->rutaCgPlantilla)) {
            throw new NotFoundHttpException('No se encontró la plantilla ' . $modelPlantilla->rutaCgPlantilla);
        }

        // Contar cuántos documentos de tipo proyección existen para este radicado
        $contador = RadiDocumentosPrincipalesDatos::find()
            ->where([
                'idRadiRadicado' => $modelRadicado->idRadiRadicado,
                'tipoDocumento' => 'proyeccion'
            ])
            ->count();

        // El siguiente número será contador + 1
        $numeroVersion = $contador + 1;

        // Nombre de archivo con contador secuencial
        $nombreArchivo = 'PROYECCION_DOC-' . $modelRadicado->numeroRadiRadicado . '-' . $numeroVersion;
        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $rutaCompletaTemporal = $rutaTemporal . $nombreArchivo . '.' . $modelPlantilla->extencionCgPlantilla;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;

        // Copiar plantilla base
        copy($modelPlantilla->rutaCgPlantilla, $rutaCompletaTemporal);

        $templateProcessor = new HelperTemplateProcessor($rutaCompletaTemporal);

        switch ($modelRadicado->clasificacionRadiRadicado) {
            case 0:
                $clasificacion = 'INFORMACIÓN PÚBLICA';
                break;
            case 2:
                $clasificacion = 'INFORMACIÓN CLASIFICADA';
                break;
            case 1:
                $clasificacion = 'INFORMACIÓN RESERVADA';
                break;
            default:
                $clasificacion = 'INFORMACIÓN PÚBLICA';
        }

        // Insertar valores del formulario
        $templateProcessor->setValue('encabezado', $formData['encabezado'] ?? '');
        $templateProcessor->setValue('numeroRadicado', $modelRadicado->numeroRadiRadicado ?? '');
        $templateProcessor->setHtmlValue('remitente', $formData['remitentes'] ?? '');
        $templateProcessor->setHtmlValue('asunto', $formData['asunto'] ?? '');
        $templateProcessor->setHtmlValue('cuerpoRadicado', $formData['cuerpo'] ?? '');
        $templateProcessor->setHtmlValue('proyectoRevisoAprobo', $formData['proyectoRevisoAprobo'] ?? '');
        $templateProcessor->setHtmlValue('piePagina', $formData['piePagina'] ?? '');
        $templateProcessor->setValue('clasificacion', $clasificacion ?? '');
        $templateProcessor->setValue('fechaRadicacion', $formData['fechaRadicado'] ?? date('Y/m/d'));

        // 🔹 Poblar todas las variables estándar (incluye código de barras)
        $variables = $templateProcessor->getVariables();
        $structure_word = [];
        foreach ($variables as $variable) {
            $structure_word[trim($variable)] = '';
        }

        $structure_word = self::matchTemplateOficio(
            $structure_word,
            $modelRadicado->idRadiRadicado,
            $templateProcessor,
            [] // aquí podrías pasar nuevo destinatario si aplica
        );

        $templateProcessor->saveAs($rutaCompletaTemporal);

        // Convertir a PDF
        $command = 'which unoconvert';
        $output = null;
        $return_var = null;
        exec($command, $output, $return_var);

        if ($return_var === 0) {
            // usar unoconvert
            exec("unoconvert --convert-to pdf \"$rutaCompletaTemporal\" \"$rutaPdfTemporal\"", $output, $conversionReturnVar);
        } else {
            // comprobar versión de soffice (opcional)
            $versionOutput = [];
            $versionReturn = 0;
            exec('soffice --version', $versionOutput, $versionReturn);
            // aquí puedes loguear la versión si quieres
            Yii::info('Versión de soffice: ' . implode("\n", $versionOutput));

            // usar soffice para convertir
            exec("soffice --headless --convert-to pdf \"$rutaCompletaTemporal\" --outdir \"$rutaTemporal\"", $output, $conversionReturnVar);
        }

        // Verificar si el PDF se generó (se valida el código de salida del comando de conversión
        // que realmente se ejecutó, no el de la comprobación "which unoconvert")
        if ($conversionReturnVar !== 0 || !file_exists($rutaPdfTemporal)) {
            throw new \Exception("No se pudo generar el PDF.");
        }


        // Ruta final en bodega
        $rutaPdfCombinacion = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia . "/";

        if (!is_dir($rutaPdfCombinacion) && !mkdir($rutaPdfCombinacion, 0777, true)) {
            throw new \Exception("No se pudo crear el directorio destino del PDF.");
        }

        $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';
        if (!copy($rutaPdfTemporal, $rutaPdfCombinacion . $filePdf)) {
            throw new \Exception("No se pudo copiar el PDF al repositorio final.");
        }
        
        // Registrar en BD
        $modelRadiDocumentosPrincipales = new RadiDocumentosPrincipales();
        $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
        $modelRadiDocumentosPrincipales->idUser = Yii::$app->user->identity->id;
        $modelRadiDocumentosPrincipales->nombreRadiDocumentoPrincipal = $nombreArchivo;
        $modelRadiDocumentosPrincipales->rutaRadiDocumentoPrincipal = $rutaPdfCombinacion . $filePdf;
        $modelRadiDocumentosPrincipales->extensionRadiDocumentoPrincipal = 'pdf';
        $modelRadiDocumentosPrincipales->estadoRadiDocumentoPrincipal = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Cargado');
        $modelRadiDocumentosPrincipales->publicoPagina = 0;
        $modelRadiDocumentosPrincipales->tamanoRadiDocumentoPrincipal = $filesize;

       if ($modelRadiDocumentosPrincipales->save()) {
            // Convertir la ruta física en URL pública
            $fileUrl = str_replace(Yii::getAlias('@webroot'), Yii::getAlias('@web'), $rutaPdfCombinacion . $filePdf);

            return [
                'success' => true,
                'message' => 'Pdf generado',
                'data' => [
                    'idRadiDocumentoPrincipal' => $modelRadiDocumentosPrincipales->idradiDocumentoPrincipal,
                    'nombreArchivo' => $filePdf,
                    'rutaArchivo' => $rutaPdfCombinacion . $filePdf, 
                    'fileUrl' => $fileUrl 
                ]
            ];
        } else {
            $fileUrl = str_replace(Yii::getAlias('@webroot'), Yii::getAlias('@web'), $rutaPdfCombinacion . $filePdf);
            return [
                'success' => false,
                'message' => 'No se pudo generar el pdf',
                'data' => [
                    'fileUrl' => $fileUrl,
                    'errores' => $modelRadiDocumentosPrincipales->getErrors()
                ]
            ];
        }

    }

    public static function generarRespuestaEditada(
        $modelRadicado,
        $idCgPlantilla,
        $cuerpoHtml,
        $nuevoDestinatario,
        $asunto,
        $encabezado,
        $remitentes,
        $proyectoRevisoAprobo,
        $tipoDocumento,
        $idRadiDocumentoPrincipal,
        $piePagina
    ) {

        $gdTrdDependencias = GdTrdDependencias::findOne([
            'idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador
        ]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $modelPlantilla = self::getPlantilla($idCgPlantilla);

        $datos = RadiDocumentosPrincipalesDatos::findOne([
        'idRadiDocumentoPrincipal' => $idRadiDocumentoPrincipal,
        'idRadiRadicado' => $modelRadicado->idRadiRadicado
        ]);

        // 🔹 Nombre de archivo según registro existente
        if ($datos && !empty($datos->nombreArchivo)) {
            $nombreBase = $datos->nombreArchivo;
            // Si termina en .pdf, quitarlo
            if (str_ends_with($nombreBase, '.pdf')) {
                $nombreBase = substr($nombreBase, 0, -4);
            }
            $nombreArchivo = $nombreBase;
        } else {
            // Si no existe aún, crear el primero
            $nombreArchivo = strtoupper($tipoDocumento) . '-' . $modelRadicado->numeroRadiRadicado . '-1';
        }

        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $rutaCompletaTemporal = $rutaTemporal . $nombreArchivo . '.' . $modelPlantilla->extencionCgPlantilla;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;
        // limpiar temporales anteriores
        if (file_exists($rutaCompletaTemporal)) {
            unlink($rutaCompletaTemporal);
        }

        if (file_exists($rutaPdfTemporal)) {
            unlink($rutaPdfTemporal);
        }
        // Copiar plantilla base
        copy($modelPlantilla->rutaCgPlantilla, $rutaCompletaTemporal);

        $templateProcessor = new HelperTemplateProcessor($rutaCompletaTemporal);

        // Reemplazar asunto y cuerpo
        // 🔹 Nombre de archivo según tipoDocumento
        if ($tipoDocumento === 'proyeccion') {
            // Proyección: nombre único para evitar duplicados
            $templateProcessor->setHtmlInlineValue('asunto', $asunto ?? 'ASUNTO');
            $templateProcessor->setHtmlValue('remitente', $remitentes ?? '');
            $templateProcessor->setHtmlValue('proyectoRevisoAprobo', $proyectoRevisoAprobo ?? '');
        } else {
            // Respuesta editada: nombre fijo
            $templateProcessor->setHtmlInlineValue('asunto', $asunto ?? 'ASUNTO');
            $templateProcessor->setHtmlValue('remitentes', $remitentes ?? '');
            $templateProcessor->setHtmlValue('proyectoRevisoAprobo', $proyectoRevisoAprobo ?? '');
        }
        $templateProcessor->setHtmlValue('piePagina', $piePagina ?? '');
        $templateProcessor->setHtmlValue('cuerpoRadicado', $cuerpoHtml);
        $templateProcessor->setValue('encabezado', $encabezado ?? '');

        // Clasificación
        switch ($modelRadicado->clasificacionRadiRadicado) {
            case 0: $clasificacion = 'INFORMACIÓN PÚBLICA'; break;
            case 2: $clasificacion = 'INFORMACIÓN CLASIFICADA'; break;
            case 1: $clasificacion = 'INFORMACIÓN RESERVADA'; break;
            default: $clasificacion = 'INFORMACIÓN PÚBLICA';
        }
        $templateProcessor->setValue('clasificacionDocumento', strtoupper($clasificacion));

        // Poblar variables estándar
        $variables = $templateProcessor->getVariables();
        $structure_word = [];
        foreach ($variables as $variable) {
            $structure_word[trim($variable)] = '';
        }

        $structure_word = self::matchTemplateOficio(
            $structure_word,
            $modelRadicado->idRadiRadicado,
            $templateProcessor,
            $nuevoDestinatario
        );

        $templateProcessor->saveAs($rutaCompletaTemporal);


        // Conversión a PDF
        $output = [];
        $returnVar = null;
        exec('which unoconvert', $output, $returnVar);

        $conversionOutput = [];
        $conversionReturnVar = 1;
        $sourcePath = escapeshellarg($rutaCompletaTemporal);
        $pdfPath = escapeshellarg($rutaPdfTemporal);
        $outputDirectory = escapeshellarg($rutaTemporal);

        if ($returnVar === 0) {
            exec("unoconvert --convert-to pdf {$sourcePath} {$pdfPath}", $conversionOutput, $conversionReturnVar);
        } else {
            exec("soffice --headless --convert-to pdf {$sourcePath} --outdir {$outputDirectory}", $conversionOutput, $conversionReturnVar);
        }

        if ($conversionReturnVar !== 0 || !file_exists($rutaPdfTemporal)) {
            Yii::error('No se pudo generar el PDF editado: ' . implode("\n", $conversionOutput));
            return [
                'status' => false,
                'message' => 'No se pudo generar el PDF editado',
            ];
        }

        $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';

        // Ruta final en bodega
        $rutaPdfCombinacion = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia . "/";

        if (!is_dir($rutaPdfCombinacion)) {
            mkdir($rutaPdfCombinacion, 0777, true);
        }

        if (!copy($rutaPdfTemporal, $rutaPdfCombinacion . $filePdf)) {
            return [
                'status' => false,
                'message' => 'No se pudo guardar el PDF editado',
            ];
        }

        return [
            'status' => true,
            'nombreArchivo' => $nombreArchivo,
            'rutaArchivo' => $rutaPdfCombinacion . $filePdf,
            'tamanoArchivo' => $filesize,
        ];
    }

    public static function generarEvidenciaCorreoEnviado($mailConfig, $modelRadicado)
    {
        $gdTrdDependencias = GdTrdDependencias::findOne([
            'idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador
        ]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $errores = [];

        $modelPlantilla = self::getPlantilla(
            yii::$app->params['idCgPlantilla']['respuestaRapidaOficio']
        );

        if (!is_file($modelPlantilla->rutaCgPlantilla)) {
            throw new NotFoundHttpException(
                'No se encontró la plantilla ' . $modelPlantilla->rutaCgPlantilla
            );
        }

        $nombreArchivo = 'EVIDENCIA_CORREO_ENVIADO-' . $modelRadicado->numeroRadiRadicado;
        $rutaTemporal = Yii::getAlias('@webroot') . '/tmp_docs/';
        $extDocx = 'docx';
        $rutaDocxTemporal = $rutaTemporal . $nombreArchivo . '.' . $extDocx;
        $filePdf = $nombreArchivo . '.pdf';
        $rutaPdfTemporal = $rutaTemporal . $filePdf;

        copy($modelPlantilla->rutaCgPlantilla, $rutaDocxTemporal);

        $templateProcessor = new HelperTemplateProcessor($rutaDocxTemporal);

        $templateProcessor->setValue('remitente', $mailConfig['remitente'] ?? '');
        $templateProcessor->setValue('destinatarios', $mailConfig['destinatarios'] ?? '');
        $templateProcessor->setValue('cc', $mailConfig['cc'] ?? '');
        $templateProcessor->setValue('cco', $mailConfig['cco'] ?? '');
        $templateProcessor->setValue('fechaEnvio', $mailConfig['fechaEnvio'] ?? '');
        $templateProcessor->setValue('asunto', $mailConfig['asunto'] ?? '');
        $templateProcessor->setHtmlValue('cuerpoCorreo', $mailConfig['cuerpoCorreo'] ?? '');
        $templateProcessor->setValue('numeroRadicado', $mailConfig['numeroRadicado'] ?? '');

        $templateProcessor->saveAs($rutaDocxTemporal);

        $command = 'which unoconvert';
        $output = null;
        $return_var = null;
        exec($command, $output, $return_var);

        if ($return_var === 0) {
            exec("unoconvert --convert-to pdf {$rutaDocxTemporal} {$rutaPdfTemporal}");
        } else {
            exec("\"C:\\Program Files\\LibreOffice\\program\\soffice.exe\" --headless --convert-to pdf --outdir {$rutaTemporal} {$rutaDocxTemporal}");
        }

        $rutaPdfBodega = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . date("Y")
            . "/" . $codigoGdTrdDependencia
            . "/";

        if (!is_dir($rutaPdfBodega)) {
            @mkdir($rutaPdfBodega, 0775, true);
        }

        $filesize = '0 KB';

        if (file_exists($rutaPdfTemporal)) {
            $filesize = ceil(filesize($rutaPdfTemporal) / 1024) . ' KB';
            copy($rutaPdfTemporal, $rutaPdfBodega . $filePdf);
        } else {
            $errores[] = 'No se generó el archivo PDF';
        }

        $rutaPdfBodComp = $rutaPdfBodega . $filePdf;
        $numeroDocumento = self::generarNumDoc($modelRadicado->idRadiRadicado);

        $modelRadiDocumentosPrincipales = new RadiDocumentos();
        $modelRadiDocumentosPrincipales->nombreRadiDocumento = $filePdf;
        $modelRadiDocumentosPrincipales->rutaRadiDocumento = $rutaPdfBodega;
        $modelRadiDocumentosPrincipales->extencionRadiDocumento = 'pdf';
        $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
        $modelRadiDocumentosPrincipales->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
        $modelRadiDocumentosPrincipales->descripcionRadiDocumento = 'Respuesta rápida generada automáticamente';
        $modelRadiDocumentosPrincipales->idUser = Yii::$app->user->identity->id;
        $modelRadiDocumentosPrincipales->creacionRadiDocumento = date('Y-m-d H:i:s');
        $modelRadiDocumentosPrincipales->estadoRadiDocumento = Yii::$app->params['statusTodoText']['Activo'];
        $modelRadiDocumentosPrincipales->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];
        $modelRadiDocumentosPrincipales->numeroRadiDocumento = $numeroDocumento;

        if (file_exists($rutaPdfBodComp)) {
            $sizeKB = ceil(filesize($rutaPdfBodComp) / 1024);
            $modelRadiDocumentosPrincipales->tamanoRadiDocumento = $sizeKB . ' KB';
        } else {
            $modelRadiDocumentosPrincipales->tamanoRadiDocumento = '0 KB';
        }

        if (!$modelRadiDocumentosPrincipales->save()) {
            Yii::error($modelRadiDocumentosPrincipales->getErrors(), 'modelRadiDocumentosPrincipales');
            error_log(json_encode($modelRadiDocumentosPrincipales->getErrors()));
            $errores[] = 'Error al guardar el documento principal';
        }

        $idTransacion = CgTransaccionesRadicados::findOne([
            'actionCgTransaccionRadicado' => 'quickResponse'
        ]);

        $workflowResponse = HelperLog::logAddFiling(
            Yii::$app->user->identity->id,
            Yii::$app->user->identity->idGdTrdDependencia,
            $modelRadiDocumentosPrincipales->idRadiRadicado,
            $idTransacion->idCgTransaccionRadicado,
            Yii::$app->params['eventosLogTextRadicado']['FileUpload']
                . ', con el nombre de: '
                . $modelRadiDocumentosPrincipales->nombreRadiDocumento,
            $modelRadiDocumentosPrincipales,
            []
        );

        if ($workflowResponse !== true) {
            return [
                'status' => false,
                'data' => [],
                'errors' => ['error' => [$workflowResponse]],
            ];
        }

        if (empty($errores)) {
            $result = [
                'success' => true,
                'message' => 'Pdf generado',
                'data' => [
                    'rutaPdfTemporal' => $rutaPdfBodComp,
                    'nombreArchivo' => $nombreArchivo,
                    'fileSize' => $filesize,
                ],
            ];
        } else {
            $result = [
                'success' => false,
                'message' => 'No se pudo generar el pdf',
                'data' => [
                    'rutaPdfTemporal' => $rutaPdfBodComp,
                    'errors' => $errores,
                ],
            ];
        }

        return $result;
    }

     /**
     * Genera el número de documento basado en documentos previos
     * @param int $idRadicado ID del radicado
     * @return int Número de documento
     */
    private static function generarNumDoc($idRadicado)
    {
        $modelDocumento = RadiDocumentos::find()
            ->where(['idRadiRadicado' => $idRadicado])
            ->orderBy(['numeroRadiDocumento' => SORT_DESC])
            ->one();

        return !empty($modelDocumento) ? (int) $modelDocumento->numeroRadiDocumento + 1 : 1;
    }
}
