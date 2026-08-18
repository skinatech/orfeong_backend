<?php

namespace api\modules\version1\controllers\configuracionApp;

use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\components\HelperLog;
use api\components\HelperQueryDb;
use api\components\HelperValidatePermits;
use api\components\HelperDynamicForms;
use api\models\CgCobertura;
use api\models\CgEnvioServicios;
use api\models\CgEnvioTarifa;
use api\models\CgEstados;
use api\models\CgProveedores;
use api\models\CgProveedoresRegional;
use api\models\CgProveedoresServicios;
use api\models\CgRegionales;
use Yii;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

class CgCoberturasController extends Controller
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
                'except' => ['options'], // Añadir esta línea
                'authMethods' => [
                    HttpBasicAuth::class,
                    HttpBearerAuth::class,
                    QueryParamAuth::class,
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                    'index-one' => ['GET'],
                    'index-list-tarifa' => ['GET'],
                    'view' => ['GET'],
                    'create' => ['POST'],
                    'update' => ['PUT'],
                    'change-status' => ['PUT'],
                    'index-list-cobertura' => ['GET'],
                    'get-cobertura-servicio' => ['GET']
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }

    public function actionIndex($request)
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            if (!empty($request)) {
                $decrypted = HelperEncryptAes::decryptGET($request, true);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
                } else {
                    $request = '';
                }
            }

            $dataList = [];
            $dataWhere = [];
            $limitRecords = Yii::$app->params['limitRecords'];

            if (is_array($request)) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {
                        if ($key == 'inputFilterLimit') {
                            $limitRecords = $info;
                            continue;
                        }
                        if (isset($info) && $info !== null && trim($info) !== '') {
                            $dataWhere[$key] = $info;
                        }
                    }
                }
            }

            // Optimización: usar joinWith y select para evitar N+1 queries
            $relationCoberturas = CgCobertura::find()
                ->joinWith(['cgEnvioServicios', 'cgServicio', 'estado'])
                ->select([
                    'cgCobertura.idCgEnvioCobertura',
                    'cgCobertura.nombreCgCobertura',
                    'cgCobertura.creacionCgCobertura',
                    'cgCobertura.estadoCgCobertura',
                    'cgEnvioServicios.nombreCgEnvioServicio',
                    'cgEstados.texto',
                ]);

            $relationCoberturas->where(['cgEstados.componente' => 'statusTodoText']);

            foreach ($dataWhere as $field => $value) {
                switch ($field) {
                    case 'idCgServicio':
                    case 'idCgEnvioServicios':
                    case 'estadoCgCobertura':
                        $relationCoberturas->andWhere(['=', 'cgEnvioTarifas.' . $field, intval($value)]);
                        break;
                    default:
                        $relationCoberturas->andWhere([Yii::$app->params['like'], 'cgEnvioTarifas.' . $field, $value]);
                        break;
                }
            }
            
            $relationCoberturas->orderBy(['cgCoberturas.idCgCoberturas' => SORT_DESC]);
            $relationCoberturas->limit($limitRecords);

            $modelRelation = $relationCoberturas->asArray()->all();

            // No es necesario array_reverse si el orden es correcto
            foreach ($modelRelation as $infoRelation) {
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idCgEnvioServicios'])),
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idCgConertura'])),
                );

                $dataList[] = array(
                    'data' => $dataBase64Params,
                    'id' => $infoRelation['idCgCobertura'],
                    'nombreCgCobertura' => $infoRelation['nombreCgProveedor'],
                    'nombreServicio' => $infoRelation['nombreCgEnvioServicio'],
                    'creacion' => $infoRelation['creacionCgCobertua'],
                    'statusText' => $infoRelation['texto'],
                    'status' => $infoRelation['estadoCgEnvioTarifas'],
                    'rowSelect' => false,
                    'idInitialList' => 0
                );
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexCgCobertura');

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
     * Muestra un registro específico de cobertura
     */
    public function actionIndexOne($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt']
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $id = $request['id'];
        $model = $this->findModel($id);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $model,
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Visualiza el detalle de una cobertura específica
     * @param string $request Datos cifrados con el ID
     */
    public function actionView($request)
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == false) {
                return HelperEncryptAes::encrypt(['status' => 400, 'message' => 'Invalid Request'], true);
            }
            $id = $decrypted['request']['id'];

            $model = CgCobertura::findOne($id);
            if (!$model) {
                throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
            }

            $response = [
                'message' => 'Ok',
                'data' => $model,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        return $this->accessDeniedResponse();
    }

    /**
     * Crea una nueva cobertura
     */
    public function actionCreate()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            $jsonSend = Yii::$app->request->post('jsonSend');
            if (!empty($jsonSend)) {
                $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
                } else {
                    return $this->errorEncryptResponse();
                }

                $transaction = Yii::$app->db->beginTransaction();
                $model = new CgCobertura();
                $model->attributes = $request;
                $model->estadoCgCobertura = 10; // Activo por defecto según modelo

                if ($model->save()) {
                    $transaction->commit();
                    Yii::$app->response->statusCode = 200;
                    return HelperEncryptAes::encrypt([
                        'message' => Yii::t('app', 'successSave'),
                        'data' => [],
                        'status' => 200,
                    ], true);
                } else {
                    $transaction->rollBack();
                    return $this->errorValidationResponse($model->getErrors());
                }
            }
        }
        return $this->accessDeniedResponse();
    }

    /**
     * Actualiza una cobertura existente
     */
    public function actionUpdate()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
            if (!empty($jsonSend)) {
                $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
                } else {
                    return $this->errorEncryptResponse();
                }

                $id = $request['idCgCobertura']; // PK del modelo CgCobertura
                $model = $this->findModel($id);
                $model->attributes = $request;

                if ($model->save()) {
                    return HelperEncryptAes::encrypt([
                        'message' => Yii::t('app', 'successUpdate'),
                        'data' => [],
                        'status' => 200,
                    ], true);
                } else {
                    return $this->errorValidationResponse($model->getErrors());
                }
            }
        }
        return $this->accessDeniedResponse();
    }

    /**
     * Cambio masivo de estado para coberturas
     */
    public function actionChangeStatus()
    {
        $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
        if (!empty($jsonSend)) {
            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
            if ($decrypted['status'] !== true) {
                return $this->errorEncryptResponse();
            }
            $request = $decrypted['request'];
            $dataResponse = [];

            foreach ($request as $value) {
                $dataExplode = explode('|', $value);
                $model = $this->findModel($dataExplode[0]);
                
                // Toggle de estado: 10 (Activo) <-> 0 (Inactivo)
                $model->estadoCgCobertura = ($model->estadoCgCobertura == 10) ? 0 : 10;

                if ($model->save()) {
                    $dataResponse[] = [
                        'id' => $model->idCgCobertura,
                        'status' => $model->estadoCgCobertura,
                        'idInitialList' => $dataExplode[1] * 1
                    ];
                }
            }

            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'successChangeStatus'),
                'data' => $dataResponse,
                'status' => 200,
            ], true);
        }
    }

    /**
     * Busca el modelo CgCobertura
     */
    protected function findModel($id)
    {
        if (($model = CgCobertura::findOne($id)) !== null) {
            return $model;
        }
        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }

    /**
     * Respuestas estandarizadas de error
     */
    protected function errorEncryptResponse() {
        Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
        return HelperEncryptAes::encrypt([
            'message' => Yii::t('app', 'errorDesencriptacion'),
            'status' => Yii::$app->params['statusErrorEncrypt']
        ], true);
    }

    protected function errorValidationResponse($errors) {
        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message' => Yii::t('app', 'errorValidacion'),
            'data' => $errors,
            'status' => Yii::$app->params['statusErrorValidacion'],
        ], true);
    }

    protected function accessDeniedResponse() {
        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message' => Yii::t('app', 'accessDenied')[0],
            'data' => [],
            'status' => Yii::$app->params['statusErrorAccessDenied'],
        ], true);
    }


    public function actionGetCoberturaServicio($request)
    {
        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            }
        }

        $idCgEnvioServicio = isset($request['idCgEnvioServicio']) ? $request['idCgEnvioServicio'] : null;

        if (!$idCgEnvioServicio) {
             return HelperEncryptAes::encrypt(['status' => 400, 'message' => 'Falta ID'], true);
        }

        $cgCoberturas = CgCobertura::find()
            ->innerJoin('cgServiciosCoberturas', 'cgCoberturas.idCgCobertura = cgServiciosCoberturas.idCgCobertura')
            ->where(['cgServiciosCoberturas.idCgEnvioServicio' => $idCgEnvioServicio])
            ->all();

        $dataCoberturas = [];
        foreach($cgCoberturas as $cobertura) {
            $dataCoberturas[] = [
                'id' => $cobertura->idCgCobertura,
                'val' => $cobertura->nombreCgCobertura
            ]; 
        }

        return HelperEncryptAes::encrypt([
            'message' => 'Ok',
            'data' => $dataCoberturas,
            'status' => 200,
        ], true);
    }
}