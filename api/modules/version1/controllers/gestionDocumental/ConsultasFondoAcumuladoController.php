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
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

use yii\helpers\FileHelper;

use api\components\HelperLanguageSelector;
use api\components\HelperEncryptAes;
use api\components\HelperLog;
use api\components\HelperValidatePermits;
use api\components\HelperDynamicForms;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\QueryParamAuth;

use yii\data\ActiveDataProvider;

use api\models\CgGeneralBasesDatos;
use api\components\HelperQueryDb;
use api\models\CgEstados;
use api\models\DocumentosDigitalizadosArchivoPlano;
use api\models\DocumentosDigitalizados;
use api\models\UserDetalles;

/**
 * Consultas Avanzada Controller
 */
class ConsultasFondoAcumuladoController extends Controller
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
                    'index'  => ['GET']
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
     * Lists all CgPlantillas models.
     * @return mixed
     */
    public function actionIndex($request) {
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
        //return $request;
        //Lista de usuarios
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecords'];

        //Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
        if ( HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            if (is_array($request)) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {

                        if ($key == 'inputFilterLimit') {
                            $limitRecords = $info;
                            continue;
                        }

                        //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                        if ($key == 'fechaInicial' || $key == 'fechaFinal' || $key == 'isRadicado') {
                            if( isset($info) && $info !== null && trim($info) !== ''){
                                $dataWhere[$key] =  $info;
                            }

                        } 
                        elseif ($key == 'idUser') {
                            if ($info !== null) {
                                $dataWhere[$key] =  $info;
                            }

                        }
                        elseif ($key == 'numeroDocumentoCliente') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'nombreCliente') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'notas') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'serie') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'subserie') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'tipoDocumental') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'nombreGdExpediente') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        elseif ($key == 'nombreArchivo') {
                            if ($info !== null) {
                                $dataWhere[$key] = $info ;
                            }
                        }
                        else {
                            if( isset($info) && $info !== null){
                                # Validacion cuando es un array
                                if(is_array($info) && !empty($info)){
                                    $dataWhere[$key] = $info;
                                } elseif($info != '') {  // O un string
                                    $dataWhere[$key] = $info;
                                }
                            }
                        }
                    }
                }
            }

            # Validación del nombre y documento de los remitentes
            $idUser = [];


            # Nivel de busqueda del logueado
            $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;


            $query = DocumentosDigitalizados::find()
            ->select([
                'documentosDigitalizados.idDocumentosDigitalizados',
                'idArchivoPlano',
                'numeroDocumentoCliente',
                'documentosDigitalizados.idUser',
                'nombreCliente',
                'fechaInicial',
                'notas',
                'serie',
                'subserie',
                'tipoDocumental',
                'nombreGdExpediente',
                'nombreArchivo',
                'creacionDocumentoDigitalizado',
            ]);

            if (!empty($dataWhere)) {
                // Rango de fechas sobre la creación del documento
                if (!empty($dataWhere['fechaInicial']) && !empty($dataWhere['fechaFinal'])) {
                    $query->andFilterWhere([
                        'between',
                        'DocumentosDigitalizados.creacionDocumentoDigitalizado',
                        $dataWhere['fechaInicial'],
                        $dataWhere['fechaFinal']
                    ]);
                }


                if (!empty($dataWhere['idArchivoPlano'])) {
                    $query->andWhere(['DocumentosDigitalizados.idArchivoPlano' => $dataWhere['idArchivoPlano']]);
                }

                if (!empty($dataWhere['numeroDocumentoCliente'])) {
                    $query->andWhere(['DocumentosDigitalizados.numeroDocumentoCliente' => $dataWhere['numeroDocumentoCliente']]);
                }

                if (!empty($dataWhere['idUser'])) {
                    $query->andWhere(['DocumentosDigitalizados.idUser' => $dataWhere['idUser']]);
                }

                if (!empty($dataWhere['fechaInicialDocumento'])) {
                    $query->andWhere(['>=', 'DocumentosDigitalizados.fechaInicial', $dataWhere['fechaInicialDocumento']]);
                }

                if (!empty($dataWhere['fechaFinalDocumento'])) {
                    $query->andWhere(['<=', 'DocumentosDigitalizados.fechaInicial', $dataWhere['fechaFinalDocumento']]);
                }

                if (!empty($dataWhere['nombreCliente'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.nombreCliente', $dataWhere['nombreCliente']]);
                }

                if (!empty($dataWhere['notas'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.notas', $dataWhere['notas']]);
                }

                if (!empty($dataWhere['serie'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.serie', $dataWhere['serie']]);
                }

                if (!empty($dataWhere['subserie'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.subserie', $dataWhere['subserie']]);
                }

                if (!empty($dataWhere['tipoDocumental'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.tipoDocumental', $dataWhere['tipoDocumental']]);
                }

                if (!empty($dataWhere['nombreGdExpediente'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.nombreGdExpediente', $dataWhere['nombreGdExpediente']]);
                }

                if (!empty($dataWhere['nombreArchivo'])) {
                    $query->andWhere(['like', 'DocumentosDigitalizados.nombreArchivo', $dataWhere['nombreArchivo']]);
                }
            }


            $relacionDocumentosDigitalizados = $query
            ->limit($limitRecords)
            ->orderBy(['idDocumentosDigitalizados' => SORT_ASC])
            ->asArray()
            ->all();

            // Reversar el orden
            $modelRelation = $relacionDocumentosDigitalizados;

            $dataList = [];

            foreach ($modelRelation as $infoRelation) {
                $modelUserDetalle = UserDetalles::findOne(['idUser' => $infoRelation['idUser']]);

                $nombreUser = $modelUserDetalle
                    ? $modelUserDetalle->nombreUserDetalles . ' ' . $modelUserDetalle->apellidoUserDetalles
                    : 'Usuario no encontrado';

                $dataBase64Params = [
                    str_replace(['/', '+'], ['_', '-'], base64_encode($infoRelation['idDocumentosDigitalizados'])),
                    str_replace(['/', '+'], ['_', '-'], base64_encode($infoRelation['nombreArchivo'])),
                ];

                $dataList[] = [
                    'data' => $dataBase64Params,
                    'id' => $infoRelation['idDocumentosDigitalizados'],
                    'idArchivoPlano' => $infoRelation['idArchivoPlano'],
                    'numeroDocumentoCliente' => $infoRelation['numeroDocumentoCliente'],
                    'nombreCliente' => $infoRelation['nombreCliente'],
                    'fechaInicial' => $infoRelation['fechaInicial'],
                    'notas' => $infoRelation['notas'],
                    'serie' => $infoRelation['serie'],
                    'subserie' => $infoRelation['subserie'],
                    'tipoDocumental' => $infoRelation['tipoDocumental'],
                    'nombreGdExpediente' => $infoRelation['nombreGdExpediente'],
                    'nombreArchivo' => $infoRelation['nombreArchivo'],
                    'creacionDocumentoDigitalizado' => $infoRelation['creacionDocumentoDigitalizado'],
                    'usuarioCarga' => $nombreUser,
                    'rowSelect' => false,
                    'idInitialList' => 0,
                ];
            }

            // Preparar formulario y respuesta
            $formType = HelperDynamicForms::setListadoBD('indexConsultaFondoAcumulado');

            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) >= $limitRecords)
                    ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation), 'limitRecords' => $limitRecords])
                    : false,
                'status' => 200,
            ];

            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt($response, true);
        } else {
            self::FunctionLogUsers();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function actionDescargarDocumento() {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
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

            $explodeNombreDoc = explode('/', $request['ButtonSelectedData'][0]['id']);
            $fileName = $explodeNombreDoc[count($explodeNombreDoc) - 1];
            $rutaFile = Yii::$app->params['sftp']['routeUploadsFtp'] ."/". $request['ButtonSelectedData'][0]['id'];

            if(file_exists($rutaFile)) {
                $dataFile = base64_encode(file_get_contents($rutaFile));
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => [],
                    'data' => [],
                    'fileName' => $fileName,
                    'status' => 200,
                ];

                $return = HelperEncryptAes::encrypt($response, true);
                $return['datafile'] = $dataFile;
                return $return;
            } else {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => Yii::t('app', 'dowloadDocuments') ],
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
}
