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

namespace api\modules\version1\controllers\radicacion;


use api\components\HelperGenerateExcel;
use api\components\HelperLoads;
use api\components\HelperPlanillasCorrespondencia;
use api\models\CgCobertura;
use api\models\PlanillaDocumentos;
use api\models\PlanillaRadiEnvios;
use api\models\PlanillasCorrespondencia;
use api\models\RadiEnviosDevolucion;
use api\models\CgMotivosDevolucion;
use api\models\UserDetalles;
use api\models\CgGeneral;
use api\models\CgEnvioServicios;

use kartik\mpdf\Pdf;
use Yii;

use yii\web\Controller;
use yii\helpers\FileHelper;

use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;

use api\components\HelperLanguageSelector;
use api\components\HelperEncryptAes;
use api\components\HelperLog;
use api\components\HelperValidatePermits;
use api\components\HelperDynamicForms;

use api\models\RadiRadicados;
use api\models\CgTransaccionesRadicados;
use api\models\RadiEnvios;

use api\models\CgEstados;

use api\modules\version1\controllers\pdf\PdfController;

use api\components\HelperQueryDb;

/**
 * Controlador con acciones relacionadas a planillas de envío.
 */
class PlanillasCorrespondenciaController extends Controller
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
                'only' => ['create', 'index', 'update'],
            ],
            'corsFilter' => [
                'class' => \yii\filters\Cors::className(),
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'authenticator' => [
                'class' => CompositeAuth::className(),
                'authMethods' => [
                    HttpBasicAuth::className(),
                    HttpBearerAuth::className(),
                    QueryParamAuth::className(),
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::className(),
                'actions' => [
                    'index' => ['GET'],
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
     * Lists all PlanillasCorrespondencia models.
     * @return mixed
     */
    public function actionIndex($request)
    {
        /** Validar permisos del módulo */
        if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        /** Validar permisos del módulo */

        if (!empty($request)) {
            //*** Inicio desencriptación POST ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación POST ***//
        }

        //Lista de usuarios
        $dataList = [];
        $dataBase64Params = "";
        $limitRecords = Yii::$app->params['limitRecords'];

        //Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request)) {
            foreach ($request['filterOperation'] as $field) {
                foreach ($field as $key => $info) {

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if (isset($info) && $info !== null && trim($info) !== '') {
                            $dataWhere[$key] = $info;
                        }
                    } else {
                        if (isset($info) && $info !== null && trim($info) != '') {
                            $dataWhere[$key] = $info;
                            //return $dataWhere;
                        }
                    }
                }
            }
        }

        $queryPlanillas = PlanillasCorrespondencia::find();

        // $queryPlanillas = HelperQueryDb::getQuery('innerJoin', $queryPlanillas, 'gdTrdTiposDocumentales', ['radiRadicados' => 'idTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        // $queryPlanillas = HelperQueryDb::getQuery('innerJoin', $queryPlanillas, 'radiResponsables', ['radiResponsables' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
        $queryPlanillas = HelperQueryDb::getQuery('innerJoin', $queryPlanillas, 'gdTrdDependencias', ['planillasCorrespondencia' => 'idDepeUserResponsable', 'gdTrdDependencias' => 'idGdTrdDependencia']);
        // $queryPlanillas = HelperQueryDb::getQuery('innerJoin', $queryPlanillas, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
        // $queryPlanillas = HelperQueryDb::getQuery('leftJoin', $queryPlanillas, 'radiEnvios', ['radiRadicados' => 'idRadiRadicado', 'radiEnvios' => 'idRadiRadicado']);

        // $modelDependencia = GdTrdDependencias::findOne(["idGdTrdDependencia" => Yii::$app->user->identity->idGdTrdDependencia]);

        // if (strpos($modelDependencia->nombreGdTrdDependencia, "SECCIONAL") === false) {
        //     //FILTRO POR REGIONAL
        //     $queryPlanillas->Where(['IN', 'gdTrdDependencias.idCgRegional', $modelDependencia->idCgRegional]);
        // } else {
        //     // FILTRO POR SECCIONAL
        //     $queryPlanillas->Where(['IN', 'gdTrdDependencias.idGdTrdDependencia', $modelDependencia->idGdTrdDependencia]);
        // }

        //Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idRadiPersona':
                    $queryPlanillas->andWhere(['IN', 'radiRemitentes.' . $field, $value]);
                    break;
                case 'idGdTrdTipoDocumental':
                    $queryPlanillas->andWhere(['IN', 'gdTrdTiposDocumentales.' . $field, $value]);
                    break;
                case 'idCgProveedores':
                    $queryPlanillas->andWhere(['IN', 'radiEnvios.' . $field, $value]);
                    break;
                case 'idCgEnvioServicio':
                    $queryPlanillas->andWhere(['IN', 'radiEnvios.' . $field, $value]);
                    break;
                case 'idCgMotivoDevolucion':
                    //$relacionRadicados->innerJoin('radiEnviosDevolucion', '`radiEnviosDevolucion`.`idRadiEnvio` = `radiEnvios`.`idRadiEnvio`');
                    $queryPlanillas = HelperQueryDb::getQuery('innerJoin', $queryPlanillas, 'radiEnviosDevolucion', ['radiEnvios' => 'idRadiEnvio', 'radiEnviosDevolucion' => 'idRadiEnvio']);
                    $queryPlanillas = $queryPlanillas->andWhere(['IN', 'radiEnviosDevolucion.' . $field, $value]);
                    break;
                case 'idGdTrdDependencia':
                    $relacionRadicados->andWhere(['IN', 'planillasCorrespondencia.idDepeUserResponsable', $value]);
                    break;
                case 'fechaInicial':
                    $queryPlanillas->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                    break;
                case 'fechaFinal':
                    $queryPlanillas->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                    break;

                case 'idCgMedioRecepcion':
                case 'idCgTipoRadicado':
                    $queryPlanillas->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                    break;
                case 'estadoRadiEnvio':
                    if ($value == CgEstados::getCodigoEstado('statusTodoText', 'ListoEnvio')) {

                        $queryPlanillas->andWhere(['radiRadicados.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'ListoEnvio')])
                            ->andWhere(['NOT IN', 'radiRadicados.idRadiRadicado', $arrayRadiEnvios]);

                    } else {
                        $queryPlanillas->andWhere(['IN', 'radiEnvios.' . $field, $value]);
                    }
                    break;
                default:
                    $queryPlanillas->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                    break;
            }

        }
        // $queryPlanillas->andWhere(['radiRadicados.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'ListoEnvio')]);
        $queryPlanillas->orderBy(['planillasCorrespondencia.idPlanillasCorrespondencia' => SORT_ASC]);

        //Limite de la consulta
        $queryPlanillas->limit($limitRecords);
        $modelRelation = $queryPlanillas->all();

        // /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
        // $modelRelation = array_reverse($modelRelation);

        foreach ($modelRelation as $infoRelation) {

            $dataBase64Params = array(
                str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation->idPlanillasCorrespondencia)),
                str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation->numeroPlanillasCorrespondencia)),
            );

            $dataList[] = [
                'data' => $dataBase64Params,
                'id' => $infoRelation->idPlanillasCorrespondencia,
                // 'TipoRadicado' => $infoRelation->cgTipoRadicado->nombreCgTipoRadicado,
                'numeroPlanillasCorrespondencia' => $infoRelation->numeroPlanillasCorrespondencia,
                'creacionPlanillasCorrespondencia' => $infoRelation->creacionPlanillasCorrespondencia,
                // 'direccionShipping' => $direccionRemitente,
                // 'nombreCliente' => $nombreRemitente,
                // 'destinoShipping' => $ciudadRemitente,
                // 'fechaVencimientoRadiRadicados' => $infoRelation->fechaVencimientoRadiRadicados,
                // 'prioridadRadicados' => Yii::t('app', 'statusPrioridadText')[$infoRelation->PrioridadRadiRadicados],
                'statusText' => Yii::t('app', 'statusTodoNumber')[$infoRelation->estadoPlanillasCorrespondencia],
                'status' => $infoRelation->estadoPlanillasCorrespondencia,
                'rowSelect' => false,
                'idInitialList' => 0,
            ];
        }

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexPlanillaCorrespondencia');

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionView($request)
    {
        // /** Validar permisos del módulo */
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }
        // /** Validar permisos del módulo */

        if (!empty($request)) {
            //*** Inicio desencriptación POST ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación POST ***//
        }

        $id = $request['id'];
        $dataList = [];

        # Model de la bodega
        $model = PlanillasCorrespondencia::findOne(['idPlanillasCorrespondencia' => $id]);

        $planillaDocumentos = PlanillaDocumentos::find()->where(['idPlanillaExterna' => $id])->one();

        $planillaRadicados = PlanillaRadiEnvios::find()->where(['idPlanillaExterna' => $id])->one();

        if (isset($planillaDocumentos->idCgEnvioServicio)) {
            $nombreServicio = $planillaDocumentos->cgEnvioServicio->nombreCgEnvioServicio;

            if (isset($planillaDocumentos->cgProveedores)) {
                $nombreProveedor = $planillaDocumentos->cgProveedores->nombreCgProveedor;
            } else {
                $nombreProveedor = '';
            }
        } elseif (isset($planillaRadicados->radiEnvio->idCgEnvioServicio)) {
            $nombreServicio = $planillaRadicados->radiEnvio->idCgEnvioServicio0->nombreCgEnvioServicio;
            $nombreProveedor = $planillaRadicados->radiEnvio->idCgProveedores0->nombreCgProveedor;
        } else {
            $nombreServicio = '';
            $nombreProveedor = '';
        }

        //Retorna toda la información del espacio fisico
        $dataList = [
            ['alias' => 'Número de planilla', 'value' => $model->numeroPlanillasCorrespondencia],
            ['alias' => 'Fecha de creación', 'value' => $model->creacionPlanillasCorrespondencia],
            ['alias' => 'Estado', 'value' => Yii::t('app', 'statusTodoNumber')[$model->estadoPlanillasCorrespondencia]],
            ['alias' => 'Usuario creador', 'value' => $model->userCreador->userDetalles->getFullName()],
            ['alias' => 'Dependencia creador', 'value' => $model->depeUserCreador->nombreGdTrdDependencia],
            ['alias' => 'Usuario responsable', 'value' => $model->userResponsable?->userDetalles?->getFullName()],
            ['alias' => 'Dependencia responsable', 'value' => $model->depeUserResponsable->nombreGdTrdDependencia],
            ['alias' => 'Proveedor de Envio', 'value' => $nombreProveedor],
            ['alias' => 'Servicio de Envio', 'value' => $nombreServicio],
        ];

        /*** Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['View'] . 'id: ' . $model->idPlanillasCorrespondencia, //texto para almacenar en el evento
            [], //DataOld
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Transaccion Generar planilla
     * Inicia el proceso de generación de planilla de envío.
     * Genera la planilla interna, incluyendo los radicados seleccionados, y los documentos adicionales.
     */
    public function actionCreate()
    {
        if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            self::FunctionLogUsers();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $arrayNotificacions = [];

        $formValue = $request['formValue'];

        if (!empty($formValue['espera'])) {
            $estado = CgEstados::getCodigoEstado('statusTodoText', 'Espera');
        } else {
            $estado = CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir');
        }

        $transaction = Yii::$app->db->beginTransaction(); //Inicio de la transacción

        $modelPlanilla = new PlanillasCorrespondencia;
        $modelPlanilla->numeroPlanillasCorrespondencia = HelperPlanillasCorrespondencia::generarConsecutivo("INT")['consecutivo'];
        $modelPlanilla->estadoPlanillasCorrespondencia = $estado;
        $modelPlanilla->userIdCreador = Yii::$app->user->identity->id;
        $modelPlanilla->userIdResponsable = $formValue['idUser'] == 'todos' ? null : $formValue['idUser'];
        $modelPlanilla->idDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;
        $modelPlanilla->idDepeUserResponsable = $formValue['idDependencia'];

        if (!$modelPlanilla->save()) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => $modelPlanilla->getErrors(),
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        foreach ($request['eventSelectData'] as $key => $data) {
            $idRadiRadicado = $data['id'];
            $result = HelperPlanillasCorrespondencia::agregarRadicado($modelPlanilla, $idRadiRadicado, $estado, $formValue['filings'][$key][0]);

            if (!$result['status']) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $result['message'],
                    'data' => $result['errors'],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                'id' => $idRadiRadicado,
                'idInitialList' => $data['idInitialList'] ?? null,
                'status' => $estado,
                'statusText' => Yii::t('app', 'statusTodoNumber')[$estado],
            );

            $arrayNotificacions['success'][] = [
                'numeroRadiRadicado' => $result['radicado']->numeroRadiRadicado,
            ];
        }

        if (!empty($formValue['documents'])) {
            foreach ($formValue['documents'] as $document) {
                $modelDocument = new PlanillaDocumentos;
                $modelDocument->idPlanillaInterna = $modelPlanilla->idPlanillasCorrespondencia;
                $modelDocument->estadoPlanillaDocumentos = $estado;
                $modelDocument->attributes = $document[0];

                if (!$modelDocument->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelDocument->getErrors(),
                        'dataUpdate' => [],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
            }
        }

        HelperPlanillasCorrespondencia::log("create", $modelPlanilla);

        $transaction->commit();

        /** Iteracion de mensajes de notificación para la agrupación de los mismos */
        $message = Yii::t('app', 'successUpdate');
        foreach ($arrayNotificacions as $key => $value) {
            if ($key == 'success') {
                if (count($value) > 1) {
                    $numerosRadicados = [];
                    foreach ($value as $row) {
                        $numerosRadicados[] = $row['numeroRadiRadicado'];
                    }
                    $message = Yii::t('app', 'generateShippingFormSuccessGroup', [
                        'numRadi' => implode(', ', $numerosRadicados)
                    ]);
                } else {
                    $message = Yii::t('app', 'generateShippingFormSuccess', [
                        'numRadi' => $value[0]['numeroRadiRadicado']
                    ]);
                }
            }
        }
        /** Fin Iteracion de mensajes de notificación para la agrupación de los mismos */

        $response = [
            'message' => $message,
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Esta función muestra la información de las transacciones que se pueden hacer por planilla.
     */
    public function actionTransaccionesPlanilla()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');

        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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
        //*** Fin desencriptación POST ***/

        $estadoEspera = CgEstados::getCodigoEstado('statusTodoText', 'Espera');
        $estadoPendiente = CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir');
        $estadoRevision = CgEstados::getCodigoEstado('statusTodoText', 'EnRevision');
        $estadoExterna = CgEstados::getCodigoEstado('statusTodoText', 'PlanillaExterna');

        $transacciones = [
            'planillaInterna' => ['title' => 'Descargar planilla interna', 'icon' => 'get_app'],
            'planillaExternaPDF' => ['title' => 'Descargar planilla externa en PDF', 'icon' => 'get_app'],
            'planillaExternaExcel' => ['title' => 'Descargar planilla SIPOST', 'icon' => 'get_app'],
            // 'recibido' => ['title' => 'Recibido', 'icon' => 'done_outline'],
            'procesar' => ['title' => 'Procesar', 'icon' => 'ads_click'],
            'addDocument' => ['title' => 'Agregar correspondencia', 'icon' => 'description'],
            'addFiling' => ['title' => 'Agregar radicado', 'icon' => 'assignment'],
        ];

        foreach ($request['dataIdPlanillas'] as $key => $idPlanilla) {

            $planillaModel = PlanillasCorrespondencia::find()->where(['idPlanillasCorrespondencia' => $idPlanilla])->one();

            switch ($planillaModel->estadoPlanillasCorrespondencia) {
                case $estadoEspera:
                    $transacciones = array_intersect_key($transacciones, array_flip(['procesar', 'addDocument', 'addFiling']));
                    break;
                case $estadoPendiente:
                    $transacciones = array_intersect_key($transacciones, array_flip(['recibido']));
                    break;
                case $estadoRevision:
                    unset($transacciones['recibido'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['procesar'], $transacciones['addDocument'], $transacciones['addFiling']);
                    break;
                case $estadoExterna:
                    unset($transacciones['recibido'], $transacciones['planillaInterna'], $transacciones['procesar'], $transacciones['addDocument'], $transacciones['addFiling']);
                    break;
                default:
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }
        }

        // si estan seleccionados mas de 2 unset(view)
        if (count($request['dataIdPlanillas']) > 1) {
            unset($transacciones['planillaInterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['addDocument'], $transacciones['addFiling']);
        }

        foreach ($transacciones as $key => $transaccion) {

            $transaccionMostrar[] = [
                'action' => $key,
                'title' => $transaccion['title'],
                'icon' => $transaccion['icon']
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'OK',
            'dataTransacciones' => $transaccionMostrar ?? [],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Esta función muestra la información de las transacciones que se pueden hacer por documento.
     */
    public function actionTransaccionesDocumentos()
    {

        $jsonSend = Yii::$app->request->post('jsonSend');

        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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
        //*** Fin desencriptación POST ***/

        $estadoEspera = CgEstados::getCodigoEstado('statusTodoText', 'Espera');
        $estadoPendiente = CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir');
        $estadoRevision = CgEstados::getCodigoEstado('statusTodoText', 'EnRevision');
        $estadoAprobado = CgEstados::getCodigoEstado('statusTodoText', 'Aprobado');
        $estadoDevuelto = CgEstados::getCodigoEstado('statusTodoText', 'Devuelto');
        $estadoExterna = CgEstados::getCodigoEstado('statusTodoText', 'PlanillaExterna');
        $estadoEnviado = CgEstados::getCodigoEstado('statusTodoText', 'Enviado');
        $estadoDevueltoExterno = CgEstados::getCodigoEstado('statusTodoText', 'DevueltoExterno');

        $transacciones = [
            'viewInterna' => ['title' => 'Ver planilla interna', 'icon' => 'remove_red_eye'],
            'viewExterna' => ['title' => 'Ver planilla externa', 'icon' => 'remove_red_eye'],
            'planillaInterna' => ['title' => 'Descargar planilla interna', 'icon' => 'account_balance_wallet'],
            'plantillaExterna' => ['title' => 'Generar planilla externa', 'icon' => 'add_box'],
            'planillaExternaPDF' => ['title' => 'Descargar planilla externa en PDF', 'icon' => 'get_app'],
            'planillaExternaExcel' => ['title' => 'Descargar planilla SIPOST', 'icon' => 'get_app'],
            'approve' => ['title' => 'Aprobar', 'icon' => 'thumb_up_alt'],
            'devolver' => ['title' => 'Devolver', 'icon' => 'do_not_step'],
            'deleteDocument' => ['title' => 'Eliminar', 'icon' => 'work_off'],
            'returnDelivery' => ['title' => 'Devuelto por Externo', 'icon' => 'work_off'],
            'planillaDevuelta' => ['title' => 'Descargar planilla Devueltos', 'icon' => 'list_alt'],
            'update' => ['title' => 'Modificar', 'icon' => 'edit'],
            'procesarDocument' => ['title' => 'Procesar', 'icon' => 'ads_click'],
            'recibido' => ['title' => 'Recibido', 'icon' => 'done_outline'],
            'addDocument' => ['title' => 'Agregar correspondencia', 'icon' => 'description'],
            'addFiling' => ['title' => 'Agregar radicado', 'icon' => 'assignment'],
        ];

        foreach ($request['dataDocumentos'] as $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $documentoModel = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $estado = $documentoModel->estadoPlanillaDocumentos;
                    break;

                case 'PlanillaRadiEnvios':
                    $planillaRadiEnvioQuery = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument]);

                    $modelPlanillaRadiEnvio = $planillaRadiEnvioQuery->one();
                    $estado = $modelPlanillaRadiEnvio->radiEnvio->estadoRadiEnvio;
                    break;

                default:
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            switch ($estado) {
                case $estadoEspera:
                    $transacciones = array_intersect_key($transacciones, array_flip(['viewInterna', 'deleteDocument', 'update', 'procesarDocument', 'addDocument', 'addFiling']));
                    break;
                case $estadoPendiente:
                    $transacciones = array_intersect_key($transacciones, array_flip(['viewInterna', 'recibido']));
                    break;
                case $estadoRevision:
                    unset($transacciones['viewExterna'], $transacciones['plantillaExterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['deleteDocument'], $transacciones['update'], $transacciones['procesarDocument'], $transacciones['returnDelivery'], $transacciones['planillaDevuelta'], $transacciones['addDocument'], $transacciones['addFiling'], $transacciones['recibido']);
                    break;
                case $estadoAprobado:
                    unset($transacciones['approve'], $transacciones['devolver'], $transacciones['viewExterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['deleteDocument'], $transacciones['update'], $transacciones['procesarDocument'], $transacciones['returnDelivery'], $transacciones['planillaDevuelta'], $transacciones['addDocument'], $transacciones['addFiling'], $transacciones['recibido']);
                    break;
                case $estadoDevuelto:
                    unset($transacciones['viewExterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['approve'], $transacciones['devolver'], $transacciones['plantillaExterna'], $transacciones['deleteDocument'], $transacciones['returnDelivery'], $transacciones['planillaDevuelta'], $transacciones['recibido']);
                    break;
                case $estadoExterna:
                    unset($transacciones['approve'], $transacciones['devolver'], $transacciones['plantillaExterna'], $transacciones['deleteDocument'], $transacciones['update'], $transacciones['procesarDocument'], $transacciones['planillaDevuelta'], $transacciones['recibido'], $transacciones['addDocument'], $transacciones['addFiling']);
                    break;
                case $estadoDevueltoExterno:
                    unset($transacciones['viewExterna'], $transacciones['plantillaExterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['recibido'], $transacciones['approve'], $transacciones['deleteDocument'], $transacciones['returnDelivery'], $transacciones['devolver'], $transacciones['planillaInterna'], $transacciones['addDocument'], $transacciones['addFiling']);
                    break;
                default:
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }
        }

        // si estan seleccionados mas de 2 unset(view)
        if (count($request['dataDocumentos']) > 1) {
            unset($transacciones['viewInterna'], $transacciones['viewExterna'], $transacciones['planillaInterna'], $transacciones['planillaExternaPDF'], $transacciones['planillaExternaExcel'], $transacciones['update'], $transacciones['addDocument'], $transacciones['addFiling']);
        }

        foreach ($transacciones as $key => $transaccion) {
            $transaccionMostrar[] = [
                'action' => $key,
                'title' => $transaccion['title'],
                'icon' => $transaccion['icon']
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'OK',
            'dataTransacciones' => $transaccionMostrar ?? [],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Transaccion de procesar la planilla para pasar a responsable
     */
    public function actionProcesar()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoPendiente = CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir');

        $idPlanillasSeleccionadas = [];

        foreach ($request['dataIdPlanillas'] as $key => $idPlanilla) {

            $transaction = Yii::$app->db->beginTransaction();

            $planillaModel = PlanillasCorrespondencia::find()->with('planillaRadiEnviosInterna.radiEnvio', 'planillaDocumentosInterna')
                ->where(['idPlanillasCorrespondencia' => $idPlanilla])->one();
            $idPlanillasSeleccionadas[] = $planillaModel['numeroPlanillasCorrespondencia'];

            $planillaModel->estadoPlanillasCorrespondencia = $estadoPendiente;

            if (!$planillaModel->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $planillaModel->getErrors(),
                    'dataUpdate' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            foreach ($planillaModel->planillaRadiEnviosInterna as $planillaRadiEnvio) {
                $radiEnvio = $planillaRadiEnvio->radiEnvio;
                $radiEnvio->estadoRadiEnvio = $estadoPendiente;

                if (!$radiEnvio->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $radiEnvio->getErrors(),
                        'dataUpdate' => [],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
            }

            foreach ($planillaModel->planillaDocumentosInterna as $planillaDocumento) {
                $planillaDocumento->estadoPlanillaDocumentos = $estadoPendiente;

                if (!$planillaDocumento->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $planillaDocumento->getErrors(),
                        'dataUpdate' => [],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
            }

            HelperPlanillasCorrespondencia::log("procesar", $planillaModel);

            $transaction->commit();

            $notificacion[] = [
                'message' => Yii::t('app', 'successProcessedShippingForm', [
                    'numPlanilla' => $planillaModel['numeroPlanillasCorrespondencia']
                ]),
                'type' => 'success'
            ];

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                'id' => $idPlanilla,
                'idInitialList' => $key + 1,
                'status' => $planillaModel->estadoPlanillasCorrespondencia,
                'statusText' => Yii::t('app', 'statusTodoNumber')[$planillaModel->estadoPlanillasCorrespondencia],
            );
        }

        $implodePlanillas = implode(', ', $idPlanillasSeleccionadas);

        $observacionFiling = Yii::$app->params['eventosLogText']['procesadoPlanilla'];

        if (count($idPlanillasSeleccionadas) > 1) {
            $observacionFiling = $observacionFiling . ' de las planillas ' . $implodePlanillas;
        } else {
            $observacionFiling = $observacionFiling . 'de la planlla ' . $implodePlanillas;
        }

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $response = [
            'message' => Yii::t('app', 'processedShippingFormSuccess'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Transaccion de aprobar la planilla
     */
    public function actionRecibido()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoEnRevision = CgEstados::getCodigoEstado('statusTodoText', 'EnRevision');

        $idPlanillasSeleccionadas = [];
        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $key => $dataRequest) {

            $idDocument = $dataRequest['id'];          

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->estadoPlanillaDocumentos = $estadoEnRevision;
                    break;

                case 'PlanillaRadiEnvios':
                    $planillaRadiEnvioQuery = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument]);

                    $model = $planillaRadiEnvioQuery->one();
                    $model->radiEnvio->estadoRadiEnvio = $estadoEnRevision;

                    if (!$model->radiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $model->radiEnvio->getErrors(),
                            'dataUpdate' => [],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'dataUpdate' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $planillaModel = PlanillasCorrespondencia::find()->with('planillaRadiEnviosInterna.radiEnvio', 'planillaDocumentosInterna')
                ->where(['numeroPlanillasCorrespondencia' => $dataRequest['numeroPlanillasCorrespondencia']])->one();

            $planillaModel->estadoPlanillasCorrespondencia = $estadoEnRevision;
            $planillaModel->userIdResponsable = Yii::$app->user->identity->id;
            $planillaModel->idDepeUserResponsable = Yii::$app->user->identity->idGdTrdDependencia;

            if (!$planillaModel->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $planillaModel->getErrors(),
                    'dataUpdate' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                // 'id' => $idDocument,
                'idInitialList' => $key + 1,
                'status' => $model->getEstadoCode(),
                'statusText' => Yii::t('app', 'statusTodoNumber')[$model->getEstadoCode()],
            );

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("recibido", $modelPlanilla);
        }

        $transaction->commit();

        $observacionFiling = Yii::$app->params['eventosLogText']['recibidoPlanilla'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $response = [
            'message' => Yii::t('app', 'receivedShippingFormSuccess'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);

    }

    /**
     * Transaccion de aprobar documentos
     */
    public function actionAprobar()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoAprobado = CgEstados::getCodigoEstado('statusTodoText', 'Aprobado');

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $key => $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->estadoPlanillaDocumentos = $estadoAprobado;
                    break;

                case 'PlanillaRadiEnvios':
                    $planillaRadiEnvioQuery = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument]);

                    $model = $planillaRadiEnvioQuery->one();
                    $model->radiEnvio->estadoRadiEnvio = $estadoAprobado;

                    if (!$model->radiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $model->radiEnvio->getErrors(),
                            'dataUpdate' => [],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'dataUpdate' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                // 'id' => $idDocument,
                'idInitialList' => $key + 1,
                'status' => $model->getEstadoCode(),
                'statusText' => Yii::t('app', 'statusTodoNumber')[$model->getEstadoCode()],
            );

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("aprobar", $modelPlanilla);
        }

        $transaction->commit();

        $observacionFiling = Yii::$app->params['eventosLogText']['aprobarPlanilla'];

        // if (count($idPlanillasSeleccionadas) > 1) {
        //     $observacionFiling = $observacionFiling . ' de las planillas ' . $implodePlanillas;
        // } else {
        //     $observacionFiling = $observacionFiling . 'de la planlla ' . $implodePlanillas;
        // }

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $response = [
            'message' => Yii::t('app', 'approveShippingFormDocumentsSuccess'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Transaccion de aprobar documentos
     */
    public function actionProcesarDocumentos()
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoEnRevision = CgEstados::getCodigoEstado('statusTodoText', 'EnRevision');
        $estadoExterna = CgEstados::getCodigoEstado('statusTodoText', 'PlanillaExterna');
        $estadoDevueltoExterno = CgEstados::getCodigoEstado('statusTodoText', 'DevueltoExterno');

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $key => $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->estadoPlanillaDocumentos = $model->estadoPlanillaDocumentos == $estadoDevueltoExterno ? $estadoExterna : $estadoEnRevision;
                    break;

                case 'PlanillaRadiEnvios':
                    $planillaRadiEnvioQuery = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument]);

                    $model = $planillaRadiEnvioQuery->one();
                    $model->radiEnvio->estadoRadiEnvio = $model->radiEnvio->estadoRadiEnvio == $estadoDevueltoExterno ? $estadoExterna : $estadoEnRevision;

                    if (!$model->radiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $model->radiEnvio->getErrors(),
                            'dataUpdate' => [],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'dataUpdate' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                // 'id' => $idDocument,
                'idInitialList' => $key + 1,
                'status' => $model->getEstadoCode(),
                'statusText' => Yii::t('app', 'statusTodoNumber')[$model->getEstadoCode()],
            );

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("procesarDocumentos", $modelPlanilla);
        }

        $transaction->commit();

        $observacionFiling = Yii::$app->params['eventosLogText']['procesarDocumentosPlanilla'];

        // if (count($idPlanillasSeleccionadas) > 1) {
        //     $observacionFiling = $observacionFiling . ' de las planillas ' . $implodePlanillas;
        // } else {
        //     $observacionFiling = $observacionFiling . 'de la planlla ' . $implodePlanillas;
        // }

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $response = [
            'message' => Yii::t('app', 'approveDocumentsShippingFormDocumentsSuccess'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Lista los documentos incluidos en una planilla
     * @return mixed
     */
    public function actionIndexDocumentos($request)
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }

        # Id planilla
        $id = $request['id'];

        $dataList = HelperPlanillasCorrespondencia::indexDocumentos($request['filterOperation'] ?? [], $id);

        $limitRecords = Yii::$app->params['limitRecords'];

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexPlanillaCorrespondencia');

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Lista todos los documentos incluidos en planillas
     */
    public function actionIndexDocumentosAll($request)
    {
        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }

        $dataList = HelperPlanillasCorrespondencia::indexDocumentos($request['filterOperation'] ?? []);

        $limitRecords = Yii::$app->params['limitRecords'];

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexPlanillaCorrespondencia');

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Trae la información de un documento
     * @return mixed
     */
    public function actionIndexOneDocumentos($request)
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }

        # Id planilla
        $id = $request['id'];

        $data = HelperPlanillasCorrespondencia::indexOneDocumentos($id);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Trae la información de un documento
     * @return mixed
     */
    public function actionIndexOneRadicado($request)
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        if (!empty($request)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación GET ***//
        }

        # Id planilla
        $documentoId = $request['idDocumento'];
        $radicadoId = $request['idRadicado'];

        $data = HelperPlanillasCorrespondencia::indexOneRadicado($documentoId, $radicadoId);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Marca documentos de una planilla como devueltos
     */
    public function actionDevolver()
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoDevuelto = CgEstados::getCodigoEstado('statusTodoText', 'Devuelto');

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $key => $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->estadoPlanillaDocumentos = $estadoDevuelto;
                    break;

                case 'PlanillaRadiEnvios':
                    $planillaRadiEnvioQuery = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument]);

                    $model = $planillaRadiEnvioQuery->one();
                    $model->radiEnvio->estadoRadiEnvio = $estadoDevuelto;

                    if (!$model->radiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $model->radiEnvio->getErrors(),
                            'dataUpdate' => [],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                // 'id' => $idDocument,
                'idInitialList' => $key + 1,
                'status' => $model->getEstadoCode(),
                'statusText' => Yii::t('app', 'statusTodoNumber')[$model->getEstadoCode()],
            );

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("devolver", $modelPlanilla);
        }

        $observacionFiling = Yii::$app->params['eventosLogText']['devolverPlanilla'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $transaction->commit();

        $response = [
            'message' => Yii::t('app', 'successDelete'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Modifica información de documentos de una planilla
     */
    public function actionModificarDocumentos()
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->attributes = $dataRequest;
                    break;

                case 'PlanillaRadiEnvios':
                    $model = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $idDocument])->one();

                    $model->radiEnvio->attributes = $dataRequest;
                    if (!$model->radiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $model->radiEnvio->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("modificarDocumentos", $modelPlanilla);
        }

        $observacionFiling = Yii::$app->params['eventosLogText']['modificarDocumentosPlanilla'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $transaction->commit();

        $response = [
            'message' => Yii::t('app', 'successUpdate'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Elimina documentos de una planilla
     */
    public function actionEliminarDocumentos()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $key => $dataRequest) {
            $idDocument = $dataRequest['id'];

            switch ($dataRequest['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    break;

                case 'PlanillaRadiEnvios':
                    $model = PlanillaRadiEnvios::findOne(['idPlanillaRadiEnvio' => $idDocument]);
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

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

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("eliminarDocumentos", $modelPlanilla);
        }

        $observacionFiling = Yii::$app->params['eventosLogText']['eliminarDocumentosPlanilla'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $transaction->commit();

        $response = [
            'message' => Yii::t('app', 'successDelete'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Agrega documentos a planillas
     */
    public function actionAgregarDocumentos()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $estadoEspera = CgEstados::getCodigoEstado('statusTodoText', 'Espera');

        $setPlanillas = [];

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($request['dataDocumentos'] as $dataRequest) {
            $model = new PlanillaDocumentos();
            $model->attributes = $dataRequest;
            $model->estadoPlanillaDocumentos = $estadoEspera;

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $setPlanillas[$model->idPlanillaInterna] = $model->planillaInterna;
        }

        foreach ($setPlanillas as $modelPlanilla) {
            HelperPlanillasCorrespondencia::log("agregarDocumentos", $modelPlanilla);
        }

        $observacionFiling = Yii::$app->params['eventosLogText']['agregarDocumentosPlanilla'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionFiling,
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/

        $transaction->commit();

        $response = [
            'message' => Yii::t('app', 'successSave'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Agrega radicados a planillas
     */
    public function actionAgregarRadicados()
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $data = $request['data'];

        $estadoEspera = CgEstados::getCodigoEstado('statusTodoText', 'Espera');

        $modelPlanilla = PlanillasCorrespondencia::find()->where(['idPlanillasCorrespondencia' => $data['idPlanilla']])->one();

        $transaction = Yii::$app->db->beginTransaction();

        foreach ($data['idRadicados'] as $key => $idRadiRadicado) {
            $result = HelperPlanillasCorrespondencia::agregarRadicado($modelPlanilla, $idRadiRadicado, $estadoEspera, $data['filings'][$key][0]);

            if (!$result['status']) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $result['message'],
                    'data' => $result['errors'],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
        }

        HelperPlanillasCorrespondencia::log("agregarRadicados", $modelPlanilla);

        $transaction->commit();

        $response = [
            'message' => Yii::t('app', 'successSave'),
            'notificacion' => $notificacion ?? [],
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     *  Descarga de la planilla interna.
     */
    public function actionPlanillaInterna()
    {
        // if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //     self::FunctionLogUsers();
        //     Yii::$app->response->statusCode = 200;
        //     $response = [
        //         'message' => Yii::t('app', 'accessDenied')[1],
        //         'data' => [],
        //         'datafile' => false,
        //         'status' => Yii::$app->params['statusErrorAccessDenied'],
        //     ];
        //     return HelperEncryptAes::encrypt($response, true);
        // }

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $datapdfRes = HelperPlanillasCorrespondencia::getDataPDF($request['dataIdPlanillas'][0]);

        if (!$datapdfRes['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => $datapdfRes['message'],
                'data' => [],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $datapdf = $datapdfRes['datapdf'];

        $pathUploadFile = Yii::getAlias('@webroot') . "/tmp_docs/";
        $filename = "planilla_interna_" . $datapdfRes['numeroPlanilla'];

        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!FileHelper::createDirectory($pathUploadFile, 0775, true)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        PdfController::generar_pdf_formatoh('GestiondeCorrespondencia', 'planillaInterna', $filename, $pathUploadFile, $datapdf);

        $modelAttach = [
            'rutaRadiDocumento' => $pathUploadFile,
            'nombreRadiDocumento' => $filename . '.pdf'
        ];

        $objAttach = (object) $modelAttach;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['createTemplete'], //texto para almacenar en el evento
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        $dataFile = base64_encode(file_get_contents($objAttach->rutaRadiDocumento . $objAttach->nombreRadiDocumento));
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'successGeneratePDF'),
            'nombreDoc' => $objAttach->nombreRadiDocumento,
            'status' => 200,
        ];
        $return = HelperEncryptAes::encrypt($response, true);

        // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
        $return['datafile'] = $dataFile;

        return $return;

    }

    /**
     *  Descarga de la planilla externa en PDF.
     */
    public function actionPlanillaExternaPdf()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $datapdfRes = HelperPlanillasCorrespondencia::getDataPDF($request['dataIdPlanillas'][0]);

        if (!$datapdfRes['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => $datapdfRes['message'],
                'data' => [],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $datapdf = $datapdfRes['datapdf'];

        $pathUploadFile = Yii::getAlias('@webroot') . "/tmp_docs/";
        $filename = "planilla_externa_" . $datapdfRes['numeroPlanilla'];

        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!FileHelper::createDirectory($pathUploadFile, 0775, true)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $template = match ($datapdf['SERVICIO']) {
            'Mensajero Personal', 'CORRA' => 'planillaInterna',
            default => 'planillaExterna'
        };

        PdfController::generar_pdf_formatoh(
            'GestiondeCorrespondencia',
            $template,
            $filename,
            $pathUploadFile,
            $datapdf,
            orientation: Pdf::ORIENT_LANDSCAPE,
            format: [831.8, 542.5]
        );

        $modelAttach = [
            'rutaRadiDocumento' => $pathUploadFile,
            'nombreRadiDocumento' => $filename . '.pdf'
        ];

        $objAttach = (object) $modelAttach;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['createTemplete'], //texto para almacenar en el evento
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        $dataFile = base64_encode(file_get_contents($objAttach->rutaRadiDocumento . $objAttach->nombreRadiDocumento));
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'successGeneratePDF'),
            'nombreDoc' => $objAttach->nombreRadiDocumento,
            'status' => 200,
        ];
        $return = HelperEncryptAes::encrypt($response, true);

        // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
        $return['datafile'] = $dataFile;

        return $return;

    }

    /**
     *  Descarga de la planilla externa en excel.
     */
    public function actionPlanillaExternaExcel()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $datapdfRes = HelperPlanillasCorrespondencia::getDataPDF($request['dataIdPlanillas'][0]);

        if (!$datapdfRes['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => $datapdfRes['message'],
                'data' => [],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $data = $datapdfRes['datapdf'];

        $pathUploadFile = "tmp_docs/";
        $filename = "planilla_externa_" . $datapdfRes['numeroPlanilla'] . '.xlsx';

        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!FileHelper::createDirectory($pathUploadFile, 0775, true)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        # Estructura y generación del excel
        $sheets = HelperLoads::getEstructurePlanillaExternaExcel($data['items']);
        $generate = HelperGenerateExcel::generarExcelV2($pathUploadFile, $filename, $sheets, false);

        $modelAttach = [
            'rutaRadiDocumento' => $pathUploadFile,
            'nombreRadiDocumento' => $filename
        ];

        $objAttach = (object) $modelAttach;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['createTemplete'], //texto para almacenar en el evento
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        $dataFile = base64_encode(file_get_contents($objAttach->rutaRadiDocumento . $objAttach->nombreRadiDocumento));
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'successGeneratePDF'),
            'nombreDoc' => $objAttach->nombreRadiDocumento,
            'status' => 200,
        ];
        $return = HelperEncryptAes::encrypt($response, true);

        // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
        $return['datafile'] = $dataFile;

        return $return;

    }

    /**
     *  Descarga de la planilla devueltos.
     */
    public function actionPlanillaDevueltos()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $datapdfRes = HelperPlanillasCorrespondencia::getDataPDFDevueltos($request['dataIdPlanillas'][0]);

        if (!$datapdfRes['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => $datapdfRes['message'],
                'data' => [],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $datapdf = $datapdfRes['datapdf'];

        $pathUploadFile = Yii::getAlias('@webroot') . "/tmp_docs/";
        $filename = "planilla_devolucion_" . $datapdfRes['numeroPlanilla'];

        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!FileHelper::createDirectory($pathUploadFile, 0775, true)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'datafile' => false,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        PdfController::generar_pdf_formatoh('GestiondeCorrespondencia', 'planillaDevuelta', $filename, $pathUploadFile, $datapdf);

        $modelAttach = [
            'rutaRadiDocumento' => $pathUploadFile,
            'nombreRadiDocumento' => $filename . '.pdf'
        ];

        $objAttach = (object) $modelAttach;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['createTemplete'], //texto para almacenar en el evento
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        $dataFile = base64_encode(file_get_contents($objAttach->rutaRadiDocumento . $objAttach->nombreRadiDocumento));
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'successGeneratePDF'),
            'nombreDoc' => $objAttach->nombreRadiDocumento,
            'status' => 200,
        ];
        $return = HelperEncryptAes::encrypt($response, true);

        // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
        $return['datafile'] = $dataFile;

        return $return;

    }

    /**
     * Listado de tipos de envío
     * @return array{decrypted: mixed, encrypted: string, loggedIn: bool|mixed|array{decrypted: mixed, encrypted: string, loggedIn: mixed}|array{encrypted: string}}
     */
    public function actionListTipoEnvio(): array
    {
        $dataList = [];
        $tipos = Yii::$app->params['tiposEnvio'];

        foreach ($tipos as $tipo) {
            $dataList[] = [
                "id" => $tipo,
                "val" => $tipo,
            ];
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
     * Listado de radicados listos para enviar
     * @return array
     */
    public function actionListRadicado()
    {
        $modelNumRadicados = RadiRadicados::find()
            ->select(['numeroRadiRadicado', 'idRadiRadicado', 'asuntoRadiRadicado'])
            ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'ListoEnvio')])
            ->all();

        foreach ($modelNumRadicados as $row) {
            $data[] = array(
                "id" => (int) $row['idRadiRadicado'],
                "val" => $row['numeroRadiRadicado'] . ' - ' . $row['asuntoRadiRadicado'],
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data ?? [],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionGenerarPlanillaExterna()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if ($decrypted['status']) {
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

        $data = $request['data'];

        $estadoExterna = CgEstados::getCodigoEstado('statusTodoText', 'PlanillaExterna');

        $transaction = Yii::$app->db->beginTransaction();

        $modelPlanilla = new PlanillasCorrespondencia;
        $modelPlanilla->numeroPlanillasCorrespondencia = HelperPlanillasCorrespondencia::generarConsecutivo("EXT")['consecutivo']; // TODO pasar sistema de origen
        $modelPlanilla->estadoPlanillasCorrespondencia = $estadoExterna;
        $modelPlanilla->userIdCreador = Yii::$app->user->identity->id;
        $modelPlanilla->userIdResponsable = Yii::$app->user->identity->id;

        $modelPlanilla->idDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;
        $modelPlanilla->idDepeUserResponsable = Yii::$app->user->identity->idGdTrdDependencia;

        if (!$modelPlanilla->save()) {
            $transaction->rollBack();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => $modelPlanilla->getErrors(),
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        foreach ($data['documentos'] as $key => $dataDocumento) {
            $idDocument = $dataDocumento['id'];

            switch ($dataDocumento['model']) {
                case 'PlanillaDocumentos':
                    $model = PlanillaDocumentos::findOne(['idPlanillaDocumento' => $idDocument]);
                    $model->idPlanillaExterna = $modelPlanilla->idPlanillasCorrespondencia;
                    $model->estadoPlanillaDocumentos = $estadoExterna;
                    break;

                case 'PlanillaRadiEnvios':
                    $modelPlanillaRadiEnvio = PlanillaRadiEnvios::find()->with('radiEnvio')->
                        where(['idPlanillaRadiEnvio' => $idDocument])->one();
                    $modelPlanillaRadiEnvio->idPlanillaExterna = $modelPlanilla->idPlanillasCorrespondencia;

                    $model = $modelPlanillaRadiEnvio->radiEnvio;
                    $model->estadoRadiEnvio = $estadoExterna;

                    if (!$modelPlanillaRadiEnvio->save()) {
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $modelPlanillaRadiEnvio->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    break;

                default:
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => Yii::t('app', 'errorValidacion'),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
            }

            $model->attributes = $dataDocumento;
            $model->idCgProveedores = $data['idCgProveedores'];
            $model->idCgEnvioServicio = $data['idCgEnvioServicio'];
            $model->destino = CgCobertura::findOne(['idCgCobertura' => $dataDocumento['idDestino']])->nombreCgCobertura;

            if (!$model->save()) {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $model->getErrors(),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Se retorna el estado de cada registro
            $dataResponse[] = array(
                // 'id' => $idDocument,
                'idInitialList' => $key + 1,
                'status' => $model->getEstadoCode(),
                'statusText' => Yii::t('app', 'statusTodoNumber')[$model->getEstadoCode()],
            );
        }

        HelperPlanillasCorrespondencia::log("generarPlanillaExterna", $modelPlanilla);

        $transaction->commit();

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['createTemplete'], //texto para almacenar en el evento
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'successSave'),
            'data' => $dataResponse ?? false,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Devuelve los registros de trazabilidad de una planilla
     * @param mixed $request
     * @return array{decrypted: mixed, encrypted: string, loggedIn: bool|mixed|array{decrypted: mixed, encrypted: string, loggedIn: mixed}|array{encrypted: string}}
     */
    public function actionLogs($request)
    {
        if (!empty($request)) {
            //*** Inicio desencriptación POST ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status']) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
            //*** Fin desencriptación POST ***//
        }

        $id = $request['id'];
        $dataList = [];

        # Model de la bodega
        $model = PlanillasCorrespondencia::find()->where(['idPlanillasCorrespondencia' => $id])
            ->with('planillaLogs.user.userDetalles', 'planillaLogs.dependencia')->one();

        foreach ($model->planillaLogs as $log) {
            $dataList[] = [
                'operacion' => Yii::$app->params['operacionesPlanilla'][$log->operacion],
                'fecha' => $log->fechaPlanillaLog,
                'usuario' => $log->user->userDetalles->getFullName(),
                'dependencia' => $log->dependencia->nombreGdTrdDependencia,
                'observacion' => $log->observacion
            ];
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    protected function FunctionLogUsers()
    {
        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::t('app', 'accessDenied')[1],
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/
    }

    /**
     *  Transaccion Gestión correspondencia / Planillas de envío (Devuelto por Externo)
     *  @param array $request
     */
    public function actionReturnDeliveryExterno()
    {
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

            $userLogued = UserDetalles::find()->select(['nombreUserDetalles', 'apellidoUserDetalles'])->where(['idUser' => Yii::$app->user->identity->id])->one();
            $nombreUserLogued = $userLogued->nombreUserDetalles . ' ' . $userLogued->apellidoUserDetalles;

            # Consulta la accion de la transaccion de estado rechazado para obtener su id
            $modelTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'returnDelivery']);
            $idTransacion = $modelTransacion->idCgTransaccionRadicado;

            $observacion = $request['data']['observacion'];
            $idMotivo = $request['data']['idCgMotivoDevolucion'];
            $estadoDevueltoExterno = CgEstados::getCodigoEstado('statusTodoText', 'DevueltoExterno');
            $modelcgMotivosDevolucion = CgMotivosDevolucion::findOne(['idCgMotivoDevolucion' => $idMotivo]);

            $transaction = Yii::$app->db->beginTransaction();

            # Actualizacion de los radicados con el nuevo estado y observacion.
            foreach ($request['ButtonSelectedData'] as $dataRequest) {

                $idDocument = $dataRequest['id'];

                //return $dataRequest;

                $DevolucionPlantilla = CgGeneral::findOne(['estadoCgGeneral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                $numeroDocConsecutivo = (int) $DevolucionPlantilla->consDevolucionPlantilla + 1;
                $DevolucionPlantilla->consDevolucionPlantilla = $numeroDocConsecutivo;
                $DevolucionPlantilla->save();

                $numeroDocConsecutivo = str_pad($numeroDocConsecutivo, 8, '0', STR_PAD_LEFT);                

                /** Procesamiento de documentos que se devuelven por externos segun sea el caso, ya sea para radicado o para doucumento independiente **/
                $radiEnviosDevolucion = new RadiEnviosDevolucion();
                $radiEnviosDevolucion->idCgMotivoDevolucion = $idMotivo;
                $radiEnviosDevolucion->fechaDevolucion = date('Y-m-d H:i:s');
                $radiEnviosDevolucion->idPlanillaExterna = $dataRequest['idPlanillaExterna'];
                $radiEnviosDevolucion->observacionDevolucion = $modelcgMotivosDevolucion->nombreCgMotivoDevolucion . ': ' . $observacion;
                $radiEnviosDevolucion->numeroRadiEnviosDevolucion = $numeroDocConsecutivo;

                switch ($dataRequest['model']) {
                    case 'PlanillaDocumentos':

                        $model = PlanillaDocumentos::find()->where(['idPlanillaDocumento' => $idDocument])->one();
                        $model->estadoPlanillaDocumentos = $estadoDevueltoExterno;

                        $radiEnviosDevolucion->idPlanillaDocumento = $model->idPlanillaDocumento;

                        if (!$model->save()) {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $model->getErrors(),
                                'dataUpdate' => [],
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                        break;

                    case 'PlanillaRadiEnvios':

                        $model = PlanillaRadiEnvios::find()->where(['idPlanillaRadiEnvio' => $idDocument])->one();
                        //return $model;
                        $model->radiEnvio->estadoRadiEnvio = $estadoDevueltoExterno;

                        $radiEnviosDevolucion->idRadiEnvio = $model->radiEnvio->idRadiEnvio;

                        if (!$model->radiEnvio->save()) {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $model->radiEnvio->getErrors(),
                                'dataUpdate' => [],
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                        break;

                    default:
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => Yii::t('app', 'errorValidacion'),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                }

                if (!$radiEnviosDevolucion->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $radiEnviosDevolucion->getErrors(),
                        'dataUpdate' => [],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $planillaCorrespondencia = PlanillasCorrespondencia::findOne(['idPlanillasCorrespondencia' => $model->idPlanillaExterna]);

                $setPlanillas[$model->idPlanillaExterna] = $planillaCorrespondencia;

                foreach ($setPlanillas as $modelPlanilla) {
                    HelperPlanillasCorrespondencia::log("deliveryExterno", $modelPlanilla, $observacion);
                }

                /*** Log de Auditoria  ***/
                HelperLog::logAdd(
                    false,
                    Yii::$app->user->identity->id, //Id user
                    Yii::$app->user->identity->username, //username
                    Yii::$app->controller->route, //Modulo
                    'Se hizo la devolucón de un documento por un proveedor externo con el motivo ' . $idMotivo . ',  ' . $observacion,
                    [],
                    [], //Data
                    array() //No validar estos campos
                );
                /***    Log de Auditoria  ***/

            }

            $transaction->commit();

            $response = [
                'message' => Yii::t('app', 'approveShippingFormDocumentsSuccess'),
                'notificacion' => $notificacion ?? [],
                'data' => $dataResponse ?? false,
                'status' => 200,
            ];

            Yii::$app->response->statusCode = 200;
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


}
