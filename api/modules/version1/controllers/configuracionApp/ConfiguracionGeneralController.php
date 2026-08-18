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

namespace api\modules\version1\controllers\configuracionApp;

use api\components\HelperBodega;
use api\components\HelperDynamicForms;
use Yii;
use api\components\HelperLanguageSelector;
use api\components\HelperEncryptAes;
use api\components\HelperLog;
use api\components\HelperValidatePermits;
use api\models\CgEtiquetaRadicacion;
use api\models\CgGeneral;
use api\models\ngConfigs;
use api\models\CgServidorCorreo;
use api\models\GdTrdDependencias;
use api\models\CgTiposRadicados;
use api\models\CgEstados;
use api\models\CgTipoAlmacenamiento;

use common\models\User;
use yii\web\Controller;
use yii\web\UploadedFile;
use yii\web\NotFoundHttpException;

use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\VerbFilter;
use yii\filters\auth\CompositeAuth;

use yii\helpers\FileHelper;
use yii\helpers\ArrayHelper;
class ConfiguracionGeneralController extends Controller {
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
                'except' => ['get-oauth-config'],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'index-one'  => ['GET'],
                    'update'  => ['POST'],
                    'index-label'  => ['GET'],
                    'change-status-label'  => ['PUT'],
                    'create-mail-server'  => ['POST'],
                    'update-mail-server'  => ['PUT'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }


