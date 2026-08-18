<?php

/**
 * Controlador para la gestión de Cronjobs
 *
 * @category     Gestion Documental
 * @package      Orfeo NG
 * @subpackage   XXXX
 * @author       Skina Technologies SAS
 */

namespace api\modules\version1\controllers\configuracionApp;

use Yii;
use yii\web\Controller;
use yii\filters\VerbFilter;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\auth\CompositeAuth;
use api\components\HelperDynamicForms;
use api\models\Cronjob;
use api\components\HelperEncryptAes;
use api\components\HelperValidatePermits;
use api\components\HelperLog;
use api\models\CgEstados;

class CronjobController extends Controller
{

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
                'only' => [
                    'create',
                    'index',
                    'update',
                    'view',
                    'index-one',
                    'change-status',
                    'delete'
                ],
            ],

            'corsFilter' => [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => [
                        'GET',
                        'POST',
                        'PUT',
                        'OPTIONS'
                    ],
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
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET', 'OPTIONS'],
                    'index-one' => ['GET', 'OPTIONS'],
                    'view' => ['GET', 'OPTIONS'],
                    'create' => ['POST', 'OPTIONS'],
                    'update' => ['PUT', 'OPTIONS'],
                    'change-status' => ['PUT', 'OPTIONS'],
                    'delete' => ['POST', 'OPTIONS'],
                    'run' => ['POST', 'OPTIONS'],
                ],
            ],
        ];
    }

    /**
     * Listado de cronjobs
     */
    public function actionIndex($request)
    {

        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {

            $limitRecords = Yii::$app->params['limitRecords'];

            if (!empty($request)) {

                /** Inicio desencriptación GET **/
                $decrypted = HelperEncryptAes::decryptGET($request, true);

                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
                } else {
                    $request = '';
                }
                /** Fin desencriptación GET **/
            }

            /**
             * Construcción de filtros
             */
            $dataWhere = [];

            if (isset($request['filterOperation']) && is_array($request)) {

                foreach ($request['filterOperation'] as $field) {

                    foreach ($field as $key => $info) {

                        if (isset($info) && $info !== null && trim($info) != '') {

                            $dataWhere[$key] = $info;
                        }
                    }
                }
            }

            /**
             * Query principal
             */
            $query = Cronjob::find();

            /**
             * Aplicación de filtros
             */
            foreach ($dataWhere as $field => $value) {

                switch ($field) {

                    case 'activa':

                        $query->andWhere([
                            'activa' => intval($value)
                        ]);

                        break;

                    case 'nombre':

                        $query->andWhere([
                            'nombre' => $value
                        ]);

                        break;

                    case 'clase':

                        $query->andWhere([
                            'clase' => $value
                        ]);

                        break;

                    case 'metodo':

                        $query->andWhere([
                            'metodo' => $value
                        ]);

                        break;

                    case 'modo_ejecucion':

                        $query->andWhere([
                            'modo_ejecucion' => $value
                        ]);

                        break;
                }
            }

            /**
             * Consulta final
             */
            $cronjobs = $query
                ->orderBy(['id' => SORT_DESC])
                ->limit($limitRecords)
                ->asArray()
                ->all();

            /**
             * Ajuste visual de estados
             */
            foreach ($cronjobs as &$cronjob) {

                $cronjob['status'] = $cronjob['activa'];

                $cronjob['statusText'] = $cronjob['activa'] == 1
                    ? 'Activo'
                    : 'Inactivo';
            }

            /**
             * Formulario dinámico
             */
            $formType = HelperDynamicForms::setListadoBD('indexCronjob');

            Yii::$app->response->statusCode = 200;

            $response = [
                'message' => 'Ok',
                'data' => $cronjobs,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($cronjobs) === $limitRecords)
                    ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords])
                    : false,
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
     * Ver detalle cronjob
     */
    public function actionView($request, $flag = null)
    {

        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {

            /** Inicio desencriptación GET **/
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
            /** Fin desencriptación GET **/

            if (empty($request['id'])) {
                Yii::$app->response->statusCode = 200;

                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [
                        'error' => [Yii::t('app', 'errorValidacion')]
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            $id = $request['id'];

            $model = Cronjob::findOne(['id' => $id]);

            if (empty($model)) {

                Yii::$app->response->statusCode = 200;

                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [
                        'error' => [Yii::t('app', 'registroNoExiste')]
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            Yii::$app->response->statusCode = 200;

            $response = [
                'message' => 'Ok',
                'data' => $flag ? $model->toArray() : $this->transformCronjobToViewFormat($model),
                'status' => 200,
            ];

            return HelperEncryptAes::encrypt($response, true);
        } else {

            Yii::$app->response->statusCode = 200;

            $response = [
                'message' => Yii::t('app', 'accessDenied')[0],
                'data' => ['ruta' => Yii::$app->controller->route, 'roles' => Yii::$app->user->identity->rol->rolesTiposOperaciones],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];

            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Transformar modelo Cronjob a estructura de vista
     * @param Cronjob $cronjob
     * @return array
     */
    private function transformCronjobToViewFormat($cronjob)
    {
        return [
            ['alias' => 'ID', 'value' => $cronjob->id, 'color' => ''],
            ['alias' => 'Nombre', 'value' => $cronjob->nombre, 'color' => ''],
            ['alias' => 'Clase', 'value' => $cronjob->clase, 'color' => ''],
            ['alias' => 'Método', 'value' => $cronjob->metodo, 'color' => ''],
            ['alias' => 'Modo ejecución', 'value' => $cronjob->modo_ejecucion, 'color' => ''],
            ['alias' => 'Estado', 'value' => ($cronjob->activa == 1 ? 'Activo' : 'Inactivo'), 'color' => ''],
            ['alias' => 'Minuto', 'value' => $cronjob->min, 'color' => ''],
            ['alias' => 'Hora', 'value' => $cronjob->hora, 'color' => ''],
            ['alias' => 'Día', 'value' => $cronjob->dia, 'color' => ''],
            ['alias' => 'Mes', 'value' => $cronjob->mes, 'color' => ''],
            ['alias' => 'Días semana', 'value' => $cronjob->diasem, 'color' => ''],

            [
                'alias' => 'Última ejecución',
                'value' => $cronjob->ultima_ejecucion,
                'color' => ''
            ],

            [
                'alias' => 'Resultado última ejecución',
                'value' => $cronjob->ultima_ejecucion_resultado
                    ? ucfirst($cronjob->ultima_ejecucion_resultado)
                    : 'Sin ejecutar',
                'color' => $cronjob->ultima_ejecucion_resultado == 'exitosa'
                    ? 'success'
                    : ($cronjob->ultima_ejecucion_resultado == 'fallida'
                        ? 'danger'
                        : '')
            ],

            [
                'alias' => 'Detalle última ejecución',
                'value' => $cronjob->ultima_ejecucion_detalle ?: 'Sin detalles',
                'color' => ''
            ],

            ['alias' => 'Creado', 'value' => $cronjob->created_at, 'color' => ''],
            ['alias' => 'Actualizado', 'value' => $cronjob->updated_at, 'color' => ''],
        ];
    }

    /**
     * Alias index-one
     */
    public function actionIndexOne($request)
    {
        $flag = true;
        return $this->actionView($request, $flag);
    }

    /**
     * Crear cronjob
     */
    public function actionCreate()
    {
        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {

                /** Inicio desencriptación POST **/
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
                /** Fin desencriptación POST **/

                $transaction = Yii::$app->db->beginTransaction();

                try {

                    /**
                     * Limpiar campos que no pertenecen al modelo
                     */
                    unset($request['listDiasemFilter']);

                    if (isset($request['id'])) {
                        unset($request['id']);
                    }

                    /**
                     * Convertir array de diasem a string
                     * Ej: [1,2,3] => "1,2,3"
                     */
                    if (
                        isset($request['diasem']) &&
                        is_array($request['diasem'])
                    ) {

                        $request['diasem'] = implode(',', $request['diasem']);
                    }

                    $model = new Cronjob();

                    $model->attributes = $request;

                    /**
                     * Estado por defecto
                     */
                    $model->activa = isset($request['activa'])
                        ? (int)$request['activa']
                        : 1;

                    if ($model->save()) {

                        $data = json_encode($model->attributes);

                        HelperLog::logAdd(
                            true,
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->username,
                            Yii::$app->controller->route,
                            Yii::$app->params['eventosLogText']['crear'] . ", en la tabla Cronjob",
                            '',
                            $data,
                            []
                        );

                        $transaction->commit();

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
                            'data' => $model->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];

                        return HelperEncryptAes::encrypt($response, true);
                    }
                } catch (\Exception $e) {

                    $transaction->rollBack();

                    Yii::$app->response->statusCode = 200;

                    $response = [
                        'message' => Yii::t('app', 'errorException'),
                        'data' => [
                            'error' => [$e->getMessage()]
                        ],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }
            } else {

                Yii::$app->response->statusCode = 200;

                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [
                        'error' => [Yii::t('app', 'emptyJsonSend')]
                    ],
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

    public function actionUpdate()
    {
        if (
            HelperValidatePermits::validateUserPermits(
                Yii::$app->controller->route,
                Yii::$app->user->identity->rol->rolesTiposOperaciones
            )
        ) {

            $jsonSend = Yii::$app->request->getBodyParam('jsonSend');

            if (!empty($jsonSend)) {

                /*** Inicio desencriptación POST, PUT ***/
                $decrypted = HelperEncryptAes::decrypt($jsonSend, true);

                if ($decrypted['status'] == true) {

                    $request = is_array($decrypted['request'])
                        ? $decrypted['request']
                        : [];
                } else {

                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];

                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }
                /*** Fin desencriptación POST, PUT ***/

                /**
                 * Validar ID
                 */
                if (empty($request['id'])) {

                    Yii::$app->response->statusCode = 200;

                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => [
                            'error' => [Yii::t('app', 'errorValidacion')]
                        ],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }

                $id = (int) $request['id'];

                /**
                 * Buscar modelo
                 */
                $model = Cronjob::findOne(['id' => $id]);

                if (empty($model)) {

                    Yii::$app->response->statusCode = 200;

                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => [
                            'error' => [Yii::t('app', 'registroNoExiste')]
                        ],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }

                $transaction = Yii::$app->db->beginTransaction();

                try {

                    /**
                     * Guardar data anterior para auditoría
                     */
                    $dataOld = json_encode($model->attributes);

                    /**
                     * Asignación segura de atributos
                     */
                    $model->nombre = $request['nombre'] ?? $model->nombre;
                    $model->clase = $request['clase'] ?? $model->clase;
                    $model->metodo = $request['metodo'] ?? $model->metodo;
                    $model->modo_ejecucion = $request['modo_ejecucion'] ?? $model->modo_ejecucion;
                    $model->min = $request['min'] ?? $model->min;
                    $model->hora = $request['hora'] ?? $model->hora;
                    $model->dia = $request['dia'] ?? $model->dia;
                    $model->mes = $request['mes'] ?? $model->mes;
                    $model->diasem = $request['diasem'] ?? $model->diasem;

                    if (isset($request['activa'])) {
                        $model->activa = (int) $request['activa'];
                    }

                    /**
                     * Validar y guardar
                     */
                    if ($model->save()) {

                        /**
                         * Data nueva para auditoría
                         */
                        $dataNew = json_encode($model->attributes);

                        /*** Log Auditoría ***/
                        HelperLog::logAdd(
                            true,
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->username,
                            Yii::$app->controller->route,
                            Yii::$app->params['eventosLogText']['Edit'] . ', tabla Cronjob',
                            $dataOld,
                            $dataNew,
                            []
                        );
                        /*** Fin Log Auditoría ***/

                        $transaction->commit();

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
                            'data' => $model->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];

                        return HelperEncryptAes::encrypt($response, true);
                    }
                } catch (\Throwable $e) {

                    $transaction->rollBack();

                    Yii::$app->response->statusCode = 500;

                    $response = [
                        'message' => Yii::t('app', 'errorException'),
                        'data' => [
                            'error' => [$e->getMessage()]
                        ],
                        'status' => Yii::$app->params['statusErrorException'],
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }
            } else {

                Yii::$app->response->statusCode = 200;

                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [
                        'error' => [Yii::t('app', 'emptyJsonSend')]
                    ],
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
     * Cambiar estado del cronjob (activa/inactiva)
     */
    public function actionChangeStatus()
    {
        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {

            $jsonSend = Yii::$app->request->getBodyParam('jsonSend');

            // Validar jsonSend
            if (empty($jsonSend)) {

                Yii::$app->response->statusCode = 200;

                $response = [
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            // Desencriptar
            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);

            if ($decrypted['status'] != true) {

                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];

                $response = [
                    'message' => Yii::t('app', 'errorDesencriptacion'),
                    'data' => Yii::t('app', 'errorDesencriptacion'),
                    'status' => Yii::$app->params['statusErrorEncrypt'],
                ];

                return HelperEncryptAes::encrypt($response, true);
            }

            $request = $decrypted['request'];

            $errors = [];
            $dataResponse = [];
            $saveDataValid = true;

            $transaction = Yii::$app->db->beginTransaction();

            try {

                foreach ($request as $value) {

                    $dataExplode = explode('|', $value);

                    $id = (int)$dataExplode[0];

                    $model = Cronjob::findOne(['id' => $id]);

                    if (empty($model)) {
                        continue;
                    }

                    // Datos anteriores para log
                    $dataOld = json_encode($model->attributes);

                    // Cambiar estado
                    $model->activa = $model->activa == 1 ? 0 : 1;

                    if ($model->save()) {

                        // Datos nuevos para log
                        $dataNew = json_encode($model->attributes);

                        /*** Log Auditoría ***/
                        HelperLog::logAdd(
                            true,
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->username,
                            Yii::$app->controller->route,
                            Yii::$app->params['eventosLogText']['ChangeStatus']
                                . ($model->activa == 1 ? 'Activo' : 'Inactivo')
                                . ', Cronjob ID: ' . $model->id,
                            $dataOld,
                            $dataNew,
                            []
                        );
                        /*** Fin Log ***/

                        // Respuesta para initial-list
                        $dataResponse[] = [
                            'id' => $model->id,
                            'status' => $model->activa,
                            'statusText' => $model->activa == 1 ? 'Activo' : 'Inactivo',
                            'idInitialList' => $dataExplode[1] * 1,
                        ];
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
            } catch (\Exception $e) {

                $transaction->rollBack();

                Yii::$app->response->statusCode = 500;

                $response = [
                    'message' => $e->getMessage(),
                    'data' => [],
                    'status' => 500,
                ];

                return HelperEncryptAes::encrypt($response, true);
            }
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
     * Eliminar cronjob
     */
    public function actionDelete()
    {
        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {
            $jsonSend = Yii::$app->request->getBodyParam('jsonSend');

            if (empty($jsonSend)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);

            if ($decrypted['status'] != true) {
                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                $response = [
                    'message' => Yii::t('app', 'errorDesencriptacion'),
                    'data' => Yii::t('app', 'errorDesencriptacion'),
                    'status' => Yii::$app->params['statusErrorEncrypt'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $request = $decrypted['request'];

            if (empty($request['id'])) {

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'errorValidacion')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $model = Cronjob::findOne(['id' => (int)$request['id']]);

            if (empty($model)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'registroNoExiste')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $transaction = Yii::$app->db->beginTransaction();

            try {
                $dataOld = json_encode($model->attributes);

                if (!$model->delete()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $model->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                $dataResponse[] = array(
                    'id' => (int)$request['id'],
                    'status' => 'deleted',
                    'statusText' => 'Eliminado',
                    'idInitialList' => 0
                );
                HelperLog::logAdd(
                    true,
                    Yii::$app->user->identity->id,
                    Yii::$app->user->identity->username,
                    Yii::$app->controller->route,
                    Yii::$app->params['eventosLogText']['Delete'] . ', Cronjob ID: ' . $request['id'],
                    $dataOld,
                    '',
                    []
                );

                $transaction->commit();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'successDelete'),
                    'data' => $dataResponse,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            } catch (\Throwable $e) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorException'),
                    'data' => ['error' => [$e->getMessage()]],
                    'status' => Yii::$app->params['statusErrorException'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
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
     * Ejecutar una tarea de cronjob manualmente
     */

    public function actionRun()
    {
        if (HelperValidatePermits::validateUserPermits(
            Yii::$app->controller->route,
            Yii::$app->user->identity->rol->rolesTiposOperaciones
        )) {
            $jsonSend = Yii::$app->request->post('jsonSend');

            if (empty($jsonSend)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data'    => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status'  => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);

            if ($decrypted['status'] != true) {
                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                $response = [
                    'message' => Yii::t('app', 'errorDesencriptacion'),
                    'data'    => Yii::t('app', 'errorDesencriptacion'),
                    'status'  => Yii::$app->params['statusErrorEncrypt'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $request = $decrypted['request'];

            if (empty($request['id'])) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data'    => ['error' => ['El ID de la tarea es requerido']],
                    'status'  => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $model = Cronjob::findOne(['id' => (int)$request['id'], 'activa' => 1]);

            if (empty($model)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Tarea no encontrada o inactiva.',
                    'data'    => [],
                    'status'  => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $fechaEjecucion = date('Y-m-d H:i:s');
            $ejecutadoPor   = Yii::$app->user->identity->username;
            $clase          = "\\api\\components\\cron\\" . $model->clase;
            $metodo         = $model->metodo;

            // ── Verificar que el archivo de la clase existe ──
            $archivoClase = Yii::getAlias('@api') . '/components/cron/' . $model->clase . '.php';

            if (!file_exists($archivoClase)) {
                $detalle = 'Archivo no encontrado: api/components/cron/' . $model->clase . '.php';

                Yii::$app->db->createCommand()->update('cronjob', [
                    'ultima_ejecucion'           => $fechaEjecucion,
                    'ultima_ejecucion_resultado' => 'fallida',
                    'ultima_ejecucion_detalle'   => $detalle,
                ], ['id' => $model->id])->execute();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'La clase "' . $model->clase . '" no existe. Debes crear el archivo en api/components/cron/',
                    'data'    => [
                        'output'    => $detalle,
                        'resultado' => 'fallida',
                        'fecha'     => $fechaEjecucion,
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            require_once $archivoClase;

            // ── Verificar que la clase está definida ──
            if (!class_exists($clase)) {
                $detalle = 'Clase no definida en: api/components/cron/' . $model->clase . '.php';

                Yii::$app->db->createCommand()->update('cronjob', [
                    'ultima_ejecucion'           => $fechaEjecucion,
                    'ultima_ejecucion_resultado' => 'fallida',
                    'ultima_ejecucion_detalle'   => $detalle,
                ], ['id' => $model->id])->execute();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'El archivo existe pero la clase "' . $model->clase . '" no está definida dentro de él.',
                    'data'    => [
                        'output'    => $detalle,
                        'resultado' => 'fallida',
                        'fecha'     => $fechaEjecucion,
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $obj = new $clase();

            // ── Verificar que el método existe ──
            if (!method_exists($obj, $metodo)) {
                $detalle = 'Método "' . $metodo . '" no encontrado en clase ' . $model->clase;

                Yii::$app->db->createCommand()->update('cronjob', [
                    'ultima_ejecucion'           => $fechaEjecucion,
                    'ultima_ejecucion_resultado' => 'fallida',
                    'ultima_ejecucion_detalle'   => $detalle,
                ], ['id' => $model->id])->execute();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'El método "' . $metodo . '" no existe en la clase "' . $model->clase . '".',
                    'data'    => [
                        'output'    => $detalle,
                        'resultado' => 'fallida',
                        'fecha'     => $fechaEjecucion,
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            try {

                // ── Ejecutar la tarea ──
                ob_start();
                $obj->$metodo();
                $output = ob_get_clean();

                // Detectar errores en el output
                $hayError  = preg_match('/error|exception|failed|fallo|falló/i', $output);
                $resultado = $hayError ? 'fallida' : 'exitosa';

                // Actualizar BD
                Yii::$app->db->createCommand()->update('cronjob', [
                    'ultima_ejecucion'           => $fechaEjecucion,
                    'ultima_ejecucion_resultado' => $resultado,
                    'ultima_ejecucion_detalle'   => mb_substr($output, 0, 5000),
                ], ['id' => $model->id])->execute();

                // Bitácora
                HelperLog::logAdd(
                    true,
                    Yii::$app->user->identity->id,
                    $ejecutadoPor,
                    Yii::$app->controller->route,
                    '[CRON ' . strtoupper($resultado) . '] Tarea: "' . $model->nombre . '" | Ejecutado por: ' . $ejecutadoPor . ' | Fecha: ' . $fechaEjecucion,
                    '',
                    $output,
                    []
                );

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $hayError ? 'La tarea tuvo errores durante la ejecución' : 'Tarea ejecutada correctamente',
                    'data'    => [
                        'output'    => $output ?: 'La tarea finalizó sin mensajes de salida.',
                        'resultado' => $resultado,
                        'fecha'     => $fechaEjecucion,
                    ],
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            } catch (\Throwable $e) {

                $errorMsg = $e->getMessage() . "\n" . $e->getTraceAsString();

                // Actualizar BD
                Yii::$app->db->createCommand()->update('cronjob', [
                    'ultima_ejecucion'           => $fechaEjecucion,
                    'ultima_ejecucion_resultado' => 'fallida',
                    'ultima_ejecucion_detalle'   => mb_substr($errorMsg, 0, 5000),
                ], ['id' => $model->id])->execute();

                // Bitácora
                HelperLog::logAdd(
                    true,
                    Yii::$app->user->identity->id,
                    $ejecutadoPor,
                    Yii::$app->controller->route,
                    '[CRON FALLIDO] Tarea: "' . $model->nombre . '" | Ejecutado por: ' . $ejecutadoPor . ' | Fecha: ' . $fechaEjecucion,
                    '',
                    $errorMsg,
                    []
                );

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Error al ejecutar la tarea',
                    'data'    => [
                        'output'    => $e->getMessage(),
                        'resultado' => 'fallida',
                        'fecha'     => $fechaEjecucion,
                    ],
                    'status' => Yii::$app->params['statusErrorException'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[0],
                'data'    => [],
                'status'  => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }
}
