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

namespace frontend\controllers;

use api\components\correo\HelperCorreoAsync;
use api\components\HelperBodega;
use Yii;
use yii\web\Controller;
use yii\web\UploadedFile;

use common\models\User;

use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\helpers\ArrayHelper;
use yii\helpers\FileHelper;

use api\components\HelperLog;
use api\components\HelperQueryDb;
use api\components\HelperRadicacion;

use api\models\CgEstados;
use api\models\Clientes;
use api\models\UserDetalles;
use api\models\NivelGeografico1;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\CgClasificacionPqrs;
use api\models\CgNumeroRadicado;
use api\models\CgTransaccionesRadicados;
use api\models\ClientesCiudadanosDetalles;
use api\models\GdTrdDependencias;
use api\models\GdTrdTiposDocumentales;
use api\models\RadiDetallePqrsAnonimo;
use api\models\RadiDocumentos;
use api\models\CgFormulariosPqrs;
use api\models\CgFormulariosPqrsDetalle;
use api\models\CgFormulariosPqrsDetalleDocumentos;
use api\models\RadiRadicados;
use frontend\models\RadiRadicadosForm;
use frontend\models\RegistroPqrs;
use frontend\models\FormsFonprecon;
use api\models\RadiRemitentes;
use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;
use frontend\models\Anexos;
use api\models\RadiRadicadosDetallePqrs;
use api\models\ngConfigs;
use api\models\RadiResponsables;
use api\models\CgCausaRequerimientoPqrs;
use api\models\CgClasificacionxTrdTipoPqrs;

use api\modules\version1\controllers\pdf\PdfController;
use api\modules\version1\controllers\radicacion\RadicadosController;
use api\modules\version1\controllers\radicacion\TransaccionesController;

/**
 * Site controller
 */