    /* Funcion que retorna la data de la configuración general*/
    public function actionIndexOne()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            $model = CgGeneral::find()
                ->where(['estadoCgGeneral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->one();

            # Información de la configuración general
            $data = [
                'id' => $model->idCgGeneral,
                'tamanoArchivoCgGeneral' => $model->tamanoArchivoCgGeneral,
                'diasLimiteCgGeneral' => $model->diasLimiteCgGeneral,
                'correoNotificadorAdminCgGeneral' => $model->correoNotificadorAdminCgGeneral,
                'correoNotificadorPqrsCgGeneral' => $model->correoNotificadorPqrsCgGeneral,
                'diasNotificacionCgGeneral' => $model->diasNotificacionCgGeneral,
                'terminoCondicionCgGeneral' => $model->terminoCondicionCgGeneral,
                'diaRespuestaPqrsCgGeneral' => $model->diaRespuestaPqrsCgGeneral,
                'idDependenciaPqrsCgGeneral' => $model->idDependenciaPqrsCgGeneral,
                'tiempoInactividadCgGeneral' => $model->tiempoInactividadCgGeneral,
                'resolucionesCgGeneral' => $model->resolucionesCgGeneral,
                'resolucionesIdCgGeneral' => $model->resolucionesIdCgGeneral,
                'resolucionesNameCgGeneral' => $model->resolucionesNameCgGeneral,
                'codDepePrestaEconomicasCgGeneral' => $model->codDepePrestaEconomicasCgGeneral,
                'idPrestaPazYsalvoCgGeneral' => $model->idPrestaPazYsalvoCgGeneral,
            ];

            $modelStorage = CgTipoAlmacenamiento::find()->one();
            if ($modelStorage) {
                $data += [
                    'StorageAlready' => HelperBodega::alreadyInUse(),
                    'StorageId' => $modelStorage->idcgTipoAlmacenamiento,
                    'StorageProvider' => $modelStorage->proveedorcgTipoAlmacenamiento,
                    'StorageBasePath' => $modelStorage->BasePath,
                    'StorageClientId' => $modelStorage->ClientId,
                    'StorageClientSecret' => $modelStorage->ClientSecret,
                    'StorageTenantId' => $modelStorage->TenantId,
                    'StorageUserId' => $modelStorage->UserId,
                    'StorageFolderId' => $modelStorage->FolderId,
                    'StorageKey' => $modelStorage->Key,
                    'StorageSecretKey' => $modelStorage->SecretKey,
                    'StorageBucketName' => $modelStorage->BucketName,
                    'StorageRegion' => $modelStorage->Region,
                    'StorageConfigFileExists' => \file_exists(Yii::getAlias('@webroot') . "/" . Yii::$app->params['pathAuth'] . "/" . Yii::$app->params['googleAuthName'])
                ];
            }

            $modelconfig = ngConfigs::find()->all();
            $dataNgConfig = [];
            foreach ($modelconfig as $config) {
                $dataNgConfig[] = $config->toArray();
            }

            // Lista para las dependencias
            $dependency = GdTrdDependencias::findAll(['estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo') ]);
            foreach($dependency as $value){
                $dataList[] = ['id' => $value->idGdTrdDependencia, 'val' =>$value->codigoGdTrdDependencia.' - '.$value->nombreGdTrdDependencia];
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
                'dataNgConfig' => $dataNgConfig,
                'dataList' => $dataList,
                'status' => 200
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
     * Función para buscar por criterio en un array
     */
    public function searchSpecifically($data, $search) {
        return $data['name'] === $search;
    }

    /**
     * Función filtar la data de ls configuración ya existente
     */
    public function filterDataConfigGeneral($ngConfigCurrent, $item) {
        $configCurrentResult = null;
        $resultsFilterItem = array_filter($ngConfigCurrent, function($elemento) use ($item) {
            return $this->searchSpecifically($elemento, $item);
        });
        if ($resultsFilterItem) {
            foreach($resultsFilterItem as $resultFilterItem) {
                $configCurrentResult = $resultFilterItem;
            }
        }

        return $configCurrentResult;
    }

     /**
     * Updates an existing CgGeneral model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate() {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            $dataPost = Yii::$app->request->post();
            $request = json_decode($dataPost['data'], true);
            $requestNgConfig = json_decode($dataPost['dataNgConfig'], true);
            $requestNgConfigModules = json_decode($dataPost['modules'], true);
            if (!empty($request)) {
                foreach ($request as $key => $value) {
                    if ($value == '') {$keyss[] = $key; unset($request[$key]);}
                }

                $id = $request['id'];
                $dataOld = '';
                $a = 0;
                $dataNew = '';
                $adata = $request;

                $ngConfigCurrent = ngConfigs::find()
                    ->where(['IN','module', $requestNgConfigModules])
                    ->all();
                $errors = [];
                //return $requestNgConfig;
                foreach ($requestNgConfig as $ngConfig) {
                    $dataConfigcurrent = $this->filterDataConfigGeneral($ngConfigCurrent, $ngConfig['name']);
                    if ($dataConfigcurrent) {
                        if ($dataConfigcurrent['value'] != $ngConfig['value']) {
                            $pp = [$dataConfigcurrent, $ngConfig];
                            $modelconfig = ngConfigs::findOne(['name' => $ngConfig['name']]);
                            if (in_array($modelconfig->module, ['envioNotificaciones', 'envioInfo'])) {
                                if($ngConfig['value'] == "true"){
                                    $ngConfig['value'] = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                }else{
                                    $ngConfig['value'] = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                }
                            }
                            $modelconfig->value = strval($ngConfig['value']);
                            if (!$modelconfig->save()) {
                                $errors[] = [$modelconfig, $modelconfig->getErrors()];
                            }
                        }
                    }
                    error_log(json_encode((array)$dataConfigcurrent));
                }
                if (count($errors) > 0) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $errors,
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                //**Valida los valores limite de tamaño parametrizado en php.ini*/
                $max_file = str_replace('M', '', ini_get('upload_max_filesize'));
                $max_post = str_replace('M', '', ini_get('post_max_size'));

                if((int)$max_file < (int)$max_post){
                    $uploadMaxFilesize = (int) ($max_file);
                }else{
                    $uploadMaxFilesize = (int) ($max_post);
                }

                if((int) $adata['tamanoArchivoCgGeneral'] > $uploadMaxFilesize) {

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'setMaxFileSize', [
                            'uploadMaxFilesize' => $uploadMaxFilesize.'MB'
                        ])]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                //** Fin validación */

                $transaction = Yii::$app->db->beginTransaction();

                $modelCgGeneral = $this->findModel($id);

                $fileUpload = UploadedFile::getInstanceByName('fileUpload');

                if(isset($fileUpload->error) && $fileUpload->error === 1) {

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
                    $ruta = $modelCgGeneral->attributes;
                    $ruta = $ruta['LogoClienteCgGeneral'];
                    $pathUploadFile = Yii::getAlias('@webroot')."/" ."img". "/";

                    // Se sube la imagen tambien en el frontend para que se muestre en el formulario de PQRS
                    $explode = explode('api', $pathUploadFile);
                    $pathUploadFileFrontend = $explode[0].'frontend'.$explode[1];

                    if (!file_exists($pathUploadFile)) {
                        if (!FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true)) {
                            $rutaOk = false;
                        }
                    }
                    $uploadExecuteFrontend = $fileUpload->saveAs($pathUploadFileFrontend . 'logoEntidad.png', false);
                    $uploadExecute = $fileUpload->saveAs($pathUploadFile . 'logoEntidad.png', false);
                    $adata['LogoClienteCgGeneral'] = $pathUploadFile;
                }

                # Se obtiene la información del log anterior
                $dataOld = self::dataLog($modelCgGeneral);

