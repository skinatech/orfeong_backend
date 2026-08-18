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

namespace frontend\controllers;

use api\components\correo\HelperCorreo;
use api\components\HelperBodega;
use api\components\HelperLog;
use api\components\HelperQueryDb;
use common\models\User;
use common\models\User as UserValidate;  // Validación password

use api\models\Clientes;
use api\models\ClientesCiudadanosDetalles;
use api\models\GdExpedientes;
use api\models\GdExpedienteDocumentos;
use api\models\GdIndices;
use api\models\GdExpedientesInclusion;
use api\models\GdTrdTiposDocumentales;
use api\models\NivelGeografico1;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\RadiDocumentos;
use api\models\RadiDocumentosPrincipales;
use api\models\RadiRadicados;
use api\models\Roles;
use api\models\TiposIdentificacion;
use api\models\TiposPersonas;
use api\models\UserDetalles;
use api\models\UserPqrs;
use api\models\CgGeneral;
use api\models\CgFormulariosPqrsDetalle;
use api\models\CgEstados;

use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;
use api\modules\version1\controllers\radicacion\RadicadosController;
use frontend\models\ResendVerificationEmailForm;
use frontend\models\VerifyEmailForm;
use Yii;
use yii\base\InvalidArgumentException;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use frontend\models\LoginForm;
use frontend\models\PasswordResetRequestForm;
use frontend\models\ResetPasswordForm;
use frontend\models\SignupForm;
use frontend\models\ContactForm;
use yii\helpers\ArrayHelper;
use api\models\CgEncuestas;
use api\models\CgEncuestaPreguntas;
use api\models\ClienteEncuestas;
use api\models\EncuestaCalificaciones;
use api\models\CgEncuestaCalificacion;
use api\models\CgClasificacionPqrs;
use api\models\CgGeneroPqrs;
use api\models\CgRangoEdadPqrs;
use api\models\CgVulnerabilidadPqrs;
use api\models\CgGrupoEtnicoPqrs;
use api\models\CgActividadEconomicaPqrs;
use api\models\CgCondicionDiscapacidadPqrs;
use api\models\CgEstratoPqrs;
use api\models\CgGrupoInteresPqrs;
use api\models\CgGrupoSisbenPqrs;
use api\models\CgEscolaridadPqrs;

use api\models\CgTipoDesplazamientoPqrs;
use api\models\ClientesEtnias;
use api\models\CgTipoDiscapacidadPqrs;
use api\models\ClientesGrupoCaracterizacion;
use api\models\ClientesDiscapacidad;

use api\models\ngConfigs;

use frontend\controllers\RegistroPqrsController;
use frontend\models\RadiRadicadosForm;
use frontend\models\Anexos;
use api\models\RadiDetallePqrsAnonimo;
use api\modules\version1\controllers\pdf\PdfController;
use api\models\GdTrdDependencias;
use yii\helpers\FileHelper;
use kartik\mpdf\Pdf;
use PHPUnit\Util\Json;
use yii\helpers\Json as HelpersJson;

use Blocktrail\CryptoJSAES\CryptoJSAES;
use yii\helpers\Url;

/**
 * Site controller
 */