class RegistroPqrsController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'only' => ['logout', 'signup'],
                'rules' => [
                    [
                        'actions' => ['signup'],
                        'allow' => true,
                        'roles' => ['?'],
                    ],
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                   // 'index' => ['GET']
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions()
    {
        return [
            'error' => [
                'class' => 'yii\web\ErrorAction',
            ],
            'captcha' => [
                'class' => 'yii\captcha\CaptchaAction',
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
            ],
        ];
    }

    public function actionIndex() 
    {
        if (Yii::$app->user->isGuest) {
            Yii::$app->session->setFlash('error', 'Debes iniciar sesión para Registrar PQRS');
            return $this->goHome();
        }

        $request = Yii::$app->request->post();
        
        if(isset($request) && !empty($request)) {
            
            $tipoTramite = $request['RegistroPqrs']['tipoTramite'];
            //$formRegistroPqrs = Yii::$app->params['formsRegistroPqrs'][$tipoTramite];
            if ($tipoTramite === Yii::$app->params['formsRegistroPqrsIdDefault']) {
                return $this->redirect(['index-default']);
            } else {
                if (isset($request['RegistroPqrs']['tipoSolicitud'])) {
                    //$formRegistroPqrsDetalle = Yii::$app->params['formsRegistroPqrs'][$tipoTramite ."-". $request['RegistroPqrs']['tipoSolicitud']];
                    return $this->actionIndexFormsForprecon();
                }

                if (Yii::$app->user->identity['username'] == Yii::$app->params['userAnonimoPQRS']) {
                    $listFormularioPqrs = ArrayHelper::map(
                        CgFormulariosPqrs::find()
                            ->where(['idCgFormulariosPqrs' => Yii::$app->params['cgFormulariosPqrsIdPqrs']])
                            ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
                } else {
                    $listFormularioPqrs = ArrayHelper::map(
                        CgFormulariosPqrs::find()
                            ->where(['estadoCgFormulariosPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                            ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
                }

                $listFormularioPqrsDetalle = ArrayHelper::map(
                    CgFormulariosPqrsDetalle::find()
                    ->where(['estadoCgFormulariosPqrsDetalle' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->andWhere(['idCgFormulariosPqrs' => $tipoTramite])
                    ->all(), 'idCgFormulariosPqrsDetalle', 'nombreCgFormulariosPqrsDetalle');

                return $this->render('index', [
                    'model_registro_pqrs'          => new RegistroPqrs,
                    'list_formulario_pqrs'         => $listFormularioPqrs ?? [],
                    'list_formulario_pqrs_detalle' => $listFormularioPqrsDetalle,
                    'id_tipo_tramite_actual'       => $tipoTramite,
                    'listClasificacion'            => [],
                ]);
            }
        }

        if (yii::$app->user->identity['username'] == Yii::$app->params['userAnonimoPQRS']) {
            $listFormularioPqrs = ArrayHelper::map(
                CgFormulariosPqrs::find()
                    ->where(['idCgFormulariosPqrs' => Yii::$app->params['cgFormulariosPqrsIdPqrs']])
                    ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
        } else {
            $listFormularioPqrs = ArrayHelper::map(
                CgFormulariosPqrs::find()
                    ->where(['estadoCgFormulariosPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->orderBy('idCgFormulariosPqrs DESC')
                    ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
        }

        // clasificación de la pqrs
        $listClasificacionPqrs = ArrayHelper::map(
            CgClasificacionPqrs::find()
                ->where(['estadoCgClasificacionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all(), 'idCgClasificacionPqrs', 'nombreCgClasificacionPqrs');

        return $this->render('index', [
            'model_registro_pqrs'          => new RegistroPqrs,
            'list_formulario_pqrs'         => $listFormularioPqrs ?? [],
            'list_formulario_pqrs_detalle' => [],
            'id_tipo_tramite_actual'       => "0",
            'listClasificacion'            => $listClasificacionPqrs ?? [],
        ]);
    }

    public function actionIndexDefault() 
    {
        # Se obtiene la información del cliente que es el remitente - Datos del cliente-externo
        $modelCliente = ClientesCiudadanosDetalles::find()->where(['idUser' => Yii::$app->user->identity->id]);
        $modelCliente = $modelCliente->one();

        $user_detalles = $modelCliente->cliente->nombreCliente;
        $correoRemitente = $modelCliente->cliente->correoElectronicoCliente;

        $gdTrdTiposDocumentales = GdTrdTiposDocumentales::find();
        $gdTrdTiposDocumentales = HelperQueryDb::getQuery('innerJoin', $gdTrdTiposDocumentales, 'cgTipoRadicadoDocumental', ['cgTipoRadicadoDocumental' => 'idGdTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $gdTrdTiposDocumentales = $gdTrdTiposDocumentales->where(['cgTipoRadicadoDocumental.idCgTipoRadicado' => Yii::$app->params['CgTipoRadicado']['radiPqrs']])
        ->where(['estadoTipoDocumental' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->orderBy(['nombreTipoDocumental' => SORT_ASC])->all();
        
        # Listado gdTrdTiposDocumentales
        $list_tipos_documentales = ArrayHelper::map($gdTrdTiposDocumentales, 'idGdTrdTipoDocumental', 'nombreTipoDocumental');

        # Listado cgClasificacionPqrs
        $list_tipos_clasificacion = ArrayHelper::map(CgClasificacionPqrs::find()->where(['estadoCgClasificacionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all(), 'idCgClasificacionPqrs', 'nombreCgClasificacionPqrs');

        # List Respuesta para la Pqrs
        $list_autorizacion = Yii::$app->params['seguimientoViaPQRS']['number'];

        # Gestion de PQRS Anonimas

        # List Paises
        $nivelGeografico1 = NivelGeografico1::find();
        $nivelGeografico1 = HelperQueryDb::getQuery('innerJoin', $nivelGeografico1, 'nivelGeografico2', ['nivelGeografico2' => 'idNivelGeografico1', 'nivelGeografico1' => 'nivelGeografico1']);
        $nivelGeografico1 = $nivelGeografico1->orderBy('nomNivelGeografico1', 'ASC')->all();

        $list_paises = ArrayHelper::map($nivelGeografico1, 'nivelGeografico1', 'nomNivelGeografico1');

        # List Departamentos
        $list_departamentos =  ArrayHelper::map( NivelGeografico2::find()->where(['nivelGeografico2.idNivelGeografico1' => 1])->all(), 'nivelGeografico2', 'nomNivelGeografico2');

        # List Ciudades
        $nivelGeografico3 = NivelGeografico3::find();
        $nivelGeografico3 = HelperQueryDb::getQuery('innerJoin', $nivelGeografico3, 'nivelGeografico2', ['nivelGeografico2' => 'nivelGeografico2', 'nivelGeografico3' => 'idNivelGeografico2']);
        $nivelGeografico3 = HelperQueryDb::getQuery('innerJoin', $nivelGeografico3, 'nivelGeografico1', ['nivelGeografico1' => 'nivelGeografico1', 'nivelGeografico2' => 'idNivelGeografico1']);
        $nivelGeografico3 = $nivelGeografico3->all();

        $list_ciudades = ArrayHelper::map($nivelGeografico3, 'nivelGeografico3', 'nomNivelGeografico3');

        $exceptionFile = Yii::$app->params['exceptiosFilePqrs'];

        $listFormularioPqrs = ArrayHelper::map(CgFormulariosPqrs::find()->where(['estadoCgFormulariosPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');

        // clasificación de la pqrs
        $listClasificacionPqrs = ArrayHelper::map(
            CgClasificacionPqrs::find()->select('*')
                ->where(['estadoCgClasificacionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all(), 'idCgClasificacionPqrs', 'nombreCgClasificacionPqrs');
        
        $listClasificacionPqrs2 = ArrayHelper::map(
            CgCausaRequerimientoPqrs::find()
                ->where(['estadoCgCausaRequerimientoPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all(), 'idCgCausaRequerimientoPqrs', 'nombreCgCausaRequerimientoPqrs');

        // Centro de Atencion de la pqrs
        // $listCentroAtencionPqrs = ArrayHelper::map(
        //     CgCentroAtencionPqrs::find()
        //         ->where(['estadoCgCentroAtencionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
        //         ->all(), 'idCgCentroAtencionPqrs', 'nombreCgCentroAtencionPqrs');

        if (yii::$app->user->identity['username'] != Yii::$app->params['userAnonimoPQRS']) {
            $modelCliente = Clientes::findOne(['numeroDocumentoCliente' => yii::$app->user->identity['username']]);

            $Direccion = explode(" ", $modelCliente->direccionCliente);
            $model_anonima = new RadiDetallePqrsAnonimo;
            $model_anonima->idNivelGeografico1 = $modelCliente->idNivelGeografico1;
            $model_anonima->idNivelGeografico2 = $modelCliente->idNivelGeografico2;
            $model_anonima->idNivelGeografico3 = $modelCliente->idNivelGeografico3;
            $model_anonima->dirCam1 = $Direccion[0];
            $model_anonima->dirCam2 = $Direccion[1];
            $model_anonima->dirCam3 = $Direccion[2];
            $model_anonima->dirCam4 = $Direccion[3];
            $model_anonima->dirCam5 = $Direccion[4];
            $model_anonima->dirCam6 = $Direccion[5];
        }
        

        return $this->render('index-default', [
            'model_radicado'               => $model_radicado ?? new RadiRadicadosForm,
            'model_anexos'                 => $model_anexos ?? new Anexos,
            'model_anonima'                => $model_anonima ?? new RadiDetallePqrsAnonimo,
            'user_detalles'                => $user_detalles,
            'correoRemitente'              => $correoRemitente,
            'exceptionFile'                => $exceptionFile,
            'CorreoElectronico'            => $modelCliente->correoElectronicoCliente ?? '',
            'list_tipos_documentales'      => $list_tipos_documentales ?? [],
            'list_tipos_clasificacion'     => $list_tipos_clasificacion ?? [],
            'list_autorizacion'            => $list_autorizacion   ?? [],
            'list_paises'                  => $list_paises            ?? [],
            'list_departamentos'           => $list_departamentos     ?? [],
            'list_ciudades'                => $list_ciudades          ?? [],
            'model_detalle_pqrs'          => new RadiRadicadosDetallePqrs,
            'list_formulario_pqrs'         => $listFormularioPqrs ?? [],
            'list_formulario_pqrs_detalle' => [],
            'listClasificacion'            => $listClasificacionPqrs ?? [],
            'listClasificacion2'           => $listClasificacionPqrs2 ?? []
            // 'listCentroAtencionPqrs'       => $listCentroAtencionPqrs ?? [],
        ]);

    }

    public function actionIndexDefaultSave()
    {
        $request = Yii::$app->request->post();

        if (isset($request) && !empty($request) && isset($request['envioData']) && $request['envioData'] === "true") {

            ['errors' => $errors, 'modelFile' => $modelFile] = $this->crearPqrs($request);

            # Validación de almacenamiento
            if (count($errors) >= 1) {
                foreach ($errors as $model) {

                    if (is_string($model)) {
                        Yii::$app->session->setFlash('error', $model);
                        continue;
                    }

                    foreach ($model as $key) {
                        foreach ($key as $message) {
                            Yii::$app->session->setFlash('error', $message);
                        }
                    }
                }
            }

            # Validación de errores
            if (isset($modelFile) && count($errors) == 0) {
                Yii::$app->session->setFlash('success', 'PQRSD Registrada con éxito, número de radicado: ' . $modelFile->numeroRadiRadicado);
                $response = [
                    'url' => Yii::$app->homeUrl,
                    'mensaje' => Yii::$app->session->getFlash('success')
                ];
                return json_encode($response);

            } else {
                $message = Yii::$app->session->getFlash('error');
                if (empty($message)) {
                    $message = 'Error al procesar solicitud PQRS';
                    Yii::$app->session->setFlash('error', $message);
                }

                $response = [
                    'url' => Yii::$app->homeUrl,
                    'mensaje' => $message
                ];
                return json_encode($response);
            }
        } else {
            return false;
        }
    }

    /**
     * Crea la PQRS
     * @param array $request
     * @return array{modelFile: RadiRadicados}|array{errors: array[array|string]}
     */
    private function crearPqrs($request)
    {
        $pathPqrsTemplate = Yii::getAlias('@webroot') . "/plantillas/"; // Ruta plantilla personalizada 
        $templateName = 'plantilla_anexo_principal.docx'; // Nombre plantilla personalizada 
        $fullPathPqrsTemplate = $pathPqrsTemplate . $templateName; // Ruta Completa

        $flgCustomeDocumentConfig = ngConfigs::findOne(['name' => 'flgCustomDocument']);

        $flgCustomeDocument = false;
        if (!empty($flgCustomeDocumentConfig)) {
            if ($flgCustomeDocumentConfig->value === 'true') {
                $flgCustomeDocument = true;
            }
        }

        $numeroDocumento = 0;

        # Configuración general del id dependencia pqrs
        $configGeneral = ConfiguracionGeneralController::generalConfiguration();
        # Se consulta la información de la configuración realizada para el cliente para la creación del numero radicado
        $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $configGeneral['data']['idDependenciaPqrsCgGeneral']]);

        # Transacción de creación del radicado
        $modelTransaccion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);
        $idTransaccion = $modelTransaccion->idCgTransaccionRadicado;

        # Se obtiene la información del cliente que es el remitente - Datos del cliente-externo
        $modelCliente = ClientesCiudadanosDetalles::find()->where(['idUser' => Yii::$app->user->identity->id]);
        $modelCliente = $modelCliente->one();

        # datos de ubicacion del cliente
        $nivelGeografico2 = NivelGeografico2::findOne(['nivelGeografico2' => $modelCliente->cliente->idNivelGeografico2]);
        $nivelGeografico3 = NivelGeografico3::findOne(['nivelGeografico3' => $modelCliente->cliente->idNivelGeografico3]);


        $transaction = Yii::$app->db->beginTransaction();

        // validacion del Captcha
        // if (isset($request['RadiRadicadosForm']['reCaptcha'])) {
        //     $client = new Client();
        //     $response = $client->post('https://www.google.com/recaptcha/api/siteverify', [
        //         'form_params' => [
        //             'secret' => Yii::$app->params['secretkeyCaptcha'], 
        //             'response' => $request['RadiRadicadosForm']['reCaptcha'],
        //         ]
        //     ]);

        //     $body = json_decode((string)$response->getBody());
        //     if ($body->success == false) {
        //         $transaction->rollBack();   
        //         $errors[] = 'El Navegador no es compatible para la validacion del reCaptcha'; 
        //         return ['errors' => $errors];
        //     }
        // }

        # Se el reasigna al $request el tipo documental definido en params
        $request['RadiRadicadoDetallePqrs']['idTrdTipoDocumental'] = Yii::$app->params['idGdTrdTipoDocumentalPqrs'];
        $model_anexos = new Anexos;
        $model_anexos->attributes = $request['Anexos'];

        # Cuando es un usuario diferente al anonimo se asigna lo que venga del formulario
        if (isset($request['RadiRadicadosForm']['autorizacionRadiRadicados'])) {
            $notificarVia = $request['RadiRadicadosForm']['autorizacionRadiRadicados'];
        }
        // Si el usuario no es anonimo siempre se debe notificar a un correo = 10 
        else {
            $notificarVia = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        }

        # Se valida que haya un tipo documental
        if (isset($request['RadiRadicadosForm']['idTrdTipoDocumental'])) {
            $idTrdTipoDocumental = $request['RadiRadicadosForm']['idTrdTipoDocumental'];
        } else { // Sino muestra un mensaje de alerta
            $transaction->rollBack();
            $errors[] = 'No se ha seleccionado ningún tipo de documental';
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        # Almacenamiento del Radicado
        $numRadicado = RadicadosController::generateNumberFiling(Yii::$app->params['idCgTipoRadicado']['radiPqrs'], $modelCgNumeroRadicado, $modelDependencia);
        $calculoRadicado = RadicadosController::calcularfechaVencimiento($idTrdTipoDocumental, '');

        # Si la configuración esta activa devuelve el campo solicitado, sino emite un error
        if ($configGeneral['status']) {

            $idDependenciaUserPqrs = $configGeneral['data']['idDependenciaPqrsCgGeneral'];
            $emailUserTramitadorPqrs = $configGeneral['data']['correoNotificadorPqrsCgGeneral'];

            /*Con el correo configurado en PQRS se obtiene el id del usuario responsable de la TRD*/
            $usuarioData = User::find()->where(['email' => $emailUserTramitadorPqrs])->one();

            if (!is_null($usuarioData) && isset($usuarioData->userDetalles)) {
                $idUserPqrs = $usuarioData->id;

            } else {
                $transaction->rollBack();
                $errors[] = 'No hay ningún usuario con el correo de administrador PQRSD';
                return [
                    'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                    'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                ];
            }

        } else {
            $transaction->rollBack();
            $errors[] = $configGeneral['message'];
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        # Se crea registro en radicados
        $modelFile = new RadiRadicados();
        $modelFile->numeroRadiRadicado = $numRadicado['numeroRadiRadicado'];
        $modelFile->asuntoRadiRadicado = strip_tags($request['RadiRadicadosForm']['asuntoRadiRadicado']);
        $modelFile->foliosRadiRadicado = '2';//(string) count($request['Anexos']['anexo']);
        $modelFile->fechaVencimientoRadiRadicados = date("Y-m-d", strtotime($calculoRadicado['fechaFormatoDB']));
        $modelFile->idTrdTipoDocumental = $idTrdTipoDocumental;
        $modelFile->user_idCreador = $idUserPqrs;
        $modelFile->idTrdDepeUserCreador = $idDependenciaUserPqrs;
        // $modelFile->user_idTramitador             = $idUserPqrs;
        // $modelFile->idTrdDepeUserTramitador       = $idDependenciaUserPqrs;                
        $modelFile->PrioridadRadiRadicados = Yii::$app->params['prioridadRadicado']['baja'];
        $modelFile->idCgTipoRadicado = Yii::$app->params['idCgTipoRadicado']['radiPqrs'];
        $modelFile->idCgMedioRecepcion = Yii::$app->params['CgMedioRecepcionNumber']['sitiosWeb'];
        $modelFile->cantidadCorreosRadicado = 0;
        $modelFile->estadoRadiRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        $modelFile->autorizacionRadiRadicados = $notificarVia;
        //$modelFile->numeroCuenta                  = $request['RadiRadicadosForm']['numeroCuenta'];

        if (!$modelFile->save()) {
            $transaction->rollBack();
            $errors[] = $modelFile->getErrors();
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];

        } else {
            $usersAtencionCliente = User::findAll(['idUserTipo' => CgEstados::getCodigoEstado('tipoUsuarioText', 'Atención al cliente')]);
            if (empty($usersAtencionCliente)) {
                $modelRadiResponsables = new RadiResponsables();
                $modelRadiResponsables->idRadiRadicado = $modelFile->idRadiRadicado;
                $modelRadiResponsables->idUsersRadiResponsables = $idUserPqrs;
                $modelRadiResponsables->idDepeRadiResponsables = $idDependenciaUserPqrs;


                if (!$modelRadiResponsables->save()) {
                    $transaction->rollBack();
                    $errors[] = $modelRadiResponsables->getErrors();
                    return [
                        'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                        'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                    ];
                }
            } else {
                foreach ($usersAtencionCliente as $users) {
                    $modelRadiResponsables = new RadiResponsables();
                    $modelRadiResponsables->idRadiRadicado = $modelFile->idRadiRadicado;
                    $modelRadiResponsables->idUsersRadiResponsables = $users->id;
                    $modelRadiResponsables->idDepeRadiResponsables = $users->idGdTrdDependencia;

                    if (!$modelRadiResponsables->save()) {
                        $transaction->rollBack();
                        $errors[] = $modelRadiResponsables->getErrors();
                        return [
                            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                        ];
                    }
                }
            }

            # Información para el log de auditoria
            if (!is_null($usuarioData)) {

                # Se obtiene la información del usuario PQRSD
                $user_detalles_log = UserDetalles::find()->where(["idUser" => $usuarioData->id])->one();
                if ($modelFile->PrioridadRadiRadicados == 0) {
                    $prioridad = 'Baja';
                } else {
                    $prioridad = 'Alta';
                }

                # Nombre remitente
                $nombreRemitente = $modelCliente->cliente->nombreCliente;

                $dataRadicados = 'Id Radicado: ' . $modelFile->idRadiRadicado;
                $dataRadicados .= ', Número Radicado: ' . $modelFile->numeroRadiRadicado;
                $dataRadicados .= ', Asunto Radicado: ' . $modelFile->asuntoRadiRadicado;
                $dataRadicados .= ', Tipo Radicación: ' . $modelFile->cgTipoRadicado->nombreCgTipoRadicado;
                $dataRadicados .= ', Tipo Documental: ' . $modelFile->trdTipoDocumental->nombreTipoDocumental;
                $dataRadicados .= ', Prioridad: ' . $prioridad;
                $dataRadicados .= ', Remitente/Destinatario: ' . $nombreRemitente;
                $dataRadicados .= ', Usuario Tramitador: ' . $user_detalles_log->nombreUserDetalles . ' ' . $user_detalles_log->apellidoUserDetalles;
                $dataRadicados .= ', Usuario Creador: ' . $user_detalles_log->nombreUserDetalles . ' ' . $user_detalles_log->apellidoUserDetalles;
                $dataRadicados .= ', Cantidad envíos correos electrónicos del radicado: ' . $modelFile->cantidadCorreosRadicado;
                $dataRadicados .= ', Fecha creación: ' . $modelFile->creacionRadiRadicado;
                $dataRadicados .= ', Estado: ' . Yii::$app->params['statusTodoNumber'][$modelFile->estadoRadiRadicado];

            }
        }

        # Gestion PQRS Anonima 
        if (yii::$app->user->identity['username'] == Yii::$app->params['userAnonimoPQRS']) {

            $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
            $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
            $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
            $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
            $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
            $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

            if (isset($request['RadiDetallePqrsAnonimo'])) {

                $model_anonima = new RadiDetallePqrsAnonimo;
                $model_anonima->attributes = $request['RadiDetallePqrsAnonimo'];
                $model_anonima->idRadiRadicado = $modelFile->idRadiRadicado;

                // Si la autorización de la notificación es 10 = a por correo
                if ($notificarVia == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                    $model_anonima->idNivelGeografico1 = $configNivelGeograficoPaisExplode[0];
                    $model_anonima->idNivelGeografico3 = $configNivelGeograficoMunicipioExplode[0];
                    $model_anonima->idNivelGeografico2 = $configNivelGeograficoDepartamentoExplode[0];

                    $model_anonima->direccionRadiDetallePqrsAnonimo = 'sin dirección';
                    $model_anonima->emailRadiDetallePqrsAnonimo = $request['RadiDetallePqrsAnonimo']['correoElectronicoCliente'];
                    $medioInformativo = $model_anonima->emailRadiDetallePqrsAnonimo;
                } else {
                    $model_anonima->idNivelGeografico1 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico1'];
                    $model_anonima->idNivelGeografico2 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico2'];
                    $model_anonima->idNivelGeografico3 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico3'];

                    $model_anonima->emailRadiDetallePqrsAnonimo = 'sin correo';
                    $model_anonima->direccionRadiDetallePqrsAnonimo = $request['RadiDetallePqrsAnonimo']['dirCam1'] . ' ' . $request['RadiDetallePqrsAnonimo']['dirCam2'] . ' # ' . $request['RadiDetallePqrsAnonimo']['dirCam4'] . ' ' . $request['RadiDetallePqrsAnonimo']['dirCam5'] . ' ' . $request['RadiDetallePqrsAnonimo']['dirCam6'] . ' ';

                    $medioInformativo = $model_anonima->direccionRadiDetallePqrsAnonimo;
                }

                if (!$model_anonima->save()) {
                    $transaction->rollBack();
                    $errors[] = $model_anonima->getErrors();
                    return [
                        'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                        'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                    ];
                }
                $NombreCliente = "Anonimo";
                //$notificarVia = $model_anonima->direccionRadiDetallePqrsAnonimo; 
                $request['RadiRadicadoDetallePqrs']['autorizacionRadiDetallePqrs'] = Yii::$app->params['seguimientoViaPQRS']['text']['DirecciónFísica'];

            }
        } else {
            $medioInformativo = $modelCliente->cliente->correoElectronicoCliente;
            $notificarVia = $medioInformativo;
            $NombreCliente = $modelCliente->cliente->nombreCliente . ' ' . $modelCliente->cliente->primerApellidoCliente;
        }

        #Almacenamiento en radiRemitentes             
        $modelSender = new RadiRemitentes();
        $modelSender->idRadiRadicado = $modelFile->idRadiRadicado;
        $modelSender->idRadiPersona = $modelCliente->idCliente;
        $modelSender->idTipoPersona = $modelCliente->cliente->idTipoPersona;

        if (!$modelSender->save()) {
            $transaction->rollBack();
            $errors[] = $modelSender->getErrors();
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        #Almacenamiento en radiRadicadosDetallePqrs
        $modelRadiRadicadosDetallePqrs = new RadiRadicadosDetallePqrs();
        $modelRadiRadicadosDetallePqrs->idRadiRadicado = $modelFile->idRadiRadicado;
        $modelRadiRadicadosDetallePqrs->idCgClasificacionPqrs = $request['RadiRadicadosDetallePqrs']['idCgClasificacionPqrs'];
        $modelRadiRadicadosDetallePqrs->UserCode = isset($request['RadiRadicadosForm']['UserCode']) ? $request['RadiRadicadosForm']['UserCode'] : 0;
        // $modelRadiRadicadosDetallePqrs->epsRadiRadicadosDetallePqrs = isset($request['RadiRadicadosDetallePqrs']['epsRadiRadicadosDetallePqrs']) ? $request['RadiRadicadosDetallePqrs']['epsRadiRadicadosDetallePqrs'] : '';
        // $modelRadiRadicadosDetallePqrs->idCgCentroAtencionPqrs = $request['RadiRadicadosDetallePqrs']['idCgCentroAtencionPqrs'];
        $modelRadiRadicadosDetallePqrs->fechaEvento = $request['RadiRadicadosDetallePqrs']['fechaEvento'];
        $modelRadiRadicadosDetallePqrs->idCgCausaRequerimientoPqrs = $request['RadiRadicadosDetallePqrs']['idCgCausaRequerimientoPqrs'];
        $modelRadiRadicadosDetallePqrs->UserQueja = ($request['RadiRadicadosDetallePqrs']['UserQueja'] != '') ? $request['RadiRadicadosDetallePqrs']['UserQueja'] : null;
        $modelRadiRadicadosDetallePqrs->Organizacion = ($request['RadiRadicadosDetallePqrs']['Organizacion'] != '') ? $request['RadiRadicadosDetallePqrs']['Organizacion'] : null;

        if (!$modelRadiRadicadosDetallePqrs->save()) {
            $transaction->rollBack();
            $errors[] = $modelRadiRadicadosDetallePqrs->getErrors();
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        # Observación para el log - Log de Auditoria 
        $observation = Yii::$app->params['eventosLogText']['crear'] . ' de PQRSD de forma correcta por la página web.';
        HelperLog::logAdd(
            true,
            $idUserPqrs, //Id user
            "$user_detalles_log->nombreUserDetalles $user_detalles_log->apellidoUserDetalles", //username
            Yii::$app->controller->route, //Modulo
            $observation, //texto para almacenar en el evento
            '',
            $dataRadicados, //Data
            array() //No validar estos campos
        );

        /*** Log de Radicados  ***/
        $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New'] . " por medio de página web.";
        HelperLog::logAddFiling(
            $idUserPqrs,
            $idDependenciaUserPqrs,
            $modelFile->idRadiRadicado, //Id radicado
            $idTransaccion,
            $observationFiling, //observación
            $modelFile,
            array() //No validar estos campos
        );

        # Gestion de Documentos de la solicitud PQRS
        $GdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $idDependenciaUserPqrs]);
        $anio = date("Y");
        $pdfFiles = [];

        $pathUploadFile = $anio . "/" . $GdTrdDependencias['codigoGdTrdDependencia'];

        // Verificar que la carpeta exista y crearla en caso de que no exista
        $createDirectoryResponse = HelperBodega::createDirectory($pathUploadFile);
        if (!$createDirectoryResponse['status']) {
            $transaction->rollBack();
            $errors[] = 'El directorio no existe';
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        if ($model_anexos->load(Yii::$app->request->post())) {

            $files = UploadedFile::getInstances($model_anexos, 'anexo');

            if (isset($files) && !empty($files)) {

                foreach ($files as $key => $fileUpload) {

                    if (isset($fileUpload->error) && $fileUpload->error === 1) {

                        $uploadMaxFilesize = ini_get('upload_max_filesize');
                        $transaction->rollBack();
                        $errors[] = ['error' => [Yii::t('app', 'uploadMaxFilesize', ['uploadMaxFilesize' => $uploadMaxFilesize])]];
                        return [
                            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                        ];
                    }

                    # El documento nro 1 debe ser el pdf generado por el sistema con la información del radicado
                    $numeroDocumento = ($numeroDocumento == 0) ? $numeroDocumento + 2 : $numeroDocumento + 1;

                    $modelDoc = new RadiDocumentos;
                    $modelDoc->nombreRadiDocumento = $modelFile->numeroRadiRadicado . '-' . $numeroDocumento . '.' . $fileUpload->extension;
                    $modelDoc->rutaRadiDocumento = $pathUploadFile;
                    $modelDoc->extencionRadiDocumento = $fileUpload->extension;
                    $modelDoc->idRadiRadicado = $modelFile->idRadiRadicado;
                    $modelDoc->idGdTrdTipoDocumental = $modelFile->idTrdTipoDocumental;
                    $modelDoc->descripcionRadiDocumento = Yii::$app->params['anexosPaginaPublica'];
                    $modelDoc->idUser = $idUserPqrs;
                    $modelDoc->numeroRadiDocumento = $numeroDocumento;
                    $modelDoc->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $modelDoc->creacionRadiDocumento = date('Y-m-d H:i:s');
                    $modelDoc->isPublicoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $modelDoc->publicoPagina = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $modelDoc->tamanoRadiDocumento = '' . $fileUpload->size / 1000 . ' KB';

                    if (!$modelDoc->save()) {
                        $transaction->rollBack();
                        $errors[] = $modelDoc->getErrors();
                        return [
                            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                        ];

                    } else {
                        $RadiDocumentos = new RadiDocumentos();
                        $attributeLabels = $RadiDocumentos->attributeLabels();

                        #Array de radiDocumento para insertar en el log de auditoria
                        $dataOld = '';
                        $dataNew = $attributeLabels['idRadiDocumento'] . ': ' . $modelDoc->idRadiDocumento
                            . ', ' . $attributeLabels['nombreRadiDocumento'] . ': ' . $modelDoc->nombreRadiDocumento
                            . ', ' . $attributeLabels['descripcionRadiDocumento'] . ': ' . $modelDoc->descripcionRadiDocumento
                            . ', Tipo Documental: ' . $modelDoc->idGdTrdTipoDocumental0->nombreTipoDocumental
                        ;

                        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'attachment']);
                        $observation = Yii::$app->params['eventosLogText']['FileUpload'] . ' al radicado ' . $modelFile->numeroRadiRadicado . ' por el usuario ciudadano ' . $nombreRemitente; // texto para almacenar en el evento

                        /*** log Auditoria ***/
                        HelperLog::logAdd(
                            true,
                            $idUserPqrs, //Id user
                            "$user_detalles_log->nombreUserDetalles $user_detalles_log->apellidoUserDetalles", //username
                            Yii::$app->controller->route, //Modulo
                            $observation,
                            $dataOld,
                            $dataNew, //Data
                            array() //No validar estos campos
                        );

                        # Observacion
                        HelperLog::logAddFiling(
                            $idUserPqrs,
                            $idDependenciaUserPqrs,
                            $modelFile->idRadiRadicado, //Id radicado
                            $idTransacion->idCgTransaccionRadicado,
                            $observation,
                            [],
                            array() //No validar estos campos
                        );

                    }

                    # Nombre del archivo que se esta cargando al cual se le establece un nombre estandar + id sin eliminar el tempFile
                    if (!HelperBodega::saveUploadedFile($modelDoc->rutaRadiDocumento, $modelDoc->nombreRadiDocumento, $fileUpload)) {
                        $transaction->rollBack();
                        $errors[] = 'Error al momento de almacenar el documento, por favor contactar al administrador del sistema';
                        return [
                            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                        ];
                    }

                    $pdfFiles[] = [
                        'nombreRadiDocumento' => $modelDoc->nombreRadiDocumento,
                    ];
                }
            }
        }

        # Nombre del archivo que se esta cargando al cual se le establece un nombre estandar + id
        $filename = $modelFile->numeroRadiRadicado . '-1';
        $numeroAnexos = Yii::$app->db->createCommand("SELECT COUNT(idRadiDocumento) as conteo from radiDocumentos where idRadiRadicado=" . $modelFile->idRadiRadicado . " and numeroRadiDocumento > 1")->queryScalar();

        $pdfData = [
            'numeroAnexos' => $numeroAnexos ?? 0,
            'numeroRadiRadicado' => $modelFile->numeroRadiRadicado,
            'dependencias' => $GdTrdDependencias['codigoGdTrdDependencia'], //'-'.$GdTrdDependencias['nombreGdTrdDependencia'],
            'cliente' => $modelCliente->cliente->nombreCliente,
            'numeroDocumento' => $modelCliente->cliente->numeroDocumentoCliente,
            'clienteUbicacion' => $nivelGeografico2['nomNivelGeografico2'] . ', ' . $nivelGeografico3['nomNivelGeografico3'],
            'clienteTelefono' => $modelCliente->cliente->telefonoCliente,
            'clienteEmail' => $modelCliente->cliente->correoElectronicoCliente,
            'fecha' => HelperRadicacion::getFormatosFecha(date("Y-m-d"))['formatoFrontend'],
            'autorizacion' => $modelFile->autorizacionRadiRadicados,
            'autorizacionVia' => $notificarVia,
            'asuntoTitulo' => strip_tags($request['RadiRadicadosForm']['asuntoRadiRadicado']),
            'asunto' => strip_tags($request['RadiRadicadosForm']['asuntoRadiRadicado']),
            'medioInformativo' => $medioInformativo,
            'autorizo' => isset($request['autorizanotificaciones']) ? $request['autorizanotificaciones'] : '0'
        ];

        # Generar pdf de la radicacion externa
        $tempPath = Yii::getAlias('@webroot') . "/tmp";

        // Verificar que la carpeta exista y crearla en caso de que no exista
        if (!FileHelper::createDirectory($tempPath, 0775, true)) {
            $transaction->rollBack();
            $errors[] = 'El directorio no existe';
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];
        }

        $pdfFilename = "";
        $tempFullPath = "";

        if ($flgCustomeDocument) {
            $pdfFilename = "$filename.docx";
            $tempFullPath = "$tempPath/$pdfFilename";

            // Ruta de origen y destino
            $sourcePath = $fullPathPqrsTemplate;
            $destinationPath = $tempFullPath;

            # Se consulta el codigo de la dependencia para obtener la ruta del archivo
            $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelFile->idTrdDepeUserCreador]);
            $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

            // $nombreArchivo = 'doc-' . $modelRadiRadicado->numeroRadiRadicado;

            # Se almacena el archivo en la carpeta temporal

            // Verifica si el archivo existe antes de copiar
            if (file_exists($sourcePath)) {
                copy($sourcePath, $destinationPath);
            }

        } else {
            $pdfFilename = "$filename.pdf";
            $tempFullPath = "$tempPath/$pdfFilename";
            PdfController::generar_pdf('RadicacionEmail', 'radiRadicadoPqrs', $filename, $tempPath, $pdfData, $pdfFiles, 'footerCliente');
        }

        HelperBodega::saveFile($pathUploadFile, $pdfFilename, $tempFullPath);

        $pathinfo = filesize($tempFullPath);

        # Agregar PDF a la tabla radiDocumentos
        $modelDocPrincipal = new RadiDocumentos;
        $modelDocPrincipal->idRadiRadicado = $modelFile->idRadiRadicado;
        $modelDocPrincipal->idUser = $idUserPqrs;// ORFEO
        $modelDocPrincipal->descripcionRadiDocumento = 'Anexo principal del documento';
        $modelDocPrincipal->nombreRadiDocumento = $pdfFilename;
        $modelDocPrincipal->rutaRadiDocumento = $pathUploadFile;
        // if ($flgCustomeDocument) {
        //     $modelDocPrincipal->extencionRadiDocumento = 'docx';
        //     $documentStatus = CgEstados::getCodigoEstado('statusTodoText', 'DocumentoPrincipalPqrs');
        //     if (!empty($documentStatus)){
        //         $modelDocPrincipal->descripcionRadiDocumento = Yii::$app->params['statusDocsPrincipalesNumber'][$documentStatus]; 
        //         $modelDocPrincipal->estadoRadiDocumento = $documentStatus; 
        //     }
        // } else {
        $modelDocPrincipal->extencionRadiDocumento = 'pdf';
        // }
        $modelDocPrincipal->idGdTrdTipoDocumental = $idTrdTipoDocumental;
        $modelDocPrincipal->isPublicoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        $modelDocPrincipal->numeroRadiDocumento = 1;
        $modelDocPrincipal->tamanoRadiDocumento = '' . $pathinfo / 1000 . ' KB';
        $modelDocPrincipal->publicoPagina = CgEstados::getCodigoEstado('statusTodoText', 'activo');

        if (!$modelDocPrincipal->save()) {
            @unlink($tempFullPath);

            $transaction->rollBack();
            $errors[] = $modelDocPrincipal->getErrors();
            return [
                'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
            ];

        } else {

            ///////////////////////// NOTIFICACIONES CORREO ////////////////////////

            # Envio de correo al usuario tramitador Pqrs
            $headMailText = Yii::t('app', 'headMailRegisterPqrs', [
                'numRadicado' => $numRadicado['numeroRadiRadicado']
            ]);

            $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelFile->idRadiRadicado));
            $bodyMail = 'radicacion-html';
            $subject = 'subjectRegisterPqrs';

            if ($usuarioData) {
                $headMailText = Yii::t('app', 'headMailRegisterPqrs', [
                    'numRadicado' => $numRadicado['numeroRadiRadicado']
                ]);

                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelFile->idRadiRadicado));
                $bodyMail = 'radicacion-html';
                $subject = 'subjectRegisterPqrs';
                $textBody = Yii::t('app', 'textBodyRegisterPqrs', [
                    'numRadicado' => $numRadicado['numeroRadiRadicado'],
                    'asunto' => $modelFile->asuntoRadiRadicado,
                    'fechaActual' => date("Y-m-d"),
                    'NameUser' => $usuarioData->username,
                ]);

                # Agregar numero de anexos si existen al bodyText del correo
                if ($numeroDocumento > 0) {
                    $textBody = $textBody . ' ' . Yii::t('app', 'addAnexoCommentPqrs', [
                        'numAnexos' => $numeroAnexos
                    ]);
                }

                HelperCorreoAsync::radicacion($usuarioData->email, $headMailText, $textBody, $bodyMail, $dataBase64Params, $subject);
            }
            # Fin de envio de correo al usuario tramitador Pqrs

            # Notificacion via correo electrónico al usuario logueado
            if ((int) $modelFile->autorizacionRadiRadicados === Yii::$app->params['seguimientoViaPQRS']['text']['CorreoElectrónico']) {

                /***  Log Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    $idUserPqrs,
                    $idDependenciaUserPqrs,
                    Yii::$app->controller->route, //Modulo
                    "El ciudadano " . $modelCliente->cliente->nombreCliente . " autorizó el envío de respuesta por correo electrónico.", //evento
                    '', // data old
                    '', //Data
                    [] //No validar estos campos
                );
                /*** Fin log Auditoria ***/

                # Envio de correo al usuario registrador
                $headMailText = Yii::t('app', 'headMailPqrsRequest', [
                    'numRadicado' => $numRadicado['numeroRadiRadicado']
                ]);

                $textBody = Yii::t('app', 'textBodyPqrsRequest', [
                    'numRadicado' => $numRadicado['numeroRadiRadicado'],
                    'asunto' => $modelFile->asuntoRadiRadicado,
                    'NombreCliente' => $NombreCliente,
                ]);

                // $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelFile->idRadiRadicado));
                $bodyMail = 'radicacion-html';
                $subject = 'subjectPqrsRequest';


                $link = Yii::$app->urlManager->createAbsoluteUrl(['site/login']);
                $nameButtonLink = Yii::t('app', 'sendCitizenEnter');

                HelperCorreoAsync::sendEmail($modelCliente->cliente->correoElectronicoCliente, $headMailText, $textBody, $bodyMail, [], $link, $subject, $nameButtonLink);
                # Fin de envio de correo al usuario registrador
            }
        }

        if ($flgCustomeDocument) {
            // Se realiza combinacion inicial de correspondencia
            $correspondenceMatch = TransaccionesController::correspondenceMatchAttachment($modelFile, $modelDocPrincipal);
            if (!empty($correspondenceMatch['status'])) {
                if ($correspondenceMatch['status']) {
                    $modelDocPrincipal->estadoRadiDocumento = Yii::$app->params['statusDocumentoPrincipalPqrs']['Documento Principal PQRS'];
                    if (!$modelDocPrincipal->save()) {
                        @unlink($tempFullPath);

                        $transaction->rollBack();
                        $errors[] = $modelDocPrincipal->getErrors();
                        return [
                            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
                            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
                        ];
                    }
                    @unlink($tempFullPath);
                }
            }
        }

        $transaction->commit();
        return [
            'errors' => $errors ?? [],     // siempre devuelve un array, aunque esté vacío
            'modelFile' => $modelFile ?? null // siempre devuelve el objeto, aunque sea null
        ];
    }

    public function actionClasification ($id) {

        $cgclasificacionxtrdtipopqrs = CgClasificacionxTrdTipoPqrs::find()->select('idGdTrdTipoDocumental')->where(['idCgClasificacionPqrs' => $id])->all();
        
        echo "<option  selected> Selecciona una clasificacion...</option>";
        foreach($cgclasificacionxtrdtipopqrs as $valClaTip){ 
            $Requerimiento = GdTrdTiposDocumentales::find()->where(['idGdTrdTipoDocumental' => $valClaTip])->orderBy(['nombreTipoDocumental' => SORT_ASC])->one();
            echo "<option value='" . $Requerimiento['idGdTrdTipoDocumental'] . "'>" . $Requerimiento['nombreTipoDocumental'] . "</option>";
        }
    }

    public function actionCausaRequerimiento ($id) {
        
        $trdtipopqrs = CgClasificacionxTrdTipoPqrs::find()->select('idCgClasificacionPqrs')->where(['idGdTrdTipoDocumental' => $id])->all();
       
        echo "<option  selected>Selecciona una Causa de requerimiento.</option>";
        foreach ($trdtipopqrs as $valTrdTipo) {
            $Clasificacion = CgCausaRequerimientoPqrs::find()->select('*')->where(['idCgClasificacionPqrs' => $valTrdTipo])->orderBy(['nombreCgCausaRequerimientoPqrs' => SORT_ASC])->one();
            echo "<option value='" . $Clasificacion['idCgCausaRequerimientoPqrs'] . "'>" . $Clasificacion['nombreCgCausaRequerimientoPqrs'] . "</option>";
        }
    }

    public function actionIndexFormsForprecon() {
        $request = Yii::$app->request->post();
        $tipoTramite = $request['RegistroPqrs']['tipoTramite'];
        $datosSelectorPrestacionCgFormulariosPqrsDetalle = [];
        $datosSelectorBeneficiarioCgFormulariosPqrsDetalle = [];
        $activarBeneficiarioCgFormulariosPqrsDetalle = "";
        $activarSelectBeneficiario = false;
        $mostrarDocs = false;
        $existenSelectoresAdicionales = false;
        $activarGuardar = false;

        if(isset($request) && !empty($request) && isset($request['envioData']) && $request['envioData'] === "true") {
            $errors = [];
            $messageAlert = '';
            $numeroDocumento = 0;
            $transaction = Yii::$app->db->beginTransaction();
            $prueba = $_FILES;

            $modelCliente = ClientesCiudadanosDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
            $modelUser = User::findOne(['id' => Yii::$app->params['idUserTramitadorPqrs']]);

            $dataFormularioPqrsDetalle = CgFormulariosPqrsDetalle::find()
                ->where(['estadoCgFormulariosPqrsDetalle' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                ->one();

            $dataFormularioPqrsDetalle = CgFormulariosPqrsDetalle::find()
                ->where(['estadoCgFormulariosPqrsDetalle' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                ->one();

            $modelTransaccion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);
            $idTransaccion = $modelTransaccion->idCgTransaccionRadicado;

            # Configuración general del id dependencia pqrs
            $configGeneral = ConfiguracionGeneralController::generalConfiguration();

            # Se consulta la información de la configuración realizada para el cliente para la creación del numero radicado
            $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
            $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $configGeneral['data']['idDependenciaPqrsCgGeneral']]);

            # Almacenamiento del Radicado
            $numRadicado = RadicadosController::generateNumberFiling(Yii::$app->params['idCgTipoRadicado']['radiPqrs'], $modelCgNumeroRadicado, $modelDependencia);
            $calculoRadicado = RadicadosController::calcularfechaVencimiento($dataFormularioPqrsDetalle['idTipoDocumentalCgFormulariosPqrsDetalle'] ,'');
            $notificarVia = CgEstados::getCodigoEstado('statusTodoText', 'activo');

            if($configGeneral['status']) {
                $idDependenciaUserPqrs = $configGeneral['data']['idDependenciaPqrsCgGeneral'];
                $emailUserTramitadorPqrs = $configGeneral['data']['correoNotificadorPqrsCgGeneral'];
                /*Con el correo configurado en PQRS se obtiene el id del usuario responsable de la TRD*/
                $usuarioData = User::findOne(['email' => $emailUserTramitadorPqrs]);
                if(!is_null($usuarioData) && isset($usuarioData->userDetalles)) {
                    $idUserPqrs = $usuarioData->id;
                } else {
                    $transaction->rollBack();
                    $messageAlert .= Yii::$app->session->setFlash('error', 'No hay ningún usuario con el correo de administrador PQRSD');
                }

            } else {
                $transaction->rollBack();
                $messageAlert .= Yii::$app->session->setFlash('error', $configGeneral['message']);
            }

            $cantFiles = 0;
            foreach ($_FILES as $keyFile => $file) {
                if ($file['error'] === 0) {
                    $cantFiles++;
                }
            }

            $modelFile = new RadiRadicados();
            $modelFile->numeroRadiRadicado                             = $numRadicado['numeroRadiRadicado'];
            $modelFile->asuntoRadiRadicado                             = 'Radicación del formulario de solicitud de prestaciones económicas radicación de prestación: ' . $dataFormularioPqrsDetalle['nombreCgFormulariosPqrsDetalle'];
            $modelFile->foliosRadiRadicado                             = (string) $cantFiles;
            $modelFile->fechaVencimientoRadiRadicados                  = date("Y-m-d", strtotime($calculoRadicado['fechaFormatoDB']));
            $modelFile->idTrdTipoDocumental                            = $dataFormularioPqrsDetalle['idTipoDocumentalCgFormulariosPqrsDetalle'];
            $modelFile->idGdTrdSerie                                   = $dataFormularioPqrsDetalle['idSerieCgFormulariosPqrsDetalle'];
            $modelFile->idGdTrdSubserie                                = $dataFormularioPqrsDetalle['idSubserieCgFormulariosPqrsDetalle'];
            $modelFile->user_idCreador                                 = $idUserPqrs;
            $modelFile->idTrdDepeUserCreador                           = $idDependenciaUserPqrs;
            $modelFile->user_idTramitador                              = $idUserPqrs;
            $modelFile->idTrdDepeUserTramitador                        = $idDependenciaUserPqrs;
            $modelFile->PrioridadRadiRadicados                         = Yii::$app->params['prioridadRadicado']['baja'];
            $modelFile->idCgTipoRadicado                               = Yii::$app->params['idCgTipoRadicado']['radiPqrs'];
            $modelFile->idCgMedioRecepcion                             = Yii::$app->params['CgMedioRecepcionNumber']['sitiosWeb'];
            $modelFile->cantidadCorreosRadicado                        = 0;
            $modelFile->estadoRadiRadicado                             = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $modelFile->autorizacionRadiRadicados                      = $notificarVia;
            $modelFile->cargoFonpreconFormRadiRadicado                 = $request['FormsFonprecon']['cargo'];
            $modelFile->medioRespuestaFonpreconFormRadiRadicado        = $request['FormsFonprecon']['medioRespuesta'];
            $modelFile->calidadCausanteFonpreconFormRadiRadicado       = $request['FormsFonprecon']['calidadCausante'];
            $modelFile->empleadorFonpreconFormRadiRadicado             = $request['FormsFonprecon']['tipoEmpleador'];
            $modelFile->categoriaPrestacionFonpreconFormRadiRadicado   = $request['FormsFonprecon']['categoriaPrestacion'] ?? '';
            $modelFile->categoriaBeneficiarioFonpreconFormRadiRadicado = $request['FormsFonprecon']['calidadBeneficiario'] ?? '';

            # Se obtiene la información del usuario PQRSD
            $user_detalles_log = UserDetalles::find()->where(["idUser" => $usuarioData->id])->one();

            if (!$modelFile->save()) {
                $transaction->rollBack();
                $errors[] = $modelFile->getErrors();
            } else {                
                                
                if(!is_null($usuarioData)) {

                    if($modelFile->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

                    # Nombre remitente
                    $nombreRemitente =  $modelCliente->cliente->nombreCliente;

                    $dataRadicados = 'Id Radicado: '.$modelFile->idRadiRadicado;
                    $dataRadicados .= ', Número Radicado: '.$modelFile->numeroRadiRadicado;
                    $dataRadicados .= ', Asunto Radicado: '.$modelFile->asuntoRadiRadicado;
                    $dataRadicados .= ', Tipo Radicación: '.$modelFile->cgTipoRadicado->nombreCgTipoRadicado;
                    $dataRadicados .= ', Tipo Documental: '.$modelFile->trdTipoDocumental->nombreTipoDocumental;
                    $dataRadicados .= ', Prioridad: '.$prioridad;
                    $dataRadicados .= ', Remitente/Destinatario: '.$nombreRemitente;
                    $dataRadicados .= ', Usuario Tramitador: ' . $user_detalles_log->nombreUserDetalles .' '. $user_detalles_log->apellidoUserDetalles;
                    $dataRadicados .= ', Usuario Creador: ' . $user_detalles_log->nombreUserDetalles .' '. $user_detalles_log->apellidoUserDetalles;
                    $dataRadicados .= ', Cantidad envíos correos electrónicos del radicado: '. $modelFile->cantidadCorreosRadicado;
                    $dataRadicados .= ', Fecha creación: '.$modelFile->creacionRadiRadicado;
                    $dataRadicados .= ', Estado: '.Yii::$app->params['statusTodoNumber'][$modelFile->estadoRadiRadicado];
                }
            }

            if (yii::$app->user->identity['username'] == Yii::$app->params['userAnonimoPQRS']) {
                $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
                $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
                $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
                $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
                $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
                $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

                if(isset($request['RadiDetallePqrsAnonimo'])) {
                    $model_anonima = new RadiDetallePqrsAnonimo;
                    $model_anonima->attributes = $request['RadiDetallePqrsAnonimo'];
                    $model_anonima->idRadiRadicado = $modelFile->idRadiRadicado;
                    // Si la autorización de la notificación es 10 = a por correo
                    if($notificarVia == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                        $model_anonima->idNivelGeografico1 = $configNivelGeograficoPaisExplode[0];
                        $model_anonima->idNivelGeografico3 = $configNivelGeograficoMunicipioExplode[0];
                        $model_anonima->idNivelGeografico2 = $configNivelGeograficoDepartamentoExplode[0];

                        $model_anonima->direccionRadiDetallePqrsAnonimo = 'sin dirección';
                        $model_anonima->emailRadiDetallePqrsAnonimo = $request['RadiDetallePqrsAnonimo']['correoElectronicoCliente'];
                        $medioInformativo = $model_anonima->emailRadiDetallePqrsAnonimo;
                    } else {
                        $model_anonima->idNivelGeografico1 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico1'];
                        $model_anonima->idNivelGeografico2 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico2'];
                        $model_anonima->idNivelGeografico3 = $request['RadiDetallePqrsAnonimo']['idNivelGeografico3'];

                        $model_anonima->emailRadiDetallePqrsAnonimo = 'sin correo';
                        $model_anonima->direccionRadiDetallePqrsAnonimo = $request['RadiDetallePqrsAnonimo']['dirCam1'].' '.$request['RadiDetallePqrsAnonimo']['dirCam2'].' # '.$request['RadiDetallePqrsAnonimo']['dirCam4'].' '.$request['RadiDetallePqrsAnonimo']['dirCam5'].' '.$request['RadiDetallePqrsAnonimo']['dirCam6'].' ';
                        $medioInformativo = $model_anonima->direccionRadiDetallePqrsAnonimo;
                    }

                    if (!$model_anonima->save()) {
                        $transaction->rollBack();
                        $errors[] = $model_anonima->getErrors();
                    }

                    $request['RadiRadicadoDetallePqrs']['autorizacionRadiDetallePqrs'] = Yii::$app->params['seguimientoViaPQRS']['text']['DirecciónFísica'];
                }

            } else {
                $medioInformativo = $modelCliente->cliente->correoElectronicoCliente;
            }

            #Almacenamiento en radiRemitentes
            $modelSender = new RadiRemitentes();
            $modelSender->idRadiRadicado = $modelFile->idRadiRadicado;
            $modelSender->idRadiPersona = $modelCliente->idCliente;
            $modelSender->idTipoPersona = $modelCliente->cliente->idTipoPersona;

            if (!$modelSender->save()) {
                $transaction->rollBack();
                $errors[] = $modelSender->getErrors();
            }

            $modelcgFormulariosPqrs = CgFormulariosPqrs::findOne(['idCgFormulariosPqrs'=> $request['RegistroPqrs']['tipoTramite']]);
            
            # Validación de almacenamiento
            if(count($errors) == 0){

                # Observación para el log - Log de Auditoria
                $observation =  Yii::$app->params['eventosLogText']['crear'] . ' de '.$modelcgFormulariosPqrs->nombreCgFormulariosPqrs.' de forma correcta por la página web.';
                HelperLog::logAdd(
                    true,
                    $idUserPqrs, //Id user
                    "$user_detalles_log->nombreUserDetalles $user_detalles_log->apellidoUserDetalles", //username
                    Yii::$app->controller->route, //Modulo
                    $observation, //texto para almacenar en el evento
                    '',
                    $dataRadicados, //Data
                    array() //No validar estos campos
                );

                /*** Log de Radicados  ***/
                $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New']." por medio de página web.";
                HelperLog::logAddFiling(
                    $idUserPqrs,
                    $modelFile->idTrdDepeUserTramitador,
                    $modelFile->idRadiRadicado, //Id radicado
                    $idTransaccion,
                    $observationFiling, //observación
                    $modelFile,
                    array() //No validar estos campos
                );
            }

            # Gestion de Documentos de la solicitud PQRS
            $GdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelFile->idTrdDepeUserTramitador]);
            $anio = date("Y");
            $pdfFiles = [];

            $pathUploadFile = $anio . "/" . $GdTrdDependencias['codigoGdTrdDependencia'];

            // Verificar que la carpeta exista y crearla en caso de que no exista
            $createDirectoryResponse = HelperBodega::createDirectory($pathUploadFile);
            if (!$createDirectoryResponse['status']) {
                $transaction->rollBack();
                $messageAlert .= Yii::$app->session->setFlash('error', 'El directorio no existe');
            }

            foreach ($_FILES as $keyFile => $file) {
                if ($file['error'] === 0) {

                    $fileUpload = UploadedFile::getInstanceByName($keyFile);
                    $numeroDocumento = ($numeroDocumento == 0) ? $numeroDocumento + 2 : $numeroDocumento + 1;
                
                    $modelDoc = new RadiDocumentos;
                    $modelDoc->nombreRadiDocumento       = $modelFile->numeroRadiRadicado .'-'. $numeroDocumento .'_'. $keyFile .'.'. $fileUpload->extension;
                    $modelDoc->rutaRadiDocumento         = $pathUploadFile;
                    $modelDoc->extencionRadiDocumento    = $fileUpload->extension;
                    $modelDoc->idRadiRadicado            = $modelFile->idRadiRadicado;
                    $modelDoc->idGdTrdTipoDocumental     = $modelFile->idTrdTipoDocumental;
                    $modelDoc->descripcionRadiDocumento  = $keyFile;
                    $modelDoc->idUser                    = $idUserPqrs;
                    $modelDoc->numeroRadiDocumento       = $numeroDocumento;
                    $modelDoc->estadoRadiDocumento       = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $modelDoc->creacionRadiDocumento     = date('Y-m-d H:i:s');
                    $modelDoc->isPublicoRadiDocumento    = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                    $modelDoc->publicoPagina             = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                    $modelDoc->tamanoRadiDocumento       = '' . $fileUpload->size / 1000 . ' KB';
                    
                    if (!$modelDoc->save()) {
                        $transaction->rollBack();
                        $errors[] = $modelDoc->getErrors();
                        break;

                    } else {
                        $RadiDocumentos = new RadiDocumentos();
                        $attributeLabels = $RadiDocumentos->attributeLabels();

                        #Array de radiDocumento para insertar en el log de auditoria
                        $dataOld = '';
                        $dataNew = $attributeLabels['idRadiDocumento'] . ': ' . $modelDoc->idRadiDocumento
                            . ', ' . $attributeLabels['nombreRadiDocumento'] . ': ' . $modelDoc->nombreRadiDocumento
                            . ', ' . $attributeLabels['descripcionRadiDocumento'] . ': ' . $modelDoc->descripcionRadiDocumento
                            . ', Tipo Documental: ' . $modelDoc->idGdTrdTipoDocumental0->nombreTipoDocumental
                        ;

                        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'attachment']);
                        $observation =  Yii::$app->params['eventosLogText']['FileUpload'] . ' al radicado ' .  $modelFile->numeroRadiRadicado . ' por el usuario ciudadano ' . $modelCliente->cliente->nombreCliente;// texto para almacenar en el evento

                        /*** log Auditoria ***/
                        HelperLog::logAdd(
                            true,
                            $idUserPqrs, //Id user
                            "$user_detalles_log->nombreUserDetalles $user_detalles_log->apellidoUserDetalles", //username
                            Yii::$app->controller->route, //Modulo
                            $observation,
                            $dataOld,
                            $dataNew, //Data
                            array() //No validar estos campos
                        );

                        HelperLog::logAddFiling(
                            $idUserPqrs,
                            $modelFile->idTrdDepeUserTramitador,
                            $modelFile->idRadiRadicado, //Id radicado
                            $idTransacion->idCgTransaccionRadicado,
                            $observation, //observación
                            [],
                            array() //No validar estos campos
                        );
                    }

                    if (!HelperBodega::saveUploadedFile($modelDoc->rutaRadiDocumento, $modelDoc->nombreRadiDocumento, $fileUpload)){
                        $transaction->rollBack();
                        $errors[] = 'Error al momento de almacenar el documento, por favor contactar al administrador del sistema';
                        break;
                    }

                    // $helperExtraerTexto = new HelperExtraerTexto($modelDoc->rutaRadiDocumento.$modelDoc->nombreRadiDocumento);

                    // $helperOcrDatos = $helperExtraerTexto->helperOcrDatos(
                    //     $modelDoc->idRadiDocumento,
                    //     Yii::$app->params['tablaOcrDatos']['radiDocPrincipales']
                    // );

                    // if($helperOcrDatos['status'] != true){
                    //     Yii::$app->session->setFlash('error', $helperOcrDatos['message']);
                    // }

                    $pdfFiles[] = [
                        'nombreRadiDocumento' => $modelDoc->nombreRadiDocumento
                    ];

                    $pdfFilesDos[] = $keyFile;
                }
            }

            # Nombre del archivo que se esta cargando al cual se le establece un nombre estandar + id
            $filename = $modelFile->numeroRadiRadicado . '-1';

            $nombreClienteCompleto = explode(' ', $modelCliente->cliente->nombreCliente);
            if (count($nombreClienteCompleto) === 4) {
                $primerNombre = $nombreClienteCompleto[0];
                $segundoNombre = $nombreClienteCompleto[1];
                $primerApellido = $nombreClienteCompleto[2];
                $segundoApellido = $nombreClienteCompleto[3];
            } else {
                $primerNombre = $nombreClienteCompleto[0] ?? '';
                $segundoNombre = '';
                $primerApellido = $nombreClienteCompleto[1] ?? '';
                $segundoApellido = $nombreClienteCompleto[2] ?? '';
            }

            $pdfData = [
                'numeroRadiRadicado'   => $modelFile->numeroRadiRadicado,
                'creacionRadiRadicado' => date("Y-m-d"),
                'primerApellido'       => $primerApellido,
                'segundoApellido'      => $segundoApellido,
                'primerNombre'         => $primerNombre,
                'segundoNombre'        => $segundoNombre,
                'tipoIdentificación'   => $modelCliente->tipoIdentificacion->idTipoIdentificacion,
                'numeroIdentificacion' => str_split($modelCliente->cliente->numeroDocumentoCliente),
                'direccion'            => $modelCliente->cliente->direccionCliente,
                'telefono'             => str_split($modelCliente->cliente->telefonoCliente),
                'ciudad'               => $modelCliente->cliente->idNivelGeografico30->nomNivelGeografico3,
                'departamento'         => $modelCliente->cliente->idNivelGeografico20->nomNivelGeografico2,
                'email'                => $modelCliente->cliente->correoElectronicoCliente,
                'tipoEmpleador'        => $request['FormsFonprecon']['tipoEmpleador'],
                'cargo'                => $request['FormsFonprecon']['cargo'],
                'tipoSolicitud' => (int) $request['RegistroPqrs']['tipoSolicitud'],
                'medioRespuesta' => $request['FormsFonprecon']['medioRespuesta'],
                'pdfFiles' => $pdfFilesDos
            ];

            # Generar pdf de la radicacion externa
            $tempPath = Yii::getAlias('@webroot') . "/tmp";

            // Verificar que la carpeta exista y crearla en caso de que no exista
            if (!FileHelper::createDirectory($tempPath, 0775, true)) {
                $transaction->rollBack();
                $messageAlert .= Yii::$app->session->setFlash('error', 'El directorio no existe');
            }

            $pdfFilename = "$filename.pdf";
            $tempFullPath = "$tempPath/$pdfFilename";

            PdfController::generar_pdf('RadicacionEmail', 'radiRadicadoPqrsFonprecon', $filename, $tempPath, $pdfData, $pdfFiles, 'footerCliente');
            HelperBodega::saveFile($pathUploadFile, $pdfFilename, $tempFullPath);

            $pathinfo = filesize($tempFullPath);

            # Agregar PDF a la tabla radiDocumentos
            $modelDocPrincipal = new RadiDocumentos;
            $modelDocPrincipal->idRadiRadicado = $modelFile->idRadiRadicado;
            $modelDocPrincipal->idUser = $idUserPqrs;// ORFEO
            $modelDocPrincipal->nombreRadiDocumento = $pdfFilename;
            $modelDocPrincipal->rutaRadiDocumento = $pathUploadFile;
            $modelDocPrincipal->extencionRadiDocumento = 'pdf';
            $modelDocPrincipal->idGdTrdTipoDocumental  = $modelFile->idTrdTipoDocumental;
            $modelDocPrincipal->isPublicoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
            $modelDocPrincipal->descripcionRadiDocumento = 'Anexo principal del documento';
            $modelDocPrincipal->numeroRadiDocumento    = 1;
            $modelDocPrincipal->tamanoRadiDocumento    = '' . $pathinfo / 1000 . ' KB';
            $modelDocPrincipal->publicoPagina = $modelDoc->publicoPagina ?? CgEstados::getCodigoEstado('statusTodoText', 'inactivo');

            if (!$modelDocPrincipal->save()) {
                @unlink($tempFullPath);
                $transaction->rollBack();
                $errors[] = $modelDocPrincipal->getErrors();
            } else {
                # Envio de correo al usuario tramitador Pqrs
                $headMailText  = Yii::t('app', 'headMailRegisterPqrs',[
                    'numRadicado' => $numRadicado['numeroRadiRadicado']
                ]);
                $textBody  = Yii::t('app', 'textBodyRegisterPqrs', [
                    'numRadicado'  => $numRadicado['numeroRadiRadicado'],
                    'asunto'       => $modelFile->asuntoRadiRadicado,
                    'fechaActual'  => date("Y-m-d"),
                    'NameUser'     => $modelUser->userDetalles->nombreUserDetalles. ' '. $modelUser->UserDetalles->apellidoUserDetalles,
                ]);

                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelFile->idRadiRadicado));
                $bodyMail = 'radicacion-html';
                $subject = 'subjectRegisterPqrs';

                # Agregar numero de anexos si existen al bodyText del correo
                if($numeroDocumento > 0){
                    $textBody  = $textBody.' '.Yii::t('app', 'addAnexoCommentPqrs',[
                        'numAnexos' => $numeroDocumento
                    ]);
                }

                $documentosExist[] = $tempFullPath;

                HelperCorreoAsync::envioAdjuntos($modelUser->email, $headMailText, $textBody, $bodyMail, $documentosExist, $dataBase64Params, $subject, '', false);
                # Fin de envio de correo al usuario tramitador Pqrs

                # Notificacion via correo electrónico al usuario logueado
                if($modelFile->autorizacionRadiRadicados == Yii::$app->params['seguimientoViaPQRS']['text']['CorreoElectrónico']) {
                    /***  Log Auditoria  ***/
                    HelperLog::logAdd(
                        true,
                        $idUserPqrs,
                        $modelFile->idTrdTipoDocumental,
                        Yii::$app->controller->route, //Modulo
                        "El ciudadano ".$modelCliente->cliente->nombreCliente." autorizó el envío de respuesta por correo electrónico.", //evento
                        '', // data old
                        '', //Data
                        [] //No validar estos campos
                    );
                    /*** Fin log Auditoria ***/

                    # Envio de correo al usuario registrador
                    $headMailText  = Yii::t('app', 'headMailPqrsRequest',[
                        'numRadicado' => $numRadicado['numeroRadiRadicado']
                    ]);
                    $textBody  = Yii::t('app', 'textBodyPqrsRequest', [
                        'numRadicado'   => $numRadicado['numeroRadiRadicado'],
                        'asunto'        => $modelFile->asuntoRadiRadicado,
                        'NombreCliente' => $modelCliente->cliente->nombreCliente.' '.$modelCliente->cliente->primerApellidoCliente,
                    ]);

                    $bodyMail = 'radicacion-html';
                    $subject = 'subjectPqrsRequest';

                    $file['fullpath'] = $tempFullPath;
                    $file['deleteFile'] = true;
                    $link = Yii::$app->urlManager->createAbsoluteUrl(['site/login']);
                    $nameButtonLink = Yii::t('app', 'sendCitizenEnter');
                    HelperCorreoAsync::sendEmail($notificarVia, $headMailText, $textBody, $bodyMail, [$file], $link, $subject, $nameButtonLink);
                    # Fin de envio de correo al usuario registrador
                } else {
                    @unlink($tempFullPath);
                }
            }

            $transaction->commit();

            # Validación de almacenamiento
            if(count($errors) >= 1){
                foreach($errors as $model) {
                    foreach($model as $key) {
                        foreach($key as $message){
                            Yii::$app->session->setFlash('error', $message);
                        }
                    }
                }
            }

            # Validación de errores
            if(isset($modelFile) && count($errors) == 0 ) {
                Yii::$app->session->setFlash('success', $modelcgFormulariosPqrs->nombreCgFormulariosPqrs.' Registrada con éxito, número de radicado: ' . $modelFile->numeroRadiRadicado);
                return $this->goHome();

            } elseif (isset($messageAlert)) {
                return $this->goHome();

            } else {
                Yii::$app->session->setFlash('error', 'Error al procesar solicitud '.$modelcgFormulariosPqrs->nombreCgFormulariosPqrs);
                return $this->goHome();
            }
        }

        if (yii::$app->user->identity['username'] == Yii::$app->params['userAnonimoPQRS']) {
            $listFormularioPqrs = ArrayHelper::map(
                CgFormulariosPqrs::find()
                    ->where(['idCgFormulariosPqrs' => Yii::$app->params['cgFormulariosPqrsIdPqrs']])
                    ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
        } else {
            $listFormularioPqrs = ArrayHelper::map(
                CgFormulariosPqrs::find()
                    ->where(['estadoCgFormulariosPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->all(), 'idCgFormulariosPqrs', 'nombreCgFormulariosPqrs');
        }

        $listFormularioPqrsDetalle = ArrayHelper::map(
            CgFormulariosPqrsDetalle::find()
            ->where(['estadoCgFormulariosPqrsDetalle' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andWhere(['idCgFormulariosPqrs' => $tipoTramite])
            ->all(), 'idCgFormulariosPqrsDetalle', 'nombreCgFormulariosPqrsDetalle');

        if (isset($request) && isset($request['RegistroPqrs']['tipoSolicitud']) && $request['RegistroPqrs']['tipoSolicitud'] !== "") {
            $dataFormularioPqrsDetalle = CgFormulariosPqrsDetalle::find()
                ->where(['estadoCgFormulariosPqrsDetalle' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                ->one();
            if ($dataFormularioPqrsDetalle['datosSelectorPrestacionCgFormulariosPqrsDetalle'] !== "No" && $dataFormularioPqrsDetalle['datosSelectorPrestacionCgFormulariosPqrsDetalle'] !== "") {
                $datosSelectorPrestacionCgFormulariosPqrsDetalle = Yii::$app->params[$dataFormularioPqrsDetalle['datosSelectorPrestacionCgFormulariosPqrsDetalle']];
                $activarBeneficiarioCgFormulariosPqrsDetalle = $dataFormularioPqrsDetalle['activarBeneficiarioCgFormulariosPqrsDetalle'];
                $existenSelectoresAdicionales = true;
            }

            if ($dataFormularioPqrsDetalle['datosSelectorBeneficiarioCgFormulariosPqrsDetalle'] !== "No" && $dataFormularioPqrsDetalle['datosSelectorBeneficiarioCgFormulariosPqrsDetalle'] !== "") {
                $datosSelectorBeneficiarioCgFormulariosPqrsDetalle = Yii::$app->params[$dataFormularioPqrsDetalle['datosSelectorBeneficiarioCgFormulariosPqrsDetalle']];
                $existenSelectoresAdicionales = true;
            }

            if (isset($request) && isset($request['FormsFonprecon']['categoriaPrestacion'])) {
                if ($request['FormsFonprecon']['categoriaPrestacion'] === $activarBeneficiarioCgFormulariosPqrsDetalle) {
                    $activarSelectBeneficiario = true;
                } else {
                    $docsFormularioPqrsDetalle = CgFormulariosPqrsDetalleDocumentos::find()
                        ->where(['estadoCgFormulariosPqrsDetalleDocumentos' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                        ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                        ->andWhere(['combiCgFormulariosPqrsDetalleDocumentos' => $request['FormsFonprecon']['categoriaPrestacion']])
                        ->all();

                    $mostrarDocs = true;
                    $activarGuardar = true;
                }
            }

            if (isset($request) && isset($request['FormsFonprecon']['calidadBeneficiario']) && $activarSelectBeneficiario) {
                $docsFormularioPqrsDetalle = CgFormulariosPqrsDetalleDocumentos::find()
                    ->where(['estadoCgFormulariosPqrsDetalleDocumentos' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                    ->andWhere(['combiCgFormulariosPqrsDetalleDocumentos' => $request['FormsFonprecon']['calidadBeneficiario']])
                    ->all();

                $mostrarDocs = true;
                $activarGuardar = true;
            }

            if (!$existenSelectoresAdicionales) {
                $docsFormularioPqrsDetalle = CgFormulariosPqrsDetalleDocumentos::find()
                    ->where(['estadoCgFormulariosPqrsDetalleDocumentos' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->andWhere(['idCgFormulariosPqrsDetalle' => $request['RegistroPqrs']['tipoSolicitud']])
                    ->all();

                $mostrarDocs = true;
                $activarGuardar = true;
            }
        }

        if ((isset($request) && isset($request['reloadForm']) && $request['reloadForm'] === "true") || (isset($request) && isset($request['RegistroPqrs']['tipoSolicitud']) && $request['RegistroPqrs']['tipoSolicitud'] === "")) {
            return $this->render('index', [
                'model_registro_pqrs'          => new RegistroPqrs,
                'list_formulario_pqrs'         => $listFormularioPqrs ?? [],
                'list_formulario_pqrs_detalle' => $listFormularioPqrsDetalle,
                'id_tipo_tramite_actual'       => $tipoTramite,
                'listClasificacion'            => [],
            ]);
        }

        return $this->render('index-forms-fonprecon', [
            'model_registro_pqrs'          => new RegistroPqrs,
            'list_formulario_pqrs'         => $listFormularioPqrs ?? [],
            'list_formulario_pqrs_detalle' => $listFormularioPqrsDetalle,
            'form_fonprecon'               => new FormsFonprecon,
            'list_medio_respuesta'         => Yii::$app->params['medioRespuesta'],
            'list_calidad_causante'        => Yii::$app->params['calidadCausante'],
            'list_tipo_empleador'          => Yii::$app->params['tipoEmpleador'],
            'list_categoria_prestacion'    => $datosSelectorPrestacionCgFormulariosPqrsDetalle,
            'list_calidad_beneficiario'    => $datosSelectorBeneficiarioCgFormulariosPqrsDetalle,
            'data_activar_beneficiario'    => $activarBeneficiarioCgFormulariosPqrsDetalle,
            'data_formulario_pqrs_detalle' => $dataFormularioPqrsDetalle ?? [],
            'docs_formulario_pqrs_detalle' => $docsFormularioPqrsDetalle ?? [],
            'exceptios_file_pqrs'          => Yii::$app->params['exceptiosFilePqrsFonprecon'],

            'id_tipo_tramite_actual'       => $request['RegistroPqrs']['tipoTramite'],
            'id_tipo_solicitud_actual'     => $request['RegistroPqrs']['tipoSolicitud'],
            'cargo_actual'                 => $request['FormsFonprecon']['cargo'] ?? '',
            'medio_respuesta_actual'       => $request['FormsFonprecon']['medioRespuesta'] ?? '',
            'calidad_causante_actual'      => $request['FormsFonprecon']['calidadCausante'] ?? '',
            'tipo_empleador_actual'        => $request['FormsFonprecon']['tipoEmpleador'] ?? '',
            'categoria_prestacion_actual'  => $request['FormsFonprecon']['categoriaPrestacion'] ?? '',
            'calidad_beneficiario_actual'  => $request['FormsFonprecon']['calidadBeneficiario'] ?? '',
            'activar_select_beneficiario'  => $activarSelectBeneficiario,
            'envio_por_selectores'         => $request['envioPorSelectores'] ?? false,
            'mostrar_docs'                 => $mostrarDocs,
            'activar_guardar'              => $activarGuardar
        ]);
    }

    public function actionSeguimientoVia() {

        $request = Yii::$app->request->post();

        $modelCliente = ClientesCiudadanosDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);

        if($request['seguimientoVia'] == Yii::$app->params['seguimientoViaPQRS']['text']['CorreoElectrónico']){
            return  Yii::$app->user->identity['email'];
        }

        if($request['seguimientoVia'] == Yii::$app->params['seguimientoViaPQRS']['text']['DirecciónFísica']){
            $clientes = Clientes::findOne(['idCliente' => $modelCliente->idCliente]);
            return $clientes['direccionCliente'];
        }

        return 0;
    }

    public function actionCargarDocumento() {
        return true;
    }
}