                # Atributos de la configuración general
                $modelCgGeneral->attributes = $adata;
                $modelCgGeneral->resolucionesCgGeneral = !empty($adata['resolucionesCgGeneral']) ? 10 : 0;
                $modelCgGeneral->resolucionesNameCgGeneral = strtoupper($adata['resolucionesNameCgGeneral']);

                if (!$modelCgGeneral->save()) {
                    $transaction->rollBack();

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelCgGeneral->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                if (!HelperBodega::alreadyInUse()) {
                    $storageConfig = $adata['storage'];

                    //guardar el proveedor y las credenciales para su login
                    if (isset($storageConfig['StorageId'])) {
                        $modelProveedorAlmacenamiento = CgTipoAlmacenamiento::findOne(['idcgTipoAlmacenamiento' => $storageConfig['StorageId']]);
                    } else {
                        $modelProveedorAlmacenamiento = new CgTipoAlmacenamiento();
                    }

                    $modelProveedorAlmacenamiento->proveedorcgTipoAlmacenamiento = $storageConfig['StorageProvider'];

                    $modelProveedorAlmacenamiento->BasePath = $storageConfig['StorageBasePath'] ?? null;
                    $modelProveedorAlmacenamiento->ClientId = $storageConfig['StorageClientId'] ?? null;
                    $modelProveedorAlmacenamiento->ClientSecret = $storageConfig['StorageClientSecret'] ?? null;
                    $modelProveedorAlmacenamiento->TenantId = $storageConfig['StorageTenantId'] ?? null;
                    $modelProveedorAlmacenamiento->UserId = $storageConfig['StorageUserId'] ?? null;
                    $modelProveedorAlmacenamiento->FolderId = $storageConfig['StorageFolderId'] ?? null;
                    $modelProveedorAlmacenamiento->Key = $storageConfig['StorageKey'] ?? null;
                    $modelProveedorAlmacenamiento->SecretKey = $storageConfig['StorageSecretKey'] ?? null;
                    $modelProveedorAlmacenamiento->BucketName = $storageConfig['StorageBucketName'] ?? null;
                    $modelProveedorAlmacenamiento->Region = $storageConfig['StorageRegion'] ?? null;

                    $storageConfigFileUpload = UploadedFile::getInstanceByName('storageConfigFile');

                    if (!$modelProveedorAlmacenamiento->save()) {
                        $transaction->rollBack();

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $modelProveedorAlmacenamiento->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                    if ($storageConfigFileUpload) {
                        $pathUploadFile = Yii::getAlias('@webroot') . "/" . Yii::$app->params['pathAuth'] . "/";

                        FileHelper::createDirectory($pathUploadFile, 0775, true);

                        $uploadExecute = $storageConfigFileUpload->saveAs($pathUploadFile . Yii::$app->params['googleAuthName']);
                    }
                }

                # Consulta para obtener la información actualizada del nuevo registro para el log
                $modelNew = CgGeneral::findOne(['idCgGeneral' => $modelCgGeneral->idCgGeneral]);
                $dataNew = self::dataLog($modelNew);

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    Yii::$app->user->identity->id, //Id user
                    Yii::$app->user->identity->username, //username
                    Yii::$app->controller->route, //Modulo
                    Yii::$app->params['eventosLogText']['updateConfigGeneral'] . ", de la tabla CgGeneral", //texto para almacenar en el evento
                    $dataOld, //data old string
                    $dataNew, //data string
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria   ***/

                $transaction->commit();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'successUpdate'),
                    'data' => [],
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            } else {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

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

    public function actionDatosResoluciones() {
        $modelCgTiposRadicados = CgTiposRadicados::find()
            ->where(['nombreCgTipoRadicado' => strtoupper(Yii::$app->params['nombreResoluciones'])])
            ->one();
        if($modelCgTiposRadicados) {
            $data = [
                'idCgTipoRadicado' => $modelCgTiposRadicados->idCgTipoRadicado,
                'nombreCgTipoRadicado' => $modelCgTiposRadicados->nombreCgTipoRadicado
            ];

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
                'resolveData' => true,
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);
        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'theTypeOfFilingResolutionsMustBeCreated'),
                'data' => [],
                'resolveData' => false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }


