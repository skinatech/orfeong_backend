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
use unyii2\imap\ImapConnection;
use unyii2\imap\Mailbox;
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
use api\models\CgEstados;
use api\models\ngConfigs;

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
class RadicacionEmailOauthController extends Controller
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
                //'only' => ['create', 'index', 'update'],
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
                    'login-email-oauth' => ['OPTIONS','POST']
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
        $oauthConfig = ngConfigs::find()->select(['name', 'value'])->where(['module' => 'oauth'])->asArray()->all();
    }
    
    public function actionLoginEmailOauth()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        $request = HelperEncryptAes::decrypt($jsonSend, true);

        
        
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
                        
                        if ($type != "plain" && ngConfigs::findOne(['name' =>  'ImapAuthenticationOnP'])->value == 'true'){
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
                    $host = ngConfigs::findOne(['name' =>  'ImapAuthenticationServerP'])->value;

                    $password = '';
                    $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
                    $mbox = $cm->make([
                        'host'          => $host,
                        'port'          => Yii::$app->params['imapOptions']['provider']['port'],
                        'encryption'    => Yii::$app->params['imapOptions']['provider']['encryption'],
                        'validate_cert' => Yii::$app->params['imapOptions']['provider']['validate_cert'],
                        'username'      => $request['username'],
                        'password'      => $request['password'],
                        'protocol'      => Yii::$app->params['imapOptions']['provider']['protocol'],
                        'authentication'=> Yii::$app->params['imapOptions']['provider']['authentication']
                    ]);
                    
                    try {
                        $mbox->connect();
        
                    } catch (Throwable $th) {
                        
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión ** '  . $th->getMessage(),
                            'data' => [
                                'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión ** ' . $th->getMessage(),
                            ],
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    //$mbox->disconnect();
                    //$modelUser = User::findOne(['email' => $request['username']]);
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
                    ];
                    return HelperEncryptAes::encrypt($response, true);

                } catch (Throwable $th) {
                    
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [Yii::t('app', $th->getMessage())]], 
                        'connection' =>  false,
                        // 'imap_errors'=> imap_errors(),
                        // 'imap_alerts' => imap_alerts(),
                        // '$th' => $th->getMessage(),
                        //'status'  => Yii::$app->params['statusErrorValidacion'],
                        'status'  => 401,   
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
     * retornar el listado de correos
     * @param mixed $request
     * @return array{decrypted: mixed, encrypted: string, loggedIn: bool|mixed|array{decrypted: mixed, encrypted: string, loggedIn: mixed}|array{encrypted: string}}
     */
    public function actionReceivingMail($request)
    {
        $tiempoInicial = microtime(true);
        $maxExecutionTimeEmail = Yii::$app->params['maxExecutionTimeEmail'];
        ini_set('max_execution_time', $maxExecutionTimeEmail);
        ini_set('memory_limit', '3073741824');
        set_time_limit($maxExecutionTimeEmail);
       
        if (HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmailOauth'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            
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
           
            if(isset($request['dataEmail'])) {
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
            } else {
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
               if ($type != "plain" && ngConfigs::findOne(['name' =>  'ImapAuthenticationOnP'])->value == 'true'){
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
                   'message' => Yii::t('app', 'verificar configuracion de Imap ---'),
                   'data' => ['error' => [ Yii::t('app', 'verificar configuracion de Imap ---')]],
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
                                if( isset($info) && !empty(trim($info)) ){
                                    $dataWhere[$key] = $info;
                                }
                            }
                        }

                    }
                }
            }

            /** Obtener el nombre de la bandeja consultada */
            $arrayMailBoxNames = Yii::t('app', 'arrayMailBoxNames');
            
            if (isset($request['mailBox']['path']) && trim($request['mailBox']['path']) != '') {
                $imapPath = $request['mailBox']['path'];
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
            
            $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
            
            $mbox = $cm->make([
                'host'      => Yii::$app->params['imapOptions']['provider']['host'],
                'port'      => Yii::$app->params['imapOptions']['provider']['port'],
                'encryption'    => Yii::$app->params['imapOptions']['provider']['encryption'],
                'validate_cert' => Yii::$app->params['imapOptions']['provider']['validate_cert'],
                'username'      => $authUser['username'],
                'password'      => $authUser['password'],
                'protocol'      => Yii::$app->params['imapOptions']['provider']['protocol'],
                'authentication'=> Yii::$app->params['imapOptions']['provider']['authentication'],
                
            ]);
            
            try {
                $mbox->connect();

            } catch (Throwable $th) {
                
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión -+-+ '  . $th->getMessage(),
                    'data' => [
                        'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión ' . $th->getMessage()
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
            $dateInitDefault = \Carbon\Carbon::now()->subDays(1);
            
            if(count($dataWhere) > 0){
                
                if (!array_key_exists('SINCE', $dataWhere)) {
                    $criterioBusquedaString .= " SINCE \"$dateInitDefault\""; //Fecha inicial
                    $criterioBusqueda[] = ['SINCE' => $dateInitDefault]; //Fecha inicial
                }

                //Se reitera $dataWhere criterios por los que se puede buscar en la bandeja de correos
                foreach ($dataWhere as $field => $value) {
                    if ($field == 'BEFORE') {
                        $value = Carbon::createFromFormat('d M Y', $value)->addDay();
                    }
                    if ($field == 'SINCE') {
                        $value = Carbon::createFromFormat('d M Y', $value);
                    }
                    if ($field == 'SUBJECT') {
                        $pos['a'] = strpos($value, 'á');
                        $pos['e'] = strpos($value, 'é');
                        $pos['i'] = strpos($value, 'í');
                        $pos['o'] = strpos($value, 'ó');
                        $pos['u'] = strpos($value, 'ú');
                        $pos['A'] = strpos($value, 'Á');
                        $pos['E'] = strpos($value, 'É');
                        $pos['I'] = strpos($value, 'Í');
                        $pos['O'] = strpos($value, 'Ó');
                        $pos['U'] = strpos($value, 'Ú');
                        $minVal = 0;
                        $strPos = false;
                        asort($pos);
                        
                        foreach($pos as $key => $val){
                            if($val == false){
                                continue;
                            }elseif(is_integer($val)){
                                $strPos = $val;
                            }
                        }
                        
                        if($strPos){
                            $value = substr($value, 0, $strPos);
                        }
                        $value = mb_convert_encoding(utf8_decode($value), 'UTF7-IMAP', 'ISO-8859-1');
                    }
                    if ($field == 'BODY') {
                        $pos['a'] = strpos($value, 'á');
                        $pos['e'] = strpos($value, 'é');
                        $pos['i'] = strpos($value, 'í');
                        $pos['o'] = strpos($value, 'ó');
                        $pos['u'] = strpos($value, 'ú');
                        $pos['A'] = strpos($value, 'Á');
                        $pos['E'] = strpos($value, 'É');
                        $pos['I'] = strpos($value, 'Í');
                        $pos['O'] = strpos($value, 'Ó');
                        $pos['U'] = strpos($value, 'Ú');
                        $minVal = 0;
                        $strPos = false;
                        asort($pos);
                        
                        foreach($pos as $key => $val){
                            if($val == false){
                                continue;
                            }elseif(is_integer($val)){
                                $strPos = $val;
                            }
                        }
                        
                        if($strPos){
                            $value = substr($value, 0, $strPos);
                        }
                        $value = mb_convert_encoding(utf8_decode($value), 'UTF7-IMAP', 'ISO-8859-1');
                    }
                    $criterioBusquedaString .= $field .' "'.utf8_encode($value).'" ';
                    $criterioBusqueda[] = [ $field => $value ];
                }
                
            }else{
                $criterioBusquedaString .= " SINCE \"$dateInitDefault\" "; //Fecha inicial
                $criterioBusqueda[] = ['SINCE' => $dateInitDefault];
            }

            if(isset($criterioBusqueda['folder'])){
                $folderString = $criterioBusqueda['folder'];
                $criterioBusquedaString .= " FOLDER \"$folderString\" ";
                $folder = $mbox->getFolderByPath($criterioBusqueda['folder']);
            }else{
                $criterioBusquedaString .= " FOLDER \"INBOX\" ";
                $folder = $mbox->getFolderByPath('INBOX');
            }
            //return json_encode($criterioBusqueda);
            $query = $folder->query()->setFetchBody(true)->setFetchOrder("desc")->softFail();

            if(!empty($criterioBusqueda)){
                $mails = $query->where($criterioBusqueda)->get();
            }else{
                $mails = $query->since(\Carbon\Carbon::now()->subDays(1))->get();
            }

            /** Rango de fecha consultadas */
            $fechaActual = date('d-m-Y H:i:s');
            $desde = ( isset($dataWhere['SINCE']) )  ? date( "d-m-Y", strToTime($dataWhere['SINCE']) )  : date( "d-m-Y", strToTime( $dateInitDefault) );
            $hasta = ( isset($dataWhere['BEFORE']) ) ? date( "d-m-Y", strToTime($dataWhere['BEFORE']) ) : date( "d-m-Y");
            $initCardHeaderTitle =  Yii::t('app', 'Listado de correos (Desde') . ': ' . $desde . ', ' . Yii::t('app', 'Hasta') . ': ' . $hasta . ')'; 
            $initCardHeaderTitle.= Yii::t('app', ', fecha y hora de consulta: (') . $fechaActual . ')';

            //$countMailIds = count($email); // Cantidad de correos según criteria
            $countMailIds = count($mails);
            $countMailProcessed = 0; // Cantidad de correos procesados
            $countMailNoProcessed = 0; // Cantidad de correos NO procesados

            $mailsInfo = $mails;
            $testAttributes = [];

            foreach ($mailsInfo as $mailInfo) {
                // $headers = $mailInfo->getHeaders();
                $attachments2 = [];
                $attachs = $mailInfo->getAttachments();
                foreach ($attachs as $attach) {
                    $attachments2[] = [
                        'filename' => $attach->getName(),
                        'mime'     => $attach->getMimeType(),
                    ];
                }
                // Verificar si existe el encabezado que indica archivos adjuntos
                if ($mailInfo->hasAttachments() || str_contains($mailInfo->getAttributes()['content_type'][0], 'multipart/mixed')) {    
                    // El correo tiene archivos adjuntos
                   $attachments = 'Si';
                } else {
                    // El correo no tiene archivos adjuntos
                    $attachments = 'No';
                }
                // $uid = $mailInfo->getAttributes()['uid'];
                // $attachmentinfo =  $folder->query()->whereUid($uid)->setFetchBody(true)->get()->first();
                $fromAddress = trim($mailInfo->getAttributes()['uid']);
                if($fromAddress !== "" && !empty($fromAddress)) {
                    $countMailProcessed++;

                    $mailDate = static::getReceivedDate($mailInfo);
                    
                    $dataList[] = array(
                        'id' => $mailInfo->getAttributes()['uid'],
                        'fromName' => self::parseEmailText($mailInfo->getFolder()->name),
                        'fromAddress' => self::parseEmailText($mailInfo->getFrom()[0]->mail),
                        'subject' => self::parseEmailText($mailInfo->get("subject")->toString()),
                        'date' => $mailDate,
                        'attachment' => $attachments2, 
                        'hasAttachment' =>  $attachments,
                        'isCorreoRadicado' => (in_array($mailInfo->uid, $arrayRadiCorreosRadicados)) ? 'Si' : 'No',
                        'NameAndAddress' => self::parseEmailText($mailInfo->getFrom()[0]->personal),
                        'status' => 10,
                        'statusText' => 'Activo',
                        'rowSelect' => false,
                        'idInitialList' => 0,
                        'mailBoxName' => self::parseEmailText($mailInfo->getFolder()->name),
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
                    'countMailIds'         => $countMailIds,
                    'countMailProcessed'   => $countMailProcessed,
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
     * Action que lee el correo seleccionado y con el ID muestra la información de su contenido para pasarlo al 
     * formulario de radicación.
     * @param id = mailId; 
     * @param username = 'corro@correo';
     * @param password = 'password del correo';
     * */
    public function actionReadEmailContent($request)
    {
        if(HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmailOauth'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
        //if(true){
            if (!empty($request)) {
                //*** Inicio desencriptación GET ***//
                $decrypted = HelperEncryptAes::decryptGET($request, true);
                if ($decrypted['status'] == true) {
                    $request = $decrypted['request'];
                } else {
                    $request = '';
                }
            }
            // $jsonSend = Yii::$app->request->getBodyParam('jsonSend');

            // //*** Inicio desencriptación GET ***//
            // $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
            
            // if ($decrypted['status'] == true) {
            //     $request = $decrypted['request'];
            // } else {
            //     Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
            //     $response = [
            //         'message' => Yii::t('app', 'errorDesencriptacion'),
            //         'data' => Yii::t('app', 'errorDesencriptacion'),
            //         'status' => Yii::$app->params['statusErrorEncrypt'],
            //     ];
            //     return HelperEncryptAes::encrypt($response, true);
            // }
            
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

            $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
            $mbox = $cm->make([
                'host'      => Yii::$app->params['imapOptions']['provider']['host'],
                'port'      => Yii::$app->params['imapOptions']['provider']['port'],
                'encryption'    => Yii::$app->params['imapOptions']['provider']['encryption'],
                'validate_cert' => Yii::$app->params['imapOptions']['provider']['validate_cert'],
                'username'      => $authUser['username'],
                'password'      => $authUser['password'],
                'protocol'      => Yii::$app->params['imapOptions']['provider']['protocol'],
                'authentication'=> Yii::$app->params['imapOptions']['provider']['authentication']
            ]);
            
            try {
                $mbox->connect();

            } catch (\Throwable $th) {
            
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'No se pudo realizar la conexión IMAP. Vuelva iniciar sesión',
                    'data' => [
                        'error' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión'
                    ],
                    'status' => 401,
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            
            $mailId = $request['id'];
            $mailBox = $request['mailBox'];
            $mailBoxName = explode('}', $mailBox);
            $mailBoxName = end($mailBoxName);
            
            $folder = $mbox->getFolderByName(strtoupper($mailBoxName));
            
            $query = $folder->query();

            $message = $query->getMessage($mailId);
            
            $mailBody = '';
            $message->parseBody();

            if($message->hasHTMLBody() && $message->hasTextBody()){
                $vistaDisponible = 'Texto y Html';
                $isBodyHtml = true;
                $mailBody = $message->getHTMLBody();
            }elseif($message->hasHTMLBody()){
                $mailBody = $message->getHTMLBody();
                $vistaDisponible = 'Html';
                $isBodyHtml = true;
            }elseif($message->hasTextBody()) {
                $vistaDisponible = 'Texto';
                $isBodyHtml = false;
                $mailBody = str_replace("\n", '<br>', $message->getTextBody());
            }

            $folder = $message->getFolder();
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
            foreach ($attachments as $attachment) {                
                if(preg_match('/<img.*src="cid:('.  $attachment->getAttributes()['id'] . ')"/', $mailBody)){
                   
                    $imageBodyFile = $attachment->getContent();
                    $imageBodyBase64 = base64_encode($imageBodyFile);
                    
                    $mailBody = preg_replace('/<img src="(cid:'. $attachment->getAttributes()['id'] . ')"/', '<img src=data:image/png;base64,' . $imageBodyBase64, $mailBody);
                }else {
                    $adjuntos[] = $attachment->getName();
                    $attachment->save($attachmentsDir);
                }
            }
            $attachmentString = implode(', ', $adjuntos);

            //$attributes = $message->getAttributes();

            $mailTime = strtotime($message->getAttributes()['date']->toDate()->setTimezone(Yii::$app->params['imapOptions']['timezone']));
            $mailDate = date('Y-m-d H:i:s', $mailTime );
            
            $data = [
                'mailId' => $mailId,
                'nombreCliente' => self::parseEmailText($message->get("fromName")->toString()),
                'correoElectronicoCliente' => self::parseEmailText($message->get("fromAddress")->toString()),
                'idCgMedioRecepcion' => Yii::$app->params['CgMedioRecepcionNumber']['correosElectronicos'],
                'asuntoRadiRadicado' => self::parseEmailText($message->get("subject")->toString()),
                'attachment' => $adjuntos,
                'attachmentString' => $attachmentString,
                //'date' => date('Y-m-d H:i:s', isset($message->getAttributes()['date']) ? strtotime(preg_replace('/\(.*?\)/', '', Carbon::createFromFormat('Y-m-d H:i:s', $message->getAttributes()['date'], Yii::$app->params['imapOptions']['timezone']))) : time()),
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

    static function parseEmailText($text){
        $newText = $text;
        try{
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
        }catch(Throwable $th){
            error_log($th->getMessage());
        }
        return $newText;
    }

    private static function getReceivedDate(Message $message)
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
