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

use Yii;
use yii\web\Controller;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\VerbFilter;
use yii\filters\auth\CompositeAuth;
use api\components\HelperQueryDb;
use api\components\HelperEncryptAes;
use api\components\HelperValidatePermits;
use api\components\HelperLanguageSelector;
use api\models\CgEstados;
use api\models\GdTrd;
use api\models\GdTrdDependencias;
use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;
use api\models\GdTrdTiposDocumentales;
use api\models\Roles;
use api\components\HelperDynamicForms;

class TablaControlAccesoController extends Controller {

    public function behaviors() {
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
                    'change-status'  => ['POST'],
                    'info-modal' => ['GET']
                ],
            ],
        ];
    }

    public function init() {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }

    public function actionIndex($request) {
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

            $querySqlMode = "SET sql_mode = ''";
            Yii::$app->db->createCommand($querySqlMode)->execute();
            $dataList = [];
            $limitRecords = Yii::$app->params['limitRecords'];

            $modelRoles = Roles::find()
                ->where(['estadoRol' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all();
            $roles = [];
            foreach ($modelRoles as $rol) {
                $roles[$rol->idRol] = $rol->nombreRol;
            }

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
                            if (isset($info) && trim($info) !== '') {
                                $dataWhere[$key] = $info;
                            }
                        } elseif (isset($info) && (is_array($info) && !empty($info) || trim($info) !== '')) {
                            $dataWhere[$key] = $info;
                        }
                    }
                }
            }

            $gdTrd = GdTrd::find();
            $gdTrd = HelperQueryDb::getQuery('innerJoin', $gdTrd, 'gdTrdDependencias', ['gdTrdDependencias' => 'idGdTrdDependencia', 'gdTrd' => 'idGdTrdDependencia']);
            $gdTrd = HelperQueryDb::getQuery('innerJoin', $gdTrd, 'gdTrdSeries', ['gdTrdSeries' => 'idGdTrdSerie', 'gdTrd' => 'idGdTrdSerie']);
            $gdTrd = HelperQueryDb::getQuery('innerJoin', $gdTrd, 'gdTrdSubseries', ['gdTrdSubseries' => 'idGdTrdSubserie', 'gdTrd' => 'idGdTrdSubserie']);

            //Se reitera $dataWhere para solo obtener los campos con datos
            foreach ($dataWhere as $field => $value) {

                switch ($field) {
                    case 'fechaInicial':
                        $gdTrd->andWhere(['>=', 'gdTrd.creacionGdTrd', trim($value) . Yii::$app->params['timeStart']]);
                        break;
                    case 'fechaFinal':
                        $gdTrd->andWhere(['<=', 'gdTrd.creacionGdTrd', trim($value) . Yii::$app->params['timeEnd']]);
                        break;
                    case 'idGdTrdDependencia':
                    case 'idGdTrdSerie':
                    case 'idGdTrdSubserie':
                        $gdTrd->andWhere(['IN', 'gdTrd.' . $field, $value]);
                        break;
                }
            }

            # Orden descendente para ver los últimos registros creados
            $gdTrd->orderBy([
                'gdTrd.idGdTrd' => SORT_DESC
            ]);

            # Limite de la consulta
            $gdTrd->limit($limitRecords);
            $modelRelation = $gdTrd->all();

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRelation = array_reverse($modelRelation);

            foreach ($modelRelation as $result) {
                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($result->idGdTrd)),
                );

                $accesos = '';
                $accesos .= $result->estadoControlAccesoConsultar === CgEstados::getCodigoEstado('statusTodoText', 'activo') ? 'Consultar, ' : '';
                $accesos .= $result->estadoControlAccesoCopiar === CgEstados::getCodigoEstado('statusTodoText', 'activo') ? 'Copiar, ' : '';
                $accesos .= $result->estadoControlAccesoDivulgar === CgEstados::getCodigoEstado('statusTodoText', 'activo') ? 'Divulgar, ' : '';

                if($result->estadoControlAccesoIdRol == 0){ $idRol = ''; }
                else{ $idRol = $roles[$result->estadoControlAccesoIdRol]; }

                $dataList[] = array(
                    'data' => $dataBase64Params,
                    'id' => $result->idGdTrd,
                    'idGdTrdDependencia' => $result->idGdTrdDependencia,
                    'idGdTrdSerie' => $result->idGdTrdSerie,
                    'codigoOficinaProductora' => $result->gdTrdDependencia->codigoGdTrdDependencia,
                    'oficinaProductora' => $result->gdTrdDependencia->nombreGdTrdDependencia,
                    'codigoSerie' => $result->gdTrdSerie->codigoGdTrdSerie,
                    'serie' => $result->gdTrdSerie->nombreGdTrdSerie,
                    'idSubSerie' => $result->idGdTrdSubserie,
                    'codigoSubSerie' => $result->gdTrdSubserie->codigoGdTrdSubserie,
                    'subSerie' => $result->gdTrdSubserie->nombreGdTrdSubserie,
                    'accesos' => $accesos,
                    'idRol' => $idRol,
                    'rowSelect' => false,
                    'idInitialList' => 0,
                    'statusText' => CgEstados::getTextoEstado('estadosTablaControlAcceso', $result->estadoControlAcceso),
                );
            }

            // Validar que el formulario exista
            $formType = HelperDynamicForms::setListadoBD('indexControlAcceso');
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
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function actionChangeStatus() {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            $request = Yii::$app->request->post();
            $query = '';

            $querySet = 'UPDATE gdTrd SET estadoControlAcceso = '. (int)$request['form']['idControlAccessStatus'] .', estadoControlAccesoIdRol = '. $request['form']['idControlAccessStatusRol'] .'';
            foreach ($request['form']['idControlAccessStatusType'] as $key => $value) {
                $querySet .= ', '. Yii::$app->params['estadosTablaControlAccesoTiposBD'][$value] .' = '. Yii::$app->params['estadosTablaControlAccesoNumber']['Activo'];
            }

            $idGdTrdDependencia = [];
            $idGdTrdSerie = [];
            $idSubSerie = [];
            foreach ($request['ids']['idsUpdateGdTrd'] as $key => $value) {
                $idGdTrdDependencia[] = $value['idGdTrdDependencia'];
                $idGdTrdSerie[] = $value['idGdTrdSerie'];
                $idSubSerie[] = $value['idSubSerie'];
            }

            $modelGdTrd = GdTrd::find()
                ->where(['IN', 'idGdTrdDependencia', $idGdTrdDependencia])
                ->andWhere(['IN', 'idGdTrdSerie', $idGdTrdSerie])
                ->andWhere(['IN', 'idGdTrdSubserie', $idSubSerie])
                ->all();
            $errors = [];
            foreach ($modelGdTrd as $gdTrd) {
                $gdTrd->estadoControlAccesoConsultar = 0;
                $gdTrd->estadoControlAccesoCopiar = 0;
                $gdTrd->estadoControlAccesoDivulgar = 0;
                if (!$gdTrd->save()) {
                    $errors[] = $gdTrd->getErrors();
                }
            }

            foreach ($modelGdTrd as $gdTrd) {
                $gdTrd->estadoControlAcceso = (int)$request['form']['idControlAccessStatus'];
                $gdTrd->estadoControlAccesoIdRol = $request['form']['idControlAccessStatusRol'];
                foreach ($request['form']['idControlAccessStatusType'] as $key => $value) {
                    $tablaControlAccesoTiposBD = Yii::$app->params['estadosTablaControlAccesoTiposBD'][(int)$value];
                    $gdTrd->$tablaControlAccesoTiposBD = Yii::$app->params['estadosTablaControlAccesoNumber']['Activo'];
                }

                if (!$gdTrd->save()) {
                    $errors[] = $gdTrd->getErrors();
                }
            }

            if (count($errors) > 0) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $errors,
                    'status' => Yii::$app->params['statusErrorAccessDenied'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','successUpdate'),
                'data' => [],
                'ids' => [$idGdTrdDependencia, $idGdTrdSerie, $idSubSerie],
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

    public function actionInfoModal() {

        $estadosTablaControlAcceso = Yii::$app->params['estadosTablaControlAccesoModal'];
        $estadosTablaControlAccesoTipos = Yii::$app->params['estadosTablaControlAccesoTipos'];
        $roles = Roles::find()
            ->select(["idRol as id", "nombreRol as val"])
            ->where(['estadoRol' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->orderBy(['nombreRol' => SORT_ASC])
            ->asArray()->all();

        $response = [
            'estadosTablaControlAcceso' => $estadosTablaControlAcceso,
            'estadosTablaControlAccesoTipos' => $estadosTablaControlAccesoTipos,
            'roles' => $roles
        ];

        Yii::$app->response->statusCode = 200;
        return [
            'message' => Yii::t('app','successUpdate'),
            'data' => $response,
            'status' => 200,
        ];
    }
}