class BatchProcessesController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout', 'signup'],
                'rules' => [
                    [
                        'actions' => ['signup'],
                        'allow' => true,
                        'roles' => ['?'],
                    ],
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['GET'],
                    'request-password' => ['POST']
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions()
    {
        return [
            'error' => [
                'class' => 'yii\web\ErrorAction',
            ],
            'captcha' => [
                'class' => 'yii\captcha\CaptchaAction',
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
            ],
        ];
    }


    public function actionMassiveCloseExpedients()
    {
        # Fecha de proceso 
        $processDate = date('d-m-Y'); 
        
        # Fecha de proceso 
        $processDateConditional = date('Y-m-d'); 

        # Dias de cierre expediente
        $deadlineCloseExpedients = ngConfigs::findOne(['name' => 'deadlineCloseExpedients'])->value;
        if (!empty($deadlineCloseExpedients)){
            $deadlineCloseExpedients = intval($deadlineCloseExpedients);
        }else {
            $deadlineCloseExpedients = 3;
        }
        
        // Proyeccción de fecha para cierre de expediente según parametro 
        $fecha = RadicadosController::formatoFechaVencimiento($processDate, $deadlineCloseExpedients);
       
        // Cambia formato al front de D-M-Y a Y-M-D
        $fechaFormteada = date("Y-m-d", strtotime($fecha['formatoBaseDatos']));
        $fecha['formatoBaseDatos'] = $fechaFormteada;

        # Observación cierre de expediente
        $commitCloseExpedients = 'Se realiza cierre automático de expediente';

        $errorMessages = [];

        # Relacionamiento de los expedientes
        $relationFiles = GdExpedientes::find();

        $relationFiles->andwhere(['gdExpedientes.estadoGdExpediente' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $relationFiles->andwhere(['BETWEEN', 'gdExpedientes.fechaCierreGdExpediente', $processDateConditional, $fechaFormteada]);

        # Orden descendente para ver los últimos registros creados
        $relationFiles->orderBy(['gdExpedientes.idGdExpediente' => SORT_ASC]);

        # Limite de la consulta
        $modelRelation = $relationFiles->all();
       
        # Itera sobre cada registro y realiza proceso de cierre de expediente en caso de cumplir parametrización
        foreach ($modelRelation as $expediente) {
            $documentosExist = [];
            $errorMessages = [];
            $modelUserExpedient = User::findOne(['id' => $expediente->idUser]);
            
            // Realiza cierre automático de expediente y genera notificación (fecha proceso igual a fecha de cierre)
            if ($expediente->fechaCierreGdExpediente === $processDateConditional){
                $saveDataValid = true;
                $valid = true;
                $errors = [];
                $arrayModelExpedient = [];
                $observationExpedient = '';

                # Fecha de cierre del expediente  
                $generateDate = date('Y-m-d H:i:s');   
                
                # Fecha de cierre del expediente para el nombre deldocumento sin espacios
                $dateWithoutBlanks = date('Y-m-d_H_i_s');

                # Datos del usuario logueado
                $modelUserLogged = UserDetalles::findOne(['idUser' => $expediente->idUser]);
                $user = $modelUserLogged->nombreUserDetalles . ' ' . $modelUserLogged->apellidoUserDetalles;

                // $modelUserExpedient = User::findOne(['id' => $expediente->idUser]);
                // dd($modelUserExpedient->email);
                $modelDependence = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelUserExpedient->idGdTrdDependencia]);
                $dependence = $modelDependence->nombreGdTrdDependencia;

                $transaction = Yii::$app->db->beginTransaction();

                # Id del expediente
                $idExpedient = $expediente->idGdExpediente;

                # Observacion del cierre del expediente
                $observationForm = $commitCloseExpedients;

                # Se obtiene el tiempo central de la subserie
                $timeSubserie = $expediente->gdTrdSubserie->tiempoCentralGdTrdSubserie;

                # Se suma al año de la fecha central el tiempo de la subserie
                $year = date("Y", strtotime($expediente->tiempoCentralGdExpedientes . " + " . $timeSubserie . " year"));
                $dateExpedient = date($year . "-m-d H:i:s");

                # Se actualiza la fecha central del expediente con el calculo y el estado cerrado.
                $expediente->tiempoCentralGdExpedientes = $dateExpedient;
                $expediente->estadoGdExpediente = Yii::$app->params['statusExpedienteText']['Cerrado'];

                # Array donde contendrá del modelo del expediente cerrado
                $arrayModelExpedient[] = $expediente;

                if (!$expediente->save()) {
                    $saveDataValid = false;
                    $errorMessages[] = $expediente->getErrors();
                }

                # Información del usuario logueado.
                $modelUser = UserValidate::findOne(['id' => $expediente->idUser]);
              
                if (!is_null($modelUser)) {

                    $userFirma = UserDetalles::findOne(['idUser' => $expediente->idUser]);
                    if ($userFirma->firma == null) {
                        $errorMessages[] = Yii::t('app','notHaveSignature');
                    }

                    # Se realiza la consulta para obtener los ids del expediente de inclusion
                    $modelInclusion = GdExpedientesInclusion::findAll(['idGdExpediente' => $idExpedient]);

                    $idsInclusion = [];
                    foreach ($modelInclusion as $dataInclusion) {
                        $idsInclusion[] = $dataInclusion->idGdExpedienteInclusion;
                    }

                    # Se realiza la consulta en documentos para obtener su id.
                    $modelDocument = GdExpedienteDocumentos::findAll(['idGdExpediente' => $idExpedient]);

                    $idsDocument = [];
                    foreach ($modelDocument as $dataDocument) {
                        $idsDocument[] = $dataDocument->idGdExpedienteDocumento;
                    }

                    # Se realiza la consulta en indices según el documento cargado
                    if (count($idsInclusion) > 0 || count($idsDocument) > 0) {

                        $modelIndex = GdIndices::find()
                            ->where(['idGdExpedienteInclusion' => $idsInclusion])
                            ->orWhere(['idGdExpedienteDocumento' => $idsDocument]);
                        $modelIndex = $modelIndex->all();

                        # Se procede a actualizar los campos en la tabla de de indice                            
                        foreach ($modelIndex as $dataIndex) {

                            # Se inactiva todo los documentos del expediente y se actualiza la fecha firma en indices
                            $dataIndex->fechaFirmaGdIndice = date('Y-m-d');
                            $dataIndex->estadoGdIndice = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');

                            /** Procesar el errores de la fila */
                            if (!$dataIndex->save()) {

                                $transaction->rollBack();
                                $errorMessages[] = $dataIndex->getErrors();
                            }
                        }

                        /***  Log de Auditoria ***/
                        $logEvent = Yii::$app->params['eventosLogText']['closedExpedient'] . "{$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente}, se procederá a correr los tiempos de retención, con la siguiente observación: " . $observationForm;
                        HelperLog::logAdd(
                            false,
                            $modelUserExpedient->id, //Id user
                            $modelUserExpedient->username, //username
                            Yii::$app->controller->route, //Modulo
                            $logEvent, //texto para almacenar en el evento
                            [], //DataOld
                            [], //Data
                            array() //No validar estos campos
                        );
                        /***    Fin log Auditoria   ***/

                        /***    Log expediente  ***/
                        HelperLog::logAddExpedient(
                            $modelUserExpedient->id, //Id user
                            $modelUserExpedient->idGdTrdDependencia , // Id dependencia
                            $expediente->idGdExpediente, //Id expediente
                            Yii::$app->params['operacionExpedienteText']['CrearExpediente'], //Operación
                            $logEvent //observación
                        );
                        /***    Log expediente    ***/

                        # Se genera el pdf al cerrar el expediente
                        $pdfStructure = $this->createPdfClosedExpedient($modelIndex, $expediente, $user, $dependence, $generateDate, $modelUserExpedient);

                        $createPdf[] = $pdfStructure['html'];
                        $style = $pdfStructure['style'];
                    } else { 
                        # Sino significa que no hay información para el indice electrónico.
                        $valid = false;
                        $data = [Yii::t('app', 'errorIndexElectronic')];
                    }
                }

                # Si es falso significa que no genera un pdf del indice electrónico y cierra el expediente
                if ($valid == false) {
                    $transaction->commit();

                } else { 
                    # Cierra el expediente y genera el pdf
                    $pathClosedExpedient = Yii::$app->params['routeClosedExpedient'];
                    
                    # Verificar que la carpeta exista y crearla en caso de que no exista
                    $createDirectoryResponse = HelperBodega::createDirectory($pathClosedExpedient);
                    if (!$createDirectoryResponse['status']) {
                        $errorMessages[] = $createDirectoryResponse['errors'];
                    }

                    # Nombre del archivo del pdf
                    $fileName = 'indice_electronico_' . $dateWithoutBlanks . '.pdf';

                    $folder = 'tmp_docs';
                    # Se construye el pdf con mpdf
                    $path = dirname(dirname(Yii::getAlias('@webroot'))) . "/api/web/{$folder}/";

                    $generatePdf = PdfController::generatePdf($createPdf, $folder, $fileName, $style, 'L', $path);

                    if (!$generatePdf['status']) {
                        $transaction->rollBack();                        
                        $errorMessages[] = $generatePdf['errors'];
                    }

                    $tempPath = $generatePdf['rutaDocumento'];
                    HelperBodega::saveFile($pathClosedExpedient, $fileName, $tempPath);
                    $fullPath = "$pathClosedExpedient/$fileName";
                   
                    foreach ($arrayModelExpedient as &$expedient) {
                        $expedient->rutaCerrarGdExpediente = $fullPath;

                        if (!$expedient->save()) {
                            $transaction->rollBack();
                            @unlink($tempPath);
                            $errorMessages[] = $expedient->getErrors();
                        }

                        $documentName = explode('/', $fullPath)[1];

                        $basePath = dirname(__DIR__, 2);
                        $folder = $basePath . "/api/web/bodega/${pathClosedExpedient}";
                        $rutaDestino = str_replace('\\', '/', $folder);

                        $fileDirPath = "${folder}/{$documentName}";

                        // Verificar que el archivo exista para agregarlo al array de envio por correo al usuario
                        if (HelperBodega::exists($pathClosedExpedient, $documentName)) {
                            $documentosExist[] = $fileDirPath;                       
                        }
                    }

                    # Evaluar respuesta de datos guardados #
                    if ($saveDataValid == true) {
                        # Validación del archivo generado
                        if (file_exists($tempPath)) {
                            $transaction->commit();

                            //Lee el archivo dentro de una cadena en base 64
                            $dataFile = base64_encode(file_get_contents($tempPath));

                            @unlink($tempPath);

                        } else {

                            $transaction->rollBack();
                            $errorMessages[] = Yii::t('app', 'fileWithoutInformationClasification');
                        }

                    } else {
                        $transaction->rollBack();

                        @unlink($tempPath);
                    }
                }

                # Envia notificación a usuario
                $bodyMail = 'radicacion-html';
                $subject = 'sendMailNotificationSubjectExpedientClosed';
                $textBodyEmailTitle = "Expediente {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente} se ha cerrado automaticamente.";
                $textMessage = "Expediente {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente} ha sido cerrado automáticamente el día {$expediente->fechaCierreGdExpediente}. A partir de esta fecha comenzarán a correr los tiempos de retención establecidos en la tabla de retención documental.";
                $textBodyMessage = "<p>{$textMessage}</p>";
                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($expediente->idGdExpediente));
    
                $envioCorreo = HelperCorreo::envioAdjuntos($modelUserExpedient->email, $textBodyEmailTitle, $textBodyMessage, $bodyMail, $documentosExist, $dataBase64Params, $subject, '', false);
                
                if ($envioCorreo['status']) {
                    /***  Log de Auditoria ***/
                    $logEvent = "Se ha realizado envío de notificación al usuario: {$modelUserExpedient->username} con relación al cierre automático realizado del expediente: {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente}, con observacion: {$textMessage}";
                    HelperLog::logAdd(
                        false,
                        $modelUserExpedient->id, //Id user
                        $modelUserExpedient->username, //username
                        Yii::$app->controller->route, //Modulo
                        $logEvent, //texto para almacenar en el evento
                        [], //DataOld
                        [], //Data
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    /***    Log expediente  ***/
                    HelperLog::logAddExpedient(
                        $modelUserExpedient->id, //Id user
                        $modelUserExpedient->idGdTrdDependencia , // Id dependencia
                        $expediente->idGdExpediente, //Id expediente
                        Yii::$app->params['operacionExpedienteText']['CrearExpediente'], //Operación
                        $logEvent //observación
                    );
                    /***    Log expediente    ***/
                }  
            }
            // Genera notificación previa al cierre automático (fecha dentro de proyección dias de parametro)
            else{ 
                
                # Envia notificación a usuario
                $bodyMail = 'radicacion-html';
                $subject = 'sendMailNotificationCierreSubject';  
                $textBodyEmailTitle = "Expediente {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente} está proximo a ser cerrado automáticamente en la fecha {$expediente->fechaCierreGdExpediente}.";
                $textMessage = "Expediente {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente} se cerrara de forma automática el dia {$expediente->fechaCierreGdExpediente}, recuerde que para que esto pueda ejecutarse atomáticamente debe tener todos los radicados finalizados y a partir de la fecha de cierre empezarán a correr los tiempos de retención establecidos en la tabla de retención documental.";
                $textBodyMessage = "<p>{$textMessage}</p>";
                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($expediente->idGdExpediente));
    
                $envioCorreo = HelperCorreo::envioAdjuntos($modelUserExpedient->email, $textBodyEmailTitle, $textBodyMessage, $bodyMail, $documentosExist, $dataBase64Params, $subject, '', false);
                 
                if ($envioCorreo['status']) {
                    /***  Log de Auditoria ***/
                    $logEvent = "Se realiza envío de notificación al usuario: {$modelUserExpedient->username} previo al cierre automático de expediente: {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente}, con observacion: {$textMessage}";
                    HelperLog::logAdd(
                        false,
                        $modelUserExpedient->id, //Id user
                        $modelUserExpedient->username, //username
                        Yii::$app->controller->route, //Modulo
                        $logEvent, //texto para almacenar en el evento
                        [], //DataOld
                        [], //Data
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    /***    Log expediente  ***/
                    HelperLog::logAddExpedient(
                        $modelUserExpedient->id, //Id user
                        $modelUserExpedient->idGdTrdDependencia , // Id dependencia
                        $expediente->idGdExpediente, //Id expediente
                        Yii::$app->params['operacionExpedienteText']['CrearExpediente'], //Operación
                        $logEvent //observación
                    );
                    /***    Log expediente    ***/
                } 
            }

            // Se validan errores y se insertan en el log
            if (count($errorMessages) > 0){
                // Convertir array de errores en un solo string separado por comas o saltos de línea
                $errorLog = is_array($errorMessages) ? implode(" | ", flattenErrors($errorMessages)) : (string)$errorMessages;

                /***  Log de Auditoria ***/
                $logEvent = "Se presentaron los siguientes errores al momento de procesar el expediente {$expediente->nombreGdExpediente} - {$expediente->numeroGdExpediente}: {$errorLog}";
                HelperLog::logAdd(
                    false,
                    $modelUserExpedient->id, //Id user
                    $modelUserExpedient->username, //username
                    Yii::$app->controller->route, //Modulo
                    $logEvent, //texto para almacenar en el evento
                    [], //DataOld
                    [], //Data
                    array() //No validar estos campos
                );    
                /***    Fin log Auditoria   ***/

                /***    Log expediente  ***/
                HelperLog::logAddExpedient(
                    $modelUserExpedient->id, //Id user
                    $modelUserExpedient->idGdTrdDependencia , // Id dependencia
                    $expediente->idGdExpediente, //Id expediente
                    Yii::$app->params['operacionExpedienteText']['CrearExpediente'], //Operación
                    $logEvent //observación
                );
                /***    Log expediente    ***/
            }
            
        }
    }

    protected function findModel($id)
    {
        if (($model = GdExpedientes::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('The requested page does not exist.');
    }

    public function createPdfClosedExpedient($modelIndex, $modelExpedient, $user, $dependence, $generateDate, $modelUserExpedient)
    {
        $customerName = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;

        # Ruta de la imagen
        $imagePath = Yii::getAlias('@webroot') . "/" . 'img/' . Yii::$app->params['rutaLogoPdf'];

        # Nombre y numero del expediente
        $expedient = $modelExpedient->nombreGdExpediente . ' - ' . $modelExpedient->numeroGdExpediente;

        # Nombre de serie y subserie
        $serieSubserie = $modelExpedient->gdTrdSerie->nombreGdTrdSerie . ' - ' . $modelExpedient->gdTrdSubserie->nombreGdTrdSubserie;

        # FIRMA MECANICA 
        $modelUser = UserDetalles::findOne(['idUser' => $modelUserExpedient->id]);
        $firmaMecanica = '<img style="margin-top:1px;" height="90" width="150" src="'.$modelUser->firma .'">';

        # Estilo de la tabla
        $stylesheet = '
            table {
                border-collapse: collapse;
            }
            table, th, td {
                border: 1px solid black;
            }
            .wrap1{ 
                /* max-width: 200px; */
                white-space: nowrap;      /* CSS3 */  
                overflow:wrap; 
                font-size: 10px; 
            }
            footer {
                text-align: left;
                font-size: 10px;
            }
            ';

        $html =
            '<table class="wrap1">
                <tr>
                    <th rowspan="5" colspan ="5">
                        <img src=":rutaLogo" style="width:150px;">
                    </th>
                    <th colspan="8">ÍNDICE ELECTRÓNICO</th>
                </tr>  
                <tr>
                    <td colspan="8" style="text-align: center;">PROCESO GESTIÓN DOCUMENTAL - ENTIDAD :nombreCliente</td>
                </tr>            
                <tr>
                    <td colspan="8" style="text-align: center;">EXPEDIENTE: :expediente</td>
                </tr> 
                <tr>
                    <td colspan="8" style="text-align: center;">SERIE-SUBSERIE: :serieSubserie</td>
                </tr> 
                <tr>
                    <td colspan="8" style="text-align: center;">FECHA GENERACIÓN: :fechaGeneracion</td>
                </tr> 

                <tr>
                    <th>Índice contenido</th>
                    <th>Nombre documento</th>
                    <th>Tipo documental</th>
                    <th>Fecha documento</th>
                    <th>Fecha de inclusión</th>
                    <th>Valor de huella</th>
                    <th>Función resumen</th>
                    <th>Orden documento</th>
                    <th>Pág. Inicio</th>
                    <th>Pág. Final</th>
                    <th>Formato</th>
                    <th>Tamaño</th>
                    <th>Origen</th>
                </tr> 
            ';

        for ($i = 0; $i < count($modelIndex); $i++) {
            $html .= '
                    <tr>
                        <td>:indice' . $i . '</td>
                        <td>:documento' . $i . '</td>
                        <td>:tipoDocumental' . $i . '</td>
                        <td>:fechaDocumento' . $i . '</td>
                        <td>:fechaInclusion' . $i . '</td>
                        <td>:valorHuella' . $i . '</td>
                        <td>:funcionResumen' . $i . '</td>
                        <td>:orden' . $i . '</td>
                        <td>:paginaInicio' . $i . '</td>
                        <td>:paginaFinal' . $i . '</td>
                        <td>:formato' . $i . '</td>
                        <td>:tamano' . $i . '</td>
                        <td>:origen' . $i . '</td>
                    </tr>
                ';
        }

        $html .= '
                </table>
                <p>&nbsp;</p>
              
                <footer> 
                    <table class="table table-bordered">
                        <tbody>
                            <tr>
                                <td colspan="8" style="text-align: center;" > <b>Persona que cerró el expediente: </b>  :usuario </td>
                                <td rowspan="3"  style="text-align: center;"> <b>Firma Responsable:</b> <br> :FirmaResponsable </td>
                            </tr>
                        
                            <tr>
                                <td colspan="8" style="text-align: center;" > <b>Dependencia cerró expediente: </b>  :dependencia </td>
                            </tr>
                            
                            <tr>  
                                <td colspan="8"  style="text-align: center; line-height: 100px;">  <b>Fecha de cierre del expediente: </b>  :fechaCerrado  </td>
                            </tr>
                        </tbody>
                    </table>  
                </footer>
            <p>&nbsp;</p>';

        # Wildcard para el reemplazo en el html
        $token = array(
            ':rutaLogo',
            ':nombreCliente',
            ':expediente',
            ':serieSubserie',
            ':fechaGeneracion',
            ':usuario',
            ':dependencia',
            ':fechaCerrado',
            ':FirmaResponsable',
        );

        for ($i = 0; $i < count($modelIndex); $i++) {
            array_push($token, ':indice' . $i);
            array_push($token, ':documento' . $i);
            array_push($token, ':tipoDocumental' . $i);
            array_push($token, ':fechaDocumento' . $i);
            array_push($token, ':fechaInclusion' . $i);
            array_push($token, ':valorHuella' . $i);
            array_push($token, ':funcionResumen' . $i);
            array_push($token, ':orden' . $i);
            array_push($token, ':paginaInicio' . $i);
            array_push($token, ':paginaFinal' . $i);
            array_push($token, ':formato' . $i);
            array_push($token, ':tamano' . $i);
            array_push($token, ':origen' . $i);
        }

        # Valores para los wildcards
        $values = [
            $imagePath,
            $customerName,
            $expedient,
            $serieSubserie,
            $generateDate,
            $user,
            $dependence,
            $generateDate,
            $firmaMecanica,
        ];

        foreach ($modelIndex as $dataIndex) {

            array_push($values, $dataIndex->indiceContenidoGdIndice);
            array_push($values, $dataIndex->nombreDocumentoGdIndice);
            array_push($values, $dataIndex->gdTrdTipoDocumental->nombreTipoDocumental);
            array_push($values, $dataIndex->creacionDocumentoGdIndice);

            # Fecha inclusión
            if ($dataIndex->idGdExpedienteInclusion != null) {
                array_push($values, $dataIndex->gdExpedienteInclusion->creacionGdExpedienteInclusion);
            } elseif ($dataIndex->idGdExpedienteDocumento) {
                array_push($values, $dataIndex->gdExpedienteDocumento->creacionGdExpedienteDocumento);
            }

            array_push($values, $dataIndex->valorHuellaGdIndice);
            array_push($values, $dataIndex->funcionResumenGdIndice);
            array_push($values, $dataIndex->ordenDocumentoGdIndice);
            array_push($values, $dataIndex->paginaInicioGdIndice);
            array_push($values, $dataIndex->paginaFinalGdIndice);
            array_push($values, $dataIndex->formatoDocumentoGdIndice);
            array_push($values, $dataIndex->tamanoGdIndice);

            # Origen
            if (isset($dataIndex->origenGdIndice)) {
                array_push($values, Yii::$app->params['origenNumber'][$dataIndex->origenGdIndice]);
            }
        }

        $pdf = str_replace($token, $values, $html);

        return [
            'html' => $pdf,
            'style' => $stylesheet,
            'status' => 'OK',
        ];
    }

    function flattenErrors($errors) {
        $flattened = [];
        foreach ($errors as $error) {
            if (is_array($error)) {
                // Si el error es un array, lo descomponemos recursivamente
                $flattened = array_merge($flattened, flattenErrors($error));
            } else {
                // Si es un string, simplemente lo agregamos
                $flattened[] = $error;
            }
        }
        return $flattened;
    }
}