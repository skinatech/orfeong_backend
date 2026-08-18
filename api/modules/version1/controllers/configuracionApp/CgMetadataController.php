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

use Yii;
use api\components\HelperLanguageSelector;
use yii\web\Controller;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\auth\CompositeAuth;

use api\components\HelperValidatePermits;
use api\components\HelperEncryptAes;
use api\components\HelperLog;

use api\models\CgMetadatos;
use api\models\CgEstados;

class CgMetadataController extends Controller {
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
                    'index-one'  => ['GET'],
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

    public function actionIndexAll($request) {

        if(HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);

            /*if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                $response = [
                    'message' => Yii::t('app', 'errorDesencriptacion'),
                    'data' => Yii::t('app', 'errorDesencriptacion'),                    
                    'status' => Yii::$app->params['statusErrorEncrypt'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            } */
            //*** Fin desencriptación GET ***//

            $modulos = [];
            $operaciones = [];
            $data = [];

            $findMetadatos = CgMetadatos::find()
                ->orderBy(['idCgMetadatos' => SORT_ASC])
            ->all();

            $bandera = 0; $contador = 0;
            foreach ($findMetadatos as $datos) {
                $contador++;
                $operaciones[Yii::$app->params['EstrucuturaMetadatosNumber'][$datos->idEstrucutraCgMetadatos]][] = array('id' => $datos->idCgMetadatos, 'name' => $datos->nombreCgMetadatos, 'value' => ($datos->estadoCgMetadatos == CgEstados::getCodigoEstado('statusTodoText', 'activo'))? true : false);
            
                if ($bandera != $datos->idEstrucutraCgMetadatos) {
                    if($contador > 0) {
                        $modulos[] = array('name' => Yii::$app->params['EstrucuturaMetadatosNumber'][$datos->idEstrucutraCgMetadatos], 'value' => false);
                    } else {
                        $modulos[] = array('name' => Yii::$app->params['EstrucuturaMetadatosNumber'][$datos->idEstrucutraCgMetadatos], 'value' => true);
                    }
                    $bandera = $datos->idEstrucutraCgMetadatos;
                    $contador = 0;
                } else {
                    if($datos->estadoCgMetadatos == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                        $contador--;
                    }
                }
            }
            $data = array('modulos' => $modulos, 'operaciones' => $operaciones);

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
                'message' => Yii::t('app','accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function actionUpdate() { 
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

            $ids = $request['operacionesMeta'];
            $findMetadatos = CgMetadatos::find()
                ->orderBy(['idCgMetadatos' => SORT_ASC])
            ->all();

            foreach ($findMetadatos as $datos) {
                if(in_array($datos->idCgMetadatos, $ids)){
                    $datos->estadoCgMetadatos = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $datos->save();
                } else {
                    $datos->estadoCgMetadatos = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                    $datos->save();
                }
            }

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                true,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['Edit'] . ", tabla CgMetadatos", //texto para almacenar en el evento
                '', //DataOld
                '', //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','successUpdate'),
                'data' => [],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

        }else {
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