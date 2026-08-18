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
namespace api\modules\version1\controllers\testOrfeoNgController;

use api\components\HelperBodega;
use api\components\HelperConsecutivo;
use api\components\HelperEncrypt;
use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\components\HelperLog;
use api\components\HelperMFA;
use api\components\HelperQueryDb;
use api\components\HelperTempDocs;
use api\components\HelperUserMenu;
use api\components\HelperRadicacion;
use api\components\HelperLdap;
use api\components\correo\HelperCorreo;
use api\models\CgDiasNoLaborados;
use api\components\HelperNotification;
use api\models\CgGeneral;
use api\models\CgHorarioLaboral;
use api\models\CgTransaccionesRadicados;
use api\models\Clientes;
use api\models\GaHistoricoPrestamo;
use api\models\GdTrdDependencias;
use api\models\GdExpedientes;
use api\models\GaArchivo;
use api\models\GdHistoricoExpedientes;
use api\models\GdTrdTiposDocumentales;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\PasswordResetRequestForm;
use api\models\RadiRadicados;
use api\models\RadiRemitentes;
use api\models\TiposIdentificacion;
use api\models\UserDetalles;
use api\models\UserHistoryPassword;
use api\models\UserTipo;
use api\models\RadiRadicadosAsociados;
use api\models\RadiLogRadicados;
use api\models\RadiDocumentosPrincipales;
use api\modules\version1\controllers\pdf\PdfController;
use api\modules\version1\controllers\radicacion\TransaccionesController;
use api\modules\version1\controllers\radicacion\RadicadosController;
use api\models\GdFirmasQr;
use api\models\CgTiposRadicados;
use api\models\CgConsecutivosRadicados;
use api\models\CsInicial;
use api\models\CsParams;
use api\models\ngConfigs;
use api\models\RadiResponsables;
use api\models\GdTrdSubseries;
use common\models\LoginForm;
use common\models\User;
use api\models\PDFInfo;
use DateTime;
use Yii;
use yii\base\ErrorException;
use yii\base\InvalidArgumentException;
use yii\filters\VerbFilter;
use yii\web\Controller;
use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;
use yii\helpers\FileHelper;
use api\components\HelperPlantillas;
use api\components\HelperTransformacionData;
use Da\QrCode\QrCode;
use api\models\RadiRadicadoAnulado;
use api\models\InitCgEntidadesFirma;
use api\models\InitCgParamsFirma;
use api\models\InitCgConfigFirmas;
use api\models\InitCgCordenadasFirma;
use api\modules\version1\controllers\radicacion\AnulacionController;
use api\modules\version1\controllers\firmasCertificadas\initCgEntidadFirmaAndesController;
use api\modules\version1\controllers\firmasCertificadas\initCgEntidadFirmaOrfeoController;
use api\models\CgEstados;

/**
 * GeneralTest Controller
 */
