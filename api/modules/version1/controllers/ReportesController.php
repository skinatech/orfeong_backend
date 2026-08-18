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

namespace api\modules\version1\controllers;

use Yii;
use api\components\HelperDynamicForms;
use api\components\HelperLanguageSelector;
use api\components\HelperEncryptAes;
use api\components\HelperQueryDb;
use api\components\HelperRadicacion;
use api\components\HelperConsecutivo;
use api\models\Clientes;
use api\models\ClientesCiudadanosDetalles;
use api\models\GaHistoricoPrestamo;
use api\models\GdExpedientesInclusion;
use api\models\GdExpedientes;
use api\models\RadiEnvios;
use api\models\RadiLogRadicados;
use api\models\RadiRemitentes;
use api\models\CgReportes;
use api\models\RadiRadicadosDetallePqrs;
use api\models\RadiAcuseRecibo;
use api\models\RadiEnviosDevolucion;

use DateTime;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\VerbFilter;
use yii\filters\auth\CompositeAuth;
use api\components\HelperValidatePermits;
use api\models\CgRegionales;
use api\models\CgTransaccionesRadicados;
use api\models\GdTrdDependencias;
use api\models\RadiDocumentosPrincipales;
use api\models\RadiInformados;
use api\models\RadiRadicados;
use api\models\RadiRadicadosAsociados;
use api\models\RolesOperaciones;
use api\models\RolesTiposOperaciones;
use api\models\User;
use api\models\UserDetalles;
use api\models\RadiResponsables;
use api\models\views\ViewRadiCountByUser;
use api\models\views\ViewRadiResponseTime;
use api\models\CgEstados;
use api\models\CgGeneroPqrs;
use api\models\CgGrupoInteresPqrs;
use api\models\CgCondicionDiscapacidadPqrs;
use api\models\CgGrupoEtnicoPqrs;
use api\models\CgTrasladoCompetencia;
use api\models\CgClasificacionPqrs;
use api\models\CgCausaRequerimientoPqrs;
use api\models\CgValoresInstitucionales;
use api\models\RadiRadicadosDetalle;

use api\modules\version1\controllers\pdf\PdfController;
use yii\helpers\FileHelper;
use api\components\HelperGenerateExcel;
use api\models\CgEntidadesTrasladoRadicado;
use api\models\views\ViewRadiRespuestaParcial;
use api\models\CgRangoEdadPqrs;
use api\models\CgTipoDesplazamientoPqrs;

class ReportesController extends Controller{
    protected $path;