     /**
     * Finds the CgGeneral model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return CgGeneral the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = CgGeneral::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }

     /**
     * Funcion que obtiene el modelo del log para la data actual y anterior.
     * @param $model [Modelo de la tabla]
     * @return $dataLog [String] [Información del modelo]
     **/
    protected function dataLog($model) {
        if(!is_null($model)) {
            # Valores del modelo se utiliza para el log
            $labelModel = $model->attributeLabels();
            $dataLog = '';

            if(isset($model->idDependenciaPqrsCgGeneral0)){
                $idDepCgGeneral = $model->idDependenciaPqrsCgGeneral0->nombreGdTrdDependencia;
            }
            else{
                $idDepCgGeneral = '';
            }

            foreach ($model as $key => $value) {
                switch ($key) {
                    case 'idDependenciaPqrsCgGeneral':
                        $dataLog .= 'Id de la dependencia: '.$model->idDependenciaPqrsCgGeneral.', ';
                        $dataLog .= 'Dependencia: '.$idDepCgGeneral.', ';
                    break;
                    case 'estadoCgGeneral':
                        $dataLog .= $labelModel[$key].': '.CgEstados::getTextoEstado('statusTodoText', $value) . ', ';
                    break;
                    default:
                        $dataLog .= $labelModel[$key].': '.$value.', ';
                    break;
                }
            }
            return $dataLog;
        }
    }