class GeneralTestController extends Controller
{
    public function behaviors()
    {
        $behaviors = parent::behaviors();

        return [
            [
                'class' => 'yii\filters\ContentNegotiator',
                'only' => ['login', 'login-oauth'],
            ],
            'corsFilter' => [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'validate-access-token' => ['POST'],
                    'user-status-licensing' => ['POST'],
                    'cs-inicial' => ['POST'],
                    'cs-params' => ['POST'],
                    'login' => ['POST'],
                    'validate-mfa' => ['POST'],
                    'logout' => ['GET'],
                    'signup' => ['POST'],
                    'request-password-reset' => ['POST'],
                    'validate-token-password' => ['POST'],
                    'reset-password' => ['POST'],
                    'nivel-geografico2-index' => ['GET'],
                    'nivel-geografico3-index' => ['GET'],
                    'next-to-expire' => ['GET'],
                    'pqrs-next-expire' => ['GET'],
                    'expired-pqrs' => ['GET'],
                    'loans-next-to-expire' => ['GET'],
                    'view-qr' => ['POST'],
                    'info' => ['GET'],

                    //******* OAUTH ********/
                    'login-oauth' => ['OPTIONS', 'GET', 'POST', 'PUT'],

                    /**** Pruebas Oracle ****/
                    /************************/
                    'test-list' => ['GET'],
                    'test-insert' => ['POST'],
                    'test-update' => ['POST'],
                    'test-delete' => ['GET'],
                    'error-bitacora' => ['POST'],
                    'password-config' => ['GET'],
                ],
            ],
        ];
    }

    // Acción para validar conexión con el servidor
    public function actionConectionServer()
    {
        try {
            set_error_handler(function ($errno, $errstr, $errfile, $errline) {
                throw new \ErrorException($errstr, $errno, 0, $errfile, $errline);
            });

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {
                // Desencriptación y procesamiento de datos
                $decrypted = HelperEncryptAes::decrypt($jsonSend);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];

                    if (!isset($request['typeRequest'])) {
                        throw new \Exception('Debe enviarse llave typeRequest');
                    }

                    $typeRequest = $request['typeRequest'];

                    if ($typeRequest === 1){
                        
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => 'La conexión con el servidor ha sido exitosa.',
                            'data' => [],
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                } else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response);
                }
            } else {
                Yii::$app->params['statusErrorValidacion'];
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response);
            }
        } catch (\Exception $e) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorValidacion'];
            $response = [
                'message' => 'Ocurrio un error al procesar la solicitud: '. $e->getMessage(),
                'data' => $e,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    // Acción para validar llave front vs backend
    public function actionEncryptKey()
    {
        try {
            set_error_handler(function ($errno, $errstr, $errfile, $errline) {
                throw new \ErrorException($errstr, $errno, 0, $errfile, $errline);
            });

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {
                // Desencriptación y procesamiento de datos
                $decrypted = HelperEncryptAes::decrypt($jsonSend);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];

                    if (!isset($request['llaveAes'])) {
                        throw new \Exception('Debe enviarse la llave para realizar la validación');
                    }

                    $llaveAes = $request['llaveAes'];

                    if ($llaveAes === Yii::$app->params['llaveAES']){
                        
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => 'La llave de encriptación AES ha sido validada correctamente.',
                            'data' => [],
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }else {
                        // Simulación de los resultados de las conexiones
                        Yii::$app->response->statusCode = 500;
                        $response = [
                            'message' => 'Llave de encriptacion no tiene coincidencia',
                            'data' => [],
                            'status' => Yii::$app->params['statusErrorEncrypt'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                } else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response);
                }
            } else {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response);
            }
        } catch (\Exception $e) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => 'Ocurrio un error al procesar la solicitud: '. $e->getMessage(),
                'data' => $e,
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        } 
    }

    // Acción para validar bodega del año
    public function actionFolderYear()
    {
        try {
            set_error_handler(function ($errno, $errstr, $errfile, $errline) {
                throw new \ErrorException($errstr, $errno, 0, $errfile, $errline);
            });

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {
                // Desencriptación y procesamiento de datos
                $decrypted = HelperEncryptAes::decrypt($jsonSend);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];

                    if (!isset($request['typeRequest'])) {
                        throw new \Exception('Debe enviarse llave typeRequest');
                    }

                    $typeRequest = $request['typeRequest'];

                    if ($typeRequest === 1){

                        $path = Yii::getAlias('@webroot') . "/" . "bodega/" . date('Y');
                        if (file_exists($path)) {
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => 'La busqueda de la bodega ha sido exitosa.',
                                'data' => [],
                                'status' => 200,
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }else {
                            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                            $response = [
                                'message' => 'No se ha encontrado bodega configurada para el año en curso.',
                                'data' => [],
                                'status' => Yii::$app->params['statusErrorEncrypt'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                    }

                } else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response);
                }
            } else {
                Yii::$app->params['statusErrorValidacion'];
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response);
            }
        } catch (\Exception $e) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorValidacion'];
            $response = [
                'message' => 'Ocurrio un error al procesar la solicitud: '. $e->getMessage(),
                'data' => $e,
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    // Acción para validar conexión con data base
    public function actionDbConection()
    {
        try {
            set_error_handler(function ($errno, $errstr, $errfile, $errline) {
                throw new \ErrorException($errstr, $errno, 0, $errfile, $errline);
            });

            $jsonSend = Yii::$app->request->post('jsonSend');

            if (!empty($jsonSend)) {
                // Desencriptación y procesamiento de datos
                $decrypted = HelperEncryptAes::decrypt($jsonSend);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];

                    if (!isset($request['typeRequest'])) {
                        throw new \Exception('Debe enviarse llave typeRequest');
                    }

                    $typeRequest = $request['typeRequest'];

                    if ($typeRequest === 1){
                        
                        // Simulación de los resultados de las conexiones
                        $db = Yii::$app->getDb();  // Obtiene el componente de la base de datos configurado

                        // Intentamos abrir la conexión usando las credenciales del componente 'db'
                        $db->open();  // Abre la conexión

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => 'La conexión con la base de datos se ha realizado correctamente.',
                            'data' => [],
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                        
                    }

                } else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response);
                }
            } else {
                Yii::$app->params['statusErrorValidacion'];
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response);
            }
        } catch (\Exception $e) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => 'Ocurrio un error al procesar la solicitud: '. $e->getMessage(),
                'data' => $e,
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    // Acción para validar conexión con mailer (correo)
    public function actionEmailConection()
    {
        try {
            // Deshabilitar las advertencias de deprecación
            error_reporting(E_ALL & ~E_DEPRECATED);
            set_error_handler(function ($errno, $errstr, $errfile, $errline) {
                // Suprimir las advertencias de deprecación
                if (strpos($errstr, 'deprecated') !== false) {
                    return true; // Suprimir el error
                }
                return false; // No suprimir otros errores
            });
    
            $jsonSend = Yii::$app->request->post('jsonSend');
    
            if (!empty($jsonSend)) {
                // Desencriptación y procesamiento de datos
                $decrypted = HelperEncryptAes::decrypt($jsonSend);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
    
                    if (!isset($request['typeRequest'])) {
                        throw new \Exception('Debe enviarse llave typeRequest');
                    }
    
                    $typeRequest = $request['typeRequest'];
    
                    if ($typeRequest === 1) {
                        // Intentar realizar una conexión para verificar la configuración
                        try {
                            // Obtener la configuración del Mailer
                            $mailer = HelperCorreo::Mailer(); // Usar el método Mailer de SiteController
                        
                            // Obtener el objeto de transporte del mailer
                            $transport = $mailer->getTransport();

                            $transport->start();
                            $transportInfo = [
                                'host' => $transport->getHost(),
                                'port' => $transport->getPort(),
                                'encryption' => $transport->getEncryption(),
                                'timeout' => $transport->getTimeout(),
                            ];

                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => 'La configuración del servidor de correo es válida y la conexión se ha establecido con éxito.',
                                'data' => $transport,    
                                'status' => 200,
                            ];
                            return HelperEncryptAes::encrypt($response);

                        } catch (\Exception $e) {
                        
                            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                            $response = [
                                'message' => 'Error en la conexión al servidor de correo: ' . $e->getMessage(),
                                'data' => $e,    
                                'status' => Yii::$app->params['statusErrorEncrypt'],
                            ];
                            return HelperEncryptAes::encrypt($response);
                        }
                    }
    
                } else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response);
                }
            } else {
                Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response);
            }
        } catch (\Exception $e) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => 'Ocurrio un error al procesar la solicitud: '. $e->getMessage(),
                'data' => $e,
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }
}
