<?php
namespace api\modules\version1\controllers;

use Yii;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;

use yii\web\Controller;

use api\components\HelperEncrypt;
use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\models\CgEstados;
use api\models\SolicitudFtp;
use api\models\ngConfigs;
use api\models\DocsDigitalizadosArchivoPlano;
use api\models\DocumentosDigitalizados;

class SftpController extends Controller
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
                'actions' => [],
            ],
        ];
    }
    
    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }
    
    /**
     * generar el cambio de contraseña en el usuario ftp
     * @param mixed $request
     * @return array{decrypted: mixed, encrypted: string, loggedIn: bool|mixed|array{decrypted: mixed, encrypted: string, loggedIn: mixed}|array{encrypted: string}}
     */
    public function actionSolicitarFtp($request)
    {
        //return Yii::$app->request->headers;
        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        //$request = $decrypted['request'];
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
        
        //validar si esta almacenado el usuario ftp en la configuración
        $userSftpConfig = ngConfigs::findOne(['module' => 'configuracion', 'name' => 'ftpUser']);

        if(empty($userSftpConfig)){

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => 'El usuario SFTP no está configurado. Por favor revise la configuración'],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        //verificar script de cambio contraseña para ftp
        
        $chpasswdFilePath = Yii::$app->params['sftp']['routeScriptFtp'];
        
        if(!Yii::$app->params['sftp']['passwordFtpdDevMode'] && !file_exists($chpasswdFilePath) && Yii::$app->params['sftp']['generatePasswordFtp']){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => 'El script de ejecución para cambio de contraseña no se encuentra en el servidor.'],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        $userSftp = $userSftpConfig->value ;
        // $passwordFtp = $this->getRandomPassword();
        $passwordFtp = '*U!97X8UxskC';
        $shellScript = "sudo $chpasswdFilePath ";
        $cmd = "$shellScript " . escapeshellarg($passwordFtp);
        
        if(!Yii::$app->params['sftp']['passwordFtpdDevMode'] && Yii::$app->params['sftp']['generatePasswordFtp']){
            
            try{

                exec($cmd,$output,$status);

            }catch(\Exception $e){
                error_log($e->getMessage());
            }
        }else{
            $status = Yii::$app->params['sftp']['statusInvalido'];
        }

        if(!($status == Yii::$app->params['sftp']['statusInvalido'])){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => ['No se pudo crear el usuario SFTP Consulte con el administrador.']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        $solicitudFtp = new SolicitudFtp();
        $solicitudFtp->usuarioFtp = $userSftp;
        $solicitudFtp->claveUsuarioFtp = $passwordFtp;
        $solicitudFtp->estadoSolicitudFtp = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        $solicitudFtp->procesoSolicitado = $request['id'];
        $solicitudFtp->rutaArchivo = Yii::$app->params['sftp']['routeUploadsFtp'];
        
        if(!$solicitudFtp->save()){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [json_encode($solicitudFtp->getErrors())]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        // cambiar el estado del archivo plano
        $id = $request['id'];

        $ddp = DocsDigitalizadosArchivoPlano::findOne($id);
        if($ddp){
            $ddp->estado = CgEstados::getCodigoEstado('documentoDigitalizadoArchivo','solicitudFtp');
            $ddp->save();
        }


        
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' =>  [
                'usuarioFtp' => $solicitudFtp->usuarioFtp,
                'claveUsuarioFtp' => $solicitudFtp->claveUsuarioFtp,
                'estadoSolicitudFtp' => $solicitudFtp->estadoSolicitudFtp
            ],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
    
    /**
     * Generar una secuencia de caracteres aleatorios
     * @param int $length
     * @return string
     */
    private function getRandomPassword(int $length = 12): string
    {
        // Caracteres permitidos (ajustable según tus necesidades)
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_-=+';
        
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[rand(0, strlen($chars) - 1)];
        }
        
        return $password;
    }
}

