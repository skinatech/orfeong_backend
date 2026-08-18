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
use yii\helpers\ArrayHelper;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

class CgEnvioTarifasController extends Controller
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
                    'index' => ['GET'],
                    'index-one' => ['GET'],
                    'index-list-tarifa' => ['GET'],
                    'view' => ['GET'],
                    'create' => ['POST'],
                    'update' => ['PUT'],
                    'change-status' => ['PUT'],
                    'index-list-proveedores' => ['GET']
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
     * Lista las tarifas de envío con sus relaciones.
     * 
     * Este método:
     * - Valida los permisos del usuario
     * - Procesa parámetros de filtrado y paginación
     * - Realiza consultas optimizadas con joins para evitar N+1 queries
     * - Aplica filtros dinámicos por múltiples campos
     * - Retorna datos encriptados con formato estandarizado
     *
     * @param mixed $request Parámetros de filtrado y paginación encriptados
     *        Estructura esperada:
     *        [
     *            'filterOperation' => [
     *                ['inputFilterLimit' => int],
     *                ['idCgProveedor' => int],
     *                ['idCgEnvioServicios' => int],
     *                ['estadoCgEnvioTarifas' => int],
     *                ['minimoGramos' => int],
     *                ['maximoGramos' => int]
     *            ]
     *        ]
     * 
     * @return string Respuesta JSON encriptada con:
     *         - message: Mensaje de estado
     *         - data: Array de tarifas con sus relaciones
     *         - status: Código de estado (200, 401, etc.)
     *
     * @throws NotFoundHttpException Si no se encuentran registros
     * @see HelperEncryptAes Para detalles de encriptación
     * @see HelperValidatePermits Para validación de permisos
     */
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
            $relationEnviosTarifas = CgEnvioTarifa::find()
                ->joinWith(['cgProveedor', 'cgServicio', 'cgCoberturas', 'estado'])
                ->select([
                    'cgEnvioTarifas.idCgEnvioTarifas',
                    'cgEnvioTarifas.idCgProveedor',
                    'cgEnvioTarifas.idCgEnvioServicios',
                    'cgEnvioTarifas.minimoGramos',
                    'cgEnvioTarifas.maximoGramos',
                    'cgEnvioTarifas.tarifaEnvio',
                    'cgEnvioTarifas.cobertura',
                    'cgEnvioTarifas.estadoCgEnvioTarifas',
                    'cgEnvioTarifas.creacionCgEnvioTarifas',
                    'cgProveedores.nombreCgProveedor',
                    'cgEnvioServicios.nombreCgEnvioServicio',
                    'cgEstados.texto',
                    'cgCoberturas.nombreCgCobertura'
                ]);

            foreach ($dataWhere as $field => $value) {
                switch ($field) {
                    case 'idCgProveedor':
                        $relationEnviosTarifas->andWhere(['IN', 'cgProveedor.' . $field, $value]);
                        break;
                    case 'idCgEnvioServicios':
                        $relationEnviosTarifas->andWhere(['IN', 'cgEnvioTarifas.' . $field, $value]);
                        break;
                    case 'estadoCgEnvioTarifas':
                        $relationEnviosTarifas->andWhere(['IN', 'cgEnvioTarifas.' . $field, intval($value)]);
                        break;
                    case 'minimoGramos':
                        $relationEnviosTarifas->andWhere(['>=', 'cgEnvioTarifas.minimoGramos', trim($value)]);
                        break;
                    case 'maximoGramos':
                        $relationEnviosTarifas->andWhere(['<=', 'cgEnvioTarifas.maximoGramos', trim($value)]);
                        break;
                    case 'fechaInicial':
                        $relationEnviosTarifas->andWhere(['>=', 'cgEnvioTarifas.creacionCgEnvioTarifas', trim($value)]);
                        break;
                    case 'fechaFinal':
                        $relationEnviosTarifas->andWhere(['<=', 'cgEnvioTarifas.creacionCgEnvioTarifas', trim($value)]);
                        break;
                    default:
                        $relationEnviosTarifas->andWhere([Yii::$app->params['like'], 'cgEnvioTarifas.' . $field, $value]);
                        break;
                }
            }
            $relationEnviosTarifas->andWhere(['cgEstados.componente' => 'statusTodoText']);
            $relationEnviosTarifas->orderBy(['cgProveedores.idCgProveedor' => SORT_DESC]);
            $relationEnviosTarifas->limit($limitRecords);

            $modelRelation = $relationEnviosTarifas->asArray()->all();

            // No es necesario array_reverse si el orden es correcto
            foreach ($modelRelation as $infoRelation) {
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idCgEnvioTarifas'])),
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idCgProveedor'])),
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idCgEnvioServicios']))
                );

                $dataList[] = array(
                    'data' => $dataBase64Params,
                    'id' => $infoRelation['idCgEnvioTarifas'],
                    'nombreCgProveedor' => $infoRelation['nombreCgProveedor'],
                    'nombreServicio' => $infoRelation['nombreCgEnvioServicio'],
                    'minimoGramos' => $infoRelation['minimoGramos'],
                    'maximoGramos' => $infoRelation['maximoGramos'],
                    'tarifaEnvio' => $infoRelation['tarifaEnvio'],
                    'cobertura' => $infoRelation['nombreCgCobertura'],
                    'creacion' => $infoRelation['creacionCgEnvioTarifas'],
                    'statusText' => $infoRelation['texto'],
                    'status' => $infoRelation['estadoCgEnvioTarifas'],
                    'rowSelect' => false,
                    'idInitialList' => 0
                );
            }

            // Validar que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexCgEnvioTarifas');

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

    public function actionIndexOne($request)
    {

        /*** Inicio desencriptación GET ***/
        //$response = ['id' => 1];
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
        /*** Fin desencriptación GET ***/

        /*** Consulta de modelo	***/
        $id = $request['id'];

        $model = $this->findModel($id);



        # Información del proveedor
        $proveedor = CgProveedores::findOne(['idCgProveedor' => $model->idCgProveedor]);
        $data['idCgProveedor'] = $model->idCgProveedor;
        $data['nombreCgProveedor'] = $proveedor->nombreCgProveedor;

        # Ids de los servicios del proveedor
        $servicio = CgEnvioServicios::findOne(['idCgEnvioServicio' => $model->idCgEnvioServicios]);
        //$data['idCgEnvioServicios'][] = $servicio->idCgEnvioServicio;   
        $data['nombreCgEnvioServicio'] = $servicio->nombreCgEnvioServicio;
        $data['idCgEnvioServicios'] = $model->idCgEnvioServicios;
        $data['minimoGramos'] = $model->minimoGramos;
        $data['maximoGramos'] = $model->maximoGramos;
        $data['tarifaEnvio'] = $model->tarifaEnvio;
        $data['cobertura'] = $model->cobertura;
        /*** Fin Consulta de modelo	***/

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /** 
     * Displays a single Cg Proveedores model.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($request)
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            // $response = [ 'id' => 1];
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

            $id = $request['id'];

            $data = [];
            $model = $this->findModel($id);

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['View'] . ' id: ' . $id . ' de la tarifa de envío: ', //texto para almacenar en el evento
                [], //DataOld
                [], //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/
            $nombreProveedor = CgProveedores::findOne(['idCgProveedor' => $model->idCgProveedor])->nombreCgProveedor ?? '';

            $nombreCgEnvioServicio = CgEnvioServicios::findOne(['idCgEnvioServicio' => $model->idCgEnvioServicios])->nombreCgEnvioServicio;

            $data[] = array('alias' => 'Proveedor', 'value' => $nombreProveedor);
            $data[] = array('alias' => 'ServicioProveedor', 'value' => $nombreCgEnvioServicio);
            $data[] = array('alias' => 'PesoLímiteInferior', 'value' => $model->minimoGramos);
            $data[] = array('alias' => 'PesoLímiteSuperior', 'value' => $model->maximoGramos);
            $data[] = array('alias' => 'Tarifa', 'value' => $model->tarifaEnvio);

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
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
     * Crea un nuevo registro en el modelo Cg Proveedores y las relaciones en las otras tablas de proveedores
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreate()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {

                //*** Inicio desencriptación POST ***//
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

                $saveDataValid = false;
                $errors = [];
                $data = '';
                $transaction = Yii::$app->db->beginTransaction();

                # Se construye los modelos para el nuevo registro
                $modelCgEnvioTarifa = new CgEnvioTarifa();

                $modelCgEnvioTarifa->attributes = $request;
                //$modelCgEnvioTarifa->estadoCgEnvioTarifas = CgEstados::getCodigoEstado('statusTodoText', 'activo');

                if ($modelCgEnvioTarifa->save()) {
                    $saveDataValid = true;
                } else {
                    $errors = $modelCgEnvioTarifa->getErrors();
                }

                # Evaluar respuesta de datos guardados #
                if ($saveDataValid == true) {

                    $transaction->commit();

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        true,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['crear'] . ", en la tabla CgEnvioTarifas", //texto para almacenar en el evento
                        '', // DataOld
                        $data, //Data en string
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/


                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'successSave'),
                        'data' => [],
                        'status' => 200,
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                } else {
                    $transaction->rollBack();

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $errors,
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                # Fin Evaluar respuesta de datos guardados #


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


    /**
     * Updates an existing Cg Proveedores model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate()
    {

        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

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
                //return $request;
                $id = $request['id'];

                $saveDataValid = true;
                $errors = [];
                
                $data = '';
                $dataOld = '';

                $transaction = Yii::$app->db->beginTransaction();

                # Consulta de relación de proveedores
                $tablaProveedor = CgProveedores::tableName() . ' AS PR';
                $tablaProvServicio = CgProveedoresServicios::tableName() . ' AS SER';

                $relationProveedores = (new \yii\db\Query())
                    ->from($tablaProveedor);

                $relationProveedores = HelperQueryDb::getQuery('leftJoinAlias', $relationProveedores, $tablaProvServicio, ['PR' => 'idCgProveedor', 'SER' => 'idCgProveedor']);
                $relationProveedores = $relationProveedores->where(['PR.idCgProveedor' => $request['idCgProveedor']])
                    ->all();

                if (!is_null($relationProveedores)) {

                    $idRegion = [];
                    $idServi = [];
                    foreach ($relationProveedores as $key => $value) {
                        $idProv = $value['idCgProveedor'];
                        $name = $value['nombreCgProveedor'];
                        $estado = $value['estadoCgProveedor'];

                        $modelRegional = CgProveedoresRegional::findOne(['idCgProveedor' => $request['idCgProveedor']]);
                        $modelServicios = CgProveedoresServicios::findOne(['idCgProveedor' => $request['idCgProveedor']]);

                        if (isset($idRegion['region'])) {
                            if (!in_array($modelRegional->idCgRegional, $idRegion['region'])) {
                                $idRegion['region'][] = $modelRegional->idCgRegional;
                            }
                        } else {
                            $idRegion['region'][] = $modelRegional->idCgRegional;
                        }

                        if (isset($idServi['servicio'])) {
                            if (!in_array($modelServicios->idCgEnvioServicios, $idServi['servicio'])) {
                                $idServi['servicio'][] = $modelServicios->idCgEnvioServicios;
                            }
                        } else {
                            $idServi['servicio'][] = $modelServicios->idCgEnvioServicios;
                        }
                    }
                    #Para obtener nombre servicio
                    $servicios = CgEnvioServicios::findAll(['idCgEnvioServicio' => $idServi['servicio']]);

                    if (!is_null($servicios)) {
                        $nameServi = [];
                        foreach ($servicios as $info) {
                            $nameServi[] = $info->nombreCgEnvioServicio;
                        }
                    }

                    #Para obtener nombre regional
                    $regional = CgRegionales::findAll(['idCgRegional' => $idRegion['region']]);

                    if (!is_null($regional)) {
                        $nameRegion = [];
                        foreach ($regional as $info) {
                            $nameRegion[] = $info->nombreCgRegional;
                        }
                    }

                    if (isset($idRegion['region']) && isset($idServi['servicio'])) {
                        $estado == CgEstados::getCodigoEstado('statusTodoText', 'activo') ? $estado = 'Activo' : $estado = 'Inactivo';

                        $dataOld = 'Id proveedor: ' . $idProv;
                        $dataOld .= ', Nombre de la empresa que hace el envío de correspondencia: ' . $name;
                        $dataOld .= ', Estado proveedor: ' . $estado;
                        $dataOld .= ', Id de la regional: ' . implode(', ', $idRegion['region']);
                        $dataOld .= ', Nombre de la regional: ' . implode(', ', $nameRegion);
                        $dataOld .= ', Id del envío servicio: ' . implode(', ', $idServi['servicio']);
                        $dataOld .= ', Nombre del envío servicio: ' . implode(', ', $nameServi);
                    }
                } else {
                    $dataOld = '';
                }

                # Agrega nuevos datos al modelo
                $modelEnvioTarifa = $this->findModel($id);
                $modelEnvioTarifa->attributes = $request;

                if (!$modelEnvioTarifa->save()) {
                    $saveDataValid = false;
                    $errors = array_merge($errors, $modelEnvioTarifa->getErrors());
                }

                # Evaluar respuesta de datos guardados #
                if ($saveDataValid == true) {

                    $transaction->commit();

                    # Información de la data actual en string

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        true,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['Edit'] . ", tabla Cg Envios Tarifas", //texto para almacenar en el evento
                        $dataOld, //data old string
                        $data, //data string
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'successUpdate'),
                        'data' => [],
                        'status' => 200,
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                } else {

                    $transaction->rollBack();

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $errors,
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                # Fin Evaluar respuesta de datos guardados #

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


    /* Cambio de estado del proveedor */
    public function actionChangeStatus()
    {

        $errors = [];
        $dataResponse = [];
        $dataExplode = "";
        $data = '';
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
            $transaction = Yii::$app->db->beginTransaction();

            foreach ($request as $value) {

                $dataExplode = explode('|', $value);

                $model = $this->findModel($dataExplode[0]);

                if ($model->estadoCgEnvioTarifas == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                    $model->estadoCgEnvioTarifas = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                } else {
                    $model->estadoCgEnvioTarifas = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                }

                if ($model->save()) {

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['ChangeStatus'] . CgEstados::getTextoEstado('statusTodoText', $model->estadoCgEnvioTarifas) . ', id: ' . $model->idCgEnvioTarifas . ' de la tarifa de envío: ', // texto para almacenar en el evento
                        [], //DataOld
                        [], //Data en string
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    $dataResponse[] = array('id' => $model->idCgEnvioTarifas, 'status' => $model->estadoCgEnvioTarifas, 'statusText' => CgEstados::getTextoEstado('statusTodoText', $model->estadoCgEnvioTarifas), 'idInitialList' => $dataExplode[1] * 1);
                } else {
                    $errors[] = $model->getErrors();
                    $saveDataValid = false;
                }
            }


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
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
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
     * Finds the CgProveedores model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return CgEnvioTarifa the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = CgEnvioTarifa::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }


    /* Listado de Servicios */
    public function actionIndexListTarifa()
    {
        $dataList = [];
        $tarifas = CgEnvioTarifa::find()
            ->where(['estadoCgEnvioTarifa' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->orderBy(['idCgEnvioTarifas' => SORT_ASC])
            ->all();

        foreach ($tarifas as $tarifa) {
            $dataList[] = array(
                "id" => intval($tarifa->idCgEnvioServicio),
                "val" => $tarifa->nombreCgEnvioServicio,
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }


    /**
     * Funcion que obtiene la data actual, es utilizado para el create y update
     * @param $request [Array] [data que recibe del servicio]
     * @param $idServicios [array] [Ids de los servicios]
     * @param $nameServicio [array] [Nombres de los servicios]
     * @param $idRegionales [array] [Ids de las regionales]
     * @param $nameRegional [array] [Nombres de las regionales]
     */
    protected function dataTarifa($request, $idCgEnvioTarifas, $nameServicio, $idRegionales, $nameRegional)
    {

        #Consulta para obtener los datos del estado y fecha del proveedor
        $envioTarifa = CgEnvioTarifa::findOne(['idCgEnvioTarifas' => $request['idCgEnvioTarifas']]);

        $envioTarifa->estadoCgEnvioTarifas == CgEstados::getCodigoEstado('statusTodoText', 'activo') ? $estado = 'Activo' : $estado = 'Inactivo';

        $data = 'Id tarifa: ' . $envioTarifa->idCgEnvioTarifas;
        $data .= ', Nombre de la empresa que hace el envío de correspondencia: ' . $envioTarifa->getCgProveedor()->nombreCgProveedor;
        $data .= ', Estado Tarifa: ' . $estado;
        $data .= ', Fecha creación tarifa: ' . $envioTarifa->creacionCgEnvioTarifas;
        $data .= ', Id de la regional: ' . implode(', ', $idRegionales);
        $data .= ', Nombre de la regional: ' . implode(', ', $nameRegional);

        return $data;
    }

    /* Listado de proveedores */
    public function actionIndexListProveedores()
    {
        $dataList = [];
        $proveedores = CgProveedores::find()
            ->where(['estadoCgProveedor' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->orderBy(['nombreCgProveedor' => SORT_ASC])
            ->all();

        foreach ($proveedores as $proveedor) {
            $dataList[] = array(
                "id" => intval($proveedor->idCgProveedor),
                "val" => $proveedor->nombreCgProveedor,
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /* Listado de Servicios */
    public function actionIndexListAllServicios()
    {
        $dataList = [];
        $servicioss = CgEnvioServicios::find()
            ->where(['estadoCgEnvioServicio' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->orderBy(['nombreCgEnvioServicio' => SORT_ASC])
            ->all();

        foreach ($servicioss as $servicio) {
            $dataList[] = array(
                "id" => intval($servicio->idCgEnvioServicio),
                "val" => $servicio->nombreCgEnvioServicio,
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Get services data by provider ID
     * @param mixed $request
     * @return mixed
     */
    public function actionIndexListServicios($request)
    {
        // Decrypt request
        $decrypted = HelperEncryptAes::decryptGET($request, true);

        if ($decrypted['status'] !== true) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt']
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $request = $decrypted['request'];

        $idProveedor = $request['id'] ?? null;
        $dataList = [];

        $servicios = CgEnvioServicios::find()
            ->joinWith(['cgProveedoresServicios']);

        if (!empty($idProveedor)) {
            $servicios = $servicios->where(['idCgProveedor' => $idProveedor]);
        }

        $servicios = $servicios->orderBy(['nombreCgEnvioServicio' => 'SORT_ASC'])->asArray()->all();

        foreach ($servicios as $service) {
            $dataList[] = array(
                "id" => intval($service['idCgEnvioServicio']),
                "val" => $service['nombreCgEnvioServicio'],
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Recupera la tarifa de envío (shipping rate) basada en los criterios suministrados.
     *
     * Esta acción primero **desencripta** los datos de la solicitud entrante. Si la desencriptación
     * falla, retorna una respuesta de error. En caso contrario, utiliza el ID regional,
     * el ID del proveedor, el ID del servicio de envío, el destino y el peso del paquete
     * para consultar el modelo 'CgEnvioTarifa' y encontrar la tarifa correspondiente.
     *
     * La búsqueda de la tarifa se realiza filtrando por proveedor, servicio y destino,
     * y asegurando que el 'pesoEnvio' esté **dentro del rango** definido por 'minimoGramos'
     * y 'maximoGramos' (pesoEnvio >= minimoGramos Y pesoEnvio < maximoGramos).
     *
     * @param \yii\web\Request $request El objeto de solicitud, que se espera contenga datos cifrados.
     * @return array Una cadena JSON cifrada que contiene la respuesta, que incluye
     * los detalles de la tarifa de envío encontrada (o null si no se encuentra)
     * o un mensaje de error. La estructura de la respuesta es:
     * `{'message': string, 'data': array|string|null, 'status': int}`.
     *
     * @throws \Exception Si ocurre un error inesperado durante el procesamiento
     * (por ejemplo, errores en las clases Helper o del framework Yii).
     */
    public function actionGetTarifaEnvio($request)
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

        $idCgRegional = $request['idCgRegional'] ?? null;
        $idCgProveedores = $request['idCgProveedores'] ?? null;
        $idCgEnvioServicio = $request['idCgEnvioServicio'];
        $cobertura = strtoupper(trim($request['cobertura']));
        $pesoEnvio = intval($request['pesoEnvio']);

        $cgEnvioTarifa = self::getTarifaEnvio($idCgRegional, $idCgProveedores, $idCgEnvioServicio, $cobertura, $pesoEnvio);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => ArrayHelper::toArray($cgEnvioTarifa),
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public static function getTarifaEnvio($idCgRegional, $idCgProveedores, $idCgEnvioServicio, $cobertura, $pesoEnvio): cgEnvioTarifa|null
    {

        //error_log(strtoupper(trim($cobertura)));
        $CgCobertura = CgCobertura::findOne(['nombreCgCobertura' => strtoupper(trim($cobertura))]);
        $idCgCobertura = CgCobertura::findOne(['idCgCobertura' => $cobertura]);

        if(isset($CgCobertura)){
            $CgCobertura = $CgCobertura->idCgCobertura;
        }
        elseif(isset($idCgCobertura)){
            $CgCobertura = $idCgCobertura->idCgCobertura;
        }
        else{
            $CgCobertura = 1;
        }

        $queryCgEnvioTarifa = cgEnvioTarifa::find()
            ->where([
                'idCgEnvioServicios' => $idCgEnvioServicio,
                'cobertura' => $CgCobertura,
            ])
            ->andWhere(['<=', 'minimoGramos', $pesoEnvio])
            ->andWhere(['>=', 'maximoGramos', $pesoEnvio])
            ->orderBy(['maximoGramos' => SORT_DESC]);

        if ($idCgProveedores) {
            $queryCgEnvioTarifa->andWhere(['idCgProveedor' => $idCgProveedores]);
        }

        //error_log($queryCgEnvioTarifa->createCommand()->getRawSql());
        return $queryCgEnvioTarifa->one();
    }


    public function actionGetCoberturas($request)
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

        $idCgEnvioServicio = $request['idCgEnvioServicio'];

        $cgCoberturas = CgCobertura::findAll(['idCgEnvioServcio' => $idCgEnvioServicio, 'estadoCgCobertura' => 10]);
        
        $dataCoberturas = [];
        foreach($cgCoberturas as $cobertura){
            $dataCoberturas = [
                'id' => $cobertura->idCgCobertura,
                'val' => $cobertura->nombreCgCobertura
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataCoberturas,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
}
