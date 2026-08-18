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

namespace api\modules\version1\controllers\users;
use api\components\HelperLanguageSelector;
use api\components\HelperEncryptAes;

use Yii;
use api\models\UserTipo;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\QueryParamAuth;
use api\components\HelperValidatePermits;
use api\models\CgEstados;

class UserTipoController extends Controller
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
                ],
            ],
        ];
    }

    public function actionIndex()
    {
        try {

            $tiposIdentificaciones = UserTipo::find()
                ->where(['<>', 'idUserTipo', Yii::$app->params['tipoUsuario']['Externo']])
                ->andWhere(['estadoUserTipo' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->orderBy(['nombreUserTipo'=>SORT_ASC])->all();

            if (!$tiposIdentificaciones) {
                $error = Yii::$app->params['errorCodes']['EMPTY_QUERY'];
                Yii::$app->response->statusCode = $error['code'];
                return [
                    'message' => 'No se encontraron configuraciones de tipos de usuarios.',
                    'data' => [],
                    'status' => $error['error_code']
                ];
            }
            $data = [];
            foreach($tiposIdentificaciones as $key => $tipoIdentificacion)
            {
                $data[] = array(
                    "id" => $tipoIdentificacion->idUserTipo,
                    "val" => $tipoIdentificacion->nombreUserTipo,
                );
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
                'status' => 200
            ];
            return HelperEncryptAes::encrypt($response, true);

        } catch (\Exception $e) {
            Yii::error("Error en actionIndex: " . $e->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 404;
            return [
                'message' => 'Error interno del servidor.',
                'error' => $e->getMessage(),
                'status' => 500
            ];
        }
       
    }

}