     /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        unset($behaviors['authenticator']);
        return [
            [
                'class' => 'yii\filters\ContentNegotiator',
                'only' => ['create', 'index', 'update'],
            ],
            'corsFilter' => [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'authenticator' => [
                'class' => CompositeAuth::class,
                'authMethods' => [
                    HttpBasicAuth::class,
                    HttpBearerAuth::class,
                    QueryParamAuth::class,
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'index-productivity'  => ['GET'],
                    'index-pqrs'  => ['GET'],
                    'index-mail-distribution'  => ['GET'],
                    'index-electronic-records'  => ['GET'],
                    'index-documentary-loans'  => ['GET'],
                    'index-form'  => ['GET'],
                    'index-radi-response-time' => ['GET'],
                    'generar-planilla' => ['GET'],
                    'index-radi-respuesta-parcial' => ['GET'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();

        $this->path = Yii::getAlias('@webroot') . "/" . Yii::$app->params['routeDownloads'] . "/" . "reportes/";
        if (!file_exists($this->path)) {
            if (!FileHelper::createDirectory($this->path, $mode = 0775, $recursive = true)) {
                return false;
            }
        }
    }

    public static function createFileToDownload($dataTitles, $dataFile, $type, $nameFile) {
        $typeFile = "";
        $responseReturn = [];

        $path = Yii::getAlias('@webroot') .
            "/" . Yii::$app->params['routeDownloads'] .
            "/" . "reportes" .
            "/" . $type . "/";

        /*** Validar creación de la carpeta***/
        if (!file_exists($path)) {
            if (!FileHelper::createDirectory($path, $mode = 0775, $recursive = true)) {
                return false;
            }
        }
        /*** Fin Validar creación de la carpeta***/

        if ($type === 'pdf') {
            $typeFile = ".pdf";
            $dataUser = [
                'nombre' => '',
                'cargo'  => '',
                'fecha'  => date("Y-m-d H:i A")
            ];
            $footer = Yii::t('app','footerFormatoUnicoInv');
    
            $dataCreateFile = array('titles' => $dataTitles, 'data' => $dataFile);

            PdfController::generar_pdf_formatoh('GestiondeReportes','createFileReport', $nameFile, $path, $dataCreateFile, [], $dataUser, $footer);
        }

        if ($type === 'xlsx' || $type === 'csv') {
            $typeFile = "." .$type;
            $responseReturn = HelperGenerateExcel::generateReporte($path, $nameFile, $dataTitles, $dataFile, ($type === 'xlsx') ? 'Xlsx' : 'Csv');
        }

        if(file_exists($path . $nameFile . $typeFile)) {
            $pathFile = $path . $nameFile . $typeFile;
        } else {
            return false;
        }

        return array('return' => $responseReturn, 'path' => $pathFile);
    }

    /**
     * Lists all reporte productividad.
     * @return mixed
     */
    public function actionIndexProductivity($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {

                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] = $info;
                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de productividad
        $relationFile =  RadiLogRadicados::find();
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesRemitentes', ['userDetallesRemitentes' => 'idUser', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesCreador', ['userDetallesCreador' => 'idUser', 'radiRadicados' => 'user_idCreador']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['radiRadicados' => 'idRadiRadicado', 'cgTrasladoCompetencia' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicadosDetalle', ['radiRadicados' => 'idRadiRadicado', 'radiRadicadosDetalle' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias AS DepedenciaCreadora', ['DepedenciaCreadora' => 'idGdTrdDependencia', 'radiRadicados' => 'idTrdDepeUserCreador']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgTransaccionesRadicados', ['cgTransaccionesRadicados' => 'idCgTransaccionRadicado', 'radiLogRadicados' => 'idTransaccion']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgMediosRecepcion', ['cgMediosRecepcion' => 'idCgMedioRecepcion', 'radiRadicados' => 'idCgMedioRecepcion']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdTiposDocumentales', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'radiRadicados' => 'idTrdTipoDocumental']);
        $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'radiRadicados.creacionRadiRadicado AS filingDate', 'radiRadicados.fechaVencimientoRadiRadicados AS expirationDate', 
                new \yii\db\Expression("CASE WHEN radiRemitentes.idTipoPersona = 3 THEN CONCAT(userDetallesRemitentes.nombreUserDetalles, ' ', userDetallesRemitentes.apellidoUserDetalles) ELSE CONCAT(clientes.nombreCliente, ' ', clientes.primerApellidoCliente) END AS senderName"),
                "gdTrdDependencias.nombreGdTrdDependencia AS processingDependency", "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS processingUser",
                "DepedenciaCreadora.nombreGdTrdDependencia AS creatorDependency", "CONCAT(userDetallesCreador.nombreUserDetalles, ' ', userDetallesCreador.apellidoUserDetalles) AS creatorUser",
                'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'gdTrdTiposDocumentales.nombreTipoDocumental AS documentaryType', 'cgMediosRecepcion.nombreCgMedioRecepcion AS receptionType', "CONCAT(cgEstados.texto, ' - ', cgTransaccionesRadicados.titleCgTransaccionRadicado) AS estado",
                'radiRadicados.estadoRadiRadicado AS status', 'radiLogRadicados.idRadiLogRadicado AS id']);
        $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']);

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]);
                    break;
                case 'user_idTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]);
                    break;
                case 'idCgTipoRadicado':
                case 'idCgMedioRecepcion':
                case 'idTrdTipoDocumental': 
                case 'idTrdDepeUserCreador':
                case 'user_idCreador':
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'idTransaccion':
                    $relationFile->andWhere(['IN', 'radiLogRadicados.' . $field, $value]);
                break; 
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                // case 'caseNumber':
                //     $relationFile->andWhere(['radiRadicadosDetalle.' . $field =>  $value]);
                // break;
            }
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'cgTiposRadicados.nombreCgTipoRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia','radiLogRadicados.fechaRadiLogRadicado',
            'radiLogRadicados.observacionRadiLogRadicado', 'cgEstados.texto', 'cgTransaccionesRadicados.titleCgTransaccionRadicado', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 'radiRemitentes.idTipoPersona',]);
        $relationFile->orderBy(['radiLogRadicados.idRadiLogRadicado' => SORT_DESC]);         

        if (is_array($request) && isset($request['typeDownload'])) {

                //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }

            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {
                unset($item['id']);
                unset($item['status']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'productividad_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'productividad_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'productividad_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {

            # Limite de la consulta
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) { 
                
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                
                $dataRelation['trasladoCompetencia'] = "";

                $dataList[$total] = $dataRelation;

                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteProductivo');            
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de distribución de correspondencia.
     * @return mixed
     */
    public function actionIndexMailDistribution($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de distribución de correspondencia
        $relationSending =  RadiEnvios::find();    
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiEnvios' => 'idRadiRadicado']);         
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']); 
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'radiEnviosDevolucion', ['radiEnviosDevolucion' => 'idRadiEnvio', 'radiEnvios' => 'idRadiEnvio']); 
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'cgProveedores', ['cgProveedores' => 'idCgProveedor', 'radiEnvios' => 'idCgProveedores']);
            $relationSending = HelperQueryDb::getQuery('leftJoin', $relationSending, 'cgEstados', ['cgEstados' => 'estado', 'radiEnvios' => 'estadoRadiEnvio']);

            $relationSending->select(['cgTiposRadicados.nombreCgTipoRadicado AS typeFiled', 'radiRadicados.numeroRadiRadicado AS fileNumber', 'radiRadicados.asuntoRadiRadicado AS subject', 'cgProveedores.nombreCgProveedor AS providerName',
                'radiRadicados.creacionRadiRadicado AS filingDate', 'radiEnvios.numeroGuiaRadiEnvio AS deliveryNumber', 'cgEstados.texto AS estado', 'radiEnvios.idRadiEnvio AS id', 'radiEnvios.estadoRadiEnvio AS status', 'radiEnvios.creacionRadiEnvio AS creacionRadiEnvio']);

            $relationSending = $relationSending->where(['radiRadicados.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'ListoEnvio')]);   
            $relationSending->andWhere(['cgEstados.componente' => 'statusTodoText']);            

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationSending->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationSending->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationSending->andWhere(['>=', 'radiEnvios.creacionRadiEnvio', trim($value) .  Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationSending->andWhere(['<=', 'radiEnvios.creacionRadiEnvio', trim($value) .  Yii::$app->params['timeEnd']]);
                break;
                case 'estadoRadiEnvio':
                case 'idCgProveedores':                 
                    $relationSending->andWhere(['IN', 'radiEnvios.'. $field, $value]);
                break;
                case 'idCgMotivoDevolucion':
                    $relationSending->andWhere(['IN', 'radiEnviosDevolucion.'.$field, $value]);
                break;
                case 'idCgTipoRadicado':                 
                    $relationSending->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                default: //numero guia
                    $relationSending->andWhere([Yii::$app->params['like'], 'radiEnvios.' . $field, $value]);
                break; 
            }                
        }

        # No repetir radicados
        $relationSending->groupBy(['radiRadicados.idRadiRadicado']); 

        # Orden descendente para ver los últimos registros creados
        $relationSending->orderBy(['radiEnvios.idRadiEnvio' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationSending->limit($limitRecords);
            $modelRelation = $relationSending->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }

            // Usamos array_map para procesar la columna que se necesita un validacion necesaria
            $modelRelation = array_map(function($item) {
                $item["dateSending"] = ''; $item["dateDeliver"] = ''; $item["dateReturned"] = ''; $item["reasonReturn"] = '';
                //asigna nuevos campos para las fechas
                switch($item['status']){
                    case CgEstados::getCodigoEstado('statusTodoText', 'PendienteEntrega'):
                        $item["dateSending"] = $item['creacionRadiEnvio'];

                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'Entregado'):
                        $item["dateDeliver"] = $item['creacionRadiEnvio'];
                    break;
                    
                    case CgEstados::getCodigoEstado('statusTodoText','Devuelto'):
                        $item["dateReturned"] = $item['creacionRadiEnvio'];

                        # Se obtiene el nombre del motivo de devolución  
                        $radiEnviosDevolucion = RadiEnviosDevolucion::findOne(['idRadiEnvio' => $item['id']]);
                        $item["reasonReturn"] =  $radiEnviosDevolucion->idCgMotivoDevolucion0->nombreCgMotivoDevolucion;
                    break;
                }
                //elimina campos indevidos
                unset($item['id']); unset($item['status']); unset($item['creacionRadiEnvio']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'distribucionCorrespondencia_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'distribucionCorrespondencia_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'distribucionCorrespondencia_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {

            # Limite de la consulta
            $relationSending->limit($limitRecords);
            $modelRelation = $relationSending->asArray()->all();
            $total = 0;


            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);
        
            foreach($modelRelation as $dataRelation) {  

                $dataRelation["dateSending"] = ''; $dataRelation["dateDeliver"] = ''; $dataRelation["dateReturned"] = ''; $dataRelation["reasonReturn"] = ''; 
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0; 
                        

                switch($dataRelation['status']){
                    case CgEstados::getCodigoEstado('statusTodoText', 'PendienteEntrega'):
                        $dataRelation["dateSending"] = $dataRelation['creacionRadiEnvio'];

                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'Entregado'):
                        $dataRelation["dateDeliver"] = $dataRelation['creacionRadiEnvio'];
                    break;
                    
                    case CgEstados::getCodigoEstado('statusTodoText','Devuelto'):
                        $dataRelation["dateReturned"] = $dataRelation['creacionRadiEnvio'];

                        # Se obtiene el nombre del motivo de devolución  
                        $radiEnviosDevolucion = RadiEnviosDevolucion::findOne(['idRadiEnvio' => $dataRelation['id']]);
                        $dataRelation["reasonReturn"] =  $radiEnviosDevolucion->idCgMotivoDevolucion0->nombreCgMotivoDevolucion;
                    break;
                }

                # Listado de informacion
                $dataList[$total] = $dataRelation;       
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }
            
            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteCorrespondencia');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de radicados PQRS.
     * @return mixed
     */
    public function actionIndexPqrs($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } elseif ($key == 'fechaVenciInicial' || $key == 'fechaVenciFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif( $info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de radicados PQRS
        // Ajuste en qry general para visualizar información de radicados PQRS en reporte
        $relationFile =  RadiRadicados::find();
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesRemitentes', ['userDetallesRemitentes' => 'idUser', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgMediosRecepcion', ['cgMediosRecepcion' => 'idCgMedioRecepcion', 'radiRadicados' => 'idCgMedioRecepcion']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'gdTrdTiposDocumentales', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'radiRadicados' => 'idTrdTipoDocumental']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgRegionales', ['gdTrdDependencias' => 'idCgRegional', 'cgRegionales' => 'idCgRegional']);

        $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'radiRadicados.creacionRadiRadicado AS filingDate', "cgEstados.texto AS filingStatus", 'radiRadicados.asuntoRadiRadicado AS subject',
                new \yii\db\Expression("CASE WHEN radiRemitentes.idTipoPersona = 3 THEN CONCAT(userDetallesRemitentes.nombreUserDetalles, ' ', userDetallesRemitentes.apellidoUserDetalles) ELSE CONCAT(clientes.nombreCliente, ' ', clientes.primerApellidoCliente) END AS senderName"),
                'cgMediosRecepcion.nombreCgMedioRecepcion AS receptionType', 'cgRegionales.nombreCgRegional AS responsibleDependencyRegional', 'gdTrdTiposDocumentales.nombreTipoDocumental AS documentType', "gdTrdDependencias.nombreGdTrdDependencia AS responsibleDependency", 
                "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS responsibleUser", 'radiRemitentes.idRadiPersona AS idRadiPersona', 'radiRadicados.idRadiRadicado AS id', 'radiRadicados.tipoPermisoRadiRadicado AS tipoPermisoRadiRadicado']);
        $relationFile->where(['idCgTipoRadicado' => Yii::$app->params['idCgTipoRadicado']['radiPqrs']]);
        $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']); 

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'numeroRadiRadicado':
                case 'asuntoRadiRadicado':
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                    break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break;
                case 'idCgMedioRecepcion':                           
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);                    
                break;
                // case 'idCgTipeOrigen':
                //     $relationFile->andWhere(['IN', 'clientesCiudadanosDetalles.tipeOrigenClienteCiudadanoDetalle', $value]);
                // break; 
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $value]);
                break;
                case 'numeroDocumentoCliente': //documento identidad del remitente
                    $relationFile->andWhere([Yii::$app->params['like'], 'clientes.' . $field, trim($value)]);
                break;    
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia', 'cgEstados.texto', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 'radiRemitentes.idTipoPersona']);
        $relationFile->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]); 
        
        if (is_array($request) && isset($request['typeDownload'])) {
            
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }

            // Usamos array_map para procesar la columna que se necesita un validacion necesaria
            $modelRelation = array_map(function($item) {

                $item["originType"] = "Usuario Externo"; $item["requirement"] = "sin informacion"; $item["clasification"] = "sin informacion";
                $item["numberResponse"] = ""; $item["dateResponse"] = ""; $item["daysResponse"] = ""; $item["valueInstitute"] = "sin informacion";

                //informacion del cliente
                $modelCliente = Clientes::findOne(['idCliente' => $item['idRadiPersona']]);
                $modelRadiDetallesPqrs = RadiRadicadosDetallePqrs::findOne(['idRadiRadicado' => $item['id']]);
                if ($modelCliente) {
                    $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelCliente->idCliente]);
                    if ($modelClienteCiudadano && $modelClienteCiudadano->tipeOrigenClienteCiudadanoDetalle == 1){
                        $item["originType"] = "Usuario Interno";
                    }
                }

                if (!empty($modelRadiDetallesPqrs)) {
                    $modelCgCuasaRequerimientoPqrs = CgCausaRequerimientoPqrs::findOne(['idCgCausaRequerimientoPqrs' => $modelRadiDetallesPqrs->idCgCausaRequerimientoPqrs]);
                    if($modelCgCuasaRequerimientoPqrs){ $item["requirement"] = $modelCgCuasaRequerimientoPqrs->nombreCgCausaRequerimientoPqrs; }

                    $modelCgClasificacionPqrs = CgClasificacionPqrs::findOne(['idCgClasificacionPqrs' => $modelRadiDetallesPqrs->idCgClasificacionPqrs]);
                    if(!empty($modelCgClasificacionPqrs)){ 
                        $item["clasification"] = $modelCgClasificacionPqrs->nombreCgClasificacionPqrs; 

                        $modelValoresInstitucionales = CgValoresInstitucionales::findOne(['idCgClasificacionPqrs' => $modelCgClasificacionPqrs->idCgClasificacionPqrs]);
                        if (!empty($modelValoresInstitucionales)) {
                            $item["valueInstitute"] = $modelValoresInstitucionales->nombreCgValoresInstitucionales;
                        }
                    }
                }

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $item['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$item['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$item['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$item['id']])){
                        $item["numberResponse"] = ltrim(implode(", ",$associatedNumber[$item['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $item['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $item["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($item["filingDate"])){
                            $item["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($item["dateResponse"], $item["filingDate"]);
                            $item["daysResponse"] = (int) $item["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $item['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $item["filingStatus"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                }
                $item["tipoPermisoRadiRadicado"] = CgEstados::getTextoEstado('tipoPermisoRadicado', $item["tipoPermisoRadiRadicado"]);

                //elimina campos indevidos
                unset($item['id']); unset($item['idRadiPersona']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'radicadosPqrs_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'radicadosPqrs_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'radicadosPqrs_' . Yii::$app->user->identity->id);
            }
                
            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            # Limite de la consulta
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  

                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0; 
                $dataRelation["originType"] = "Usuario Externo"; $dataRelation["requirement"] = "sin información"; $dataRelation["clasification"] = "sin información";
                $dataRelation["valueInstitute"] = "sin información"; $dataRelation["numberResponse"] = ""; $dataRelation["dateResponse"] = ""; $dataRelation["daysResponse"] = "";

                //informacion del cliente
                $modelCliente = Clientes::findOne(['idCliente' => $dataRelation['idRadiPersona']]);
                $modelRadiDetallesPqrs = RadiRadicadosDetallePqrs::findOne(['idRadiRadicado' => $dataRelation['id']]);
                if ($modelCliente) {
                    $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelCliente->idCliente]);
                    if ($modelClienteCiudadano && $modelClienteCiudadano->tipeOrigenClienteCiudadanoDetalle == 1){
                        $dataRelation["originType"] = "Usuario Interno";
                    }
                }

                if (!empty($modelRadiDetallesPqrs)) {
                    $modelCgCuasaRequerimientoPqrs = CgCausaRequerimientoPqrs::findOne(['idCgCausaRequerimientoPqrs' => $modelRadiDetallesPqrs->idCgCausaRequerimientoPqrs]);
                    if($modelCgCuasaRequerimientoPqrs){ $dataRelation["requirement"] = $modelCgCuasaRequerimientoPqrs->nombreCgCausaRequerimientoPqrs; }

                    $modelCgClasificacionPqrs = CgClasificacionPqrs::findOne(['idCgClasificacionPqrs' => $modelRadiDetallesPqrs->idCgClasificacionPqrs]);
                    if(!empty($modelCgClasificacionPqrs)){ 
                        $dataRelation["clasification"] = $modelCgClasificacionPqrs->nombreCgClasificacionPqrs; 

                        $modelValoresInstitucionales = CgValoresInstitucionales::findOne(['idCgClasificacionPqrs' => $modelCgClasificacionPqrs->idCgClasificacionPqrs]);
                        if (!empty($modelValoresInstitucionales)) {
                            $dataRelation["valueInstitute"] = $modelValoresInstitucionales->nombreCgValoresInstitucionales;
                        }
                    }
                }
                
                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $dataRelation['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$dataRelation['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$dataRelation['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$dataRelation['id']])){
                        $dataRelation["numberResponse"] = ltrim(implode(", ",$associatedNumber[$dataRelation['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $dataRelation['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $dataRelation["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($dataRelation["filingDate"])){
                            $dataRelation["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($dataRelation["dateResponse"], $dataRelation["filingDate"]);
                            $dataRelation["daysResponse"] = (int) $dataRelation["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $dataRelation['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $dataRelation["filingStatus"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                }
                $dataRelation["tipoPermisoRadiRadicado"] = CgEstados::getTextoEstado('tipoPermisoRadicado', $dataRelation["tipoPermisoRadiRadicado"]);

                # Listado de informacion
                $dataList[$total] = $dataRelation;
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReportePqrs');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de expedientes electrónicos.
     * @return mixed
     */
    public function actionIndexElectronicRecords($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif( trim($info) != '' ){
                                $dataWhere[$key] = $info;
                            }                          
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de expedientes electronicos
        $relationRecord =  GdExpedientesInclusion::find();
        $relationRecord = HelperQueryDb::getQuery('innerJoin', $relationRecord, 'gdExpedientes', ['gdExpedientes' => 'idGdExpediente', 'gdExpedientesInclusion' => 'idGdExpediente']);    

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationRecord->andWhere(['>=', 'gdExpedientes.fechaProcesoGdExpediente', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationRecord->andWhere(['<=', 'gdExpedientes.fechaProcesoGdExpediente', trim($value) . Yii::$app->params['timeEnd']]);
                break;                
                case 'idGdTrdDependencia':                 
                case 'idUser':                 
                case 'idGdTrdSerie':                 
                case 'idGdTrdSubserie':    
                case 'estadoGdExpediente':             
                    $relationRecord->andWhere(['IN', 'gdExpedientes.'. $field, $value]);
                break;  
                 case 'nombreGdExpediente':  
                 case 'numeroGdExpediente':             
                    $relationRecord->andWhere(['IN', 'gdExpedientes.'. $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationRecord->orderBy(['gdExpedientesInclusion.idGdExpedienteInclusion' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationRecord->all();
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  
                        
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idGdExpedienteInclusion)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'              => $dataBase64Params,
                    'id'                => $dataRelation->idGdExpedienteInclusion,
                    'expedientNumber'   => $dataRelation->gdExpediente->numeroGdExpediente,
                    'expedientName'   => $dataRelation->gdExpediente->nombreGdExpediente,
                    'serieName'         => $dataRelation->gdExpediente->gdTrdSerie->nombreGdTrdSerie, 
                    'subserieName'      => $dataRelation->gdExpediente->gdTrdSubserie->nombreGdTrdSubserie, 
                    'processDate'       => $dataRelation->gdExpediente->fechaProcesoGdExpediente,
                    'dependency'        => $dataRelation->gdExpediente->gdTrdDependencia->nombreGdTrdDependencia,
                    'userDependency'    => $dataRelation->gdExpediente->user->userDetalles->nombreUserDetalles.' '.$dataRelation->gdExpediente->user->userDetalles->apellidoUserDetalles,
                    'estado'            => CgEstados::getTextoEstado('statusTodoText', $dataRelation->gdExpediente->estadoGdExpediente),
                    'status'            => $dataRelation->gdExpediente->estadoGdExpediente,
                    'recordsCount'    => count($dataRelation->gdExpediente->gdExpedientesInclusion),
                    'rowSelect'         => false,
                    'idInitialList'     => 0
                );                
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'expedientesElectronicos_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationRecord->all();
            $relationRecord->limit($limitRecords);
            $modelRelation = $relationRecord->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  
                        
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idGdExpedienteInclusion)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'              => $dataBase64Params,
                    'id'                => $dataRelation->idGdExpedienteInclusion,
                    'expedientNumber'   => $dataRelation->gdExpediente->numeroGdExpediente,
                    'expedientName'   => $dataRelation->gdExpediente->nombreGdExpediente,
                    'serieName'         => $dataRelation->gdExpediente->gdTrdSerie->nombreGdTrdSerie, 
                    'subserieName'      => $dataRelation->gdExpediente->gdTrdSubserie->nombreGdTrdSubserie, 
                    'processDate'       => $dataRelation->gdExpediente->fechaProcesoGdExpediente,
                    'dependency'        => $dataRelation->gdExpediente->gdTrdDependencia->nombreGdTrdDependencia,
                    'userDependency'    => $dataRelation->gdExpediente->user->userDetalles->nombreUserDetalles.' '.$dataRelation->gdExpediente->user->userDetalles->apellidoUserDetalles,             
                    'estado'            => CgEstados::getTextoEstado('statusTodoText', $dataRelation->gdExpediente->estadoGdExpediente),
                    'status'            => $dataRelation->gdExpediente->estadoGdExpediente,
                    'recordsCount'    => count($dataRelation->gdExpediente->gdExpedientesInclusion),
                    'rowSelect'         => false,
                    'idInitialList'     => 0
                ); 
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }
            
            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteExpediente');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de prestamo documental.
     * @return mixed
     */
    public function actionIndexDocumentaryLoans($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de préstamo documental
        $relationLoan = RadiRadicados::find()
            ->innerJoin('gdExpedientesInclusion', 'radiRadicados.idRadiRadicado = gdExpedientesInclusion.idRadiRadicado')
            ->innerJoin('gaPrestamos', 'gdExpedientesInclusion.idGdExpedienteInclusion = gaPrestamos.idGdExpedienteInclusion')
            ->innerJoin('gaHistoricoPrestamo', 'gaPrestamos.idGaPrestamo = gaHistoricoPrestamo.idGaPrestamo')
        ->groupBy('radiRadicados.idRadiRadicado');

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {
            switch ($field) {
                case 'idTipoPrestamoGaPrestamo':
                case 'idGdTrdDependencia':
                case 'idUser':
                    $relationLoan->andWhere(['IN', 'gaPrestamos.' . $field, $value]);
                    break;
                case 'fechaInicial':
                    $relationLoan->andWhere(['>=', 'gaHistoricoPrestamo.fechaGaHistoricoPrestamo', trim($value) . Yii::$app->params['timeStart']]);
                    break;
                case 'fechaFinal':
                    $relationLoan->andWhere(['<=', 'gaHistoricoPrestamo.fechaGaHistoricoPrestamo', trim($value) . Yii::$app->params['timeEnd']]);
                    break;
            }
        }

        # Orden descendente para ver los últimos registros creados
        // $relationLoan->orderBy(['gaHistoricoPrestamo.idGaHistoricoPrestamo' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationLoan->all();

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);
            $total = 0;
            
            $arrayData = [];
            $lastModel;

            # Fechas de creación segun estado
            $requestDate = '';      //Fecha de solicitud
            $returnedDate = '';     //Fecha de devolución
            $approvedDate = '';     //Fecha de aprobación
            $canceledDate = '';     //Fecha de cancelado 

            foreach($modelRelation as $i => $dataRelation) {  
                # Consulta para el reporte de prestamo documental
                $modelGdExpedientesInclusion = GaHistoricoPrestamo::find()
                ->innerJoin('gaPrestamos', 'gaPrestamos.idGaPrestamo = gaHistoricoPrestamo.idGaPrestamo')
                ->innerJoin('gdExpedientesInclusion', 'gdExpedientesInclusion.idGdExpedienteInclusion = gaPrestamos.idGdExpedienteInclusion')
                ->where(['gdExpedientesInclusion.idRadiRadicado' => $dataRelation->idRadiRadicado])->all();


                foreach($modelGdExpedientesInclusion as $i => $dataRelationModel) {
                    
                    switch($dataRelationModel->estadoGaHistoricoPrestamo){
                        case CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo'):
                            # Fecha en solicitud
                            if ($requestDate === '') { // Solo asignar si no ha sido asignada previamente
                                $requestDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $requestDate;
                            }
                        break;                 
                
                        case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoAprobado'):
                            # Fecha de aprobación
                            if ($approvedDate === '') { // Solo asignar si no ha sido asignada previamente
                                $approvedDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $approvedDate;
                            }
                        break;
                
                        case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoDevuelto'):
                            # Fecha de devolución
                            if ($returnedDate === '') { // Solo asignar si no ha sido asignada previamente
                                $returnedDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $returnedDate;
                            }
                        break;
                
                        case CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado'):
                            # Fecha de cancelación
                            if ($canceledDate === '') { // Solo asignar si no ha sido asignada previamente
                                $canceledDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $canceledDate;
                            }
                        break;
                    }

                    $lastModel = $dataRelationModel;
                } 
                
                $daysDifference = [];
        
                if(is_array($arrayData)) {
    
                    # Iteración de array de fechas para el calculo de dias de diferencia entre estados
                    foreach($arrayData as $idPrestamo => $value){
    
                        if(isset($value[CgEstados::getCodigoEstado('statusTodoText','SolicitudPrestamo')])){
                            $date1 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo')]);
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')])){                   
                                $date2 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')]);
            
                                $diff = $date1->diff($date2);
                                $daysDifference[$idPrestamo][] = 'Solicita - Aprueba: ('. $diff->days.')';
                            } 
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado')])){
                                $date3 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado')]);
            
                                $diff = $date1->diff($date3);
                                $daysDifference[$idPrestamo][] = 'Solicita - Cancela: ('.$diff->days.')';
                            }
            
                        } else {
                            $daysDifference[$idPrestamo][] = '';
                        }
            
                        if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')])){
                            $date2 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')]);
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoDevuelto')])){                   
                                $date4 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoDevuelto')]);
            
                                $diff = $date2->diff($date4);
                                $daysDifference[$idPrestamo][] = 'Aprueba - Devuelve: ('.$diff->days.')';
                            } 
            
                        } else {
                            $daysDifference[$idPrestamo][] = '';
                        }
                    }
                }         
    
                $difference = '';
    
                # Dias de diferencia entre fechas
                $difference = isset($daysDifference[$lastModel->idGaPrestamo])
                ? implode(", ", $daysDifference[$lastModel->idGaPrestamo])
                : '';
    
                switch($lastModel->estadoGaHistoricoPrestamo){
                    case CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo'):
                        # Fecha en solicitud
                        $requestDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;                

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoAprobado'):
                        # Fecha de aprobación
                        $approvedDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoDevuelto'):
                        # Fecha de devolución
                        $returnedDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoCancelado'):
                        # Fecha de cancelación
                        $canceledDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;
                }          
                            
    
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($lastModel->idGaHistoricoPrestamo)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'              => $dataBase64Params,
                    'id'                => $dataRelation->idRadiRadicado,    
                    'fileNumber'        => $dataRelation->numeroRadiRadicado,
                    'subject'           => $dataRelation->asuntoRadiRadicado,
                    'loanType'          => CgEstados::getTextoEstado('statusLoanTypeText', $lastModel->idGaPrestamo0->idTipoPrestamoGaPrestamo), 
                    'requestDate'       => $requestDate,
                    'returnedDate'      => $returnedDate,
                    'approvedDate'      => $approvedDate,
                    'canceledDate'      => $canceledDate,
                    'daysDifference'    => $difference,      
                    'dependencyLoan'    => $lastModel->idGaPrestamo0->idGdTrdDependencia0->nombreGdTrdDependencia,
                    'userLoan'          => $lastModel->idGaPrestamo0->idUser0->userDetalles->nombreUserDetalles.' '.$lastModel->idGaPrestamo0->idUser0->userDetalles->apellidoUserDetalles,
                    'rowSelect'         => false,
                    'idInitialList'     => 0
                );  

                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }                
                   
            }
      

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'prestamosDocumental_' . Yii::$app->user->identity->id);
            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationLoan->all();
            $relationLoan->limit($limitRecords);
            // return $relationLoan->createCommand()->getRawSql();
            $modelRelation = $relationLoan->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            $arrayData = [];
            $lastModel;

            # Fechas de creación segun estado
            $requestDate = '';      //Fecha de solicitud
            $returnedDate = '';     //Fecha de devolución
            $approvedDate = '';     //Fecha de aprobación
            $canceledDate = '';     //Fecha de cancelado 

            foreach($modelRelation as $i => $dataRelation) {  
                # Consulta para el reporte de prestamo documental
                $modelGdExpedientesInclusion = GaHistoricoPrestamo::find()
                ->innerJoin('gaPrestamos', 'gaPrestamos.idGaPrestamo = gaHistoricoPrestamo.idGaPrestamo')
                ->innerJoin('gdExpedientesInclusion', 'gdExpedientesInclusion.idGdExpedienteInclusion = gaPrestamos.idGdExpedienteInclusion')
                ->where(['gdExpedientesInclusion.idRadiRadicado' => $dataRelation->idRadiRadicado])->all();


                foreach($modelGdExpedientesInclusion as $i => $dataRelationModel) {
                    
                    switch($dataRelationModel->estadoGaHistoricoPrestamo){
                        case CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo'):
                            # Fecha en solicitud
                            if ($requestDate === '') { // Solo asignar si no ha sido asignada previamente
                                $requestDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $requestDate;
                            }
                        break;                 
                
                        case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoAprobado'):
                            # Fecha de aprobación
                            if ($approvedDate === '') { // Solo asignar si no ha sido asignada previamente
                                $approvedDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $approvedDate;
                            }
                        break;
                
                        case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoDevuelto'):
                            # Fecha de devolución
                            if ($returnedDate === '') { // Solo asignar si no ha sido asignada previamente
                                $returnedDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $returnedDate;
                            }
                        break;
                
                        case CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado'):
                            # Fecha de cancelación
                            if ($canceledDate === '') { // Solo asignar si no ha sido asignada previamente
                                $canceledDate = $dataRelationModel->fechaGaHistoricoPrestamo;
                                $arrayData[$dataRelationModel->idGaPrestamo][$dataRelationModel->estadoGaHistoricoPrestamo] = $canceledDate;
                            }
                        break;
                    }

                    $lastModel = $dataRelationModel;
                } 
                
                $daysDifference = [];
        
                if(is_array($arrayData)) {
    
                    # Iteración de array de fechas para el calculo de dias de diferencia entre estados
                    foreach($arrayData as $idPrestamo => $value){
    
                        if(isset($value[CgEstados::getCodigoEstado('statusTodoText','SolicitudPrestamo')])){
                            $date1 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo')]);
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')])){                   
                                $date2 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')]);
            
                                $diff = $date1->diff($date2);
                                $daysDifference[$idPrestamo][] = 'Solicita - Aprueba: ('. $diff->days.')';
                            } 
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado')])){
                                $date3 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoCancelado')]);
            
                                $diff = $date1->diff($date3);
                                $daysDifference[$idPrestamo][] = 'Solicita - Cancela: ('.$diff->days.')';
                            }
            
                        } else {
                            $daysDifference[$idPrestamo][] = '';
                        }
            
                        if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')])){
                            $date2 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoAprobado')]);
            
                            if(isset($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoDevuelto')])){                   
                                $date4 = new DateTime($value[CgEstados::getCodigoEstado('statusTodoText','PrestamoDevuelto')]);
            
                                $diff = $date2->diff($date4);
                                $daysDifference[$idPrestamo][] = 'Aprueba - Devuelve: ('.$diff->days.')';
                            } 
            
                        } else {
                            $daysDifference[$idPrestamo][] = '';
                        }
                    }
                }         
    
                $difference = '';
    
                # Dias de diferencia entre fechas
                $difference = isset($daysDifference[$lastModel->idGaPrestamo])
                ? implode(", ", $daysDifference[$lastModel->idGaPrestamo])
                : '';
    
                switch($lastModel->estadoGaHistoricoPrestamo){
                    case CgEstados::getCodigoEstado('statusTodoText', 'SolicitudPrestamo'):
                        # Fecha en solicitud
                        $requestDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;                

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoAprobado'):
                        # Fecha de aprobación
                        $approvedDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoDevuelto'):
                        # Fecha de devolución
                        $returnedDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;

                    case CgEstados::getCodigoEstado('statusTodoText', 'PrestamoCancelado'):
                        # Fecha de cancelación
                        $canceledDate = date('Y-m-d', strtotime($lastModel->fechaGaHistoricoPrestamo));
                    break;
                }          
                            
    
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($lastModel->idGaHistoricoPrestamo)),
                );


                # Listado de informacion
                $dataList[] = array(
                    'data'              => $dataBase64Params,
                    'id'                => $dataRelation->idRadiRadicado,    
                    'fileNumber'        => $dataRelation->numeroRadiRadicado,
                    'subject'           => $dataRelation->asuntoRadiRadicado,
                    'loanType'          => CgEstados::getTextoEstado('statusLoanTypeText', $lastModel->idGaPrestamo0->idTipoPrestamoGaPrestamo), 
                    'requestDate'       => $requestDate,
                    'returnedDate'      => $returnedDate,
                    'approvedDate'      => $approvedDate,
                    'canceledDate'      => $canceledDate,
                    'daysDifference'    => $difference,      
                    'dependencyLoan'    => $lastModel->idGaPrestamo0->idGdTrdDependencia0->nombreGdTrdDependencia,
                    'userLoan'          => $lastModel->idGaPrestamo0->idUser0->userDetalles->nombreUserDetalles.' '.$lastModel->idGaPrestamo0->idUser0->userDetalles->apellidoUserDetalles,
                    'rowSelect'         => false,
                    'idInitialList'     => 0
                );  

                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }                
                   
            }

              
            
            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReportePrestamos');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de formulario de caracterización
     * @return mixed
     */
    public function actionIndexForm($request) 
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte del formulario de caracterización
        $relationFile =  RadiRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiDocumentosPrincipales', ['radiDocumentosPrincipales' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientesCiudadanosDetalles', ['clientesCiudadanosDetalles' => 'idCliente', 'clientes' => 'idCliente']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'gdTrdTiposDocumentales', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'radiRadicados' => 'idTrdTipoDocumental']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgMediosRecepcion', ['cgMediosRecepcion' => 'idCgMedioRecepcion', 'radiRadicados' => 'idCgMedioRecepcion']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
            $relationFile->select(["CONCAT(clientes.nombreCliente, ' ', clientes.segundoNombreCliente, ' ', clientes.primerApellidoCliente) AS clientName", 'radiRadicados.numeroRadiRadicado AS fileNumber', 'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'radiRadicados.creacionRadiRadicado AS filingDate', 'radiRadicados.asuntoRadiRadicado AS subject',
                'gdTrdTiposDocumentales.nombreTipoDocumental AS documentType', 'cgMediosRecepcion.nombreCgMedioRecepcion AS receptionType', 'gdTrdDependencias.nombreGdTrdDependencia AS processingDependency', "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS processingUser",
                'radiRadicados.idRadiRadicado AS id', 'clientes.idCliente AS idCliente']);
            
            $relationFile->andWhere(['<>', 'radiRemitentes.idTipoPersona', Yii::$app->params['tipoPersonaText']['funcionario']]);

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break;
                case 'numeroRadiRadicado':
                case 'asuntoRadiRadicado':
                case 'idCgMedioRecepcion':
                case 'idCgTipoRadicado':
                case 'idCgRegional':
                case 'idTrdTipoDocumental':
                    $relationFile->andWhere(['IN', 'radiRadicados.'. $field, $value]);
                    break;
                case 'fechaInicial':
                        $relationFile->andWhere(['>=', 'creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                    break;
                case 'fechaFinal':
                        $relationFile->andWhere(['<=', 'creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                    break;
                case 'idCgGrupoInteresPqrs':
                case 'idCgCondicionDiscapacidadPqrs':
                case 'idCgGrupoEtnicoPqrs':
                    $relationFile->andWhere(['IN', 'clientesCiudadanosDetalles.'. $field, $value]);
                    break;
                case 'nombreCliente':
                    $relationFile->andWhere(['IN', 'clientes.'. $field, $value]);
                    break;
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'cgTiposRadicados.nombreCgTipoRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia',
            'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 'radiRemitentes.idTipoPersona']);
        $relationFile->orderBy(['clientesCiudadanosDetalles.idClienteCiudadanoDetalle' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;
    
            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }
    
            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {

                $item['subject'] = str_replace("\r", '', $item['subject']); // Reemplazar tabulaciones
                $item['subject'] = str_replace("\n", '', $item['subject']);
                $item['subject'] = str_replace("=?UTF-8?Q?", '', $item['subject']); //elimina informacion extraida de la radicacion mail y no dañe el archivo

                $item['numberResponse'] = ''; $item['dateResponse'] = ''; $item['daysResponse'] = '';
                $item['responsibleDependency'] = ''; $item['responsibleUser'] = '';
                $item['gender'] = 'Sin informacion'; $item['qualification'] = 'Sin informacion'; $item['groupCaracterization'] = 'Sin informacion'; $item['GroupPopulation'] = 'Sin informacion';
                $item['rangoEdad'] = 'Sin informacion'; $item['victimaDesplazamiento'] = 'Sin informacion'; $item['victimaConflicto'] = 'Sin informacion';

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $item['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$item['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$item['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$item['id']])){
                        $item["numberResponse"] = ltrim(implode(", ",$associatedNumber[$item['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $item['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $item["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($item["filingDate"])){
                            $item["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($item["dateResponse"], $item["filingDate"]);
                            $item["daysResponse"] = (int) $item["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $item['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $item['responsibleDependency'] = $modelLogRadicados->dependencia->nombreGdTrdDependencia;
                    $item['responsibleUser'] = $modelLogRadicados->user->userDetalles->nombreUserDetalles.' '.$modelLogRadicados->user->userDetalles->apellidoUserDetalles;
                }  

                $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $item['idCliente']]);
                if (!empty($modelClienteCiudadano)) {
                    $modelGenero = CgGeneroPqrs::findOne(['idCgGeneroPqrs' => $modelClienteCiudadano->generoClienteCiudadanoDetalle]);
                    $item['gender'] = $modelGenero->nombreCgGeneroPqrs. ($modelClienteCiudadano->generoClienteCiudadanoDetalle == 3) ? ' - '.$modelClienteCiudadano->otherGenClienteCiudadanoDetalle : '';

                    $GrupoInteres = CgGrupoInteresPqrs::findOne(['idCgGrupoInteresPqrs' => $modelClienteCiudadano->grupoInteresClienteCiudadanoDetalle]);
                    if (!empty($GrupoInteres)){ $item['qualification'] = $GrupoInteres->nombreCgGrupoInteresPqrs; }

                    $GrupoCaracterizacion = CgCondicionDiscapacidadPqrs::findOne(['idCgCondicionDiscapacidadPqrs' => $modelClienteCiudadano->condDiscapacidadClienteCiudadanoDetalle]);
                    if (!empty($GrupoCaracterizacion)){ $item['groupCaracterization'] = $GrupoCaracterizacion->nombreCgCondicionDiscapacidadPqrs; }

                    $GrupoEtnico = CgGrupoEtnicoPqrs::findOne(['idCgGrupoEtnicoPqrs' => $modelClienteCiudadano->etniaClienteCiudadanoDetalle]);
                    if (!empty($GrupoEtnico)){ $item['GroupPopulation'] = $GrupoEtnico->nombreCgGrupoEtnicoPqrs; }

                    $cgRangoEdadPqrs = CgRangoEdadPqrs::findOne(['idCgRangoEdadPqrs' => $modelClienteCiudadano->rangoEdadClienteCiudadanoDetalle]);
                    if(!empty($cgRangoEdadPqrs)){ $item['rangoEdad'] = $cgRangoEdadPqrs->nombreCgRangoEdadPqrs; }

                    $cgTipoDesplazamientoPqrs = CgTipoDesplazamientoPqrs::findOne(['idcgTipoDesplazamientoPqrs' => $modelClienteCiudadano->idTipoConflicto]);
                    if(!empty($cgTipoDesplazamientoPqrs)){ $item['victimaConflicto'] = $cgTipoDesplazamientoPqrs->nombrecgTipoDesplazamientoPqrs; }

                    $item['victimaDesplazamiento'] = $modelClienteCiudadano->victimaDesplazamiento == 0 ? 'No':'Si'; 
                }

                unset($item['id']); unset($item['idCliente']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'formularioCaracterizacion_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'formularioCaracterizacion_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'formularioCaracterizacion_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            # Limite de la consulta
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) { 
                
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                $dataRelation['numberResponse'] = ''; $dataRelation['dateResponse'] = ''; $dataRelation['daysResponse'] = '';
                $dataRelation['responsibleDependency'] = ''; $dataRelation['responsibleUser'] = '';
                $dataRelation['gender'] = 'Sin informacion'; $dataRelation['qualification'] = 'Sin informacion'; $dataRelation['groupCaracterization'] = 'Sin informacion'; $dataRelation['GroupPopulation'] = 'Sin informacion';
                $dataRelation['rangoEdad'] = 'Sin informacion'; $dataRelation['victimaDesplazamiento'] = 'Sin informacion'; $dataRelation['victimaConflicto'] = 'Sin informacion';

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $dataRelation['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$dataRelation['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$dataRelation['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$dataRelation['id']])){
                        $dataRelation["numberResponse"] = ltrim(implode(", ",$associatedNumber[$dataRelation['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $dataRelation['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $dataRelation["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($dataRelation["filingDate"])){
                            $dataRelation["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($dataRelation["dateResponse"], $dataRelation["filingDate"]);
                            $dataRelation["daysResponse"] = (int) $dataRelation["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $dataRelation['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $dataRelation['responsibleDependency'] = $modelLogRadicados->dependencia->nombreGdTrdDependencia;
                    $dataRelation['responsibleUser'] = $modelLogRadicados->user->userDetalles->nombreUserDetalles.' '.$modelLogRadicados->user->userDetalles->apellidoUserDetalles;
                }  

                $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $dataRelation['idCliente']]);
                if (!empty($modelClienteCiudadano)) {
                    $modelGenero = CgGeneroPqrs::findOne(['idCgGeneroPqrs' => $modelClienteCiudadano->generoClienteCiudadanoDetalle]);
                    $dataRelation['gender'] = $modelGenero->nombreCgGeneroPqrs. ($modelClienteCiudadano->generoClienteCiudadanoDetalle == 3) ? ' - '.$modelClienteCiudadano->otherGenClienteCiudadanoDetalle : '';

                    $GrupoInteres = CgGrupoInteresPqrs::findOne(['idCgGrupoInteresPqrs' => $modelClienteCiudadano->grupoInteresClienteCiudadanoDetalle]);
                    if (!empty($GrupoInteres)){ $dataRelation['qualification'] = $GrupoInteres->nombreCgGrupoInteresPqrs; }

                    $GrupoCaracterizacion = CgCondicionDiscapacidadPqrs::findOne(['idCgCondicionDiscapacidadPqrs' => $modelClienteCiudadano->condDiscapacidadClienteCiudadanoDetalle]);
                    if (!empty($GrupoCaracterizacion)){ $dataRelation['groupCaracterization'] = $GrupoCaracterizacion->nombreCgCondicionDiscapacidadPqrs; }

                    $GrupoEtnico = CgGrupoEtnicoPqrs::findOne(['idCgGrupoEtnicoPqrs' => $modelClienteCiudadano->etniaClienteCiudadanoDetalle]);
                    if (!empty($GrupoEtnico)){ $dataRelation['GroupPopulation'] = $GrupoEtnico->nombreCgGrupoEtnicoPqrs; }

                    $cgRangoEdadPqrs = CgRangoEdadPqrs::findOne(['idCgRangoEdadPqrs' => $modelClienteCiudadano->rangoEdadClienteCiudadanoDetalle]);
                    if(!empty($cgRangoEdadPqrs)){ $dataRelation['rangoEdad'] = $cgRangoEdadPqrs->nombreCgRangoEdadPqrs; }

                    $cgTipoDesplazamientoPqrs = CgTipoDesplazamientoPqrs::findOne(['idcgTipoDesplazamientoPqrs' => $modelClienteCiudadano->idTipoConflicto]);
                    if(!empty($cgTipoDesplazamientoPqrs)){ $dataRelation['victimaConflicto'] = $cgTipoDesplazamientoPqrs->nombrecgTipoDesplazamientoPqrs; }

                    $dataRelation['victimaDesplazamiento'] = $modelClienteCiudadano->victimaDesplazamiento == 0 ? 'No':'Si'; 
                }
                

                # Listado de informacion
                $dataList[$total] = $dataRelation;       
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }
            
            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteCaracterizacion');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte general.
     * @return mixed
     */
    public function actionIndexGeneral($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] =  $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre y documento de los remitentes
        $idUser = [];
        if (!empty($dataSender)){

            $dataSenderExplode = explode(' ', $dataSender);

            if(count($dataSenderExplode) == 1){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 2){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 3){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'segundoApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            // Valida Nombre completo del usuario 
            if(count($dataSenderExplode) == 4){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])->all();
            }

            if (!empty($modelCliente)){
                foreach($modelCliente as $infoCliente){
                    $idUser[] = $infoCliente->idCliente;
                }
            }
        }

        # Consulta para el reporte general
        $relationFile =  RadiRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);  
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);               
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);                             
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['radiRadicados' => 'idRadiRadicado', 'cgTrasladoCompetencia' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicadosDetalle', ['radiRadicados' => 'idRadiRadicado', 'radiRadicadosDetalle' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdTiposDocumentales', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'radiRadicados' => 'idTrdTipoDocumental']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgMediosRecepcion', ['cgMediosRecepcion' => 'idCgMedioRecepcion', 'radiRadicados' => 'idCgMedioRecepcion']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesRemitentes', ['userDetallesRemitentes' => 'idUser', 'radiRemitentes' => 'idRadiPersona']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesCreador', ['userDetallesCreador' => 'idUser', 'radiRadicados' => 'user_idCreador']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias AS DepedenciaCreadora', ['DepedenciaCreadora' => 'idGdTrdDependencia', 'radiRadicados' => 'idTrdDepeUserCreador']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);

        $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'radiRadicados.creacionRadiRadicado AS filingDate', 'radiRadicados.fechaVencimientoRadiRadicados AS expirationDate', 'radiRadicados.asuntoRadiRadicado AS subject', 'gdTrdTiposDocumentales.nombreTipoDocumental AS documentaryType',
            'cgMediosRecepcion.nombreCgMedioRecepcion AS receptionType', new \yii\db\Expression("CASE WHEN radiRemitentes.idTipoPersona = 3 THEN CONCAT(userDetallesRemitentes.nombreUserDetalles, ' ', userDetallesRemitentes.apellidoUserDetalles) ELSE CONCAT(clientes.nombreCliente, ' ', clientes.primerApellidoCliente) END AS senderName"),
            "gdTrdDependencias.nombreGdTrdDependencia AS processingDependency", "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS processingUser", "DepedenciaCreadora.nombreGdTrdDependencia AS creatorDependency",
            "CONCAT(userDetallesCreador.nombreUserDetalles, ' ', userDetallesCreador.apellidoUserDetalles) AS creatorUser", 'cgEstados.texto AS estado', 'radiRadicados.idRadiRadicado AS id', 'radiRadicados.estadoRadiRadicado AS status']);
        $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']); 

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'numeroDocumentoCliente': //documento identidad del remitente
                    $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'clientes', ['radiRemitentes' => 'idRadiPersona', 'clientes' => 'idCliente']);
                    $relationFile->andWhere([Yii::$app->params['like'], 'clientes.' . $field, trim($value)]);
                break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]);
                    break;
                case 'idCgTipoRadicado':
                case 'idTrdTipoDocumental':                
                case 'idCgMedioRecepcion':                   
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                case 'idTrdDepeUserCreador':
                case 'user_idCreador':
                    
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                    break;
                default: // numero radicado, asunto
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia', 'cgEstados.texto', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 'radiRemitentes.idTipoPersona']);
        $relationFile->orderBy(['radiRadicados.creacionRadiRadicado' => SORT_DESC, 'radiRadicados.idRadiRadicado' => SORT_DESC ]);

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }

            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {
                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()->where(['idRadiRadicado' => $item['id']])->orderBy(['fechaRadiLogRadicado' => SORT_DESC])->one();
                
                if(!empty($modelLogRadicados)){
                    $item["estado"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                }
            
                # Información de los informados
                $item["informedDependency"] = ''; $item["informedUser"] = '';
                $modelInformed = RadiInformados::findAll(['idRadiRadicado' => $item['id']]);

                foreach($modelInformed as $dataInformed){
                    $item["informedUser"] .= $dataInformed->user->userDetalles->nombreUserDetalles. ' '. $dataInformed->user->userDetalles->apellidoUserDetalles. ' ';
                    $item["informedDependency"] .= $dataInformed->user->gdTrdDependencia->nombreGdTrdDependencia. ' ';
                }
                $item['subject'] = str_replace("\r", '', $item['subject']); // Reemplazar tabulaciones
                $item['subject'] = str_replace("\n", '', $item['subject']);
                $item['subject'] = str_replace("=?UTF-8?Q?", '', $item['subject']); //elimina informacion extraida de la radicacion mail y no dañe el archivo

                unset($item['id']); unset($item['status']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'general_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'general_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'general_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  
                
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()->where(['idRadiRadicado' => $dataRelation['id']])->orderBy(['fechaRadiLogRadicado' => SORT_DESC])->one();
                
                if(!empty($modelLogRadicados)){
                    $dataRelation["estado"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                }
            
                # Información de los informados
                $dataRelation["informedDependency"] = ''; $dataRelation["informedUser"] = '';
                $modelInformed = RadiInformados::findAll(['idRadiRadicado' => $dataRelation['id']]);

                foreach($modelInformed as $dataInformed){
                    $dataRelation["informedUser"] .= $dataInformed->user->userDetalles->nombreUserDetalles. ' '. $dataInformed->user->userDetalles->apellidoUserDetalles. ' ';
                    $dataRelation["informedDependency"] .= $dataInformed->user->gdTrdDependencia->nombreGdTrdDependencia. ' ';
                } 

                # Listado de informacion
                $dataList[$total] = $dataRelation;
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteGeneral');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte trazabilidad del radicado.
     * @return mixed
     */
    public function actionIndexFilingTraceability($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } elseif($key == 'isRadicado'){
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] =  $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') {  
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre y documento de los remitentes
        $idUser = [];
        if (!empty($dataSender)){

            $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSender])
            ->all();
        
            foreach($modelCliente as $infoCliente){
                $idUser[] = $infoCliente->idCliente; 
            }

            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {                
                $name = $expDataSender[0];
                $surname = $expDataSender[1];
                
            } else {                
                $name = $dataSender;
                $surname = $dataSender;
            }

            $modelUser = UserDetalles::find()
                ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
                ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
                ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            ->all();

            foreach($modelUser as $infoUser){
                $idUser[] = $infoUser->idUser;
            }
        }

        # Consulta para el reporte de trazabilidad del radicado
        $relationFile =  RadiLogRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']); 
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);  
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['radiRadicados' => 'idRadiRadicado', 'cgTrasladoCompetencia' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiRadicadosDetalle', ['radiRadicados' => 'idRadiRadicado', 'radiRadicadosDetalle' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiLogRadicados' => 'idUser']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesResponsable', ['userDetallesResponsable' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesRemitentes', ['userDetallesRemitentes' => 'idUser', 'radiRemitentes' => 'idRadiPersona']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgTransaccionesRadicados', ['cgTransaccionesRadicados' => 'idCgTransaccionRadicado', 'radiLogRadicados' => 'idTransaccion']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
            $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'radiRadicados.creacionRadiRadicado AS filingDate', 'radiRadicados.asuntoRadiRadicado AS subject',
                    new \yii\db\Expression("CASE WHEN radiRemitentes.idTipoPersona = 3 THEN CONCAT(userDetallesRemitentes.nombreUserDetalles, ' ', userDetallesRemitentes.apellidoUserDetalles) ELSE CONCAT(clientes.nombreCliente, ' ', clientes.primerApellidoCliente) END AS senderName"),
                    "gdTrdDependencias.nombreGdTrdDependencia AS processingDependency", '(SELECT nombreGdTrdDependencia FROM gdTrdDependencias WHERE idGdTrdDependencia = radiRadicados.idTrdDepeUserCreador LIMIT 1) AS DependencyCreator',"GROUP_CONCAT(DISTINCT CONCAT(userDetallesResponsable.nombreUserDetalles, ' ', userDetallesResponsable.apellidoUserDetalles) SEPARATOR ', ') AS processingUser",  "(SELECT CONCAT(ud.nombreUserDetalles , ' ' , ud.apellidoUserDetalles) FROM userDetalles ud WHERE ud.idUser = radiRadicados.user_idCreador LIMIT 1) AS UserCreator",'radiLogRadicados.fechaRadiLogRadicado AS transactionDate',
                    'radiLogRadicados.observacionRadiLogRadicado AS observation', "CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) AS userTransaction", "CONCAT(cgEstados.texto, ' - ', cgTransaccionesRadicados.titleCgTransaccionRadicado) AS estado",
                    'radiRadicados.estadoRadiRadicado AS status', 'radiLogRadicados.idRadiLogRadicado AS id']);
            $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']);


        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'idCgTipoRadicado':
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'idDepeRadiResponsables':
                case 'idUsersRadiResponsables':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.' . $field, $value]);
                break;
                case 'isRadicado':
                    if($value == 1){
                        $relationFile->andWhere(['=','radiRadicados.'. $field, CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                    }else{
                        $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                    }
                break;
                case 'idDepeRadiCreadora':
                    $relationFile->andWhere(['IN', 'radiRadicados.idTrdDepeUserCreador', $value ]);
                    break;
                case 'idUsersRadiCreador':
                    $relationFile->andWhere(['IN', 'radiRadicados.user_idCreador', $value ]);
                    break;
                case 'idAsunto':
                    $relationFile->andWhere(['like', 'radiRadicados.asuntoRadiRadicado', $value ]);
                break;
                default: //Numero radicado
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
	    $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'cgTiposRadicados.nombreCgTipoRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia','radiLogRadicados.fechaRadiLogRadicado',
            'radiLogRadicados.observacionRadiLogRadicado', 'userDetalles.nombreUserDetalles', 'userDetalles.apellidoUserDetalles', 'cgEstados.texto', 'cgTransaccionesRadicados.titleCgTransaccionRadicado', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 
            'radiRemitentes.idTipoPersona']);
        
        $relationFile->orderBy(['radiLogRadicados.idRadiLogRadicado' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {

            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }

            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {
                $item['observation'] = str_replace("\r\n\r\n", '', $item['observation']); // Reemplazar tabulaciones
                unset($item['id']);
                unset($item['status']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'trazabilidadRadicado.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'trazabilidadRadicado.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'trazabilidadRadicado_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {

            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0; $dataList = [];

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) { 
                
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                
                $dataRelation['trasladoCompetencia'] = "";

                $dataList[$total] = $dataRelation;

                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteTrazabilidad');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($modelRelation) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte por usuario
     * @return mixed
     */
    public function actionIndexUsers($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        $data = []; // Array de conteos
        $today = date("Y-m-d");

        # Transacción crear radicado
        $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);
        $createFile = $modelTransaction->idCgTransaccionRadicado;

        # Transacción firmar documento
        $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
        $signDocument = $modelTransaction2->idCgTransaccionRadicado;

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Se consulta la vista que consulta la cantidad de tipos de radicados por usuario
        $relationModelView = ViewRadiCountByUser::find();

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idTrdDepeUserTramitador':
                    $relationModelView->andWhere(['IN', 'idGdTrdDependencia', $value]);
                break;
                case 'user_idTramitador':
                    $relationModelView->andWhere(['IN', 'idUser', $value]);
                break;
            }
        }

        if (is_array($request) && isset($request['typeDownload'])) {
            $relationModelView = $relationModelView->all();
            foreach($relationModelView as $row) {

                # Esquema para generar el string del count antes del SELECT
                $count = HelperQueryDb::getColumnCount('radiRadicados','idRadiRadicado','count'); 

                # Cantidad de radicados del usuario iterado, con logs de firma de documento
                $relationLog = RadiLogRadicados::find()->select([$count]);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                $relationLog->andWhere(['radiResponsables.idUsersRadiResponsables' => $row['idUser']]);
                $relationLog->andWhere(['radiResponsables.idDepeRadiResponsables' => $row['idGdTrdDependencia']]);
                $relationLog->andWhere(['radiLogRadicados.idTransaccion' => $signDocument]);
                $relationLog->andWhere(['<>', 'radiRadicados.estadoRadiRadicado', 0]); // Se excluyen radicados inactivos
                $relationLog->groupBy(['radiRadicados.idRadiRadicado']);

                $totalFiledAnswer = $relationLog->count();

                # Cantidad de radicados del usuario iterado, con logs diferentes a "creación de radicado"
                $relationLog = RadiLogRadicados::find()->select([$count]);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                $relationLog->andWhere(['radiResponsables.idUsersRadiResponsables' => $row['idUser']]);
                $relationLog->andWhere(['radiResponsables.idDepeRadiResponsables' => $row['idGdTrdDependencia']]);
                $relationLog->andWhere(['<>', 'radiLogRadicados.idTransaccion', $createFile]);
                $relationLog->andWhere(['<>', 'radiRadicados.estadoRadiRadicado', 0]); // Se excluyen radicados inactivos
                $relationLog->groupBy(['radiRadicados.idRadiRadicado']);

                $totalRadiWithLogDiferentToNew = $relationLog->count();

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', ' -'), base64_encode($row['idUser'])),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'                        => $dataBase64Params,
                    'id'                          => $row['idUser'],
                    'processingDependency'        => $row['nombreGdTrdDependencia'],
                    'processingUser'              => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'],
                    'totalDocuments'              => $row['countRadicados'],
                    'totalFiledTypeExit'          => $row['countSalida'],
                    'totalFiledTypeEntry'         => $row['countEntrada'],
                    'totalFiledTypePqrs'          => $row['countPqr'],
                    'totalFiledTypeCommunication' => $row['countComunicacionInterna'],
                    'totalNewFile'                => $row['countRadicados'] - $totalRadiWithLogDiferentToNew,
                    'totalFiledAnswer'            => $totalFiledAnswer,
                    'totalFiledExpired'           => $row['countVencidos'],
                    'rowSelect'                   => false,
                    'idInitialList'               => 0
                );
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'usuarios_' . Yii::$app->user->identity->id);
            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationModelView->all();
            $relationModelView->limit($limitRecords);
            $relationModelView = $relationModelView->all();
            $total = 0;
            
            foreach($relationModelView as $row) {


                # Esquema para generar el string del count antes del SELECT
                $count = HelperQueryDb::getColumnCount('radiRadicados','idRadiRadicado','count'); 

                # Cantidad de radicados del usuario iterado, con logs de firma de documento
                $relationLog = RadiLogRadicados::find()->select([$count]);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                $relationLog->andWhere(['radiResponsables.idUsersRadiResponsables' => $row['idUser']]);
                $relationLog->andWhere(['radiResponsables.idDepeRadiResponsables' => $row['idGdTrdDependencia']]);
                $relationLog->andWhere(['radiLogRadicados.idTransaccion' => $signDocument]);
                $relationLog->groupBy(['radiRadicados.idRadiRadicado']);

                $totalFiledAnswer = $relationLog->count();

                # Cantidad de radicados del usuario iterado, con logs diferentes a "creación de radicado"
                $relationLog = RadiLogRadicados::find()->select([$count]);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']);
                $relationLog = HelperQueryDb::getQuery('innerJoin', $relationLog, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                $relationLog->andWhere(['radiResponsables.idUsersRadiResponsables' => $row['idUser']]);
                $relationLog->andWhere(['radiResponsables.idDepeRadiResponsables' => $row['idGdTrdDependencia']]);
                $relationLog->andWhere(['<>', 'radiLogRadicados.idTransaccion', $createFile]);
                $relationLog->groupBy(['radiRadicados.idRadiRadicado']);

                $totalRadiWithLogDiferentToNew = $relationLog->count();

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', ' -'), base64_encode($row['idUser'])),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'                        => $dataBase64Params,
                    'id'                          => $row['idUser'],
                    'processingDependency'        => $row['nombreGdTrdDependencia'],
                    'processingUser'              => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'],
                    'totalDocuments'              => $row['countRadicados'],
                    'totalFiledTypeExit'          => $row['countSalida'],
                    'totalFiledTypeEntry'         => $row['countEntrada'],
                    'totalFiledTypePqrs'          => $row['countPqr'],
                    'totalFiledTypeCommunication' => $row['countComunicacionInterna'],
                    'totalNewFile'                => $row['countRadicados'] - $totalRadiWithLogDiferentToNew,
                    'totalFiledAnswer'            => $totalFiledAnswer,
                    'totalFiledExpired'           => $row['countVencidos'],
                    'rowSelect'                   => false,
                    'idInitialList'               => 0
                );

                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteUsuarios');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($relationModelView),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de radicados tiempos de contestación
     * @return mixed
     */
    public function actionIndexResponseAndTimes($request)
    {  
        ini_set('memory_limit', '10073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];
        $associatedNumber =  [];  // Array de numeros de respuesta

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif($key == 'isRadicado'){
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] =  $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') {  
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre y documento de los remitentes
        $idUser = [];
        if (!empty($dataSender)){
            $dataSenderExplode = explode(' ', $dataSender);
            if(count($dataSenderExplode) == 1){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 2){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 3){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'segundoApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            // Valida Nombre completo del usuario 
            if(count($dataSenderExplode) == 4){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])->all();
            }

            if (!empty($modelCliente)){
                foreach($modelCliente as $infoCliente){
                    $idUser[] = $infoCliente->idCliente;
                }
            }

            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {                
                $name = $expDataSender[0];
                $surname = $expDataSender[1];
                
            } else {                
                $name = $dataSender;
                $surname = $dataSender;
            }

            $modelUser = UserDetalles::find()
                ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
                ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
                ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            ->all();

            foreach($modelUser as $infoUser){
                $idUser[] = $infoUser->idUser;
            }
        }

        # Consulta para el reporte de respuesta y tiempos de constestación
        $relationFile =  RadiRadicados::find();
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiDocumentosPrincipales', ['radiDocumentosPrincipales' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']); 
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']); 
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['radiRadicados' => 'idRadiRadicado', 'cgTrasladoCompetencia' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'gdTrdTiposDocumentales', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'radiRadicados' => 'idTrdTipoDocumental']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesRemitentes', ['userDetallesRemitentes' => 'idUser', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'clientes', ['clientes' => 'idCliente', 'radiRemitentes' => 'idRadiPersona']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgMediosRecepcion', ['cgMediosRecepcion' => 'idCgMedioRecepcion', 'radiRadicados' => 'idCgMedioRecepcion']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);
        $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'radiRadicados.creacionRadiRadicado AS filingDate', 'radiRadicados.fechaVencimientoRadiRadicados AS expirationDate', 'radiRadicados.asuntoRadiRadicado AS subject', 
            'gdTrdTiposDocumentales.nombreTipoDocumental AS documentType', new \yii\db\Expression("CASE WHEN radiRemitentes.idTipoPersona = 3 THEN CONCAT(userDetallesRemitentes.nombreUserDetalles, ' ', userDetallesRemitentes.apellidoUserDetalles) ELSE CONCAT(clientes.nombreCliente, ' ', clientes.primerApellidoCliente) END AS senderName"),
            'cgMediosRecepcion.nombreCgMedioRecepcion AS receptionType', 'gdTrdDependencias.nombreGdTrdDependencia AS processingDependency', "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS processingUser", 'cgEstados.texto AS filingStatus', 'radiRadicados.idRadiRadicado AS id']);
        $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']); 


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'numeroDocumentoCliente': //documento identidad del remitente
                    $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'clientes', ['radiRemitentes' => 'idRadiPersona', 'clientes' => 'idCliente']);
                    $relationFile->andWhere([Yii::$app->params['like'], 'clientes.' . $field, trim($value)]);
                break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break;
                case 'idCgTipoRadicado':
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                default: //Numero radicado
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'cgTiposRadicados.nombreCgTipoRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia',
            'cgEstados.texto', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado', 'radiRemitentes.idTipoPersona']);
        $relationFile->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;
    
            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }
    
            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {

                $item['subject'] = str_replace("\r", '', $item['subject']); // Reemplazar tabulaciones
                $item['subject'] = str_replace("\n", '', $item['subject']);
                $item['subject'] = str_replace("=?UTF-8?Q?", '', $item['subject']); //elimina informacion extraida de la radicacion mail y no dañe el archivo
                $item['numberResponse'] = ''; $item['dateResponse'] = ''; $item['daysResponse'] = '';
                $item['responsibleDependency'] = ''; $item['responsibleUser'] = '';

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $item['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$item['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$item['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$item['id']])){
                        $item["numberResponse"] = ltrim(implode(", ",$associatedNumber[$item['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $item['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $item["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($item["filingDate"])){
                            $item["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($item["dateResponse"], $item["filingDate"]);
                            $item["daysResponse"] = (int) $item["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $item['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $item["filingStatus"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                    $item['responsibleDependency'] = $modelLogRadicados->dependencia->nombreGdTrdDependencia;
                    $item['responsibleUser'] = $modelLogRadicados->user->userDetalles->nombreUserDetalles.' '.$modelLogRadicados->user->userDetalles->apellidoUserDetalles;
                }

                unset($item['id']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'resTiempoContestacion_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'resTiempoContestacion_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'resTiempoContestacion_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            # Limite de la consulta
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) { 
                
                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                $dataRelation['numberResponse'] = ''; $dataRelation['dateResponse'] = ''; $dataRelation['daysResponse'] = '';
                $dataRelation['responsibleDependency'] = ''; $dataRelation['responsibleUser'] = '';

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $dataRelation['id']]);
                $modelDocument = $modelDocument->all();
                $associatedNumber = [];

                if($modelDocument){                   
                    
                    foreach($modelDocument as $document){  
                        if(isset($document->idRadiRespuesta)){
                            $associatedNumber[$dataRelation['id']][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                        } else {
                            $associatedNumber[$dataRelation['id']] = [];
                        } 
                    } 

                    if(is_array($associatedNumber[$dataRelation['id']])){
                        $dataRelation["numberResponse"] = ltrim(implode(", ",$associatedNumber[$dataRelation['id']]), ",");
                    } 

                    # Consulta para obtener la fecha y tiempo de respuesta
                    # Transacción firmar documento
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
                    $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);

                    $modelLog = RadiLogRadicados::find()
                        ->select(['fechaRadiLogRadicado', 'idRadiLogRadicado'])
                        ->where(['or',['idTransaccion' => $modelTransaction->idCgTransaccionRadicado],['idTransaccion' => $modelTransaction2->idCgTransaccionRadicado]])
                        ->andWhere(['idRadiRadicado' => $dataRelation['id']])
                        ->one();

                    if(!is_null($modelLog)){

                        $dataRelation["dateResponse"] = $modelLog->fechaRadiLogRadicado;

                        if (!empty($dataRelation["filingDate"])){
                            $dataRelation["daysResponse"] = HelperRadicacion::calcularDiasEntreFechas($dataRelation["dateResponse"], $dataRelation["filingDate"]);
                            $dataRelation["daysResponse"] = (int) $dataRelation["daysResponse"] * -1;
                        }                         
                    }
                }

                #Se obtiene la última transacción del radicado
                $modelLogRadicados = RadiLogRadicados::find()
                    ->where(['idRadiRadicado' => $dataRelation['id']])
                    ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
                ->one();
                if(!empty($modelLogRadicados)){
                    $dataRelation["filingStatus"] .= ' - '. $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
                    $dataRelation['responsibleDependency'] = $modelLogRadicados->dependencia->nombreGdTrdDependencia;
                    $dataRelation['responsibleUser'] = $modelLogRadicados->user->userDetalles->nombreUserDetalles.' '.$modelLogRadicados->user->userDetalles->apellidoUserDetalles;
                }  

                # Listado de informacion
                $dataList[$total] = $dataRelation;       
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }
                

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteRespuesta');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de documentos pendientes.
     * @return mixed
     */
    public function  actionIndexPendingDocuments($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] = $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre y documento de los remitentes
        $idUser = [];
        if (!empty($dataSender)){

            $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSender])
            ->all();
        
            foreach($modelCliente as $infoCliente){
                $idUser[] = $infoCliente->idCliente; 
            }


            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {                
                $name = $expDataSender[0];
                $surname = $expDataSender[1];
                
            } else {                
                $name = $dataSender;
                $surname = $dataSender;
            }

            $modelUser = UserDetalles::find()
                ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
                ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
                ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            ->all();

            foreach($modelUser as $infoUser){
                $idUser[] = $infoUser->idUser;
            }
        }

        $idsStatus = [
            CgEstados::getCodigoEstado('statusTodoText', 'finalizado'),
            CgEstados::getCodigoEstado('statusTodoText', 'Archivado')
        ];

        $today = date('Y-m-d');

        # Consulta para el reporte de docuemntos pendientes
        $relationFile =  RadiRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);    
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);      
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
            $relationFile = $relationFile->where(['NOT IN', 'estadoRadiRadicado', $idsStatus])
            ->andWhere(['<=', 'creacionRadiRadicado', $today ]);      

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break;
                case 'idCgTipoRadicado':                
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                default: // numero radicado
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }

        $relationFile->andWhere('estadoRadiRadicado <> '.CgEstados::getCodigoEstado('statusTodoText', 'inactivo'));

        # Orden descendente para ver los últimos registros creados
        $relationFile->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationFile->all();
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  
                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                $userresponsable = RadiResponsables::findAll(['idRadiRadicado'=> $dataRelation->idRadiRadicado]);
                foreach ($userresponsable as $userR) {
                    $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                }
                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }
                
                # Tiempo transcurrido desde que se radico
                $filingDate = new DateTime($dataRelation->creacionRadiRadicado);
                $date = new DateTime();
        
                $diff = $filingDate->diff($date);

                # Fecha de vencimiento
                $expiredDate = date('Y-m-d', strtotime($dataRelation->fechaVencimientoRadiRadicados)); 

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                $arraypalabra = explode("=?UTF-8?Q?", $dataRelation->asuntoRadiRadicado);
                if ($arraypalabra[0] == "") {
                    $asunto = $arraypalabra[1];
                } else {
                    $asunto = $dataRelation->asuntoRadiRadicado;
                }

                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->idRadiRadicado,
                    'fileNumber'            => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'             => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,
                    'filingDate'            => $dataRelation->creacionRadiRadicado,
                    'expirationDate'        => $expiredDate,
                    'subject'               => $asunto, 
                    'senderName'            => $senderName,
                    'processingDependency'  => $DependenciaLog,
                    'processingUser'        => $userLog,
                    'days'                  => $diff->days,    
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );                
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'documentosPendientes_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationFile->all();
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  
                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                $userresponsable = RadiResponsables::findAll(['idRadiRadicado'=> $dataRelation->idRadiRadicado]);
                foreach ($userresponsable as $userR) {
                    $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                }
                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }
                
                # Tiempo transcurrido desde que se radico
                $filingDate = new DateTime($dataRelation->creacionRadiRadicado);
                $date = new DateTime();
        
                $diff = $filingDate->diff($date);

                # Fecha de vencimiento
                $expiredDate = date('Y-m-d', strtotime($dataRelation->fechaVencimientoRadiRadicados)); 

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->idRadiRadicado,
                    'fileNumber'            => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'             => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,
                    'filingDate'            => $dataRelation->creacionRadiRadicado,
                    'expirationDate'        => $expiredDate,
                    'subject'               => $dataRelation->asuntoRadiRadicado, 
                    'senderName'            => $senderName,
                    'processingDependency'  => $DependenciaLog,
                    'processingUser'        => $userLog,
                    'days'                  => $diff->days,    
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                ); 
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteDocumentos');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de usuarios activos.
     * @return mixed
     */
    public function actionIndexActiveUser($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    }  else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de usuarios activos
        $relationUser =  User::find();
            $relationUser = $relationUser->where(['status' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andWhere(['<>', 'idUserTipo', Yii::$app->params['tipoUsuario']['Externo'] ]);               

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {               
                case 'idGdTrdDependencia':
                case 'id':
                case 'idRol':                  
                    $relationUser->andWhere(['IN', 'user.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationUser->orderBy(['user.id' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationUser->all();
            $modelRelation = array_reverse($modelRelation);
            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->id)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->id,
                    'dependency'            => $dataRelation->gdTrdDependencia->nombreGdTrdDependencia,
                    'userName'              => $dataRelation->userDetalles->nombreUserDetalles.' '.$dataRelation->userDetalles->apellidoUserDetalles,
                    'job'                   => $dataRelation->userDetalles->cargoUserDetalles,
                    'role'                  => $dataRelation->rol->nombreRol, 
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );                
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'usuariosActivos_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationUser->all();
            $relationUser->limit($limitRecords);
            $modelRelation = $relationUser->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->id)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->id,
                    'dependency'            => $dataRelation->gdTrdDependencia->nombreGdTrdDependencia,
                    'userName'              => $dataRelation->userDetalles->nombreUserDetalles.' '.$dataRelation->userDetalles->apellidoUserDetalles,
                    'job'                   => $dataRelation->userDetalles->cargoUserDetalles,
                    'role'                  => $dataRelation->rol->nombreRol, 
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );  
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteUsuariosActivos');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de usuarios con permiso de firma.
     * @return mixed
     */
    public function actionIndexUserPermissionSignature($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    }  else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') {  
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Operación de firma de documento.
        $modelOperation = RolesOperaciones::findOne(['nombreRolOperacion' => 'version1%radicacion%transacciones%sign-document']);

        # Consulta para el reporte de usuarios con permiso de firma
        $relationUser =  User::find();
            //->innerJoin('roles', '`roles`.`idRol` = `user`.`idRol`')
            $relationUser = HelperQueryDb::getQuery('innerJoin', $relationUser, 'roles', ['roles' => 'idRol', 'user' => 'idRol']);   
            //->innerJoin('rolesTiposOperaciones', '`rolesTiposOperaciones`.`idRol` = `roles`.`idRol`')
            $relationUser = HelperQueryDb::getQuery('innerJoin', $relationUser, 'rolesTiposOperaciones', ['rolesTiposOperaciones' => 'idRol', 'roles' => 'idRol']);   
            $relationUser = $relationUser->where(['user.status' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andWhere(['rolesTiposOperaciones.idRolOperacion' => $modelOperation->idRolOperacion ]);               

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {               
                case 'idGdTrdDependencia':
                case 'id':                         
                    $relationUser->andWhere(['IN', 'user.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationUser->orderBy(['user.id' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationUser->all();

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->id)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->id,
                    'dependency'            => $dataRelation->gdTrdDependencia->nombreGdTrdDependencia,
                    'userName'              => $dataRelation->userDetalles->nombreUserDetalles.' '.$dataRelation->userDetalles->apellidoUserDetalles,
                    'identification'        => $dataRelation->userDetalles->documento,
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );                
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'usuariosPermisoFirma_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationUser->all();
            $relationUser->limit($limitRecords);
            $modelRelation = $relationUser->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->id)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->id,
                    'dependency'            => $dataRelation->gdTrdDependencia->nombreGdTrdDependencia,
                    'userName'              => $dataRelation->userDetalles->nombreUserDetalles.' '.$dataRelation->userDetalles->apellidoUserDetalles,
                    'identification'        => $dataRelation->userDetalles->documento,
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );  
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteConPermiso');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de devolución
     * @return mixed
     */
    public function actionIndexReturns($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] = $info;
                    }  else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Transacción de devolución de radicado
        $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'returnFiling']);

        # Consulta para el reporte de devolución
        $relationFile =  RadiLogRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']); 
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicados', ['radiRadicados' => 'idRadiRadicado', 'radiLogRadicados' => 'idRadiRadicado']); 
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTiposRadicados', ['cgTiposRadicados' => 'idCgTipoRadicado', 'radiRadicados' => 'idCgTipoRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias AS DepedenciaCreadora', ['DepedenciaCreadora' => 'idGdTrdDependencia', 'radiRadicados' => 'idTrdDepeUserCreador']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS userDetallesCreador', ['userDetallesCreador' => 'idUser', 'radiRadicados' => 'user_idCreador']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiResponsables' => 'idDepeRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'gdTrdDependencias AS DependenciaDevolucion', ['gdTrdDependencias' => 'idGdTrdDependencia', 'radiLogRadicados' => 'idDependencia']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles', ['userDetalles' => 'idUser', 'radiResponsables' => 'idUsersRadiResponsables']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'userDetalles AS UserDevolucion', ['UserDevolucion' => 'idUser', 'radiLogRadicados' => 'idUser']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgEstados', ['cgEstados' => 'estado', 'radiRadicados' => 'estadoRadiRadicado']);
            $relationFile->select(['radiRadicados.numeroRadiRadicado AS fileNumber', 'radiRadicados.creacionRadiRadicado AS filingDate', 'cgTiposRadicados.nombreCgTipoRadicado AS filedType', 'radiRadicados.asuntoRadiRadicado AS subject', 'DepedenciaCreadora.nombreGdTrdDependencia AS creatorDependency',
                "CONCAT(userDetallesCreador.nombreUserDetalles, ' ', userDetallesCreador.apellidoUserDetalles) AS creatorUser", "gdTrdDependencias.nombreGdTrdDependencia AS processingDependency", "GROUP_CONCAT(DISTINCT CONCAT(userDetalles.nombreUserDetalles, ' ', userDetalles.apellidoUserDetalles) SEPARATOR ', ') AS processingUser",
                'DependenciaDevolucion.nombreGdTrdDependencia AS transactionDependency', "CONCAT(UserDevolucion.nombreUserDetalles, ' ', UserDevolucion.apellidoUserDetalles) AS transactionUser", 'radiLogRadicados.observacionRadiLogRadicado AS observation', 'radiLogRadicados.idRadiLogRadicado AS id', 'radiRadicados.estadoRadiRadicado AS status', 'cgEstados.texto AS estado']);
            $relationFile = $relationFile->where(['radiLogRadicados.idTransaccion' => $modelTransaction->idCgTransaccionRadicado]);     
            $relationFile->andWhere(['cgEstados.componente' => 'statusTodoText']);          

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break; 
                case 'idCgTipoRadicado':                 
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                default: //Numero radicado, asunto
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }
        
        # Orden descendente para ver los últimos registros creados
        $relationFile->groupBy(['radiRadicados.numeroRadiRadicado', 'radiRadicados.creacionRadiRadicado', 'radiRadicados.asuntoRadiRadicado', 'gdTrdDependencias.nombreGdTrdDependencia', 'cgEstados.texto', 'radiRadicados.estadoRadiRadicado', 'radiRadicados.idRadiRadicado']);
        $relationFile->orderBy(['radiLogRadicados.idRadiLogRadicado' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;
    
            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }
    
            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {

                $item['subject'] = str_replace("\r", '', $item['subject']); // Reemplazar tabulaciones
                $item['subject'] = str_replace("\n", '', $item['subject']);
                $item['observation'] = str_replace("\r", '', $item['observation']); // Reemplazar tabulaciones
                $item['observation'] = str_replace("\n", '', $item['observation']);
                $item['subject'] = str_replace("=?UTF-8?Q?", '', $item['subject']); //elimina informacion extraida de la radicacion mail y no dañe el archivo
                unset($item['id']); unset($item['status']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'devolucion_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'devolucion_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'devolucion_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);
            
            foreach($modelRelation as $dataRelation) {  

                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                $dataRelation["idInitialList"] .= ' - '. $modelTransaction->titleCgTransaccionRadicado;

                $dataList[$total] = $dataRelation;
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteDevolucion');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de remitente destinatario
     * @return mixed
     */
    public function actionIndexSenderRecipient($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    }  elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre, documento y correo de los remitentes
        $idUser = [];
        if (!empty($dataSender) || !empty($dataEmail)){

            $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'correoElectronicoCliente', $dataSender])
            ->all();
        
            foreach($modelCliente as $infoCliente){
                $idUser[] = $infoCliente->idCliente; 
            }


            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {                
                $name = $expDataSender[0];
                $surname = $expDataSender[1];
                
            } else {                
                $name = $dataSender;
                $surname = $dataSender;
            }

            $modelUserDetalle = UserDetalles::find()
                ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
                ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
                ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            ->all();

            foreach($modelUserDetalle as $infoUserDetalle){
                $idUser[] = $infoUserDetalle->idUser;
            }

            $modelUser = User::find()
                ->where([Yii::$app->params['like'],'email', $dataSender])
            ->all();

            foreach($modelUser as $infoUser){
                $idUser[] = $infoUser->id;
            }
        }


        # Consulta para el reporte de remitente destinatario
        $relationSender =  RadiRadicados::find();
            //->innerJoin('radiRemitentes', '`radiRemitentes`.`idRadiRadicado` = `radiRadicados`.`idRadiRadicado`');
            $relationSender = HelperQueryDb::getQuery('innerJoin', $relationSender, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);                

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {  
                case 'idRadiPersona': //remitente, correo
                    $relationSender->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;             
                case 'fechaInicial':
                    $relationSender->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationSender->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;            
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationSender->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationSender->all();

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            $arraySender = [];
            foreach($modelRelation as $dataRelation) {

                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]); 
                
                foreach($sender as $dataSender){

                    # Se construye un array que contiene los ids del remitente sin repetirse
                    if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                        
                        if (isset($arraySender['client'])) {
                            if(!in_array($dataSender->idRadiPersona, $arraySender['client'])){
                                $arraySender['client'][] = $dataSender->idRadiPersona;
                            }
                        } else {
                            $arraySender['client'][] = $dataSender->idRadiPersona;
                        }                    
        
                    } else {
                        if (isset($arraySender['user'])) {
                            if(!in_array($dataSender->idRadiPersona, $arraySender['user'])){
                                $arraySender['user'][] = $dataSender->idRadiPersona;
                            }
                        } else {
                            $arraySender['user'][] = $dataSender->idRadiPersona;
                        }
                    }
                }           
            }

            # Se valida que existe los ids de los clientes
            if(isset($arraySender['client'])){
                $modelSender = Clientes::findAll(['idCliente' => $arraySender['client']]);

                foreach($modelSender as $dataClient){
                
                    if($dataClient){
                        $senderName = $dataClient->getFullName();
                        $senderDocument= $dataClient->numeroDocumentoCliente;                   
                        $senderEmail = $dataClient->correoElectronicoCliente;                   
                        $senderAddress = $dataClient->direccionCliente; 
                    }else{
                        $senderName = ''; 
                        $senderDocument= '';                   
                        $senderEmail = '';                   
                        $senderAddress = ''; 
                    }                

                    $dataBase64Params = array(
                        str_replace(array('/', '+'), array('_', '-'), base64_encode($dataClient->idCliente)),
                    );

                    # Listado de informacion
                    $dataList[] = array(
                        'data'              => $dataBase64Params,
                        'id'                => $dataClient->idCliente, //$dataRelation->idRadiRadicado,
                        'document'          => $senderDocument,
                        'senderName'        => $senderName,
                        'email'             => $senderEmail,
                        'address'           => $senderAddress,
                        'rowSelect'         => false,
                        'idInitialList'     => 0
                    ); 
                }
            } 

            # Se valida que existe los ids de los usuarios
            if(isset($arraySender['user'])) {

                $modelSender = User::findAll(['id' => $arraySender['user']]);

                foreach($modelSender as $dataUser){

                    $senderName = $dataUser->userDetalles->nombreUserDetalles.' '.$dataUser->userDetalles->apellidoUserDetalles;
                    $senderDocument= $dataUser->userDetalles->documento;      
                    $senderEmail = $dataUser->email;                   
                    $senderAddress = $dataUser->gdTrdDependencia->nombreGdTrdDependencia; 

                    $dataBase64Params = array(
                        str_replace(array('/', '+'), array('_', '-'), base64_encode($dataUser->id)),
                    );

                    # Listado de informacion
                    $dataList[] = array(
                        'data'              => $dataBase64Params,
                        'id'                => $dataUser->id, //$dataRelation->idRadiRadicado,
                        'document'          => $senderDocument,
                        'senderName'        => $senderName,
                        'email'             => $senderEmail,
                        'address'           => $senderAddress,
                        'rowSelect'         => false,
                        'idInitialList'     => 0
                    ); 
                }
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'remitenteDestinatario_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationSender->all();
            $relationSender->limit($limitRecords);
            $modelRelation = $relationSender->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            $arraySender = [];
            foreach($modelRelation as $dataRelation) {

                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]); 
                
                foreach($sender as $dataSender){

                    # Se construye un array que contiene los ids del remitente sin repetirse
                    if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                        
                        if (isset($arraySender['client'])) {
                            if(!in_array($dataSender->idRadiPersona, $arraySender['client'])){
                                $arraySender['client'][] = $dataSender->idRadiPersona;
                            }
                        } else {
                            $arraySender['client'][] = $dataSender->idRadiPersona;
                        }                    
        
                    } else {
                        if (isset($arraySender['user'])) {
                            if(!in_array($dataSender->idRadiPersona, $arraySender['user'])){
                                $arraySender['user'][] = $dataSender->idRadiPersona;
                            }
                        } else {
                            $arraySender['user'][] = $dataSender->idRadiPersona;
                        }
                    }
                }           
            }

            # Se valida que existe los ids de los clientes
            if(isset($arraySender['client'])){
                $modelSender = Clientes::findAll(['idCliente' => $arraySender['client']]);

                foreach($modelSender as $dataClient){
                
                    if($dataClient){
                        $senderName = $dataClient->getFullName();
                        $senderDocument= $dataClient->numeroDocumentoCliente;                   
                        $senderEmail = $dataClient->correoElectronicoCliente;                   
                        $senderAddress = $dataClient->direccionCliente; 
                    }else{
                        $senderName = ''; 
                        $senderDocument= '';                   
                        $senderEmail = '';                   
                        $senderAddress = ''; 
                    }                

                    $dataBase64Params = array(
                        str_replace(array('/', '+'), array('_', '-'), base64_encode($dataClient->idCliente)),
                    );

                    # Listado de informacion
                    $dataList[] = array(
                        'data'              => $dataBase64Params,
                        'id'                => $dataClient->idCliente, //$dataRelation->idRadiRadicado,
                        'document'          => $senderDocument,
                        'senderName'        => $senderName,
                        'email'             => $senderEmail,
                        'address'           => $senderAddress,
                        'rowSelect'         => false,
                        'idInitialList'     => 0
                    ); 
                }
            } 

            # Se valida que existe los ids de los usuarios
            if(isset($arraySender['user'])) {

                $modelSender = User::findAll(['id' => $arraySender['user']]);

                foreach($modelSender as $dataUser){

                    $senderName = $dataUser->userDetalles->nombreUserDetalles.' '.$dataUser->userDetalles->apellidoUserDetalles;
                    $senderDocument= $dataUser->userDetalles->documento;      
                    $senderEmail = $dataUser->email;                   
                    $senderAddress = $dataUser->gdTrdDependencia->nombreGdTrdDependencia; 

                    $dataBase64Params = array(
                        str_replace(array('/', '+'), array('_', '-'), base64_encode($dataUser->id)),
                    );

                    # Listado de informacion
                    $dataList[] = array(
                        'data'              => $dataBase64Params,
                        'id'                => $dataUser->id, //$dataRelation->idRadiRadicado,
                        'document'          => $senderDocument,
                        'senderName'        => $senderName,
                        'email'             => $senderEmail,
                        'address'           => $senderAddress,
                        'rowSelect'         => false,
                        'idInitialList'     => 0
                    ); 

                    $total++;
                    if($total == Yii::$app->params['limitRecordsReports']){ break; }
                }
            }


            // Validar que el formulario exista 
            $formType = HelperDynamicForms::createDataForForm('indexReporteRemitente');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }
   
    /**
     * Lists all reporte de permisos de operación segun el perfil
     * @return mixed
     */
    public function actionIndexPermissionRole($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    }  else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de permisos de operaciones a los perfiles
        $relationPermission =  RolesTiposOperaciones::find();
            $relationPermission = HelperQueryDb::getQuery('innerJoin', $relationPermission, 'rolesOperaciones', ['rolesOperaciones' => 'idRolOperacion', 'rolesTiposOperaciones' => 'idRolOperacion']);                

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {               
                case 'idRolModuloOperacion':                
                    $relationPermission->andWhere(['IN', 'rolesOperaciones.' . $field, $value]);
                break;   
                case 'idRol':                  
                    $relationPermission->andWhere(['IN', 'rolesTiposOperaciones.' . $field, $value]);
                break;     
                default: //Operacion, submodulo
                    $relationPermission->andWhere([Yii::$app->params['like'], 'rolesOperaciones.' . $field, $value]);
                break;              
            }                
        }

        # Orden descendente para ver los últimos registros creados
        $relationPermission->orderBy(['rolesTiposOperaciones.idRolTipoOperacion' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationPermission->all();
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRolTipoOperacion)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'            => $dataBase64Params,
                    'id'              => $dataRelation->idRolTipoOperacion,
                    'role'            => isset($dataRelation->rol->nombreRol) ? $dataRelation->rol->nombreRol : 'sin rol',
                    'module'          => $dataRelation->rolOperacion->rolModuloOperacion->nombreRolModuloOperacion,
                    'submodule'       => $dataRelation->rolOperacion->moduloRolOperacion,
                    'operation'       => $dataRelation->rolOperacion->aliasRolOperacion, 
                    'rowSelect'       => false,
                    'idInitialList'   => 0
                );               
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'permisosOperacionPerfil_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationPermission->all();
            $relationPermission->limit($limitRecords);
            $modelRelation = $relationPermission->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRolTipoOperacion)),
                );
            
                # Listado de informacion
                $dataList[] = array(
                    'data'            => $dataBase64Params,
                    'id'              => $dataRelation->idRolTipoOperacion,
                    'role'            => isset($dataRelation->rol->nombreRol) ? $dataRelation->rol->nombreRol : 'sin rol',
                    'module'          => $dataRelation->rolOperacion->rolModuloOperacion->nombreRolModuloOperacion,
                    'submodule'       => $dataRelation->rolOperacion->moduloRolOperacion,
                    'operation'       => $dataRelation->rolOperacion->aliasRolOperacion, 
                    'rowSelect'       => false,
                    'idInitialList'   => 0
                );  
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteRolPermiso');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de radicados por tiempo de respuesta y dependencia
     * @return mixed
     */
    public function actionIndexRadiResponseTime($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }

                    }  else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }
                        }
                    }
                }
            }
        }

        # Se consulta la vista que proporciona los radicados con la fecha de respuesta
        $relationModelView = ViewRadiResponseTime::find();

        # Se itera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idTrdDepeUserTramitador':
                case 'user_idTramitador':
                case 'idCgTipoRadicado':
                case 'idCgRegional':
                case 'idTrdTipoDocumental':
                    $relationModelView->andWhere(['IN', $field, $value]);
                break;
                case 'fechaInicial':
                    $relationModelView->andWhere(['>=', 'creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationModelView->andWhere(['<=', 'creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
            }
        }

        # Orden por dependencia
        $relationModelView->orderBy(['idTrdDepeUserTramitador' => SORT_DESC]); 

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationModelView->all();
            $modelRelation = array_reverse($modelRelation);

            $idsRadicados = [];
            $arrayDataByDependence = [];
            /** Recorrer array para agrupar por radicado */
            foreach ($modelRelation as $value) {
                if (!in_array($value['idRadiRadicado'], $idsRadicados)) {

                    /** Validar si la dependencia ya esta en el array */
                    if (isset($arrayDataByDependence[$value['idTrdDepeUserTramitador']])) {

                        $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['total']++;
                        if ($value['fechaRespuesta'] == null) {
                            $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['pendienteRespuesta']++;
                        } else {
                            /** Validar dias de respuesta */
                            $diasRespuesta = HelperRadicacion::calcularDiasEntreFechas($value['creacionRadiRadicado'], $value['fechaRespuesta']);
                            if ($diasRespuesta <= 15) {
                                $columna = 'D' . $diasRespuesta; 
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']][$columna]++;
                            } else {
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['D15+']++;
                            }
                            /** Fin Validar dias de respuesta */
                        }

                    } else {
                        $dataBase64Params = array(
                            str_replace(array('/', '+'), array('_', '-'), base64_encode($value['idTrdDepeUserTramitador'])),
                        );

                        $arrayDataByDependence[$value['idTrdDepeUserTramitador']] = [
                            'data' => $dataBase64Params,
                            'id'   => $value['idTrdDepeUserTramitador'],
                            'nombreGdTrdDependencia'  => $value['codigoGdTrdDependencia'] . ' - ' . $value['nombreGdTrdDependencia'],
                            'D0'  => 0,
                            'D1'  => 0,
                            'D2'  => 0,
                            'D3'  => 0,
                            'D4'  => 0,
                            'D5'  => 0,
                            'D6'  => 0,
                            'D7'  => 0,
                            'D8'  => 0,
                            'D9'  => 0,
                            'D10' => 0,
                            'D11' => 0,
                            'D12' => 0,
                            'D13' => 0,
                            'D14' => 0,
                            'D15' => 0,
                            'D15+' => 0,
                            'pendienteRespuesta' => ($value['fechaRespuesta'] == null) ? 1 : 0,
                            'total'              => 1,
                            'rowSelect'          => false,
                            'idInitialList'      => 0,
                        ];

                        if ($value['fechaRespuesta'] != null) {
                            /** Validar dias de respuesta */
                            $diasRespuesta = HelperRadicacion::calcularDiasEntreFechas($value['creacionRadiRadicado'], $value['fechaRespuesta']);
                            if ($diasRespuesta <= 15) {
                                $columna = 'D' . $diasRespuesta; 
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']][$columna]++;
                            } else {
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['D15+']++;
                            }
                            /** Fin Validar dias de respuesta */
                        }
                    }

                    $idsRadicados[] = $value['idRadiRadicado'];
                }
            }
            /** Fin Recorrer array para agrupar por radicado */

            foreach ($arrayDataByDependence as $row) {
                $dataList[] = $row;
            }

            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'radicadosRespuestaDependencia_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelInitial = $relationModelView->all();
            $relationModelView->limit($limitRecords);
            $modelRelation = $relationModelView->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            $idsRadicados = [];
            $arrayDataByDependence = [];
            /** Recorrer array para agrupar por radicado */
            foreach ($modelRelation as $value) {
                if (!in_array($value['idRadiRadicado'], $idsRadicados)) {

                    /** Validar si la dependencia ya esta en el array */
                    if (isset($arrayDataByDependence[$value['idTrdDepeUserTramitador']])) {

                        $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['total']++;
                        if ($value['fechaRespuesta'] == null) {
                            $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['pendienteRespuesta']++;
                        } else {
                            /** Validar dias de respuesta */
                            $diasRespuesta = HelperRadicacion::calcularDiasEntreFechas($value['creacionRadiRadicado'], $value['fechaRespuesta']);
                            if ($diasRespuesta <= 15) {
                                $columna = 'D' . $diasRespuesta; 
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']][$columna]++;
                            } else {
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['D15+']++;
                            }
                            /** Fin Validar dias de respuesta */
                        }

                    } else {
                        $dataBase64Params = array(
                            str_replace(array('/', '+'), array('_', '-'), base64_encode($value['idTrdDepeUserTramitador'])),
                        );

                        $arrayDataByDependence[$value['idTrdDepeUserTramitador']] = [
                            'data' => $dataBase64Params,
                            'id'   => $value['idTrdDepeUserTramitador'],
                            'nombreGdTrdDependencia'  => $value['codigoGdTrdDependencia'] . ' - ' . $value['nombreGdTrdDependencia'],
                            'D0'  => 0,
                            'D1'  => 0,
                            'D2'  => 0,
                            'D3'  => 0,
                            'D4'  => 0,
                            'D5'  => 0,
                            'D6'  => 0,
                            'D7'  => 0,
                            'D8'  => 0,
                            'D9'  => 0,
                            'D10' => 0,
                            'D11' => 0,
                            'D12' => 0,
                            'D13' => 0,
                            'D14' => 0,
                            'D15' => 0,
                            'D15+' => 0,
                            'pendienteRespuesta' => ($value['fechaRespuesta'] == null) ? 1 : 0,
                            'total'              => 1,
                            'rowSelect'          => false,
                            'idInitialList'      => 0,
                        ];

                        if ($value['fechaRespuesta'] != null) {
                            /** Validar dias de respuesta */
                            $diasRespuesta = HelperRadicacion::calcularDiasEntreFechas($value['creacionRadiRadicado'], $value['fechaRespuesta']);
                            if ($diasRespuesta <= 15) {
                                $columna = 'D' . $diasRespuesta; 
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']][$columna]++;
                            } else {
                                $arrayDataByDependence[$value['idTrdDepeUserTramitador']]['D15+']++;
                            }
                            /** Fin Validar dias de respuesta */
                        }
                    }

                    $idsRadicados[] = $value['idRadiRadicado'];
                }
            }
            /** Fin Recorrer array para agrupar por radicado */

            foreach ($arrayDataByDependence as $row) {
                $dataList[] = $row;
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteRadiResponseTime');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }

            Yii::$app->response->statusCode = 200;
            /*return*/ $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all cgReportes
     * @return dataReporte
     */
    public function actionIndexList()
    {

        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            
            $modelReporte = CgReportes::find()
                ->where(['estadoCgReporte' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();
            
            $dataReporte = [];
            foreach($modelReporte as $reporte){
                $dataReporte[] = [
                    'ruta' => $reporte->actionCgReporte,
                    'label' => $reporte->nombreCgReporte,
                    'description' => $reporte->descripcionCgReporte,
                    'dtTitles' => Yii::$app->params['cabeceraReportes'][$reporte->idCgReporte]
                ];
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataReporte,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

        } else {
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all reporte de radicados de orden de pago
     * @return mixed
     */
    public function actionIndexRadiOrdenPago($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "10000000");

        if (!empty($request)) {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $dataSender = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {

                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] = $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre, documento y correo de los remitentes
        $idUser = [];
        if (!empty($dataSender) || !empty($dataEmail)){

            $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSender])
                ->orWhere([Yii::$app->params['like'], 'correoElectronicoCliente', $dataSender])
            ->all();
        
            foreach($modelCliente as $infoCliente){
                $idUser[] = $infoCliente->idCliente; 
            }


            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {                
                $name = $expDataSender[0];
                $surname = $expDataSender[1];
                
            } else {                
                $name = $dataSender;
                $surname = $dataSender;
            }

            $modelUserDetalle = UserDetalles::find()
                ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
                ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
                ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            ->all();

            foreach($modelUserDetalle as $infoUserDetalle){
                $idUser[] = $infoUserDetalle->idUser;
            }

            $modelUser = User::find()
                ->where([Yii::$app->params['like'],'email', $dataSender])
            ->all();

            foreach($modelUser as $infoUser){
                $idUser[] = $infoUser->id;
            }
        }


        # Consulta para el reporte de productividad
        $relationFile =  RadiRadicados::find();
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
            $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiRadicadosDetalle', ['radiRadicados' => 'idRadiRadicado', 'radiRadicadosDetalle' => 'idRadiRadicado']);
            $relationFile = $relationFile->where(['radiRadicados.idCgTipoRadicado' => Yii::$app->params['idCgTipoRadicado']['radiCredito']]); 

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idRadiPersona': //remitente, correo
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;    
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                    break;
                case 'idTrdDepeUserTramitador':
                    $relationFile->andWhere(['IN', 'radiResponsables.idDepeRadiResponsables', $value]); 
                    break;
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiResponsables.idUsersRadiResponsables', $value]); 
                    break;
                case 'idTrdDepeUserCreador':
                case 'user_idCreador':
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                    break;
                case 'tipoTramiteRadiRadicado':
                case 'NumFacturaRadiRadicado':
                case 'ValFacturaRadiRadicado':
                    $relationFile->andWhere(['IN', 'radiRadicadosDetalle.' . $field, $value]);
                    break;
                default: //Numero radicado, asunto
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;  
            }
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]);     

        if (is_array($request) && isset($request['typeDownload'])) {
            $modelRelation = $relationFile->all();
            foreach($modelRelation as $dataRelation) {
                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]);   
                $userresponsable = RadiResponsables::findAll(['idRadiRadicado'=> $dataRelation->idRadiRadicado]);
                foreach ($userresponsable as $userR) {
                    $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                }
                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }

                # Fecha de vencimiento
                $expiredDate = date('Y-m-d', strtotime($dataRelation->fechaVencimientoRadiRadicados));

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->idRadiRadicado,
                    'fileNumber'            => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'             => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,
                    'filingDate'            => $dataRelation->creacionRadiRadicado, 
                    'expirationDate'        => $expiredDate,
                    'senderName'            => $senderName,
                    'processingDependency'  => $DependenciaLog,
                    'processingUser'        => $userLog,
                    'creatorDependency'     => $dataRelation->idTrdDepeUserCreador0->nombreGdTrdDependencia,
                    'creatorUser'           => $dataRelation->userIdCreador->userDetalles->nombreUserDetalles.' '.$dataRelation->userIdCreador->userDetalles->apellidoUserDetalles,
                    'typeServicio'          => Yii::$app->params['tipeTramiteRadicadoNumber'][$dataRelation->radiRadicadosDetalle0->tipoTramiteRadiRadicado],
                    'numTicket'             => ($dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado != null || $dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado != '') ? $dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado : 'No aplica',
                    'valTicket'             => ($dataRelation->radiRadicadosDetalle0->ValFacturaRadiRadicado != null) ? $dataRelation->radiRadicadosDetalle0->ValFacturaRadiRadicado : 'No aplica',
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );
            }
            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'OrdenDePago_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            # Limite de la consulta           
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) { 
                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]);   
                $userresponsable = RadiResponsables::findAll(['idRadiRadicado'=> $dataRelation->idRadiRadicado]);
                foreach ($userresponsable as $userR) {
                    $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                }
                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }

                # Fecha de vencimiento
                $expiredDate = date('Y-m-d', strtotime($dataRelation->fechaVencimientoRadiRadicados));

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'                  => $dataBase64Params,
                    'id'                    => $dataRelation->idRadiRadicado,
                    'fileNumber'            => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'             => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,
                    'filingDate'            => $dataRelation->creacionRadiRadicado, 
                    'expirationDate'        => $expiredDate,
                    'senderName'            => $senderName,
                    'processingDependency'  => $DependenciaLog,
                    'processingUser'        => $userLog,
                    'creatorDependency'     => $dataRelation->idTrdDepeUserCreador0->nombreGdTrdDependencia,
                    'creatorUser'           => $dataRelation->userIdCreador->userDetalles->nombreUserDetalles.' '.$dataRelation->userIdCreador->userDetalles->apellidoUserDetalles,
                    'typeServicio'          => Yii::$app->params['tipeTramiteRadicadoNumber'][$dataRelation->radiRadicadosDetalle0->tipoTramiteRadiRadicado],
                    'numTicket'             => ($dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado != null || $dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado != '') ? $dataRelation->radiRadicadosDetalle0->NumFacturaRadiRadicado : 'No aplica',
                    'valTicket'             => ($dataRelation->radiRadicadosDetalle0->ValFacturaRadiRadicado != null) ? $dataRelation->radiRadicadosDetalle0->ValFacturaRadiRadicado : 'No aplica',
                    'rowSelect'             => false,
                    'idInitialList'         => 0
                );    
                
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){
                    break;
                }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteOrdePago');            
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all Reporte Radicados Trasladado por competencia.
     * @return mixed
     */
    public function actionIndexRadiTrasladoCompetencia($request)
    {  
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "10000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }   

        //Lista de campos de la configuracion
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {

                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] = $info;
                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Consulta para el reporte de Traslado
        $relationFile =  GdTrdDependencias::find();
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'cgRegionales', ['cgRegionales' => 'idCgRegional', 'gdTrdDependencias' => 'idCgRegional']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRadicados', ['radiRadicados' => 'idTrdDepeUserCreador', 'gdTrdDependencias' => 'idGdTrdDependencia']);
        $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['cgTrasladoCompetencia' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);

        $relationFile->select(['gdTrdDependencias.idGdTrdDependencia AS id', 'cgRegionales.nombreCgRegional AS regional', "CONCAT(gdTrdDependencias.nombreGdTrdDependencia, ' ', gdTrdDependencias.codigoGdTrdDependencia) AS nombreGdTrdDependencia", new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 1 THEN 1 ELSE 0 END) AS cicr"), 
        new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 2 THEN 1 ELSE 0 END) AS Comisaria"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 3 THEN 1 ELSE 0 END) AS comision"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 4 THEN 1 ELSE 0 END) AS consejo"), 
        new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 5 THEN 1 ELSE 0 END) AS dane"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 6 THEN 1 ELSE 0 END) AS fiscalia"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 7 THEN 1 ELSE 0 END) AS hospital"), 
        new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 8 THEN 1 ELSE 0 END) AS jusgado"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 9 THEN 1 ELSE 0 END) AS ministerio"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 10 THEN 1 ELSE 0 END) AS policia"), 
        new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 11 THEN 1 ELSE 0 END) AS secretria"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado = 12 THEN 1 ELSE 0 END) AS transito"), new \yii\db\Expression("SUM(CASE WHEN cgTrasladoCompetencia.idCgEntidadesTrasladoRadicado > 0 THEN 1 ELSE 0 END) AS TotalGdTrdDependencia"),
        'gdTrdDependencias.idGdTrdDependencia AS id']);

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }

        # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
        if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
            $relationFile->andWhere(['or',
                ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                ['radiInformados.idUser' => Yii::$app->user->identity->id]
            ]);
        }


        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idCgRegional':
                case 'idGdTrdDependencia':
                    $relationFile->andWhere(['IN', 'gdTrdDependencias.' . $field, $value]);
                break; 
                case 'idCgEntidadesTrasladoRadicado':
                    $relationFile->andWhere(['cgTrasladoCompetencia.' . $field =>  $value]);
                break;
            }
        }

        # Orden descendente para ver los últimos registros creados
        $relationFile->orderBy(['gdTrdDependencias.idGdTrdDependencia' => SORT_DESC]);

        if (is_array($request) && isset($request['typeDownload'])) {
            //limita la cantidad de datos para crear los archivos PDF
            if ($request['typeDownload'] === 'pdf') {
                $limitRecords = 15000;
            }
            //extrae todos los datos
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;
    
            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation); $titulo = [];
            foreach ($request['dtTitles'] as $dtTitles) {
                $titulo[] = $dtTitles['title'];
            }
    
            // Usamos array_map para procesar la columna 'observaciones' y eliminar las tabulaciones y eliminar filaas 
            $modelRelation = array_map(function($item) {
                unset($item['id']);
                return $item;
            }, $modelRelation);

            if ($request['typeDownload'] === 'xlsx' || $request['typeDownload'] === 'csv') {
                $csv = $this->path. 'TrasladoCompetencia_.csv';
                if (file_exists($csv)) {
                    unlink($csv);
                }
                //abre el archivo para signar los respectivos datos
                $file = fopen($csv, 'w');
                //asigna el nombre de las columnas
                fputcsv($file, $titulo);

                //asigna todos los datos al archivo CSV
                array_map(fn($row) => fputcsv($file, $row), $modelRelation);
                //CERRAR EL DOCUMENTO 
                fclose($file);

                #valida si se hay que convertir a xlsx
                if ($request['typeDownload'] === 'xlsx') {
                    $xlsx = $this->path. 'TrasladoCompetencia_.xlsx';
                    if (file_exists($xlsx)) {
                        unlink($xlsx);
                    }
                    //convierte a excel
                    exec("unoconvert $csv $xlsx");
                    $csv = $xlsx;
                }
                $responseCreateFile =  array('return' => [], 'path' => $csv);
            }else {
                //convierte a PDF
                $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $modelRelation, $request['typeDownload'], 'TrasladoCompetencia_' . Yii::$app->user->identity->id);
            }

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        } else {
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->asArray()->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {

                $dataRelation["data"] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation['id'])),);
                $dataRelation["rowSelect"] = false;
                $dataRelation["idInitialList"] = 0;
                
                $dataList[$total] = $dataRelation;
    
                $total++;
                if($total == Yii::$app->params['limitRecordsReports']){ break;  }

            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteTraslado');            
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function actionGenerarPlanillas()
    {
        $request = Yii::$app->request;
        $acusesRecibo = RadiAcuseRecibo::find();
        if (HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsAcuseRecibo'], Yii::$app->user->identity->rol->rolesTiposOperaciones))
        {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                $response = [
                    'message' => Yii::t('app', 'errorDesencriptacion'),
                    'data' => Yii::t('app', 'errorDesencriptacion'),
                    'status' => Yii::$app->params['statusErrorEncrypt'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        }
    }

    /**
     * Lists all Reporte Radicados con respuesta parcial
     * @return mixed
     */
    function actionIndexRadiRespuestaParcial($request)
    {  
        ini_set('memory_limit', '10073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//          
        }
 
        //Lista de campos de la configuracion
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecordsReports'];
        $associatedNumber =  [];  // Array de numeros de respuesta
        $associatedNumbers =  "";  // Numero radicado respuesta en string
        $differenceDays = 0;      // Tiempo de respuesta

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {
                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif($key == 'isRadicado'){
                        if($info== 1){$info=CgEstados::getCodigoEstado('statusTodoText', 'activo');}
                        $dataWhere[$key] =  $info;
                    } elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }                       

                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') {  
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Validación del nombre y documento de los remitentes
        $idUser = [];
        if (!empty($dataSender)){

            $dataSenderExplode = explode(' ', $dataSender);

            if(count($dataSenderExplode) == 1){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 2){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 3){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'segundoApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            // Valida Nombre completo del usuario 
            if(count($dataSenderExplode) == 4){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])->all();
            }

            if (!empty($modelCliente)){
                foreach($modelCliente as $infoCliente){
                    $idUser[] = $infoCliente->idCliente;
                }
            }

            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {
                $name = $expDataSender[0];
                $surname = $expDataSender[1];

            } else {
                $name = $dataSender;
                $surname = $dataSender;
            }

            // $modelUser = UserDetalles::find()
            //     ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
            //     ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
            //     ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            // ->all();

            // foreach($modelUser as $infoUser){
            //     $idUser[] = $infoUser->idUser;
            // }
        }

        # Transacción firmar documento
        $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'signDocument']);
        $idTransaction = $modelTransaction->idCgTransaccionRadicado;

        $modelTransaction2 = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'physicallySigned']);
        $idTransaction2 = $modelTransaction2->idCgTransaccionRadicado;

        # Transacción finalizar radicado
        $modelTransactionFinalizar = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'finalizeFiling']);
        $finalizeFiling = $modelTransactionFinalizar->idCgTransaccionRadicado;

        # Consulta para el reporte de respuesta y tiempos de constestación
        $relationFile =  RadiRadicados::find();
         $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiDocumentosPrincipales', ['radiDocumentosPrincipales' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']); 
         $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'radiRemitentes', ['radiRemitentes' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']); 
         $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'cgTrasladoCompetencia', ['radiRadicados' => 'idRadiRadicado', 'cgTrasladoCompetencia' => 'idRadiRadicado']);
         $relationFile = HelperQueryDb::getQuery('leftJoin', $relationFile, 'radiLogRadicados', ['radiLogRadicados' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
         $relationFile->andOnCondition(['radiLogRadicados.idTransaccion' => 103]);
 
 

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $relationFile->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relationFile->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'idRadiPersona': //remitente
                    $relationFile->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'numeroDocumentoCliente': //documento identidad del remitente
                    $relationFile = HelperQueryDb::getQuery('innerJoin', $relationFile, 'clientes', ['radiRemitentes' => 'idRadiPersona', 'clientes' => 'idCliente']);
                    $relationFile->andWhere([Yii::$app->params['like'], 'clientes.' . $field, trim($value)]);
                break;
                case 'idCgTipoRadicado':
                case 'idTrdDepeUserTramitador':
                case 'user_idTramitador':                   
                    $relationFile->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'isRadicado':
                    $relationFile->andWhere(['radiRadicados.' . $field =>  $value]);
                break;
                default: //Numero radicado
                    $relationFile->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;              
            }                
        }

        # Genera filtro para radicados con respuesta parcial 
        $relationFile->andWhere([
            'OR',
            ['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'RespuestaParcial')],
            ['IS NOT', 'radiLogRadicados.idTransaccion', null]
        ]);

        # Orden descendente para ver los últimos registros creados
        $relationFile->orderBy([
            'radiRadicados.creacionRadiRadicado' => SORT_DESC,
            'radiRadicados.idRadiRadicado' => SORT_DESC
        ]);

        if (is_array($request) && isset($request['typeDownload'])) {
            // Valida que se envie limitante de registros para limitar la descarga del reporte 
            $flgFilterDownload = false;
            if (!empty($request['filterOperation'])){
                foreach($request['filterOperation'] as $field) {
                    foreach($field as $key => $info){
                        if ($key == 'inputFilterLimit') {
                            // $limitRecordsDownload = $info;
                            // return $limitRecordsDownload;
                            if (is_numeric($info)) {
                                $flgFilterDownload = true;
                                $limitRecordsDownload = $info;
                            }
                            continue;   
                        }
                    }
                }
            }

            $modelRelation = $relationFile->all();
            if ($flgFilterDownload){
                $valoresRecortados = array_slice($modelRelation, 0, $limitRecordsDownload);
                $modelRelation = $valoresRecortados;
            }
            
            $modelRelation = array_reverse($modelRelation);

            # Refactoring de consultas para generaciónd de reportes 
            # Información del radicado asociado a trasladado por competencia
            $generalModelTraladado = CgTrasladoCompetencia::find()->indexBy('idRadiRadicado')->all();
            $generalEntidadesTraslado = CgEntidadesTrasladoRadicado::find()->indexBy('idCgEntidadestrasladoRadicado')->all();

            # Información del remitente
            $generalSender = RadiRemitentes::find()->indexBy('idRadiRadicado')->all();  
            $generalUserresponsable = RadiResponsables::find()->indexBy('idRadiRadicado')->all();   

            # Información detalle de la PQRS
            $generalClasificacionPqrs = RadiRadicadosDetallePqrs::find()->indexBy('idRadiRadicado')->all();

            # Información Documentos 
            $generalDocumentNumbers = RadiDocumentosPrincipales::find()
            ->where([
                'or',
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
            ])
            ->andWhere(['idRadiRadicado' => array_column($modelRelation, 'idRadiRadicado')])
            ->indexBy('idRadiRadicado')
            ->all();
                
            # Consulta para obtener el número radicado de respuesta
            $generalModelDocument = RadiDocumentosPrincipales::find()
            ->where([
                'or',
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')],
                ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales','CombinadoSinFirmas')]
            ])
            ->andWhere(['idRadiRadicado' => array_column($modelRelation, 'idRadiRadicado')])
            ->indexBy('idRadiRadicado');

            $generalModelDocument = $generalModelDocument->all();
            $datos =[];    
            foreach($modelRelation as $dataRelation) {  

                # Información del radicado asociado a trasladado por competencia
                $trasladoCompetencia = ' No ';
                if(isset($generalModelTraladado[$dataRelation->idRadiRadicado])) {
                    $modelTraslado = $generalModelTraladado[$dataRelation->idRadiRadicado];
                    if(isset($modelTraslado)) {
                        $trasladoCompetencia = ' Si - '.$modelTrasladado->cgEntidadesTrasladoRadicado;
                    }
                }

                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = [];
                $sender[] = isset($generalSender[$dataRelation->idRadiRadicado]) ? $generalSender[$dataRelation->idRadiRadicado] : '';
                $userresponsable = [];
                $userresponsable[] = isset($generalUserresponsable[$dataRelation->idRadiRadicado]) ? $generalUserresponsable[$dataRelation->idRadiRadicado] : '';
             
                foreach ($userresponsable as $userR) {   
                    if (!empty($userR->userIdTramitador)){
                        $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    }
                    if (!empty($userR->idTrdDepeUserTramitador0)){
                        $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';  
                    }   
                }

                # Información detalle de la PQRS
                $applicationClass = '';
                if($dataRelation->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){
                    $clasificacionPqrs = isset($generalClasificacionPqrs[$dataRelation->idRadiRadicado]) ? $generalClasificacionPqrs[$dataRelation->idRadiRadicado] : '';
                    if (!empty($clasificacionPqrs)){
                        $applicationClass = $clasificacionPqrs->idCgClasificacionPqrs0->nombreCgClasificacionPqrs;
                    }     
                }

                # Estado del radicado
                $estadoRadicado = CgEstados::findOne(['estado' => $dataRelation->estadoRadiRadicado, 'componente' => 'statusTodoText']);

                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }  

                # Consulta para obtener el número radicado de respuesta
                //return $generalModelDocument;
                $modelDocument = [];
                $modelDocument[] = isset($generalModelDocument[$dataRelation->idRadiRadicado]) ? $generalModelDocument[$dataRelation->idRadiRadicado] : '';

                if(!empty($modelDocument)){
                    //return $modelDocument;
                    $responses = [];

                    foreach($modelDocument as $index => $document){  
                        // Se realiza busquda de radicados de respuesta 
                        if (!empty($document->idRadiRadicado)){
                            $id = $document->idRadiRadicado;
                            $modelDocumentosRespuesta = RadiDocumentosPrincipales::find()
                                ->select(['radiDocumentosPrincipales.idRadiRespuesta', 'radiLogRadicados.fechaRadiLogRadicado'])
                                ->innerJoin('radiLogRadicados', 'radiDocumentosPrincipales.idRadiRadicado = radiLogRadicados.idRadiRadicado')
                                ->where(['IN', 'radiDocumentosPrincipales.idRadiRadicado', $id])
                                ->andWhere(['or',['idTransaccion' => $idTransaction],['idTransaccion' => $idTransaction2]])
                                ->andWhere(['or',
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')]
                                ])
                                ->groupBy('radiDocumentosPrincipales.idRadiRespuesta') 
                                ->orderBy(['radiDocumentosPrincipales.idRadiRespuesta' => SORT_ASC])
                                
                            ->all();
                            //return $modelDocumentosRespuesta->createCommand()->getRawSql();

                            if(!empty($modelDocumentosRespuesta)){
                                foreach($modelDocumentosRespuesta as $index => $documentoRespuesta){
                                    $associatedNumber = '';
                                    $date = '';
                                    $differenceDays = '';
                                    if(!empty($documentoRespuesta->idRadiRespuesta)){
                                        // $associatedNumber[$dataRelation->idRadiRadicado][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                                        //$associatedNumber = $documentoRespuesta->idRadiRespuesta0->numeroRadiRadicado;
                                        $numeroRadicadoRespuesta = RadiRadicados::find()
                                            ->where(['IN', 'radiRadicados.idRadiRadicado', $documentoRespuesta->idRadiRespuesta])
                                        ->one();
                                        $associatedNumber = $numeroRadicadoRespuesta->numeroRadiRadicado;

                                        // if ($associatedNumber == '2024-998-003091-1'){
                                        //     return $id;
                                        // }
                                        $date = $numeroRadicadoRespuesta->creacionRadiRadicado;

                                        $modelLog = RadiLogRadicados::find();
                                        $modelLog = $modelLog->where(['or',['idTransaccion' => $idTransaction],['idTransaccion' => $idTransaction2]]);
                                        $modelLog = $modelLog->andWhere(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                                        $modelLog = $modelLog->one();

                                        if(!is_null($modelLog)){
                                            $dateResponse = $modelLog->fechaRadiLogRadicado;
                                            $date1 = new DateTime($dateResponse);
                                            $date2 = new DateTime($dataRelation->creacionRadiRadicado);
    
                                            $diff = $date2->diff($date1);
                                            // $differenceDays = $diff->days;
                                            //dd($dateResponse, $dataRelation->creacionRadiRadicado);
                                            $differenceDays = HelperRadicacion::calcularDiasEntreFechas($dateResponse, $dataRelation->creacionRadiRadicado);
                                            $differenceDays = (int) $differenceDays * -1;
                                        }
                                    } 

                                    $responses[$index] = [
                                        'numeroRespuesta' => $associatedNumber,
                                        'fechaRespuesta' => $date,
                                        'tiempoRespuesta' => $differenceDays,
                                    ];
                                }                
                            } 
                        }     
                    }
                }
               
                # Consulta para obtener usuario que finalizo
                $modelLogFinalizado = RadiLogRadicados::find();
                $modelLogFinalizado = $modelLogFinalizado->where(['idTransaccion' => $finalizeFiling]);
                $modelLogFinalizado = $modelLogFinalizado->andWhere(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                $modelLogFinalizado = $modelLogFinalizado->one();

                if(!is_null($modelLogFinalizado)){
                    $dependenciaResponsable = $modelLogFinalizado->dependencia->nombreGdTrdDependencia;
                    $usuarioResponsable = $modelLogFinalizado->user->userDetalles->nombreUserDetalles.' '.$modelLogFinalizado->user->userDetalles->apellidoUserDetalles;
                }else{
                    $dependenciaResponsable = '';
                    $usuarioResponsable = '';
                }

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                $numberResponse = '';
                $dateResponse = '';
                $daysResponse = '';
                $numeroSegundaRespuesta = '';
                $fechaSegundaRespuesta = '';
                $tiempoSegundaRespuesta = '';

                // Asignar valores condicionales desde el array $responses si existen
                if (!empty($responses[0])) {
                    $numberResponse = !empty($responses[0]['numeroRespuesta']) ? $responses[0]['numeroRespuesta'] : '';
                    $dateResponse = !empty($responses[0]['fechaRespuesta']) ? $responses[0]['fechaRespuesta'] : '';
                    $daysResponse = !empty($responses[0]['tiempoRespuesta']) ? $responses[0]['tiempoRespuesta'] : '';
                }

                if (!empty($responses[1])) {
                    $numeroSegundaRespuesta = !empty($responses[1]['numeroRespuesta']) ? $responses[1]['numeroRespuesta'] : '';
                    $fechaSegundaRespuesta = !empty($responses[1]['fechaRespuesta']) ? $responses[1]['fechaRespuesta'] : '';
                    $tiempoSegundaRespuesta = !empty($responses[1]['tiempoRespuesta']) ? $responses[1]['tiempoRespuesta'] : '';
                }
                
                # Listado de informacion
                $dataList[] = array(
                    'data'                    => $dataBase64Params,
                    'id'                      => $dataRelation->idRadiRadicado,
                    'fileNumber'              => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'               => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,                
                    'filingDate'              => $dataRelation->creacionRadiRadicado,
                    'subject'                 => $dataRelation->asuntoRadiRadicado,
                    'documentType'            => $dataRelation->trdTipoDocumental->nombreTipoDocumental,
                    'applicationClass'        => $applicationClass,
                    'senderName'              => $senderName,
                    'receptionType'           => $dataRelation->cgMedioRecepcion->nombreCgMedioRecepcion,
                    'processingDependency'    => $DependenciaLog,
                    'processingUser'          => $userLog,
                    'numberResponse'          => $numberResponse,
                    'dateResponse'            => $dateResponse,
                    'dateExpiration'          => $dataRelation->fechaVencimientoRadiRadicados,
                    'daysResponse'            => $daysResponse,
                    'responsibleDependency'   => $dependenciaResponsable,  
                    'responsibleUser'         => $usuarioResponsable,   
                    'filingStatus'            => $estadoRadicado->texto,
                    'trasladoCompetencia'     => $trasladoCompetencia,
                    'tipoPermisoRadiRadicado' => CgEstados::getTextoEstado('tipoPermisoRadicado', $dataRelation->tipoPermisoRadiRadicado),
                    'rowSelect'               => false,
                    'idInitialList'           => 0,
                    'numeroSegundaRespuesta'   => $numeroSegundaRespuesta,
                    'fechaSegundaRespuesta'   => $fechaSegundaRespuesta,
                    'tiempoSegundaRespuesta'   => $tiempoSegundaRespuesta,
                );  
            }
            // return $datos;
            $responseCreateFile = $this->createFileToDownload($request['dtTitles'], $dataList, $request['typeDownload'], 'respuestaParcial_' . Yii::$app->user->identity->id);

            Yii::$app->response->statusCode = 200;
            if (!$responseCreateFile) {
                $response = [
                    'typeMsg' => 'danger',
                    'message' => 'No fue posible crear el archivo',
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {
                $response = [
                    'typeMsg' => 'success',
                    'message' => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        }   else {
            //return $relationFile->createCommand()->getRawSql();
            // $modelInitial = $relationFile->all();
            $relationFile->limit($limitRecords);
            $modelRelation = $relationFile->all();
            $total = 0;

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);
            
            foreach($modelRelation as $dataRelation) {  

                # Información del radicado asociado a trasladado por competencia
                $modelTraladado = CgTrasladoCompetencia::findOne(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                if($modelTraladado){
                    $trasladoCompetencia = ' Si - '.$modelTraladado->cgEntidadesTrasladoRadicado;
                }
                else{
                    $trasladoCompetencia = ' No ';
                }

                $userLog = ''; $DependenciaLog = '';
                # Información del remitente
                $sender = RadiRemitentes::findAll(['idRadiRadicado' => $dataRelation->idRadiRadicado]);       
                $userresponsable = RadiResponsables::findAll(['idRadiRadicado'=> $dataRelation->idRadiRadicado]);
                foreach ($userresponsable as $userR) {
                    $userLog .= $userR->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userR->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                    $DependenciaLog .= $userR->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                }

                # Información detalle de la PQRS
                if($dataRelation->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){
                    $clasificacionPqrs = RadiRadicadosDetallePqrs::findOne(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                    if (!empty($clasificacionPqrs)){
                        $applicationClass = $clasificacionPqrs->idCgClasificacionPqrs0->nombreCgClasificacionPqrs;
                    } else{
                        $applicationClass = '';    
                    }
                    
                }else{
                    $applicationClass = '';
                }

                # Estado del radicado
                $estadoRadicado = CgEstados::findOne(['estado' => $dataRelation->estadoRadiRadicado, 'componente' => 'statusTodoText']);

                # Si hay más de un registro mostrará el texto de múltiple sino muestra el nombre del remitente
                if(count($sender) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                } else {
                    foreach($sender as $dataSender){

                        if($dataSender->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            # Se obtiene la información del cliente
                            $modelSender = Clientes::findOne(['idCliente' => $dataSender->idRadiPersona]);                       
                            
                            if($modelSender){
                                $senderName = $modelSender->getFullName();
                            }else{
                                $senderName = '';
                            }
            
                        } else {
                            # Se obtiene la información del usuario o funcionario
                            $modelSender = User::findOne(['id' => $dataSender->idRadiPersona]);                       
                            $senderName = $modelSender->userDetalles->nombreUserDetalles.' '.$modelSender->userDetalles->apellidoUserDetalles;               
                        }
                    }
                }  

                # Consulta para obtener el número radicado de respuesta
                $modelDocument = RadiDocumentosPrincipales::find();
                $modelDocument = $modelDocument->where(['or',
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')],
                    // ['radiDocumentosPrincipales.estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'CombinadoSinFirmas')]
                ]);
                $modelDocument = $modelDocument->andWhere(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                $modelDocument = $modelDocument->all();

                if(!empty($modelDocument)){
                    //return $modelDocument;
                    $responses = [];

                    foreach($modelDocument as $index => $document){  
                        // Se realiza busquda de radicados de respuesta 
                        if (!empty($document->idRadiRadicado)){
                            $id = $document->idRadiRadicado;
                            $modelDocumentosRespuesta = RadiDocumentosPrincipales::find()
                                ->select(['radiDocumentosPrincipales.idRadiRespuesta', 'radiLogRadicados.fechaRadiLogRadicado'])
                                ->innerJoin('radiLogRadicados', 'radiDocumentosPrincipales.idRadiRadicado = radiLogRadicados.idRadiRadicado')
                                ->where(['IN', 'radiDocumentosPrincipales.idRadiRadicado', $id])
                                ->andWhere(['or',['idTransaccion' => $idTransaction],['idTransaccion' => $idTransaction2]])
                                ->andWhere(['or',
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')]
                                ])
                                ->groupBy('radiDocumentosPrincipales.idRadiRespuesta') 
                                ->orderBy(['radiDocumentosPrincipales.idRadiRespuesta' => SORT_ASC])
                                
                            ->all();
                            //return $modelDocumentosRespuesta->createCommand()->getRawSql();

                            if(!empty($modelDocumentosRespuesta)){
                                foreach($modelDocumentosRespuesta as $index => $documentoRespuesta){
                                    $associatedNumber = '';
                                    $date = '';
                                    $differenceDays = '';
                                    if(!empty($documentoRespuesta->idRadiRespuesta)){
                                        // $associatedNumber[$dataRelation->idRadiRadicado][] = $document->idRadiRespuesta0->numeroRadiRadicado;
                                        //$associatedNumber = $documentoRespuesta->idRadiRespuesta0->numeroRadiRadicado;
                                        $numeroRadicadoRespuesta = RadiRadicados::find()
                                            ->where(['IN', 'radiRadicados.idRadiRadicado', $documentoRespuesta->idRadiRespuesta])
                                        ->one();

                                        $associatedNumber = $numeroRadicadoRespuesta->numeroRadiRadicado;
                                        $date = $numeroRadicadoRespuesta->creacionRadiRadicado;

                                        $modelLog = RadiLogRadicados::find();
                                        $modelLog = $modelLog->where(['or',['idTransaccion' => $idTransaction],['idTransaccion' => $idTransaction2]]);
                                        $modelLog = $modelLog->andWhere(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                                        $modelLog = $modelLog->one();

                                        if(!is_null($modelLog)){
                                            $dateResponse = $modelLog->fechaRadiLogRadicado;
                                            $date1 = new DateTime($dateResponse);
                                            $date2 = new DateTime($dataRelation->creacionRadiRadicado);
    
                                            $diff = $date2->diff($date1);
                                            // $differenceDays = $diff->days;
                                            $differenceDays = HelperRadicacion::calcularDiasEntreFechas($dateResponse, $dataRelation->creacionRadiRadicado);
                                            $differenceDays = (int) $differenceDays * -1;
                                        }
                                    } 

                                    $responses[$index] = [
                                        'numeroRespuesta' => $associatedNumber,
                                        'fechaRespuesta' => $date,
                                        'tiempoRespuesta' => $differenceDays,
                                    ];
                                }                
                            } 
                        }     
                    }
                }
                
                
                # Consulta para obtener usuario que finalizo
                $modelLogFinalizado = RadiLogRadicados::find();
                $modelLogFinalizado = $modelLogFinalizado->where(['idTransaccion' => $finalizeFiling]);
                $modelLogFinalizado = $modelLogFinalizado->andWhere(['idRadiRadicado' => $dataRelation->idRadiRadicado]);
                $modelLogFinalizado = $modelLogFinalizado->one();

                if(!is_null($modelLogFinalizado)){
                    $dependenciaResponsable = $modelLogFinalizado->dependencia->nombreGdTrdDependencia;
                    $usuarioResponsable = $modelLogFinalizado->user->userDetalles->nombreUserDetalles.' '.$modelLogFinalizado->user->userDetalles->apellidoUserDetalles;
                }else{
                    $dependenciaResponsable = '';
                    $usuarioResponsable = '';
                }

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idRadiRadicado)),
                );

                $numberResponse = '';
                $dateResponse = '';
                $daysResponse = '';
                $numeroSegundaRespuesta = '';
                $fechaSegundaRespuesta = '';
                $tiempoSegundaRespuesta = '';

                // Asignar valores condicionales desde el array $responses si existen
                if (!empty($responses[0])) {
                    $numberResponse = !empty($responses[0]['numeroRespuesta']) ? $responses[0]['numeroRespuesta'] : '';
                    $dateResponse = !empty($responses[0]['fechaRespuesta']) ? $responses[0]['fechaRespuesta'] : '';
                    $daysResponse = !empty($responses[0]['tiempoRespuesta']) ? $responses[0]['tiempoRespuesta'] : '';
                }

                if (!empty($responses[1])) {
                    $numeroSegundaRespuesta = !empty($responses[1]['numeroRespuesta']) ? $responses[1]['numeroRespuesta'] : '';
                    $fechaSegundaRespuesta = !empty($responses[1]['fechaRespuesta']) ? $responses[1]['fechaRespuesta'] : '';
                    $tiempoSegundaRespuesta = !empty($responses[1]['tiempoRespuesta']) ? $responses[1]['tiempoRespuesta'] : '';
                }

                # Listado de informacion
                $dataList[] = array(
                    'data'                     => $dataBase64Params,
                    'id'                       => $dataRelation->idRadiRadicado,
                    'fileNumber'               => HelperConsecutivo::numeroRadicadoXTipoRadicado($dataRelation->numeroRadiRadicado, $dataRelation->idCgTipoRadicado,$dataRelation->isRadicado),
                    'filedType'                => $dataRelation->cgTipoRadicado->nombreCgTipoRadicado,                
                    'filingDate'               => $dataRelation->creacionRadiRadicado,
                    'subject'                  => $dataRelation->asuntoRadiRadicado,
                    'documentType'             => $dataRelation->trdTipoDocumental->nombreTipoDocumental,
                    'applicationClass'         => $applicationClass,
                    'senderName'               => $senderName,
                    'receptionType'            => $dataRelation->cgMedioRecepcion->nombreCgMedioRecepcion,
                    'processingDependency'     => $DependenciaLog,
                    'processingUser'           => $userLog,
                    'numberResponse'           => $numberResponse,
                    'dateResponse'             => $dateResponse,
                    'dateExpiration'           => $dataRelation->fechaVencimientoRadiRadicados,
                    'daysResponse'             => $daysResponse,
                    'responsibleDependency'    => $dependenciaResponsable,  
                    'responsibleUser'          => $usuarioResponsable,
                    'tipoPermisoRadiRadicado'  => CgEstados::getTextoEstado('tipoPermisoRadicado', $dataRelation->tipoPermisoRadiRadicado),
                    'filingStatus'             => $estadoRadicado->texto,
                    'trasladoCompetencia'      => $trasladoCompetencia,             
                    'rowSelect'                => false,
                    'idInitialList'            => 0,
                    'numeroSegundaRespuesta'   => $numeroSegundaRespuesta,
                    'fechaSegundaRespuesta'   => $fechaSegundaRespuesta,
                    'tiempoSegundaRespuesta'   => $tiempoSegundaRespuesta,
                );   
                
                $total++;
                // if($total == Yii::$app->params['limitRecordsReports']){ break; }
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexReporteRespuestaParcial');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

/**
 * Reporte reclasificación de expedientes
 */

    public function actionIndexTrdReclassificationFiles($request)
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            $request   = ($decrypted['status'] == true) ? $decrypted['request'] : '';
        }

        $dataList     = [];
        $dataWhere    = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach ($request['filterOperation'] as $field) {
                foreach ($field as $key => $info) {
                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }
                    if (isset($info) && $info !== null) {
                        if (is_array($info) && !empty($info)) {
                            $dataWhere[$key] = $info;
                        } elseif (!is_array($info) && trim($info) != '') {
                            $dataWhere[$key] = trim($info);
                        }
                    }
                }
            }
        }

        $extraerCampo = function ($texto, $campo) {
            if (preg_match('/' . preg_quote($campo, '/') . ':\s*([^,]+)/iu', $texto, $m)) {
                return trim($m[1]);
            }
            return '';
        };

        $extraerNumeroExpediente = function ($texto) {
            // Cubre eventoLog: "...con número de expediente: 2025998030137"
            // Cubre antesLog:  "Número expediente: 2025998030137, ..."
            if (preg_match('/n[úu]mero\s+(?:de\s+)?expediente[:\s]+([^\s,\n]+)/iu', $texto, $m)) {
                return trim($m[1]);
            }
            return '';
        };

        // ── Consulta de logs de expedientes ───────────────────────
        $query = (new \yii\db\Query())
            ->select([
                'l.idLog',
                'l.idUser',
                'l.userNameLog',
                'l.fechaLog',
                'l.eventoLog',
                'l.antesLog',
                'l.despuesLog',
            ])
            ->from('log l')
            ->where(['like', 'l.moduloLog', 'gestionDocumental/expedientes/update'])
            ->andWhere(['like', 'l.eventoLog', 'Se actualizaron los datos']);

        // Filtros sobre el log
        foreach ($dataWhere as $field => $value) {
            switch ($field) {
                case 'fechaInicial':
                    $query->andWhere(['>=', 'l.fechaLog', trim($value) . Yii::$app->params['timeStart']]);
                    break;
                case 'fechaFinal':
                    $query->andWhere(['<=', 'l.fechaLog', trim($value) . Yii::$app->params['timeEnd']]);
                    break;
                case 'idUsuario':
                    $query->andWhere(['IN', 'l.idUser', $value]);
                    break;
            }
        }
        if (!$limitRecords) {
            $limitRecords = 10000;
        }
        $query->orderBy(['l.fechaLog' => SORT_DESC]);
        $logs  = $query->limit($limitRecords)->all();
        $total = 0;
        $expedientesProcesados = [];

        foreach ($logs as $log) {
            $serieAntes      = $extraerCampo($log['antesLog'],  'Serie');
            $subserieAntes   = $extraerCampo($log['antesLog'],  'Subserie');
            $serieDespues    = $extraerCampo($log['despuesLog'], 'Serie');
            $subserieDespues = $extraerCampo($log['despuesLog'], 'Subserie');
            $accesoAntes = $extraerCampo($log['antesLog'], 'Clasificación acceso');
            $accesoDespues = $extraerCampo($log['despuesLog'], 'Clasificación acceso');

            // Solo cambios reales en serie o subserie o acceso
            if ($serieAntes === $serieDespues && $subserieAntes === $subserieDespues && $accesoAntes === $accesoDespues) {
                continue;
            }

            $numeroExpediente = $extraerNumeroExpediente($log['antesLog']);
            if (empty($numeroExpediente)) {
                $numeroExpediente = $extraerNumeroExpediente($log['eventoLog']);
            }
            if (empty($numeroExpediente)) continue;
            if (isset($expedientesProcesados[$numeroExpediente])) {
                continue;
            }
            // ── Buscar expediente con JOINs para aplicar filtros
            $expQuery = (new \yii\db\Query())
                ->select([
                    'e.idGdExpediente',
                    'e.numeroGdExpediente',
                    'e.nombreGdExpediente',
                    'e.fechaProcesoGdExpediente',
                    'e.idGdTrdDependencia',
                    'e.idGdTrdSerie',
                    'e.idGdTrdSubserie',
                    'd.nombreGdTrdDependencia AS dependencia',
                    'h.observacionGdHistoricoExpediente AS observacion',
                    "CONCAT(COALESCE(ud.nombreUserDetalles,''), ' ', COALESCE(ud.apellidoUserDetalles,'')) AS nombreUsuario",
                ])
                ->from('gdExpedientes e')
                ->leftJoin('gdTrdDependencias d', 'd.idGdTrdDependencia = e.idGdTrdDependencia')
                ->leftJoin(
                    'gdHistoricoExpedientes h',
                    // El histórico más cercano en fecha al momento del log
                    'h.idGdExpediente = e.idGdExpediente
         AND h.idGdHistoricoExpediente = (
             SELECT h2.idGdHistoricoExpediente
             FROM gdHistoricoExpedientes h2
             WHERE h2.idGdExpediente = e.idGdExpediente
             ORDER BY ABS(TIMESTAMPDIFF(SECOND, h2.creacionGdHistoricoExpediente, :fechaLog))
             LIMIT 1
         )'
                )
                ->leftJoin('userDetalles ud', 'ud.idUser = h.idUser')
                ->where(['e.numeroGdExpediente' => $numeroExpediente])
                ->addParams([':fechaLog' => $log['fechaLog']]);


            if (isset($dataWhere['idSerie'])) {
                $expQuery->andWhere(['IN', 'e.idGdTrdSerie', $dataWhere['idSerie']]);
            }
            if (isset($dataWhere['idSubserie'])) {
                $expQuery->andWhere(['IN', 'e.idGdTrdSubserie', $dataWhere['idSubserie']]);
            }
            if (isset($dataWhere['idDependencia'])) {
                $expQuery->andWhere(['IN', 'e.idGdTrdDependencia', $dataWhere['idDependencia']]);
            }

            $expediente = $expQuery->one();

            if (empty($expediente)) continue;

            if (
                isset($dataWhere['numeroExpediente']) &&
                stripos($expediente['numeroGdExpediente'], $dataWhere['numeroExpediente']) === false
            ) {
                continue;
            }
            if (
                isset($dataWhere['nombreExpediente']) &&
                stripos($expediente['nombreGdExpediente'], $dataWhere['nombreExpediente']) === false
            ) {
                continue;
            }
            $expedientesProcesados[$numeroExpediente] = true;
            $dataList[$total] = [
                'expedientNumber'  => $expediente['numeroGdExpediente'],
                'expedientName'    => $expediente['nombreGdExpediente'],
                'expedientDate'    => $expediente['fechaProcesoGdExpediente'],
                'ownerDependency'  => $expediente['dependencia'],
                'currentSerie'     => $serieAntes,
                'currentSubserie'  => $subserieAntes,
                'newSerie'         => $serieDespues,
                'newSubserie'      => $subserieDespues,
                'modificationDate' => $log['fechaLog'],
                'modificationUser' => trim($expediente['nombreUsuario'] ?? $log['userNameLog']),
                'observation'      => $expediente['observacion'] ?? '',
                'data'             => [
                    str_replace(['/', '+'], ['_', '-'], base64_encode($expediente['idGdExpediente']))
                ],
                'rowSelect'        => false,
                'idInitialList'    => 0,
            ];
            $total++;
            if ($total >= $limitRecords) break;
        }

        // ── Descarga ───────────────────────────────────────────────
        if (is_array($request) && isset($request['typeDownload'])) {

            $titulo = [
                'Nombre expediente',
                'Número expediente',
                'Fecha expediente',
                'Serie anterior',
                'Subserie anterior',
                'Serie nueva',
                'Subserie nueva',
                'Dependencia dueña',
                'Fecha modificación',
                'Usuario modificación',
                'Observación',
            ];

            $rows = [];
            foreach ($dataList as $row) {
                $rows[] = [
                    $row['expedientName'],
                    $row['expedientNumber'],
                    $row['expedientDate'],
                    $row['currentSerie'],
                    $row['currentSubserie'],
                    $row['newSerie'],
                    $row['newSubserie'],
                    $row['ownerDependency'],
                    $row['modificationDate'],
                    $row['modificationUser'],
                    $row['observation'],
                ];
            }

            $csvFile = $this->path . 'reclasificacion_trd_expedientes.csv';
            if (file_exists($csvFile)) unlink($csvFile);
            $file = fopen($csvFile, 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $titulo);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);

            if ($request['typeDownload'] === 'xlsx') {
                $xlsxFile = $this->path . 'reclasificacion_trd_expedientes.xlsx';
                if (file_exists($xlsxFile)) unlink($xlsxFile);
                $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                $reader->setDelimiter(',');
                $reader->setEnclosure('"');
                $reader->setSheetIndex(0);
                $spreadsheet = $reader->load($csvFile);
                $writer      = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save($xlsxFile);
                $filePath = $xlsxFile;
            } elseif ($request['typeDownload'] === 'pdf') {
                
                $responseCreateFile = $this->createFileToDownload(
                    $request['dtTitles'],
                    $dataList,
                    $request['typeDownload'],
                    'reclasificacion_trd_expedientes_' . Yii::$app->user->identity->id
                );
                Yii::$app->response->statusCode = 200;
                return HelperEncryptAes::encrypt([
                    'typeMsg'            => 'success',
                    'message'            => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ], true);
            } else {
                $filePath = $csvFile;
            }

            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'typeMsg'            => 'success',
                'message'            => 'Archivo creado correctamente y listo para descargar',
                'responseCreateFile' => ['return' => [], 'path' => $filePath]
            ], true);
        }


        // ── Respuesta normal ───────────────────────────────────────
        $formType = HelperDynamicForms::setListadoBD('indexReporteReclasificacionExpedientes');

        if (empty($limitRecords)) {
            $limitRecords = Yii::$app->params['limitRecordsReports'];
        }

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message'          => 'Ok',
            'data'             => $dataList,
            'filtersData'      => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) >= $limitRecords)
                ? Yii::t('app', 'messageInputFilterLimit', [
                    'cantRecords'  => count($dataList),
                    'limitRecords' => $limitRecords
                ])
                : false,
            'status' => 200,
        ], true);
    }



    // =============================================================
    // 2. REPORTE RECLASIFICACIÓN TRD A NIVEL DE RADICADOS
    // Ruta DB: reportes/index-trd-reclassification-radicados
    // =============================================================
    public function actionIndexTrdReclassificationRadicados($request)
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            $request   = ($decrypted['status'] == true) ? $decrypted['request'] : '';
        }

        $dataList     = [];
        $dataWhere    = [];
        $limitRecords = Yii::$app->params['limitRecordsReports'];

        // ── Filtros ────────────────────────────────────────────────
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach ($request['filterOperation'] as $field) {
                foreach ($field as $key => $info) {
                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }
                    if (isset($info) && $info !== null) {
                        if (is_array($info) && !empty($info)) {
                            $dataWhere[$key] = $info;
                        } elseif (!is_array($info) && trim($info) != '') {
                            $dataWhere[$key] = trim($info);
                        }
                    }
                }
            }
        }

        // ── Función para extraer campos ──────────────────────────────
        $extraerCampo = function ($texto, $campo) {
            if (empty($texto)) return '';
            if (preg_match('/' . preg_quote($campo, '/') . ':\s*([^,\n\r]+)/iu', $texto, $m)) {
                return trim($m[1]);
            }
            return '';
        };

        // ── Función para extraer número de radicado ───────────────────
        $extraerNumeroRadicado = function ($texto) {
            if (empty($texto)) return '';

            
            if (preg_match('/Número\s+radicado:\s*([^\s,]+)/iu', $texto, $m)) {
                return trim($m[1]);
            }
          
            if (preg_match('/Número\s+de\s+consecutivo\s+temporal:\s*([^\s,]+)/iu', $texto, $m)) {
                return trim($m[1]);
            }
            return '';
        };

        // ── Consulta de logs de radicados ─
        $query = (new \yii\db\Query())
            ->select([
                'l.idLog',
                'l.idUser',
                'l.userNameLog',
                'l.fechaLog',
                'l.eventoLog',
                'l.antesLog',
                'l.despuesLog',
            ])
            ->from('log l')
            ->where(['=', 'l.moduloLog', 'version1/radicacion/radicados/update'])
            ->andWhere(['=', 'l.eventoLog', 'Se actualizaron los datos, en la tabla radicados']);

        
        foreach ($dataWhere as $field => $value) {
            switch ($field) {
                case 'fechaInicial':
                    if (!empty($value)) {
                        $query->andWhere(['>=', 'l.fechaLog', trim($value) . ' 00:00:00']);
                    }
                    break;
                case 'fechaFinal':
                    if (!empty($value)) {
                        $query->andWhere(['<=', 'l.fechaLog', trim($value) . ' 23:59:59']);
                    }
                    break;
                case 'idUsuario':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'l.idUser', $value]);
                    }
                    break;
            }
        }

        if (!$limitRecords) {
            $limitRecords = 10000;
        }

        $query->orderBy(['l.fechaLog' => SORT_DESC]);
        $logs = $query->limit($limitRecords)->all();
        $total = 0;
        $radicadosProcesados = [];

        foreach ($logs as $log) {
            // Extraer valores ANTES y DESPUÉS
            $serieAntes      = $extraerCampo($log['antesLog'] ?? '', 'Serie');
            $subserieAntes   = $extraerCampo($log['antesLog'] ?? '', 'Subserie');
            $serieDespues    = $extraerCampo($log['despuesLog'] ?? '', 'Serie');
            $subserieDespues = $extraerCampo($log['despuesLog'] ?? '', 'Subserie');

            // Verificar si hubo cambios reales
            $seriesCambiaron    = ($serieAntes !== $serieDespues && !empty($serieDespues));
            $subseriesCambiaron = ($subserieAntes !== $subserieDespues && !empty($subserieDespues));

            if (!$seriesCambiaron && !$subseriesCambiaron) {
                continue;
            }

            // Extraer observación
            $observacion = $extraerCampo($log['despuesLog'] ?? '', 'Observación');
            if (empty($observacion)) {
                $observacion = $extraerCampo($log['antesLog'] ?? '', 'Observación');
            }

            
            $numeroRadicado = '';

            // Intentar desde despuesLog primero
            $numeroRadicado = $extraerNumeroRadicado($log['despuesLog'] ?? '');

            // Si no, desde antesLog
            if (empty($numeroRadicado)) {
                $numeroRadicado = $extraerNumeroRadicado($log['antesLog'] ?? '');
            }

            // Si no, desde eventoLog
            if (empty($numeroRadicado)) {
                $numeroRadicado = $extraerNumeroRadicado($log['eventoLog'] ?? '');
            }

            if (empty($numeroRadicado)) {
                continue;
            }

            // Evitar duplicados
            if (isset($radicadosProcesados[$numeroRadicado])) {
                continue;
            }

            // Buscar radicado en la base de datos 
            $radicado = (new \yii\db\Query())
                ->select([
                    'r.idRadiRadicado',
                    'r.numeroRadiRadicado',
                    'r.asuntoRadiRadicado',
                    'r.creacionRadiRadicado',
                    'r.idGdTrdSerie',
                    'r.idGdTrdSubserie',
                    'r.idTrdDepeUserCreador',
                    'r.idTrdTipoDocumental',
                    's.nombreGdTrdSerie       AS serieActual',
                    'ss.nombreGdTrdSubserie   AS subserieActual',
                    'd.nombreGdTrdDependencia AS dependencia',
                    'td.nombreTipoDocumental   AS tipoDocumental',
                    'resp.idUsersRadiResponsables AS idUsuarioResponsable'
                ])
                ->from('radiRadicados r')
                ->leftJoin('gdTrdSeries s',           's.idGdTrdSerie = r.idGdTrdSerie')
                ->leftJoin('gdTrdSubseries ss',       'ss.idGdTrdSubserie = r.idGdTrdSubserie')
                ->leftJoin('gdTrdDependencias d',     'd.idGdTrdDependencia = r.idTrdDepeUserCreador')
                ->leftJoin('gdTrdTiposDocumentales td', 'td.idGdTrdTipoDocumental = r.idTrdTipoDocumental')
                ->leftJoin('radiResponsables resp',    'resp.idRadiRadicado = r.idRadiRadicado AND resp.estadoRadiResponsables = 10')
                ->where(['r.numeroRadiRadicado' => $numeroRadicado])
                ->one();

            if (empty($radicado)) {
                continue;
            }

            $nombreResponsable = '';

            if (!empty($radicado['idUsuarioResponsable'])) {
                $userDetalle = (new \yii\db\Query())
                    ->select(['CONCAT(COALESCE(nombreUserDetalles, ""), " ", COALESCE(apellidoUserDetalles, "")) as nombreCompleto'])
                    ->from('userDetalles')
                    ->where(['idUser' => $radicado['idUsuarioResponsable']])
                    ->one();
                if (!empty($userDetalle)) {
                    $nombreResponsable = $userDetalle['nombreCompleto'];
                }
            }

            if (empty($nombreResponsable)) {
                $responsable = (new \yii\db\Query())
                    ->select(['ud.nombreUserDetalles', 'ud.apellidoUserDetalles'])
                    ->from('radiResponsables rp')
                    ->leftJoin('userDetalles ud', 'ud.idUser = rp.idUsersRadiResponsables')
                    ->where(['rp.idRadiRadicado' => $radicado['idRadiRadicado'], 'rp.estadoRadiResponsables' => 10])
                    ->one();
                if (!empty($responsable)) {
                    $nombreResponsable = trim(($responsable['nombreUserDetalles'] ?? '') . ' ' . ($responsable['apellidoUserDetalles'] ?? ''));
                }
            }

            if (empty($nombreResponsable)) {
                $responsable = (new \yii\db\Query())
                    ->select(['ud.nombreUserDetalles', 'ud.apellidoUserDetalles'])
                    ->from('radiResponsables rp')
                    ->leftJoin('userDetalles ud', 'ud.idUser = rp.idUsersRadiResponsables')
                    ->where(['rp.idRadiRadicado' => $radicado['idRadiRadicado']])
                    ->andWhere(['>', 'rp.estadoRadiResponsables', 0])
                    ->one();
                if (!empty($responsable)) {
                    $nombreResponsable = trim(($responsable['nombreUserDetalles'] ?? '') . ' ' . ($responsable['apellidoUserDetalles'] ?? ''));
                }
            }

            if (empty($nombreResponsable)) {
                $userFromLog = (new \yii\db\Query())
                    ->select(['CONCAT(COALESCE(nombreUserDetalles, ""), " ", COALESCE(apellidoUserDetalles, "")) as nombreCompleto'])
                    ->from('userDetalles')
                    ->where(['idUser' => $log['idUser']])
                    ->one();
                if (!empty($userFromLog)) {
                    $nombreResponsable = $userFromLog['nombreCompleto'];
                } else {
                    $nombreResponsable = $log['userNameLog'] ?? 'No identificado';
                }
            }

            if (!empty($dataWhere['numeroRadiRadicado'])) {
                if (stripos($radicado['numeroRadiRadicado'], $dataWhere['numeroRadiRadicado']) === false) {
                    continue;
                }
            }
            if (!empty($dataWhere['asuntoRadiRadicado'])) {
                if (stripos($radicado['asuntoRadiRadicado'], $dataWhere['asuntoRadiRadicado']) === false) {
                    continue;
                }
            }

            if (!empty($dataWhere['idSerie']) && is_array($dataWhere['idSerie'])) {
                if (!in_array($radicado['idGdTrdSerie'], $dataWhere['idSerie'])) {
                    continue;
                }
            }
            if (!empty($dataWhere['idSubserie']) && is_array($dataWhere['idSubserie'])) {
                if (!in_array($radicado['idGdTrdSubserie'], $dataWhere['idSubserie'])) {
                    continue;
                }
            }
            if (!empty($dataWhere['idDependencia']) && is_array($dataWhere['idDependencia'])) {
                if (!in_array($radicado['idTrdDepeUserCreador'], $dataWhere['idDependencia'])) {
                    continue;
                }
            }
            if (!empty($dataWhere['idTipoDocumental']) && is_array($dataWhere['idTipoDocumental'])) {
                if (!in_array($radicado['idTrdTipoDocumental'], $dataWhere['idTipoDocumental'])) {
                    continue;
                }
            }

            $radicadosProcesados[$numeroRadicado] = true;

            if (empty($observacion)) {
                $cambios = [];
                if ($seriesCambiaron) {
                    $cambios[] = "Serie: [$serieAntes → $serieDespues]";
                }
                if ($subseriesCambiaron) {
                    $cambios[] = "Subserie: [$subserieAntes → $subserieDespues]";
                }
                $observacion = implode('; ', $cambios);
            }

            $dataList[$total] = [
                'fileNumber'       => $radicado['numeroRadiRadicado'],
                'subject'          => $radicado['asuntoRadiRadicado'],
                'filingDate'       => $radicado['creacionRadiRadicado'],
                'dependency'       => $radicado['dependencia'] ?? '',
                'documentaryType'  => $radicado['tipoDocumental'] ?? '',
                'currentSerie'     => $serieDespues ?: ($radicado['serieActual'] ?? ''),
                'currentSubserie'  => $subserieDespues ?: ($radicado['subserieActual'] ?? ''),
                'previousSerie'    => $serieAntes,
                'previousSubserie' => $subserieAntes,
                'modificationDate' => $log['fechaLog'],
                'modificationUser' => $nombreResponsable,
                'observation'      => $observacion,
                'data'             => [
                    str_replace(['/', '+'], ['_', '-'], base64_encode($radicado['idRadiRadicado']))
                ],
                'rowSelect'        => false,
                'idInitialList'    => 0,
            ];

            $total++;
            if ($total >= $limitRecords) {
                break;
            }
        }

        if (is_array($request) && isset($request['typeDownload'])) {

            $titulo = [
                'Número radicado',
                'Asunto',
                'Fecha creación radicado',
                'Dependencia',
                'Tipo documental',
                'Serie actual',
                'Subserie actual',
                'Serie anterior',
                'Subserie anterior',
                'Fecha modificación',
                'Usuario responsable',
                'Observación',
            ];

            $rows = [];
            foreach ($dataList as $row) {
                $rows[] = [
                    $row['fileNumber'],
                    $row['subject'],
                    $row['filingDate'],
                    $row['dependency'],
                    $row['documentaryType'],
                    $row['currentSerie'],
                    $row['currentSubserie'],
                    $row['previousSerie'],
                    $row['previousSubserie'],
                    $row['modificationDate'],
                    $row['modificationUser'],
                    $row['observation'],
                ];
            }

            $csvFile = $this->path . 'reclasificacion_trd_radicados.csv';
            if (file_exists($csvFile)) unlink($csvFile);
            $file = fopen($csvFile, 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $titulo);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);

            if ($request['typeDownload'] === 'xlsx') {
                $xlsxFile = $this->path . 'reclasificacion_trd_radicados.xlsx';
                if (file_exists($xlsxFile)) unlink($xlsxFile);
                $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                $reader->setDelimiter(',');
                $reader->setEnclosure('"');
                $reader->setSheetIndex(0);
                $spreadsheet = $reader->load($csvFile);
                $writer      = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save($xlsxFile);
                $filePath = $xlsxFile;
            } elseif ($request['typeDownload'] === 'pdf') {
                $responseCreateFile = $this->createFileToDownload(
                    $request['dtTitles'],
                    $dataList,
                    $request['typeDownload'],
                    'reclasificacion_trd_radicados_' . Yii::$app->user->identity->id
                );
                Yii::$app->response->statusCode = 200;
                return HelperEncryptAes::encrypt([
                    'typeMsg'            => 'success',
                    'message'            => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ], true);
            } else {
                $filePath = $csvFile;
            }

            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'typeMsg'            => 'success',
                'message'            => 'Archivo creado correctamente y listo para descargar',
                'responseCreateFile' => ['return' => [], 'path' => $filePath]
            ], true);
        }

        $formType = HelperDynamicForms::setListadoBD('indexReporteReclasificacionRadicados');

        if (empty($limitRecords)) {
            $limitRecords = Yii::$app->params['limitRecordsReports'];
        }

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message'          => 'Ok',
            'data'             => $dataList,
            'filtersData'      => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) >= $limitRecords)
                ? Yii::t('app', 'messageInputFilterLimit', [
                    'cantRecords'  => count($dataList),
                    'limitRecords' => $limitRecords
                ])
                : false,
            'status' => 200,
        ], true);
    }


    // =============================================================
    // REPORTE DOCUMENTOS CLASIFICADOS EN TRD
    // =============================================================
    public function actionIndexTrdClassifiedDocuments($request)
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
        }

        $dataList      = [];
        $limitRecords  = Yii::$app->params['limitRecordsReports'];
        $dataWhere     = [];

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach ($request['filterOperation'] as $field) {
                foreach ($field as $key => $info) {
                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }
                    if (isset($info) && $info !== null) {
                        if (is_array($info) && !empty($info)) {
                            $dataWhere[$key] = $info;
                        } elseif (!is_array($info) && trim($info) != '') {
                            $dataWhere[$key] = trim($info);
                        }
                    }
                }
            }
        }

        $query = (new \yii\db\Query())
            ->select([
                'r.idRadiRadicado',
                'r.numeroRadiRadicado',
                'r.creacionRadiRadicado',
                'r.asuntoRadiRadicado',
                'r.idGdTrdSerie',
                'r.idGdTrdSubserie',
                'r.idTrdDepeUserCreador',
                'r.user_idTramitador',
                'r.idTrdTipoDocumental',
                's.nombreGdTrdSerie       AS serie',
                'ss.nombreGdTrdSubserie   AS subserie',
                'd.nombreGdTrdDependencia AS processingDependency',
                'resp.idUsersRadiResponsables AS idUsuarioResponsable',
            ])
            ->from('radiRadicados r')
            ->leftJoin('gdTrdSeries s',           's.idGdTrdSerie = r.idGdTrdSerie')
            ->leftJoin('gdTrdSubseries ss',       'ss.idGdTrdSubserie = r.idGdTrdSubserie')
            ->leftJoin('gdTrdDependencias d',     'd.idGdTrdDependencia = r.idTrdDepeUserCreador')
            ->leftJoin('radiResponsables resp',   'resp.idRadiRadicado = r.idRadiRadicado AND resp.estadoRadiResponsables = 10')
            ->groupBy('r.idRadiRadicado');

        foreach ($dataWhere as $field => $value) {
            switch ($field) {
                case 'fechaInicial':
                    if (!empty($value)) {
                        $query->andWhere([
                            '>=',
                            'r.creacionRadiRadicado',
                            trim($value) . ' 00:00:00'
                        ]);
                    }
                    break;
                case 'fechaFinal':
                    if (!empty($value)) {
                        $query->andWhere([
                            '<=',
                            'r.creacionRadiRadicado',
                            trim($value) . ' 23:59:59'
                        ]);
                    }
                    break;
                case 'idSerie':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'r.idGdTrdSerie', $value]);
                    }
                    break;
                case 'idSubserie':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'r.idGdTrdSubserie', $value]);
                    }
                    break;
                case 'idDependencia':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'r.idTrdDepeUserCreador', $value]);
                    }
                    break;
                case 'idTipoDocumental':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'r.idTrdTipoDocumental', $value]);
                    }
                    break;
                case 'idUsuarioResponsable':
                    if (!empty($value)) {
                        $query->andWhere(['IN', 'resp.idUsersRadiResponsables', $value]);
                    }
                    break;
                case 'numeroRadiRadicado':
                    if (!empty($value)) {
                        $query->andWhere(['like', 'r.numeroRadiRadicado', trim($value)]);
                    }
                    break;
                case 'asuntoRadiRadicado':
                    if (!empty($value)) {
                        $query->andWhere(['like', 'r.asuntoRadiRadicado', trim($value)]);
                    }
                    break;
                case 'clasificacionTrd':
                    if ($value === 1 || $value === '1') {
                        // Con clasificación: tienen serie Y subserie (no NULL y no vacío)
                        $query->andWhere(['IS NOT', 'r.idGdTrdSerie', null]);
                        $query->andWhere(['<>', 'r.idGdTrdSerie', '']);
                        $query->andWhere(['IS NOT', 'r.idGdTrdSubserie', null]);
                        $query->andWhere(['<>', 'r.idGdTrdSubserie', '']);
                    } elseif ($value === 0 || $value === '0') {
                        // Sin clasificación: falta serie O subserie (NULL o vacío)
                        $query->andWhere([
                            'or',
                            ['IS', 'r.idGdTrdSerie', null],
                            ['=', 'r.idGdTrdSerie', ''],
                            ['IS', 'r.idGdTrdSubserie', null],
                            ['=', 'r.idGdTrdSubserie', ''],
                        ]);
                    }
                    break;
            }
        }
      if(!$limitRecords) {$limitRecords=10000;}
        $query->orderBy(['r.creacionRadiRadicado' => SORT_DESC]);
        $query->limit($limitRecords);
        $modelRelation = $query->all();

        //Procesar cada radicado para obtener el responsable y la clasificación
        $total = 0;
        foreach ($modelRelation as $row) {
          
            $nombreResponsable = '';

            if (!empty($row['idUsuarioResponsable'])) {
                $userDetalle = (new \yii\db\Query())
                    ->select(['CONCAT(COALESCE(nombreUserDetalles, ""), " ", COALESCE(apellidoUserDetalles, "")) as nombreCompleto'])
                    ->from('userDetalles')
                    ->where(['idUser' => $row['idUsuarioResponsable']])
                    ->one();
                if (!empty($userDetalle)) {
                    $nombreResponsable = $userDetalle['nombreCompleto'];
                }
            }

            if (empty($nombreResponsable)) {
                $responsable = (new \yii\db\Query())
                    ->select(['ud.nombreUserDetalles', 'ud.apellidoUserDetalles'])
                    ->from('radiResponsables rp')
                    ->leftJoin('userDetalles ud', 'ud.idUser = rp.idUsersRadiResponsables')
                    ->where(['rp.idRadiRadicado' => $row['idRadiRadicado'], 'rp.estadoRadiResponsables' => 10])
                    ->one();
                if (!empty($responsable)) {
                    $nombreResponsable = trim(($responsable['nombreUserDetalles'] ?? '') . ' ' . ($responsable['apellidoUserDetalles'] ?? ''));
                }
            }

            if (empty($nombreResponsable) && !empty($row['user_idTramitador'])) {
                $userTramitador = (new \yii\db\Query())
                    ->select(['CONCAT(COALESCE(nombreUserDetalles, ""), " ", COALESCE(apellidoUserDetalles, "")) as nombreCompleto'])
                    ->from('userDetalles')
                    ->where(['idUser' => $row['user_idTramitador']])
                    ->one();
                if (!empty($userTramitador)) {
                    $nombreResponsable = $userTramitador['nombreCompleto'];
                }
            }

            $tieneSerie = (!empty($row['idGdTrdSerie']) && $row['idGdTrdSerie'] != '');
            $tieneSubserie = (!empty($row['idGdTrdSubserie']) && $row['idGdTrdSubserie'] != '');
            $hasClassification = ($tieneSerie && $tieneSubserie);

            $opcionSerieChequeada = $tieneSerie ? 'Sí' : 'No';

            $dataList[$total] = [
                'fileNumber'          => $row['numeroRadiRadicado'] ?? '',
                'filingDate'          => $row['creacionRadiRadicado'] ?? '',
                'subject'             => $row['asuntoRadiRadicado'] ?? '',
                'serie'               => $row['serie'] ?? '',
                'subserie'            => $row['subserie'] ?? '',
                'hasClassification'   => $hasClassification ? 'Sí' : 'No',
                'opcionSerieChequeada' => $opcionSerieChequeada,
                'processingDependency' => $row['processingDependency'] ?? '',
                'processingUser'      => $nombreResponsable ?: 'Sin responsable asignado',
                'data'                => [
                    str_replace(['/', '+'], ['_', '-'], base64_encode($row['idRadiRadicado'] ?? ''))
                ],
                'rowSelect'           => false,
                'idInitialList'       => 0,
            ];
            $total++;
            if ($total >= $limitRecords) break;
        }

        if (is_array($request) && isset($request['typeDownload'])) {

            $titulo = [
                'Número radicado',
                'Fecha radicado',
                'Asunto',
                'Serie',
                'Subserie',
                '¿Tiene clasificación TRD?',
                '¿Se chequeó opción de serie?',
                'Dependencia responsable',
                'Usuario responsable',
            ];

            $rows = [];
            foreach ($dataList as $row) {
                $rows[] = [
                    $row['fileNumber'],
                    $row['filingDate'],
                    $row['subject'],
                    $row['serie'],
                    $row['subserie'],
                    $row['hasClassification'],
                    $row['opcionSerieChequeada'],
                    $row['processingDependency'],
                    $row['processingUser'],
                ];
            }

            $csvFile = $this->path . 'documentos_clasificados_trd.csv';
            if (file_exists($csvFile)) unlink($csvFile);
            $file = fopen($csvFile, 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $titulo);
            foreach ($rows as $row) {
                fputcsv($file, $row);
            }
            fclose($file);

            if ($request['typeDownload'] === 'xlsx') {
                $xlsxFile = $this->path . 'documentos_clasificados_trd.xlsx';
                if (file_exists($xlsxFile)) unlink($xlsxFile);
                $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                $reader->setDelimiter(',');
                $reader->setEnclosure('"');
                $reader->setSheetIndex(0);
                $spreadsheet = $reader->load($csvFile);
                $writer      = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save($xlsxFile);
                $filePath = $xlsxFile;
            } elseif ($request['typeDownload'] === 'pdf') {
                $responseCreateFile = $this->createFileToDownload(
                    $request['dtTitles'],
                    $rows,
                    $request['typeDownload'],
                    'documentos_clasificados_trd_' . Yii::$app->user->identity->id
                );
                Yii::$app->response->statusCode = 200;
                return HelperEncryptAes::encrypt([
                    'typeMsg'            => 'success',
                    'message'            => 'Archivo creado correctamente y listo para descargar',
                    'responseCreateFile' => $responseCreateFile
                ], true);
            } else {
                $filePath = $csvFile;
            }

            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'typeMsg'            => 'success',
                'message'            => 'Archivo creado correctamente y listo para descargar',
                'responseCreateFile' => ['return' => [], 'path' => $filePath]
            ], true);
        }

        $formType = HelperDynamicForms::setListadoBD('indexReporteDocumentosClasificadosTrd');

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message'          => 'Ok',
            'data'             => $dataList,
            'filtersData'      => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) >= $limitRecords)
                ? Yii::t('app', 'messageInputFilterLimit', [
                    'cantRecords'  => count($dataList),
                    'limitRecords' => $limitRecords
                ])
                : false,
            'status' => 200,
        ], true);
    }



}