    /**
     * Función que consulta la configuración general del sistema activa
     * @return [array] [Retorna los datos si esta activa la configuración,
     * sino retorna el error] */
    public static function generalConfiguration(){

        $data = [];

        # Consulta de la configuración general del sistema activa
        $modelCgGeneral = CgGeneral::findOne(['estadoCgGeneral' =>  CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        if(!is_null($modelCgGeneral)){

            $data = [
                'tamanoArchivoCgGeneral'          => $modelCgGeneral->tamanoArchivoCgGeneral,
                'diasLimiteCgGeneral'             => $modelCgGeneral->diasLimiteCgGeneral,
                'correoNotificadorAdminCgGeneral' => $modelCgGeneral->correoNotificadorAdminCgGeneral,
                'correoNotificadorPqrsCgGeneral'  => $modelCgGeneral->correoNotificadorPqrsCgGeneral,
                'diasNotificacionCgGeneral'       => $modelCgGeneral->diasNotificacionCgGeneral,
                'terminoCondicionCgGeneral'       => $modelCgGeneral->terminoCondicionCgGeneral,
                'diaRespuestaPqrsCgGeneral'       => $modelCgGeneral->diaRespuestaPqrsCgGeneral,
                'idDependenciaPqrsCgGeneral'      => $modelCgGeneral->idDependenciaPqrsCgGeneral,
                'tiempoInactividadCgGeneral'      => $modelCgGeneral->tiempoInactividadCgGeneral,
                'iniConsClienteCgGeneral'         => $modelCgGeneral->iniConsClienteCgGeneral,
            ]; 

            return [
                'status'  => true,
                'data' => $data
            ];        

        } else {
   
            return [
                'status'  => false,
                'message' => Yii::t('app', 'messageConfigGeneral'),
            ];     
        }        
    }



    /**
     * Lists all config etiqueta de radicacion.
     * @return mixed
     */
    public function actionIndexLabel($request)
    {    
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

            //Lista de campos de la configuracion
            $dataList = [];
            $dataBase64Params = "";

            # Consulta de etiqueta
            $modelLabel =  CgEtiquetaRadicacion::find();           

            # Orden descendente para ver los últimos registros creados
            $modelLabel->orderBy(['cgEtiquetaRadicacion.idCgEtiquetaRadicacion' => SORT_DESC]); 

            # Limite de la consulta
            $modelLabel->limit(Yii::$app->params['limitRecords']);
            $modelRelation = $modelLabel->all();

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach($modelRelation as $dataRelation) {  

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($dataRelation->idCgEtiquetaRadicacion)),
                );

                # Listado de informacion
                $dataList[] = array(
                    'data'           => $dataBase64Params,
                    'id'             => $dataRelation->idCgEtiquetaRadicacion,
                    'label'          => $dataRelation->etiquetaCgEtiquetaRadicacion,
                    'description'    => $dataRelation->descripcionCgEtiquetaRadicacion,
                    'date'           => $dataRelation->creacionCgEtiquetaRadicacion,
                    'statusText'     => CgEstados::getTextoEstado('statusTodoText', $dataRelation->estadoCgEtiquetaRadicacion),
                    'status'         => $dataRelation->estadoCgEtiquetaRadicacion,
                    'rowSelect'      => false,
                    'idInitialList'  => 0
                );                
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::createDataForForm('indexEtiquetaRadicacion');
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => $formType,        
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
    * Lists tamanoArchivoCgGeneral config etiqueta de radicacion.
    * @return mixed
    */
    public function actionGetTamanoArchivo(){
        
        $data = [];

        # Consulta de la configuración general del sistema activa
        $modelCgGeneral = CgGeneral::findOne(['estadoCgGeneral' =>  CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

        if(!is_null($modelCgGeneral)){

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => ['tamanoArchivoCgGeneral' => $modelCgGeneral->tamanoArchivoCgGeneral],
                'status' => 200,          
            ];            
            return HelperEncryptAes::encrypt($response, true);              

        } else {
   
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => [],
                'status' => 200,          
            ];            
            return HelperEncryptAes::encrypt($response, true);   
        }   

    }

    /* Cambio de estado de la configuracion de etiqueta de radicacion,
    * no puede haber ningún registro que no este activo.
    */
    public function actionChangeStatusLabel()
    {
        $errors = [];
        $dataResponse = [];
        $dataResponseOld = [];
        $dataExplode = "";
        $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
        
        if (!empty($jsonSend)) {
            
            //*** Inicio desencriptación POST, PUT ***//
            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);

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
            //*** Fin desencriptación POST, PUT ***//

            $saveDataValid = true;
            $valid = true;
            $transaction = Yii::$app->db->beginTransaction();
            
            foreach ($request as $value) {

                $dataExplode = explode('|', $value);

                # Consulta de la configuración de etiqueta
                $model = $this->findModelLabel($dataExplode[0]);

                # Se valida cuantos registros activos se encuentran
                $countLabel = CgEtiquetaRadicacion::find()
                    ->where(['cgEtiquetaRadicacion.estadoCgEtiquetaRadicacion' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->count();

                if ($model->estadoCgEtiquetaRadicacion == CgEstados::getCodigoEstado('statusTodoText', 'activo') && $countLabel >= 2) {
                    $model->estadoCgEtiquetaRadicacion = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                    $estadoOLD = CgEstados::getCodigoEstado('statusTodoText', 'activo');

                }  elseif ($model->estadoCgEtiquetaRadicacion == CgEstados::getCodigoEstado('statusTodoText', 'activo') && $countLabel <= 2) {

                    # Retorna error para que no desactive el único registro
                    $valid = false;                 
                    $estadoOLD = CgEstados::getCodigoEstado('statusTodoText', 'activo');

                } else {
                    $model->estadoCgEtiquetaRadicacion = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $estadoOLD = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                }

                if ($model->save()) {

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['ChangeStatusLabel'] . $model->etiquetaCgEtiquetaRadicacion. ' con el estado: '. CgEstados::getTextoEstado('statusTodoText', $model->estadoCgEtiquetaRadicacion),// texto para almacenar en el evento
                        [], //DataOld
                        [], //Data en string
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    $dataResponseOld[] = [
                        'id' => $model->idCgEtiquetaRadicacion,
                        'status' => $estadoOLD,
                        'statusText' => CgEstados::getTextoEstado('statusTodoText', $estadoOLD),
                        'idInitialList' => $dataExplode[1] * 1
                    ];
                    $dataResponse[] = [
                        'id' => $model->idCgEtiquetaRadicacion,
                        'status' => $model->estadoCgEtiquetaRadicacion,
                        'statusText' => CgEstados::getTextoEstado('statusTodoText', $model->estadoCgEtiquetaRadicacion),
                        'idInitialList' => $dataExplode[1] * 1
                    ];

                } else {
                    $errors[] = $model->getErrors();
                    $saveDataValid = false;
                }
               
            }

            # Error cuando se quiere desactivar el unico registro activo
            if($valid == false){

                $transaction->rollBack();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'errorSaveStatusLabel')]],
                    'dataStatus' => $dataResponseOld,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            
            # Evaluar respuesta de datos guardados #
            if ($saveDataValid) {

                $transaction->commit();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'successChangeStatus'),
                    'data' => $dataResponse,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);

            } else {

                $transaction->rollBack();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $errors,
                    'dataStatus' => $dataResponseOld,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            # Fin de evaluar respuesta de datos guardados #

        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'emptyJsonSend'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

     /**
     * Finds the CgEtiquetaRadicacion model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return CgEtiquetaRadicacion the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModelLabel($id)
    {
        if (($model = CgEtiquetaRadicacion::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }

    /**
     * Obtener los parametros de oauth
     */
    public function actionGetOauthConfig()
    {
        $data = ngConfigs::find()->select(['name', 'value'])->where(['module' => 'oauth'])->asArray()->all();
        //return $data;
        /*if(empty($data)){
            throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
        }*/
        
        $response = [];

        foreach($data as $dt) {
            $key = $dt['name'];
            $value = $dt['value'];
            $response[$key] = $value;
        }
        //return $response;
        Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $response,
                'status' => '200',
            ];
        //return HelperEncryptAes::encrypt($response, true);
        return $response;
    }

    public function actionIndex()
    {
        return true;
    }
}
