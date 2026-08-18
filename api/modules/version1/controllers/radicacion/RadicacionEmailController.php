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

use api\components\HelperLog;
use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\components\HelperDynamicForms;
use api\components\HelperValidatePermits;
use api\models\GdTrdDependencias;
use api\models\RadiAgendaRadicados;
use Carbon\Carbon;
use Throwable;
use yii\web\UploadedFile;
use yii\helpers\FileHelper;

use api\components\HelperMailbox;

use Yii;
use yii\data\ActiveDataProvider;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\web\Controller;

use api\models\RadiRadicados;
use api\models\RadiDocumentos;
use api\models\RadiCorreosRadicados;
use api\models\User;
use api\models\Clientes;
use api\models\ngConfigs;
use api\models\CgEstados;

use api\modules\version1\controllers\pdf\PdfController;
use api\modules\version1\controllers\radicacion\RadicadosController;

use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Message;
use Webklex\PHPIMAP\Query\WhereQuery;
use DateTime;
use DateTimeZone;


/**
 * RadiAgendaController implements the CRUD actions for RadiAgendaRadicados model.
 */
class RadicacionEmailController extends Controller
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
                    'index' => ['GET'],
                    'view' => ['GET'],
                    'create' => ['POST'],
                    'update' => ['PUT'],
                    'delete' => ['PUT'],
                    'change-status' => ['PUT'],
                    'send-reply-mail' => ['PUT'],
                    'login-email' =>['POST'],
                    'login-email-oauth' =>['POST']
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }

    public function actionLoginEmail()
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

                try {
                    /***** Validacion datos de configuracion imap *****/
                    $total = ngConfigs::find()->where(['module' =>  'radicacion'])->count();
                    $type = ngConfigs::findOne(['name' =>  'ImapTypeAuthentication'])->value;
                    
                    if ($total == 6 && !is_null($type)) {
                        if ($type == "plain" && ngConfigs::findOne(['name' =>  'ImapAuthenticationOnP'])->value == 'true'){
                            $hostnameImap = "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}";
                            $imapPathDefault = "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}INBOX";
                        }
                        else {
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'verificar configuracion de Imap'),
                                'data' => ['error' => [ Yii::t('app', 'la configuracion esta determinada por Oauth2')]],
                                'status'  => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }

                    } else {
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'verificar configuracion de Imap'),
                            'data' => ['error' => [ Yii::t('app', 'verificar configuracion de Imap')]],
                            'status'  => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    /** Fin Validar si el dominio es aceptado por el sistema */
                    /***** Fin Validacion datos de conexion Imap y dominio *****/

                    //$mbox = imap_open($hostnameImap, $request['username'], $request['password']);
                    //error_log('Parametros conexión IMAP: Host: '.$request['password'].' Usuario: '.$request['username']);
                    ['client' => $mbox, 'debug' => $imapDebug] = $this->makeImapClient($request['username'], $request['password']);

                    try {
                        $mbox->connect();
                    } catch (\Throwable $th) {
                        Yii::error("Error de conexión IMAP para el usuario {$request['username']}: " . $th->getMessage(), 'imap_connection');
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión ** ' . $th->getMessage(),
                            'data' => [
                                'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión ** ' . $th->getMessage(),
                                'imap_params' => $imapDebug,
                            ],
                            'status' => 401,
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['LoginMail'].' con el correo: '.$request['username'], // texto para almacenar en el evento
                        [],
                        [], //Data
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/

                    $mbox->disconnect();
                    $dataEmail = [
                        'username' => $request['username'],
                        'password' => $request['password'],
                    ];
                    $dataEmailEncrypt = HelperEncryptAes::encrypt($dataEmail, false);

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => 'Ok',
                        'data'  => $dataEmailEncrypt['encrypted'],
                        'userLoginApp' => Yii::$app->user->identity->username,
                        'mailBox' => Yii::$app->params['bandejaPrincipal'],
                        'connection' =>  true,
                        'status'  => 200,
                        'dataEmail'  => $dataEmail,
                    ];

                    return HelperEncryptAes::encrypt($response, true);

                } catch (\Throwable $th) {

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [$th->getMessage()]],
                        'connection' => false,
                        'status' => 401,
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
     * Action que muestra todos los correos electronicos de la cuanta con la que se autenticaron 
     * @param username = 'corro@correo';
     * @param password = 'password del correo';
    */
    public function actionReceivingMail()
    {
        $tiempoInicial = microtime(true);
        $maxExecutionTimeEmail = Yii::$app->params['maxExecutionTimeEmail'];
        ini_set('max_execution_time', $maxExecutionTimeEmail);
        ini_set('memory_limit', '3073741824');
        set_time_limit($maxExecutionTimeEmail);

        if (HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmail'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            //$jsonSend = Yii::$app->request->getBodyParam('jsonSend');
            $requestRaw = Yii::$app->request->get('request');
            $jsonSend = HelperEncryptAes::decryptGET($requestRaw, true);

            if (!empty($requestRaw)) {
                //*** Inicio desencriptación POST, PUT ***//
                $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
                if ($jsonSend['status'] == true) {
                    //$request = $decrypted['request'];
                    $request = $jsonSend['request'];
                }else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                //*** Fin desencriptación POST, PUT ***//
            }

            if(isset($request['dataEmail'])){                
                $dataEmailDecrypted = HelperEncryptAes::decrypt($request['dataEmail']['data'], false);
                if ($dataEmailDecrypted['status'] == false) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $authUser = [
                    'username' => $dataEmailDecrypted['request']['username'],
                    'password' => $dataEmailDecrypted['request']['password'],
                ];
            }else{                
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            /***** Validacion datos de configuracion imap *****/
            $total = ngConfigs::find()->where(['module' =>  'radicacion'])->count();
            $type = ngConfigs::findOne(['name' =>  'ImapTypeAuthentication'])->value;

            if ($total == 6 && !is_null($type)) {
                if ($type == "plain" && ngConfigs::findOne(['name' =>  'ImapAuthenticationOnP'])->value == 'true'){
                    $hostnameImap = "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}";
                    $imapPathDefault = "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}INBOX";
                    

                }
                else {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'verificar configuracion de Imap'),
                        'data' => ['error' => [ Yii::t('app', 'la configuracion esta determinada por Oauth2')]],
                        'status'  => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

            } else {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'verificar configuracion de Imap'),
                    'data' => ['error' => [ Yii::t('app', 'verificar configuracion de Imap')]],
                    'status'  => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            /** Fin Validar si el dominio es aceptado por el sistema */
            /***** Fin Validacion datos de conexion Imap y dominio *****/

            $dataList = [];
            $adjuntos = [];

            //Se reitera el $request y obtener la informacion retornada
            $dataWhere = [];
            if (is_array($request) && isset($request['filterOperation'])) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {
    
                        if ($key == 'mailBox') {
                            $request['mailBox'] = $info;
                        } else {
                            //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                            if ($key == 'SINCE' || $key == 'BEFORE') {
                                if( isset($info) && $info !== null && trim($info) !== ''){
                                    $dataWhere[$key] =  date( "d M Y", strToTime(trim($info)) );
                                }
                            } else {
                                if( isset($info) && !empty($info) ){
                                    $dataWhere[$key] = $info;
                                }
                            }
                        }

                    }
                }
            }

            /** Obtener el nombre de la bandeja consultada */
            $arrayMailBoxNames = Yii::t('app', 'arrayMailBoxNames');
            if (isset($request['mailBox']) && !empty($request['mailBox'])) {
                $imapPath = is_array($request['mailBox']) ? ($request['mailBox']['path'] ?? reset($request['mailBox'])) : $request['mailBox'];
                $imapPath = trim($imapPath);
                if ($imapPath == $imapPathDefault) {
                    $mailBoxName = 'Entrada';
                } else {
                    if (strpos($imapPath, $hostnameImap) === false) {
                        $mailBoxName = explode('/', $imapPath);
                        $mailBoxName = end($mailBoxName);
                        $mailBoxName = $arrayMailBoxNames[$mailBoxName] ?? $mailBoxName;
                    } else {
                        $mailBoxName = explode($hostnameImap, $imapPath);
                        $mailBoxName = end($mailBoxName);
                        $mailBoxName = $arrayMailBoxNames[$mailBoxName] ?? $mailBoxName;
                    }
                }
            } else {
                $imapPath = $imapPathDefault;
                $mailBoxName = $arrayMailBoxNames['Entrada'];
            }

            /** Conexion inicial para obtener el listado de bandejas */
            //$mbox = imap_open($hostnameImap, $authUser['username'], $authUser['password']);            
            //$folders = imap_listmailbox($mbox, $hostnameImap, '*');

            ['client' => $mbox, 'debug' => $imapDebug] = $this->makeImapClient($authUser['username'], $authUser['password']);
            
            try {
                $mbox->connect();

            } catch (Throwable $th) {
                
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión -+-+ '  . $th->getMessage(),
                    'data' => [
                        'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión ' . $th->getMessage(),
                        'imap_params' => $imapDebug,
                    ],
                    'status' => 401,
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            try{
                $folders = $mbox->getFolders(false);
            }catch(\Error $e){
                error_log('error para obtener los folders'.$e->getMessage());
            }
            
            $foldersList = [];
            foreach ($folders as $folder) {
                $folderPath = $folder->path;
                if ($folderPath == $imapPathDefault) {
                    $folderName = $arrayMailBoxNames['Entrada'];
                } else {
                    if (strpos($folderPath, $hostnameImap) === false) {
                        $folderName = $folderPath;
                        $folderName = $arrayMailBoxNames[$folderName] ?? $folderName;
                    } else {
                        $folderName = explode($hostnameImap, $folderPath);
                        $folderName = end($folderName);
                        $folderName = $arrayMailBoxNames[$folderName] ?? $folderName;
                    }
                }
                $foldersList[] = ['label' => $folderName, 'value' => $folder ];
            }

            $formType = HelperDynamicForms::createDataForForm('indexRadicacionEmail');
            $formType['schema'][0]['fieldArray']['fieldGroup'][0]['templateOptions']['options'] = $foldersList;
            $formType['schema'][0]['fieldArray']['fieldGroup'][0]['defaultValue'] = $imapPathDefault;
            /** Fin Conexion inicial para obtener el listado de bandejas */

            /** Consulta de correos radicados con la bandeja y el usuario actual */
            $radiCorreosRadicados = RadiCorreosRadicados::find()->select(['idCorreo'])
                ->where(['bandeja' => $imapPath, 'email' => $authUser['username']])
                ->all();
            $arrayRadiCorreosRadicados = [];
            foreach ($radiCorreosRadicados as $row) {
                $arrayRadiCorreosRadicados[] = $row->idCorreo;
            }
            /** Fin Consulta de correos radicados con la bandeja y el usuario actual */
    
            $criterioBusqueda = [];
            $criterioBusquedaString = '';
            // Si no llegan criterios de busqueda, por defecto se pasa SINCE para que muestre los correos que llegaron desde la fecha predeterminada.
            $dateInitDefault = Carbon::now()->subDays(1);

            if (count($dataWhere) > 0) {

                if (!array_key_exists('SINCE', $dataWhere)) {
                    $criterioBusquedaString .= " SINCE \"$dateInitDefault\""; //Fecha inicial
                    $criterioBusqueda[] = ['SINCE' => $dateInitDefault];
                }

                //Se reitera $dataWhere criterios por los que se puede buscar en la bandeja de correos
                foreach ($dataWhere as $field => $value) {
                    if ($field == 'BEFORE') {
                        $value = Carbon::createFromFormat('d M Y', $value)->addDay();
                    }
                    if ($field == 'SINCE') {
                        $value = Carbon::createFromFormat('d M Y', $value);
                    }
                    $criterioBusquedaString .= $field . ' "' . $value . '" ';
                    $criterioBusqueda[] = [$field => $value];
                }

            } else {
                $criterioBusquedaString .= " SINCE \"$dateInitDefault\" "; //Fecha inicial
                $criterioBusqueda[] = ['SINCE' => $dateInitDefault];
            }

            /** Rango de fecha consultadas */
            $fechaActual = date('d-m-Y H:i:s');
            $desde = (isset($dataWhere['SINCE'])) ? date("d-m-Y", strtotime($dataWhere['SINCE'])) : date("d-m-Y", strtotime($dateInitDefault));
            $hasta = (isset($dataWhere['BEFORE'])) ? date("d-m-Y", strtotime($dataWhere['BEFORE'])) : date("d-m-Y");
            $initCardHeaderTitle = Yii::t('app', 'Listado de correos (Desde') . ': ' . $desde . ', ' . Yii::t('app', 'Hasta') . ': ' . $hasta . ')';
            $initCardHeaderTitle .= Yii::t('app', ', fecha y hora de consulta: (') . $fechaActual . ')';

            $criterioBusquedaString = trim($criterioBusquedaString);

            $mailBoxParts = explode('}', $imapPath);
            $mailBoxFolderName = end($mailBoxParts);

            $folder = $mbox->getFolderByPath($imapPath)
                ?? $mbox->getFolderByName($mailBoxFolderName)
                ?? $mbox->getFolderByName(strtoupper($mailBoxFolderName))
                ?? $mbox->getFolderByPath($mailBoxFolderName);

            if ($folder === null) {
                Yii::$app->response->statusCode = 200;
                return HelperEncryptAes::encrypt([
                    'message' => 'Error en validación',
                    'data'    => ['error' => ["La bandeja de correo '{$mailBoxFolderName}' no fue encontrada."]],
                    'status'  => 322,
                ], true);
            }

            $query = $folder->query()->setFetchBody(true)->setFetchOrder("desc")->softFail();

            if (!empty($criterioBusqueda)) {
                $mails = $query->where($criterioBusqueda)->get();
            } else {
                $mails = $query->since(Carbon::now()->subDays(1))->get();
            }

            $countMailIds = count($mails);
            $countMailProcessed = 0;
            $countMailNoProcessed = 0;

            foreach ($mails as $mailInfo) {
                if ($mailInfo->hasAttachments() || str_contains($mailInfo->getAttributes()['content_type'][0], 'multipart/mixed')) {
                    $attachments = 'Si';
                } else {
                    $attachments = 'No';
                }

                $fromAddress = trim($mailInfo->getAttributes()['uid']);
                if ($fromAddress !== "" && !empty($fromAddress)) {
                    $countMailProcessed++;

                    $mailDate = static::getReceivedDate($mailInfo);

                    $dataList[] = array(
                        'id' => $mailInfo->getAttributes()['uid'],
                        'fromName' => self::parseEmailText($mailInfo->getFolder()->name),
                        'fromAddress' => self::parseEmailText($mailInfo->getFrom()[0]->mail),
                        'subject' => self::parseEmailText($mailInfo->get("subject")->toString()),
                        'date' => $mailDate,
                        'attachment' => [],
                        'hasAttachment' => $attachments,
                        'isCorreoRadicado' => (in_array($mailInfo->uid, $arrayRadiCorreosRadicados)) ? 'Si' : 'No',
                        'NameAndAddress' => self::parseEmailText($mailInfo->getFrom()[0]->personal),
                        'status' => 10,
                        'statusText' => 'Activo',
                        'rowSelect' => false,
                        'idInitialList' => 0,
                        'mailBoxName' => $mailBoxName,
                    );
                }
            }

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */

            $mbox->disconnect();
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => $formType,
                'infoMailCount' => [
                    'countMailIds'         => $countMailIds ?? 0,
                    'countMailProcessed'   => $countMailProcessed ?? 0,
                    'countMailNoProcessed' => 0,
                ],
                //'folders' => $folders, // Solo para debug
                //'foldersList' => $foldersList, // Solo para debug
                'initCardHeaderTitle' => $initCardHeaderTitle,
                'fechaActual' => $fechaActual,
                'mailBox' => $imapPath,
                'status' => 200,
                'criterioBusqueda' => $criterioBusquedaString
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

    /**
     * Action que devuelve para los correos si ya se radicaron.
     */
    public function actionIsCorreoRadicado()
    {
        if (!HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmailOauth'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
        if (empty($jsonSend)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'emptyJsonSend'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        //*** Inicio desencriptación POST, PUT ***//
        $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
        if (!$decrypted['status']) {
            Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            $response = [
                'message' => Yii::t('app', 'errorDesencriptacion'),
                'data' => Yii::t('app', 'errorDesencriptacion'),
                'status' => Yii::$app->params['statusErrorEncrypt'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $request = $decrypted['request'];
        //*** Fin desencriptación POST, PUT ***//

        if (!isset($request['dataEmail'])) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'emptyJsonSend'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $dataEmailDecrypted = HelperEncryptAes::decrypt($request['dataEmail']['data'], false);
        if (!$dataEmailDecrypted['status']) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $emailIds = $request['emailIds'];
        $mailBox = $request['mailBox'];
        $email = $dataEmailDecrypted['request']['username'];

        $radiCorreosRadicados = RadiCorreosRadicados::find()->select(['idCorreo'])
            ->where(['idCorreo' => $emailIds, 'bandeja' => $mailBox, 'email' => $email])
            ->indexBy('idCorreo')
            ->all();

        foreach ($emailIds as $emailId) {
            $dataList[$emailId] = isset($radiCorreosRadicados[$emailId]) ? 'Si' : 'No';
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function validateEncodingDomain($correo = null)
    {
        $domain = ngConfigs::findOne(['name' =>  'ImapAuthenticationDomainP'])->value;
        $explodeCorreo = explode('@', $correo);

        if ($domain == $explodeCorreo[1] ) {
            return true;
        } else {
            return false;
        }
        
    }

    public function validatePathExceptionsDomain()
    {
        $domain = explode(".", ngConfigs::findOne(['name' =>  'ImapAuthenticationDomainP'])->value);
        if ($domain[0] == "gmail"){
            $value = [
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}[Gmail]/Todos",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}[Gmail]/Borradores"
            ];
            return $value;

        } elseif ($domain[0] == "skinatech" or $domain[0]) {
            $value = [
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Templates",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Junk",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Drafts"
            ];
            return $value;
        } else {
            $value =[
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Notes",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Outbox",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Junk",
                "{".ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value. ":".ngConfigs::findOne(['name' =>  'ImapAuthenticationPortP'])->value. "/".ngConfigs::findOne(['name' =>  'ImapAuthenticationTlsP'])->value."}Drafts"
            ];
            return $value;
        }
    }

    /** 
     * Action que lee el correo seleccionado y con el ID muestra la información de su contenido para pasarlo al 
     * formulario de radicación.
     * @param id = mailId; 
     * @param username = 'corro@correo';
     * @param password = 'password del correo';
     * */
    public function actionReadEmailContent()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmail'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            //$jsonSend = Yii::$app->request->getBodyParam('jsonSend');
            $requestRaw = Yii::$app->request->get('request');
            $jsonSend = HelperEncryptAes::decryptGET($requestRaw, true);

            if (!empty($requestRaw)) {
                //*** Inicio desencriptación POST, PUT ***//
                $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
                if ($jsonSend['status'] == true) {
                    //$request = $decrypted['request'];
                    $request = $jsonSend['request'];
                }else {
                    Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
                    $response = [
                        'message' => Yii::t('app', 'errorDesencriptacion'),
                        'data' => Yii::t('app', 'errorDesencriptacion'),
                        'status' => Yii::$app->params['statusErrorEncrypt'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                //*** Fin desencriptación POST, PUT ***//
            }

            if(isset($request['dataEmail'])){
                $dataEmailDecrypted = HelperEncryptAes::decrypt($request['dataEmail']['data'], false);
                if ($dataEmailDecrypted['status'] == false) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $authUser = [
                    'username' => $dataEmailDecrypted['request']['username'],
                    'password' => $dataEmailDecrypted['request']['password'],
                ];
            }else{
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $mailId = $request['id'];
            $mailBox = $request['mailBox'];
            $mailBox = is_array($mailBox) ? ($mailBox['path'] ?? reset($mailBox)) : $mailBox;
            $imapPath = trim($mailBox);
            $mailBoxName = explode('}', $imapPath);
            $mailBoxName = end($mailBoxName);

            ['client' => $mbox, 'debug' => $imapDebug] = $this->makeImapClient($authUser['username'], $authUser['password']);

            try {
                $mbox->connect();
            } catch (\Throwable $th) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión',
                    'data' => [
                        'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión',
                        'imap_params' => $imapDebug,
                    ],
                    'status' => 401,
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $folder = $mbox->getFolderByPath($imapPath)
                ?? $mbox->getFolderByName($mailBoxName)
                ?? $mbox->getFolderByName(strtoupper($mailBoxName))
                ?? $mbox->getFolderByPath($mailBoxName);

            if ($folder === null) {
                Yii::$app->response->statusCode = 200;
                return HelperEncryptAes::encrypt([
                    'message' => 'Error en validación',
                    'data'    => ['error' => ["La bandeja de correo '{$mailBoxName}' no fue encontrada."]],
                    'status'  => 322,
                ], true);
            }

            $query = $folder->query();
            $message = $query->getMessage($mailId);

            $mailBody = '';
            $message->parseBody();

            if ($message->hasHTMLBody() && $message->hasTextBody()) {
                $vistaDisponible = 'Texto y Html';
                $isBodyHtml = true;
                $mailBody = $message->getHTMLBody();
            } elseif ($message->hasHTMLBody()) {
                $mailBody = $message->getHTMLBody();
                $vistaDisponible = 'Html';
                $isBodyHtml = true;
            } elseif ($message->hasTextBody()) {
                $vistaDisponible = 'Texto';
                $isBodyHtml = false;
                $mailBody = str_replace("\n", '<br>', $message->getTextBody());
            }

            $attachmentsDir = Yii::getAlias('@webroot') . "/tmp_mail";

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                'Visualización de correo',
                Yii::$app->params['eventosLogText']['ViewMail'] . $mailId .  ' de la bandeja ' . $mailBoxName . ' del correo ' . $authUser['username'], //texto para almacenar en el evento
                [], //DataOld
                [], //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            // Devuelve archivos adjuntos de correo si hay alguno o si no hay una matriz vacía
            $attachments = $message->getAttachments();
            $adjuntos = [];
            $urlAdjuntos = [];
            foreach ($attachments as $attachment) {
                if (preg_match('/<img.*src="cid:(' . $attachment->getAttributes()['id'] . ')"/', $mailBody)) {
                    $imageBodyFile = $attachment->getContent();
                    $imageBodyBase64 = base64_encode($imageBodyFile);
                    $mailBody = preg_replace('/<img src="(cid:' . $attachment->getAttributes()['id'] . ')"/', '<img src=data:image/png;base64,' . $imageBodyBase64, $mailBody);
                } else {
                    $urlAdjuntos[$attachment->getName()] = base64_encode($attachment->getContent());
                    $adjuntos[] = $attachment->getName();
                    $attachment->save($attachmentsDir);
                }
            }
            $attachmentString = implode(', ', $adjuntos);

            $mailTime = strtotime($message->getAttributes()['date']->toDate()->setTimezone(Yii::$app->params['imapOptions']['timezone']));
            $mailDate = date('Y-m-d H:i:s', $mailTime);

            $data = [
                'mailId' => $mailId,
                'nombreCliente' => self::parseEmailText($message->get("fromName")->toString()),
                'correoElectronicoCliente' => self::parseEmailText($message->get("fromAddress")->toString()),
                'idCgMedioRecepcion' => Yii::$app->params['CgMedioRecepcionNumber']['correosElectronicos'],
                'asuntoRadiRadicado' => self::parseEmailText($message->get("subject")->toString()),
                'attachment' => $adjuntos,
                'urlAttachment' => $urlAdjuntos,
                'attachmentString' => $attachmentString,
                'date' => $mailDate,
                'isBodyHtml' => $isBodyHtml,
                'mailBody' => $mailBody,
                'vistaDisponible' => $vistaDisponible,
            ];

            $mbox->disconnect();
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
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Construye un Webklex IMAP Client usando los parámetros del servidor
     * almacenados en ngConfigs. Normaliza el valor de cifrado desde el
     * formato php-imap (ej: "ssl/novalidate-cert") al formato webklex.
     *
     * @return array{client: \Webklex\PHPIMAP\Client, debug: array}
     */
    private function makeImapClient(string $username, string $password): array
    {
        $host        = ngConfigs::findOne(['name' => 'ImapAuthenticationServerP'])->value;
        $port        = (int)ngConfigs::findOne(['name' => 'ImapAuthenticationPortP'])->value;
        $encryptionRaw   = ngConfigs::findOne(['name' => 'ImapAuthenticationTlsP'])->value;
        
        // Convertimos a minúsculas y separamos por las barras '/'
        $ngEncParts = array_map('trim', explode('/', strtolower($encryptionRaw)));

        // 1. Detectar si requiere validar certificado
        $ngValidateCert = in_array('novalidate-cert', $ngEncParts) ? false : Yii::$app->params['imapOptions']['provider']['validate_cert'];

        // 2. Buscar el tipo de cifrado correcto dentro del array
        $ngEncryption = false; // Valor por defecto
        
        // Lista de cifrados válidos que tu librería reconoce
        $validEncryptions = ['ssl', 'tls', 'starttls']; 
        
        foreach ($ngEncParts as $part) {
            if (in_array($part, $validEncryptions)) {
                $ngEncryption = $part;
                break;
            }
        }

        // Mantener compatibilidad si explícitamente dice 'false', 'none' o viene vacío
        if ($ngEncryption === 'false' || $ngEncryption === 'none' || $ngEncryption === '') {
            $ngEncryption = false;
        }

        $ngAuthParam = Yii::$app->params['imapOptions']['provider']['authentication'] ?? '';
        $ngAuthentication = ($ngAuthParam !== '' && $ngAuthParam !== null) ? $ngAuthParam : null;

        $debug = [
            'host'          => $host,
            'port'          => $port,
            'encryption_raw'=> $encryptionRaw,
            'encryption'    => $ngEncryption, // Ahora valdrá 'ssl' en lugar de 'imap'
            'validate_cert' => $ngValidateCert,
            'authentication'=> $ngAuthentication,
        ];

        error_log('[IMAP makeImapClient] ' . json_encode($debug));

        $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
        $client = $cm->make([
            'host'          => $host,
            'port'          => $port,
            'encryption'    => $ngEncryption,
            'validate_cert' => $ngValidateCert,
            'username'      => $username,
            'password'      => $password,
            'protocol'      => Yii::$app->params['imapOptions']['provider']['protocol'],
            'authentication'=> $ngAuthentication,
        ]);

        return ['client' => $client, 'debug' => $debug];
    }

    static function parseEmailText($text)
    {
        $newText = $text;
        try {
            // Normalizar encoded-words consecutivos sin espacio (ej: ?==?utf-8?)
            $normalized = preg_replace('/\?=\s*=\?/', '?= =?', $text);
            $decoded = mb_decode_mimeheader($normalized);
            if ($decoded !== false && $decoded !== $normalized) {
                return $decoded;
            }
            $newText = iconv_mime_decode($normalized, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (empty($newText)) {
                $newText = $text;
            }
        } catch (Throwable $th) {
            error_log($th->getMessage());
        }
        return $newText;
    }

    private static function getReceivedDate(\Webklex\PHPIMAP\Message $message)
    {
        try {
            $receivedHeaders = $message->getHeader()->get('received');

            // El último encabezado 'Received' es el añadido por nuestro servidor, el más fiable.
            $lastReceivedHeader = is_array($receivedHeaders) ? end($receivedHeaders) : $receivedHeaders;

            // Se intenta obtener la fecha del header
            $pattern = '/\b\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{4}\s+\d{2}:\d{2}(?::\d{2})?\s+[+-]\d{4}/';
            if ($lastReceivedHeader && preg_match($pattern, (string) $lastReceivedHeader, $matches)) {
                $date = Carbon::parse(trim($matches[0]));
            }
        } catch (\Exception $e) {
            // No se lograr obtener fecha de received, por lo que se usa header Date
        }

        if (!isset($date)) { // Si no se obtiene la de fecha de received, se usa date
            $date = $message->date->toDate();
        }

        return $date->setTimezone(Yii::$app->params['imapOptions']['timezone'])->format('Y-m-d H:i:s');
    }
}
