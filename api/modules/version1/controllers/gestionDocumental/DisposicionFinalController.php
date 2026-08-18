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

use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;
use api\models\GdExpedientes;
use api\models\GdExpedienteDocumentos;
use api\models\CgEstados;
use api\models\UserDetalles;

class DisposicionFinalController extends Controller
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
        $subSeriesC = []; $subSeriesS = []; $subSeriesCT = [];

        $subSeriesCierre = GdTrdSubseries::find()->where(['eDisposicionFinalGdTrdSubserie' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $subSeriesSeleccion = GdTrdSubseries::find()->where(['sDisposicionFinalGdTrdSubserie' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $subSeriesConservacionT = GdTrdSubseries::find()->where(['ctDisposicionFinalGdTrdSubserie' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        // subseries de cierre
        foreach($subSeriesCierre as $subserie) {
            $expedientes = GdExpedientes::find()
                            ->where(['idGdTrdSubserie' => $subserie->idGdTrdSubserie])
                            ->andWhere(['or',
                                ['estadoGdExpediente' => CgEstados::getCodigoEstado('statusTodoText', 'inactivo')],
                                ['estadoGdExpediente' => Yii::$app->params['statusExpedienteText']['Eliminado']]
                            ])
                            ->all();

            if(count($expedientes) > 0) {
                $TrdSerie = GdTrdSeries::findOne(['idGdTrdSerie' => $subserie->idGdTrdSerie]);

                $subSeriesC[] = [
                    'id' => $subserie->idGdTrdSubserie,
                    'title' => $TrdSerie->nombreGdTrdSerie. ' / '. $subserie->nombreGdTrdSubserie,
                    'idInitialList' => 0,
                ];
            }
        }

        //subseries de seleccion
        foreach($subSeriesSeleccion as $subserie) {
            $expedientes = GdExpedientes::find()->where(['idGdTrdSubserie' => $subserie->idGdTrdSubserie, 'estadoGdExpediente' => CgEstados::getCodigoEstado('statusTodoText', 'inactivo')])->all();
            if(count($expedientes) > 0) {
                $TrdSerie = GdTrdSeries::findOne(['idGdTrdSerie' => $subserie->idGdTrdSerie]);

                $subSeriesS[] = [
                    'id' => $subserie->idGdTrdSubserie,
                    'title' => $TrdSerie->nombreGdTrdSerie. ' / '. $subserie->nombreGdTrdSubserie,
                    'idInitialList' => 0,
                ];
            }
        }

        //subseries de conservacion total
        foreach($subSeriesConservacionT as $subserie) {
            $expedientes = GdExpedientes::find()->where(['idGdTrdSubserie' => $subserie->idGdTrdSubserie, 'estadoGdExpediente' => CgEstados::getCodigoEstado('statusTodoText', 'inactivo')])->all();
            $countExpedientes = count($expedientes);
            if($countExpedientes > 0) {
                $TrdSerie = GdTrdSeries::findOne(['idGdTrdSerie' => $subserie->idGdTrdSerie]);

                $subSeriesCT[] = [
                    'id' => $subserie->idGdTrdSubserie,
                    'title' => $TrdSerie->nombreGdTrdSerie. ' / '. $subserie->nombreGdTrdSubserie,
                    'idInitialList' => 0,
                ];
            }
        }
        
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'eliminacion' => $subSeriesC,
            'seleccion' => $subSeriesS,
            'Ctotal' => $subSeriesCT,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionIndexOne($request){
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
        $id = $request['id']; $data=[]; 

        $expedientes = GdExpedientes::find()->where(['idGdTrdSubserie' => $id])->all();

        foreach($expedientes as $expediente) {
            $aprovacion = 'No';
            $docExpedientes = GdExpedienteDocumentos::findAll(['idGdExpediente' => $expediente->idGdExpediente, 'idGdTrdTipoDocumental' => 0]);

            foreach ($docExpedientes as $docExpediente) {
                $arrayPath = explode("/", $docExpediente->rutaGdExpedienteDocumento);
                if ($arrayPath[9] == Yii::$app->params['EliminacionExpediente']) {
                    $aprovacion = 'Si';
                    break;
                }
            }

            $data[] = [
                'NExpediente' => $expediente->numeroGdExpediente,
                'NameExpediente' => $expediente->nombreGdExpediente,
                'TGestion' => $expediente->tiempoGestionGdExpedientes,
                'TCentral' => $expediente->tiempoCentralGdExpedientes,
                'Aprovacion' => $aprovacion,
                'statusText' => Yii::$app->params['statusExpedienteNumber'][$expediente->estadoGdExpediente],
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

    public function actionIndexTwo($request){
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

        if(!empty($request['id'])){

            $id = $request['id']; $data=[];

            $expedientes = GdExpedientes::find()->where(['idGdTrdSubserie' => $id])->all();

            foreach($expedientes as $expediente) {
                $data[] = [
                    'NExpediente' => $expediente->numeroGdExpediente,
                    'NameExpediente' => $expediente->nombreGdExpediente,
                    'TGestion' => $expediente->tiempoGestionGdExpedientes,
                    'TCentral' => $expediente->tiempoCentralGdExpedientes,
                ];
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        else{

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => [],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        

    }

    public function actionValidate($request){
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

        $params = $request['params'][0]; $statusEliminacion = false; $statusDoc = false; $idDoc = 0; $aplazado = false;

        $expediente = GdExpedientes::find()->where(['numeroGdExpediente' => $params['NExpediente']])->one();
        if($expediente->estadoGdExpediente == Yii::$app->params['statusExpedienteText']['Eliminado']) {
            $statusEliminacion = true;
        } else if($expediente->estadoGdExpediente == Yii::$app->params['statusExpedienteText']['AplazadoEliminacion']) {
            $aplazado = true;
        }

        $docExpedientes = GdExpedienteDocumentos::findAll(['idGdExpediente' => $expediente->idGdExpediente, 'idGdTrdTipoDocumental' => 0]);

        foreach ($docExpedientes as $docExpediente) {
            $arrayPath = explode("/", $docExpediente->rutaGdExpedienteDocumento);
            if ($arrayPath[9] == Yii::$app->params['EliminacionExpediente']) {
                $statusDoc = true;
                $idDoc = $docExpediente->idGdExpedienteDocumento;
                break;
            }
        }
        
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'statusEliminacion' => $statusEliminacion,
            'statusDoc' => $statusDoc,
            'estatusAplazado' => $aplazado,
            'id' => $idDoc,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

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
            $dataExpediente = $request['ButtonSelectedData'][0];
            $dataform = $request['dataForm'];

            $modelExpediente = GdExpedientes::findOne(['numeroGdExpediente' => $dataExpediente['NExpediente']]);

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

            //validar si hay un archivo cargado
            $docExpedientes = GdExpedienteDocumentos::findAll(['idGdExpediente' => $modelExpediente->idGdExpediente, 'idGdTrdTipoDocumental' => 0]);

            foreach ($docExpedientes as $docExpediente) {
                $arrayPath = explode("/", $docExpediente->rutaGdExpedienteDocumento);
                if ($arrayPath[9] == Yii::$app->params['EliminacionExpediente']) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'fileExistselimacion')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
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


                //Inicio de transacción en bd 
                $transaction = Yii::$app->db->beginTransaction();
                $anio = date('Y');
                $Folders = Yii::$app->params['EliminacionExpediente'];
                $nomArchivo = "$modelExpediente->numeroGdExpediente" . "_aprocacion_por_agn_eliminacion." . $fileUpload->extension;

                $pathUploadFile = $anio . "/" . $Folders;

                // Verificar que la carpeta exista y crearla en caso de que no exista
                $createDirectoryResponse = HelperBodega::createDirectory($pathUploadFile);
                if (!$createDirectoryResponse['status']) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $createDirectoryResponse['errors'],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $modelExpedienteDocumento = new GdExpedienteDocumentos();

                $modelExpedienteDocumento->idGdExpediente = $modelExpediente->idGdExpediente;
                $modelExpedienteDocumento->numeroGdExpedienteDocumento = $modelExpediente->numeroGdExpediente;
                $modelExpedienteDocumento->rutaGdExpedienteDocumento = $pathUploadFile;
                $modelExpedienteDocumento->extensionGdExpedienteDocumento = $fileUpload->extension;
                $tamano = $fileUpload->size / 1000;
                $modelExpedienteDocumento->tamanoGdExpedienteDocumento = '' . $tamano . ' KB';
                $modelExpedienteDocumento->idGdTrdTipoDocumental = Yii::$app->params['statusTodoText']['Inactivo'];
                $modelExpedienteDocumento->isPublicoGdExpedienteDocumento = Yii::$app->params['statusTodoText']['Inactivo'];
                $modelExpedienteDocumento->idUser = Yii::$app->user->identity->id;
                $modelExpedienteDocumento->nombreGdExpedienteDocumento = $nomArchivo;
                $modelExpedienteDocumento->observacionGdExpedienteDocumento = $dataform['observacion'];
                $modelExpedienteDocumento->estadoGdExpedienteDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                $modelExpedienteDocumento->creacionGdExpedienteDocumento = date('Y-m-d H:i:s');
                $modelExpedienteDocumento->fechaDocGdExpedienteDocumento = date('Y-m-d H:i:s');

                if ($modelExpedienteDocumento->save()) {
                    $uploadExecute = HelperBodega::saveUploadedFile($pathUploadFile, $nomArchivo, $fileUpload);
                } else {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelExpedienteDocumento->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                if($uploadExecute){

                    $userLogin = UserDetalles::find()
                        ->where(['idUser' => Yii::$app->user->identity->id]) 
                    ->one();

                    $infoGdExpedienteDocumentos = new GdExpedienteDocumentos();
                    $attributeLabels = $infoGdExpedienteDocumentos->attributeLabels();

                    $dataNew = $attributeLabels['idGdExpedienteDocumento'] . ': ' . $modelExpedienteDocumento->idGdExpedienteDocumento
                        . ', ' . $attributeLabels['nombreGdExpedienteDocumento'] . ': ' . $modelExpedienteDocumento->nombreGdExpedienteDocumento
                        . ', ' . $attributeLabels['observacionGdExpedienteDocumento'] . ': ' . $modelExpedienteDocumento->observacionGdExpedienteDocumento
                        . ', Tipo Documental: ' . $modelExpedienteDocumento->gdTrdTipoDocumental->nombreTipoDocumental . ', ' . $attributeLabels['fechaDocGdExpedienteDocumento'] . ': ' . $modelExpedienteDocumento->fechaDocGdExpedienteDocumento;

                    /*** log Auditoria ***/        
                    HelperLog::logAdd(
                        true,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['operacionExpedienteNumber'][11] . ' al N° expediente: ' .  $modelExpedienteDocumento->numeroGdExpedienteDocumento .', nombre expediente: '.$modelExpedienteDocumento->nombreGdExpedienteDocumento.' por el usuario ' . $userLogin['nombreUserDetalles'] . ' ' . $userLogin['apellidoUserDetalles'], // texto para almacenar en el evento
                        '',
                        $dataNew, //Data
                        array() //No validar estos campos
                    );
                    /***  Fin log Auditoria   ***/     

                }else{
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $transaction->commit();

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
                    'data' => ['error' => [Yii::t('app', 'canNotUpFile')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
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

    public function actionIndexDelete($request){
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
        $id = $request['id']; $data=[];
        
        $expedientes = GdExpedientes::find()->where(['idGdTrdSubserie' => $id, 'estadoGdExpediente' => Yii::$app->params['statusExpedienteText']['AplazadoEliminacion']])->all();

        foreach($expedientes as $expediente) {

            $data[] = [
                'NExpediente' => $expediente->numeroGdExpediente,
                'NameExpediente' => $expediente->nombreGdExpediente,
                'TGestion' => $expediente->tiempoGestionGdExpedientes,
                'TCentral' => $expediente->tiempoCentralGdExpedientes,
                'Observacion' => $expediente->ObservacionGdExpediente,
                'statusText' => Yii::$app->params['statusExpedienteNumber'][$expediente->estadoGdExpediente],
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionDeferEliminationFolder(){
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (!empty($jsonSend)) {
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
            //*** Fin desencriptación POST ***//
            
            $transaction = Yii::$app->db->beginTransaction();
            $expediente = GdExpedientes::findOne(['idGdExpediente' => $request['id']]);

            $expediente->estadoGdExpediente = Yii::$app->params['statusExpedienteText']['AplazadoEliminacion'];
            $expediente->ObservacionGdExpediente = $request['observacion'];
            if (!$expediente->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $expediente->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['DeferElimination'] . "id: " . $expediente->idGdExpediente . " del expediente: " . $expediente->nombreGdExpediente . ", del usuario: " . $expediente->user->userDetalles->nombreUserDetalles, //texto para almacenar en el evento
                [],
                [], //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            // retornar conformacion 
            $transaction->commit();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => [Yii::t('app', 'successSave')],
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

    }

    public function actionEliminationFolder($request){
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
        
        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['params'] as $key => $expediente){
            $expediente = GdExpedientes::findOne(['numeroGdExpediente' => $expediente['NExpediente']]);

            $expediente->estadoGdExpediente = Yii::$app->params['statusExpedienteText']['Eliminado'];
            if (!$expediente->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $expediente->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['Delete'] . "id: " . $expediente->idGdExpediente . " del expediente: " . $expediente->nombreGdExpediente . ", del usuario: " . $expediente->user->userDetalles->nombreUserDetalles, //texto para almacenar en el evento
                [],
                [], //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/
        }

        // retornar conformacion 
        $transaction->commit();
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => [Yii::t('app', 'successSave')],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
}