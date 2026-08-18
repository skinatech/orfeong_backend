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

namespace api\modules\version1\controllers\gestionDocumental;

use api\components\HelperBodega;
use api\components\HelperTempDocs;
use Yii;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;
use yii\helpers\FileHelper;

use api\components\HelperEncryptAes;
use api\components\HelperFiles;
use api\components\HelperLog;
use api\components\HelperLanguageSelector;
use api\components\HelperValidatePermits;
use api\components\HelperGenerateExcel;
use api\components\HelperIndiceElectronico;
use api\components\HelperLoads;
use api\components\HelperDynamicForms;
use api\components\HelperQueryDb;

use api\models\GdTrdDependencias;
use api\models\CgEstados;
use api\models\GdExpedientes;
use api\models\GaArchivo;
use api\models\ngConfigs;
use api\models\UserDetalles;

use api\modules\version1\controllers\pdf\PdfController;


class InventariosDocumentalesController extends Controller   
{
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
                    'index'  => ['GET'],
                    'index-one'  => ['GET'],
                    'index-two'  => ['GET'],
                    'validate'  => ['GET'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }

    /**
     * Lists all Expedientes models.
     * @return mixed
     */
    public function actionIndex($request){
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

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
            $dataList = [];
            $limitRecords = Yii::$app->params['limitRecords'];

            //Se reitera el $request y obtener la informacion retornada
            $dataWhere = [];
            if (is_array($request)) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {
                        switch ($key) {
                            case 'inputFilterLimit':
                                $limitRecords = $info;
                                break;
                            case 'fechaInicial':
                            case 'fechaFinal':
                                if (isset($info) && trim($info) !== '') {
                                    $dataWhere[$key] = $info;
                                }
                                break;
                            default:
                                if (isset($info) && (is_array($info) && !empty($info) || trim($info) !== '')) {
                                    $dataWhere[$key] = $info;
                                }
                                break;
                        }
                    }
                }
            }

            # Relacionamiento de los expedientes
            $relacionDependencias = GdTrdDependencias::find();
            $relacionDependencias = HelperQueryDb::getQuery('innerJoin', $relacionDependencias, 'gdExpedientes', ['gdExpedientes' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);
            
            # Nivel de busqueda del logueado
            $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

            # Se visualiza solo los radicados del usuario logueado si su nivel de búsqueda es básico
            if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Basico']) {
                $relacionDependencias->andWhere(['or',
                    ['gdExpedientes.idUser' => Yii::$app->user->identity->id],
                ]);
            }

            # Cuando es nivel intermedio se busca todos los radicados asociados a la dependencia del usuario logueado
            if($idNivelBusqueda == Yii::$app->params['searchLevelText']['Intermedio']) {
                $relacionDependencias->andWhere(['or',
                    ['gdExpedientes.idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia],
                ]);
            }

            //Se reitera $dataWhere para solo obtener los campos con datos
            foreach ($dataWhere as $field => $value) {
                switch ($field) {
                    case 'fechaInicial':
                        $relacionDependencias->andWhere(['>=', 'gdTrdDependencias.creacionGdTrdDependencia', trim($value) . Yii::$app->params['timeStart']]);
                        break;
                    case 'fechaFinal':
                        $relacionDependencias->andWhere(['<=', 'gdTrdDependencias.creacionGdTrdDependencia', trim($value) . Yii::$app->params['timeEnd']]);
                        break;
                    case 'idGdTrdDependencia':
                        $relacionDependencias->andWhere(['IN', 'gdTrdDependencias.' . $field, $value]);
                        break;
                    case 'idGdExpediente':
                    case 'numeroGdExpediente':
                        $relacionDependencias->andWhere(['IN', 'gdExpedientes.' . $field, $value]);
                        break;
                }
            }

            # Orden descendente para ver los últimos registros creados
            $relacionDependencias->orderBy([
                'gdTrdDependencias.idGdTrdDependencia' => SORT_DESC
            ]);

            # Limite de la consulta
            $relacionDependencias->limit($limitRecords);
            //return $relacionDependencias->createCommand()->getRawSql();
            $modelRelation = $relacionDependencias->all();
            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach ($modelRelation as $dependencia) {
                $dataBase64Params = "";
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dependencia['idGdTrdDependencia'])),
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dependencia['codigoGdTrdDependencia']))
                );

                if( is_null($dependencia['codigoGdTrdDepePadre']) || $dependencia['codigoGdTrdDepePadre'] == 0 ) { 
                    $data_padre = ''; 
                }else{ 
                    $depePadre = GdTrdDependencias::find()->where([ 'idGdTrdDependencia' => $dependencia['codigoGdTrdDepePadre']])->one();
                        
                    if(isset($depePadre['nombreGdTrdDependencia'])){
                        $data_padre = $depePadre['nombreGdTrdDependencia'];
                    }else{
                        $data_padre = '';
                    }
                }
                $expedientes = GdExpedientes::find()->where(['idGdTrdDependencia' => $dependencia->idGdTrdDependencia])->all();

                $dataList[] = array(
                    'data' => $dataBase64Params,
                    'id' => $dependencia['idGdTrdDependencia'],
                    'codigoGdTrdDependencia' => $dependencia['codigoGdTrdDependencia'],
                    'nombreGdTrdDependencia' => $dependencia['nombreGdTrdDependencia'],
                    'creacionGdTrdDependencia' => $dependencia['creacionGdTrdDependencia'],
                    'codigoGdTrdDepePadre' => $data_padre,
                    'Numexpedientes' => (count($expedientes) > 0) ? 'Sí' : 'No',
                    'statusText' => Yii::$app->params['statusTodoNumber'][$dependencia['estadoGdTrdDependencia']],
                    'status' => $dependencia['estadoGdTrdDependencia'],
                    'rowSelect' => false,
                    'idInitialList' => 0
                );
            }

            // Validar que el formulario exista
            $formType = HelperDynamicForms::setListadoBD('indexInventarios');
            if(empty($limitRecords)){ $limitRecords = Yii::$app->params['limitRecordsReports'];  }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[0],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Lists all Expedientes models.
     * @return mixed
     */
    public function actionDownloadDocument($request){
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
        $dataTiempoCentral = []; $gdDependencias = [];

        if (!empty($request['data'])) {
            foreach($request['data'] as $key => $depe){
                $gdDependencias = array_merge($gdDependencias, GdTrdDependencias::find()->where(['idGdTrdDependencia' => $depe['id']])->all());
            }
        } else {
            $gdDependencias = array_merge($gdDependencias, GdTrdDependencias::find()->all());
        }

        foreach ($gdDependencias as $dependencia) {

            $gdExpedientes = GdExpedientes::find()->where(['idGdTrdDependencia' => $dependencia->idGdTrdDependencia])->all();
            $gdDependenciaPadre = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $dependencia->codigoGdTrdDepePadre])->one();

            # Encabezado del formato unico de inventario
            $entidadProductora = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;
            $entidadAdministrativa = "";
            $oficinaProductora = $dependencia->nombreGdTrdDependencia;
            $objeto = Yii::$app->params['objetoDocument'];
            if (!is_null($gdDependenciaPadre)){
                $entidadAdministrativa = $gdDependenciaPadre->nombreGdTrdDependencia;
            }
            $i = 1;
            foreach ($gdExpedientes as $expediente) {
                $numeroFolios = 0;
                $fechasExtrenasInicial = ''; $fechasExtrenasFinal = '';

                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['entidadProductora'] = $entidadProductora;
                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['entidadAdministrativa'] = $entidadAdministrativa;
                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['codigoOficina'] = $oficinaProductora;
                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['objeto'] = $objeto;

                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['idGdExpediente'][] = $expediente['idGdExpediente'];

                # Datos para almacenar en el log del sistema                   
                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['nombreGdExpediente'][] = $expediente['nombreGdExpediente'].'-'.$expediente['numeroGdExpediente'];

                # Calcular fechas extremas
                if(isset($expediente->gdExpedientesInclusion) || isset($expediente->gdExpedienteDocumentos)){ 
                    $idRadiRadicados = [];
                    foreach($expediente->gdExpedientesInclusion as $key => $expedientesInclusion){
                        # obtengo el key de la relacion para obtener luego la inf del radicado sin agregar mas consulas
                        $idRadiRadicados[$expedientesInclusion['idRadiRadicado']] = $key;
                        # acumulador numero de folios
                        $numeroFolios = $numeroFolios + $expedientesInclusion->radiRadicado['foliosRadiRadicado'];
                    }

                    if(count($idRadiRadicados) > 0){
                        $min = $expediente->gdExpedientesInclusion[$idRadiRadicados[min(array_keys($idRadiRadicados))]]->radiRadicado;
                        $max = $expediente->gdExpedientesInclusion[$idRadiRadicados[max(array_keys($idRadiRadicados))]]->radiRadicado;
                        $fechasExtrenasInicial = $min['creacionRadiRadicado'];
                        $fechasExtrenasFinal = $max['creacionRadiRadicado'];
                    }

                    foreach ($expediente->gdExpedienteDocumentos as $gdExpedienteDocumentos) {
                        # acumulador numero de folios
                        $numeroFolios = $numeroFolios + 1;
                        if ($gdExpedienteDocumentos->fechaDocGdExpedienteDocumento > $fechasExtrenasFinal || $fechasExtrenasFinal == '') {
                            $fechasExtrenasFinal = $gdExpedienteDocumentos->fechaDocGdExpedienteDocumento;
                        }
                        if ($gdExpedienteDocumentos->fechaDocGdExpedienteDocumento < $fechasExtrenasInicial || $fechasExtrenasInicial == '') {
                            $fechasExtrenasInicial = $gdExpedienteDocumentos->fechaDocGdExpedienteDocumento;
                        }
                    }
                }

                /***
                 *  no_orden => Consecutivo
                 *  codigo_serie => Nombre serie + Nombre subSerie
                 *  numero_carpeta  => Numero carpeta asignada cuando se archivo el expediente
                 *  fechas_extremas => Inicio (fecha del primer radicado) Fin (fecha del ultimo radicado)
                 *  unidad_conservacion => (carpeta,caja,tomo,otro) marca x
                 *  numero_folios => suma de todos los folios configurados  de los radicados
                 *  soporte_documental => electronico
                 *  observaciones => formato realizado automaticamente por el sistema de gestion documental
                 */
                $dataTiempoCentral[$expediente->user['idGdTrdDependencia']]['GdExpedientePdf'][] = [
                    'no_orden' => $i,
                    'no_expediente' => $expediente['numeroGdExpediente'], # NUEVO
                    'codigo_serie' => $expediente->gdTrdSerie['nombreGdTrdSerie'],
                    'codigo_subserie' => $expediente->gdTrdSubserie['nombreGdTrdSubserie'],
                    'numero_carpeta' => Yii::$app->params['unidadConservacionGaArchivo']['Carpetas (CAR)'],
                    'fechas_extrena_inicial' =>  $fechasExtrenasInicial,
                    'fechas_extrena_final' =>  $fechasExtrenasFinal,
                    'unidad_conservacion' =>  Yii::$app->params['unidadConservacionGaArchivoNumber'][1],
                    'numero_folios' => $numeroFolios,
                    'soporte_documental' => Yii::t('app', 'soporteDocumental')['electronico'],
                    'observaciones' =>  Yii::t('app', 'transferenciaSegunTrd')['observaciones'],
                ];
                $i++;
            }
        }
        
        # Generar documento pdf - xml - excel
        foreach($dataTiempoCentral as $dependencia => $data) {

            $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $dependencia]);

            $pathUploadFile = Yii::$app->params['routeDocuments'] . "/" . $gdTrdDependencias->codigoGdTrdDependencia . "/" . "tmp" . "/";

            // Verificar que la carpeta exista y crearla en caso de que no exista
            $createDirectoryResponse = HelperBodega::createDirectory($pathUploadFile);
            if (!$createDirectoryResponse['status']) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $createDirectoryResponse['errors'],
                    'datafile' => false,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $filename = Yii::$app->params['formUniInventario'] . '-depe-' . $dependencia;

            $userDetalles = UserDetalles::find()->where(['idUser' => Yii::$app->user->identity->id])->one();
            $dataUser = [
                'nombre' => $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'],
                'cargo' => $userDetalles['cargoUserDetalles'],
                'fecha' => date("Y-m-d H:i A")
            ];

            $tempDirPath = HelperTempDocs::getTempDirPath();
            if ($tempDirPath === false) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                    'datafile' => false,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $tempFileName = "InvDocCr_" . date('Y-m-d-h-i-s') . "_$filename";

            switch ($request['typeDocument']) {
                case 'pdf':
                    $footer = Yii::t('app', 'footerFormatoUnicoInv');
                    PdfController::generar_pdf_formatoh('GestiondeCorrespondencia', 'formatoInventarioDocumental', $tempFileName, $tempDirPath, $data, [], $dataUser, $footer);

                    $tempPath = "$tempDirPath/$tempFileName.pdf";
                    HelperBodega::saveFile($pathUploadFile, "$filename.pdf", $tempPath);

                    //Lee el archivo dentro de una cadena en base 64
                    $dataFile[] = array(
                        'datafile' => base64_encode(file_get_contents($tempPath)),
                        'fileName' => Yii::$app->params['formUniInventario'] . '.pdf'
                    );
                    @unlink($tempPath);
                    break;
                case 'xml':
                    HelperIndiceElectronico::generateInventarioDocumentalXml($tempFileName, $tempDirPath, $data, $dataUser);

                    $tempPath = "$tempDirPath/$tempFileName.xml";
                    HelperBodega::saveFile($pathUploadFile, "$filename.xml", $tempPath);

                    //Lee el archivo dentro de una cadena en base 64
                    $dataFile[] = array(
                        'datafile' => base64_encode(file_get_contents($tempPath)),
                        'fileName' => Yii::$app->params['formUniInventario'] . '.xml'
                    );
                    @unlink($tempPath);
                    break;
                default:
                    # Estructura y generación del excel
                    $carpetaDestino = HelperTempDocs::DIR_NAME;
                    $sheets = HelperLoads::getEstructureInventarioDocumental($data);
                    $generate = HelperGenerateExcel::generarExcelV2($carpetaDestino, $tempFileName . '.xlsx', $sheets, false);

                    //validacion para Leer el archivo dentro de una cadena en base 64
                    if ($generate['message'] != 'Ok') {
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => $generate['message'],
                            'data' => [], // data
                            'errors' => $generate['errors'],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    } else {
                        $tempPath = "$tempDirPath/$tempFileName.xlsx";
                        HelperBodega::saveFile($pathUploadFile, "$filename.xlsx", $tempPath);

                        $dataFile[] = array(
                            'datafile' => base64_encode(file_get_contents($tempPath)),
                            'fileName' => Yii::$app->params['formUniInventario'] . '.xlsx'
                        );
                        @unlink($tempPath);
                    }
                    break;
            }
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app','downloadFuit'),
            'data' => [], // data
            'fileName' => Yii::$app->params['formUniInventario'].'.xml',
            'status' => 200,
        ];       
        $return = HelperEncryptAes::encrypt($response, true);
        $return['datafile'] = $dataFile;
        return $return;
    }

    //CARGAR DOCUMENTO FUID
    public function actionUploadDocument($request) {
        if (!empty($request)) {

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
            //*** Fin desencriptación GET ***//

            ini_set('memory_limit', '3073741824');
            ini_set('max_execution_time', 900);

            /** Validar si cargo un archivo subido **/
            $fileUpload = UploadedFile::getInstanceByName('fileUpload'); //Archivo recibido
            $dataform = $request['dataForm'];
            
            if(isset($fileUpload->error) && $fileUpload->error === 1){    

                $uploadMaxFilesize = ini_get('upload_max_filesize');

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'uploadMaxFilesize', [
                        'uploadMaxFilesize' => $uploadMaxFilesize
                    ])]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            if ($fileUpload) {
                /**Valida el tamaño del archivo establecido en orfeo */
                $resultado = HelperFiles::validateCgTamanoArchivo($fileUpload);

                if(!$resultado['ok']){
                    $orfeoMaxFileSize = $resultado['data']['orfeoMaxFileSize'];

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'orfeoMaxFileSize', [
                            'orfeoMaxFileSize' => $orfeoMaxFileSize
                            ])]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                /** Fin de validación */

                $pathUploadFile = Yii::getAlias('@webroot') . "/" . Yii::$app->params['FuidDocument'];
                $nomArchivo = Yii::$app->params['FuidDocumentName']. '.'. $fileUpload->extension;

                if (!file_exists($pathUploadFile)) {
                    if (!FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true)) {
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app','errorValidacion'),
                            'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                }

                /*** Fin Validar creación de la carpeta***/
                $file = $pathUploadFile . '/'. $nomArchivo;
                $uploadExecute = $fileUpload->saveAs($file, false);

                if($uploadExecute){
                    //Repuesta success                        
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','successUpLoadFile'),
                        'data' => [],
                        'status' => 200
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                } else {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
            }

        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }
}