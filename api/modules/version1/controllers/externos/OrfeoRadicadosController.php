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

namespace api\modules\version1\controllers\externos;

use api\components\correo\HelperCorreoAsync;
use api\components\HelperBodega;
use yii\web\Controller;
use yii\web\UploadedFile;
use Yii;
use api\components\HelperExternos;
use api\components\HelperNotification;
use api\components\HelperLog;
use api\components\HelperFiles;

/*** Modelos ***/
use api\models\CgTiposRadicados;
use api\models\GdTrdDependencias;
use api\models\CgNumeroRadicado;
use common\models\User;
use api\models\UserDetalles;
use api\models\RadiRadicados;
use api\models\RadiRemitentes;
use api\models\Clientes;
use api\models\RadiDocumentos;
use api\models\CgTransaccionesRadicados;
use api\models\RadiRadicadosAsociados;
use api\models\CgEstados;
use api\models\RadiRadicadosDetalle;
use api\models\Roles;
use api\models\GdExpedientes;
use api\components\HelperExpedient;
use api\models\ngConfigs;
use api\models\GdTrd;
use api\models\GdTrdSubseries;
use api\models\RadiResponsables;

/*** Controladores ***/
use api\modules\version1\controllers\radicacion\RadicadosController;

/**
 * radicados externos controller for the `version1` module
 */
class OrfeoRadicadosController extends Controller
{
    public function behaviors()
    {
        return [
            'corsFilter' => [
                'class' => \yii\filters\Cors::class,
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => [
                    'create' => ['POST']
                ],
            ],
        ];
    }

    public static function gdExpTiempoRetencion($idGdTrdSerie, $idGdTrdSubserie, $idGdTrdDependencia)
    {
        $gdTrd = GdTrd::find()
            ->where(['idGdTrdSerie' => $idGdTrdSerie, 'idGdTrdSubserie' => $idGdTrdSubserie, 'idGdTrdDependencia' => $idGdTrdDependencia])
            ->andWhere(['estadoGdTrd' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $gdTrd =  $gdTrd->one();

        if ($gdTrd == null) {
            return false;
        }

        $gdTrdSubserie = GdTrdSubseries::find()->where(['idGdTrdSubserie' => $gdTrd->idGdTrdSubserie]);
        $gdTrdSubserie = $gdTrdSubserie->one();

        if (isset($gdTrdSubserie)) {
            return [
                'tiempoGestionGdExpedientes' => date("Y-m-d H:i", strtotime(date("Y-m-d H:i") . "+{$gdTrdSubserie->tiempoGestionGdTrdSubserie} year")),
                'tiempoCentralGdExpedientes' => date("Y-m-d H:i", strtotime(date("Y-m-d H:i") . "+{$gdTrdSubserie->tiempoCentralGdTrdSubserie} year"))
            ];
        }

        return false;
    }

    /** Servicio para crear un radicado con su correspondiente expediente */
    public function actionCreate() 
    {
        /*** Recupera toda la información que viaja por las cabeceras ***/
        $headers = getallheaders();
        /*** Helper que valida si el token existe y es valido ***/
        $dataHelper = HelperExternos::validateToken($headers);

        /*** Declaraciones ***/
        $infoMailProcess = '';
        $errors = [];
        $saveValidate = true;
        $data = [];
        $nivelGeografico1 = [];
        $nivelGeografico2 = [];
        $nivelGeografico3 = [];
        $idAsociadosAlRadicado = [];
        $numAsociadosAlRadicado = [];

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $data = Yii::$app->request->getBodyParam('data');
            $request = json_decode($data, true);

            $requestValidate = HelperExternos::validarJson($request, 'radicadosCreateExternosMedicinaLegal');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            $requestCamposValidatevsbd = HelperExternos::validarCampoVsbd($request, 'radicadosCreateExternosVsbdMedicinaLegal');
            if(count($requestCamposValidatevsbd['dataNull']) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestCamposValidatevsbd['dataNull'],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            /** Validación de usuario tramitador busca información */
            $userTramitador = UserDetalles::findOne(['documento' => $request['documentoIdentidadTramitador']]);
            if(!isset($userTramitador)){
                $userTramitador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);
            }
            $userCreador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);

            /*** Si el idCreador es igual al idTramitador el radicano no se llevará a cabo ***/
            // if($dataHelper['model']->userCgCreadorProveedorExterno == $userTramitador->idUser ) {
            //     $response = [
            //         'message' => Yii::$app->params['errorProveedorExterno'],
            //         'data' => Yii::$app->params['errorProveedorExternoTextTramitadorCreadorSimilar'],
            //         'status' => Yii::$app->params['statusErrorValidacion'],
            //     ];

            //     return $response;
            // }

            $idDependencia = isset($request['codigoDependenciaTramitador']) ? $request['codigoDependenciaTramitador'] : $userTramitador->user->gdTrdDependencia->idGdTrdDependencia;

            /*** Si existen los diasRestantes se toma si no el sistema validará de acuerdo al tipo documental ***/
            if(isset($request['diasRestantes'])) {
                $calcularfechaVencimiento = RadicadosController::calcularfechaVencimiento($request['idTrdTipoDocumental'], $request['diasRestantes']);
            } else {
                $calcularfechaVencimiento = RadicadosController::calcularfechaVencimiento($request['idTrdTipoDocumental'], '');
            }
            $request['fechaVencimientoRadiRadicados'] = date("Y-m-d H:i:s", strtotime($calcularfechaVencimiento['fechaFormatoDB']));


            $userDetallesCreador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);

            /*** Se consulta la información de la configuración realizada para el cliente al que se le esta implementando ORFEO NG ***/
            $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
            $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $idDependencia]);

            $transaction = Yii::$app->db->beginTransaction();

            /*** Número de radicado ***/
            $idTipoRadicado = Yii::$app->params['idCgTipoRadicado']['radiEntrada'];
            $idMedioRecepcion = Yii::$app->params['CgMedioRecepcionNumber']['asisgancionSistema'];
            $estructura = RadicadosController::generateNumberFiling($idTipoRadicado, $modelCgNumeroRadicado, $modelDependencia);

            /*** Instancia del modelo para crear radicados ***/
            $modelRadicado = new RadiRadicados;

            /*** Campos calculados ***/
            $modelRadicado->numeroRadiRadicado            = $estructura['numeroRadiRadicado'];
            $modelRadicado->fechaVencimientoRadiRadicados = $request['fechaVencimientoRadiRadicados'];
            /*** Campos automaticos ***/
            $modelRadicado->user_idCreador                = $dataHelper['model']->userCgCreadorProveedorExterno;
            $modelRadicado->idTrdDepeUserCreador          = $userCreador->user->gdTrdDependencia->idGdTrdDependencia;
            /*** Campos obligatorios ***/
            $modelRadicado->asuntoRadiRadicado            = $request['asuntoRadicado'];
            $modelRadicado->idTrdTipoDocumental           = $request['idTrdTipoDocumental'];
            $modelRadicado->idCgTipoRadicado              = $idTipoRadicado;
            $modelRadicado->idCgMedioRecepcion            = $idMedioRecepcion;
            /*** Campos opcionales ***/
            if (isset($request['prioridadRadicado']) && $request['prioridadRadicado'] == 1) { $prioridad = 1; } else { $prioridad = 0; }
            $modelRadicado->PrioridadRadiRadicados        = $prioridad;
            $modelRadicado->foliosRadiRadicado            = (string) 1;
            $modelRadicado->idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value;
            $modelRadicado->idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value;

            $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
            $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $userCreador->user->gdTrdDependencia->idGdTrdDependencia]);
            $generateNumberFiling = RadicadosController::generateNumberFiling($modelRadicado->idCgTipoRadicado, $modelCgNumeroRadicado, $gdTrdDependencias, true);

            $modelRadicado->isRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $modelRadicado->numeroRadiRadicado = $generateNumberFiling['numeroRadiRadicado'];
            $modelRadicado->creacionRadiRadicado = date("Y-m-d H:i:s");

            if($modelRadicado->save()) {
                $modelRadiRadicadosDetalle = new RadiRadicadosDetalle;
                $modelRadiRadicadosDetalle->idRadiRadicado = $modelRadicado->idRadiRadicado;
                $modelRadiRadicadosDetalle->radicadoExternoRadiradicadosDetalle = $request['radicadoExterno'];
                $modelRadiRadicadosDetalle->sistemaExternoRadiradicadosDetalle = $request['sistemaExterno'];
                $modelRadiRadicadosDetalle->fechaIngresoExternoRadiradicadosDetalle = $request['fechaIngresoExterno'];
                $modelRadiRadicadosDetalle->numeroCasoExternoRadiradicadosDetalle = $request['numeroCasoExterno'];
                $modelRadiRadicadosDetalle->autoridadCasoExternoRadiradicadosDetalle = $request['autoridadCasoExterno'];
                $modelRadiRadicadosDetalle->referenciaExternoRadiradicadosDetalle = $request['referenciaExterno'];
                $modelRadiRadicadosDetalle->noCasoRadiRadicado = $modelRadiRadicadosDetalle->numeroCasoExternoRadiradicadosDetalle;
                $modelRadiRadicadosDetalle->tipoRadiRadicado = $modelRadicado->idCgTipoRadicado;
                if (!$modelRadiRadicadosDetalle->save()) {
                    $saveValidate = false;
                    $errors[] = $modelRadiRadicadosDetalle->getErrors();
                }

                /** Informaicòn asociado al usuario responsable del radicado **/
                $modelResponsable = new RadiResponsables;
                $modelResponsable->idRadiRadicado = $modelRadicado->idRadiRadicado;
                $modelResponsable->idUsersRadiResponsables = $userTramitador->idUser;
                $modelResponsable->idDepeRadiResponsables = $userTramitador->user->idGdTrdDependencia;
                if (!$modelResponsable->save()) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app','errorValidacion'),
                        'errors' => $modelResponsable->getErrors(),
                        'data' => null,
                    ];
                }

                /** informaciòn del remitente/destinatario asociado al radicado **/
                foreach($request['remitentes'] as $key => $remitente) {
                    if (isset($remitente['numeroDocumentoCliente'])) {
                        $modelCliente = Clientes::findOne(['numeroDocumentoCliente' => $remitente['numeroDocumentoCliente']]);
                        $modelRemitentes = new RadiRemitentes();
                        $modelRemitentes->idRadiRadicado = $modelRadicado->idRadiRadicado;
                        $modelRemitentes->idRadiPersona  = $modelCliente->idCliente;
                        $modelRemitentes->idTipoPersona  = $modelCliente->idTipoPersona;
                        if(!$modelRemitentes->save()) {
                            $saveValidate = false;
                            $errors[] = $modelRemitentes->getErrors();
                        }

                    } else {
                        $modelCliente = new Clientes;
                        $modelCliente->attributes = $remitente;

                        if($modelCliente->save()) {
                            $modelRemitentes = new RadiRemitentes();
                            $modelRemitentes->idRadiRadicado = $modelRadicado->idRadiRadicado;
                            $modelRemitentes->idRadiPersona  = $modelCliente->idCliente;
                            $modelRemitentes->idTipoPersona  = $modelCliente->idTipoPersona;
                            if(!$modelRemitentes->save()) {
                                $saveValidate = false;
                                $errors[] = $modelRemitentes->getErrors();
                            }
                        } else {
                            $saveValidate = false;
                            $errors[] = $modelRemitentes->getErrors();
                        }
                    }
                }

                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'add']);
                $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New'].', creación automatica desde el servicio web';
                /***    Log de Radicados  ***/
                HelperLog::logAddFiling(
                    $userDetallesCreador->idUser, //Id user
                    $userDetallesCreador->user->username, //username
                    $modelRadicado->idRadiRadicado, //Id radicado
                    $idTransacion->idCgTransaccionRadicado,
                    $observationFiling, //observación
                    $modelRadicado,
                    array() //No validar estos campos
                );

                $findExpediente = GdExpedientes::find()->where(['nombreGdExpediente' => $request['numeroCasoExterno']])->one();
                if (!$findExpediente) {
                    $modelExpediente = new GdExpedientes();
                    $modelExpediente->descripcionGdExpediente = "externos";
                    $modelExpediente->existeFisicamenteGdExpediente = false;
                    $modelExpediente->fechaProcesoGdExpediente = date("Y-m-d");
                    $modelExpediente->idGdTrdDependencia = $userCreador->user->gdTrdDependencia->idGdTrdDependencia;
                    $modelExpediente->nombreGdExpediente = 'No. CASO: '.$request['numeroCasoExterno'];
                    $modelExpediente->idUser = $userCreador->user->id;
                    $modelExpediente->idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value;
                    $modelExpediente->idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value;
                    $gdExpTiempoRetencion = self::gdExpTiempoRetencion($modelExpediente->idGdTrdSerie, $modelExpediente->idGdTrdSubserie, $modelExpediente->idGdTrdDependencia);
                    if (!$gdExpTiempoRetencion) {
                        $saveValidate = false;
                        $errors[] = 'gdExpTiempoRetencion';
                    }

                    $modelExpediente->tiempoGestionGdExpedientes = $gdExpTiempoRetencion['tiempoGestionGdExpedientes'];
                    $modelExpediente->tiempoCentralGdExpedientes = $gdExpTiempoRetencion['tiempoCentralGdExpedientes'];

                    //Datos para la construcción del numero Expediente (año+dependencia+serie+subserie+consecutivo)
                    $anio =  date("Y");
                    $dependencia = $modelExpediente->gdTrdDependencia->codigoGdTrdDependencia;
                    $serie = $modelExpediente->gdTrdSerie->codigoGdTrdSerie;
                    $subserie = $modelExpediente->gdTrdSubserie->codigoGdTrdSubserie;
                    $consecutivo = $modelExpediente->gdTrdDependencia->consecExpedienteGdTrdDependencia;
                    $modelExpediente->numeroGdExpediente = $anio . $dependencia . $serie . $subserie . $consecutivo;

                    $updateDependence = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelExpediente->idGdTrdDependencia]);
                    $updateDependence->consecExpedienteGdTrdDependencia = $consecutivo + 1;
                    if (!$updateDependence->save()) {
                        $saveValidate = false;
                        $errors[] = $updateDependence->getErrors();
                    }

                    if ($modelExpediente->save()) {
                        $modelExpediente = GdExpedientes::find()->where(['idGdExpediente' => $modelExpediente->idGdExpediente])->one();
                        $modelUserDetalle = UserDetalles::find()->where(['idUser' => $modelExpediente->idUser])->one();

                        $dataExpediente = 'Id expediente: ' . $modelExpediente->idGdExpediente;
                        $dataExpediente .= ', Número expediente: ' . $modelExpediente->numeroGdExpediente;
                        $dataExpediente .= ', Nombre expediente: ' . $modelExpediente->nombreGdExpediente;
                        $dataExpediente .= ', Usuario: ' . "$modelUserDetalle->nombreUserDetalles $modelUserDetalle->apellidoUserDetalles";
                        $dataExpediente .= ', Dependencia: ' . $modelExpediente->gdTrdDependencia->nombreGdTrdDependencia;
                        $dataExpediente .= ', Serie: ' . $modelExpediente->gdTrdSerie->nombreGdTrdSerie;
                        $dataExpediente .= ', Subserie: ' . $modelExpediente->gdTrdSubserie->nombreGdTrdSubserie;
                        $dataExpediente .= ', Ubicación: ' . $modelExpediente->ubicacionGdExpediente;
                        $dataExpediente .= ', Tiempo de gestión: ' . $modelExpediente->tiempoGestionGdExpedientes;
                        $dataExpediente .= ', Tiempo central: ' . $modelExpediente->tiempoCentralGdExpedientes;
                        $dataExpediente .= ', Fecha de creación: ' . $modelExpediente->creacionGdExpediente;
                        $dataExpediente .= ', Fecha de inicio del expediente: ' . $modelExpediente->fechaProcesoGdExpediente;
                        $dataExpediente .= ((bool) $modelExpediente->existeFisicamenteGdExpediente == true) ? ', ¿Existe físicamente?: Sí' : ', ¿Existe físicamente?: No';
                        $dataExpediente .= ', Estado: ' . Yii::$app->params['statusExpedienteNumber'][$modelExpediente->estadoGdExpediente];

                        /***    Log de Auditoria  ***/
                        HelperLog::logAdd(
                            true,
                            $userCreador->user->id, //Id user
                            $userCreador->user->username, //username
                            Yii::$app->controller->route, //Modulo
                            Yii::$app->params['eventosLogText']['crear'] . " con el número de expediente: " . $modelExpediente->numeroGdExpediente . ", en la tabla GdExpedientes", //texto para almacenar en el evento
                            '',
                            $dataExpediente, //Data
                            array() //No validar estos campos
                        );
                        /***    Fin log Auditoria   ***/

                        $numeroExpediente = $modelExpediente->numeroGdExpediente;
                        $serie = $modelExpediente->gdTrdSerie->nombreGdTrdSerie;
                        $subserie = $modelExpediente->gdTrdSubserie->nombreGdTrdSubserie;
                        $idUserLogeado = $userCreador->user->id;
                        $idDepeUserLogeado = $userCreador->user->gdTrdDependencia->idGdTrdDependencia;
                        $idExpediente = $modelExpediente->idGdExpediente;

                        $observacion = "Se creó el expediente asignándole el número " . $numeroExpediente . ", aplicando la serie: " . $serie . " y la subserie: " . $subserie;
                        if ((bool) $modelExpediente->existeFisicamenteGdExpediente == true) {
                            $observacion .= '. El expediente está conformado fisica y electrónicamente';
                        } else {
                            $observacion .= '. El expediente está conformado electrónicamente';
                        }

                        /*** Log expediente  ***/
                        HelperLog::logAddExpedient(
                            $idUserLogeado, //Id user
                            $idDepeUserLogeado, // Id dependencia
                            $idExpediente, //Id expediente
                            Yii::$app->params['operacionExpedienteText']['CrearExpediente'], //Operación
                            $observacion //observación
                        );

                        /** Procesar inclusion de radicados al expediente creado */

                        $radicadosIncludeExpedient = [];
                        $radicadosIncludeExpedient[] = ['id' => $modelRadicado->idRadiRadicado];
                        $dataUser = [
                            'idUser' => $userCreador->user->id,
                            'idGdTrdDependenciaUser' => $userCreador->user->gdTrdDependencia->idGdTrdDependencia
                        ];

                        $includeInExpedient = HelperExpedient::includeInExpedient($radicadosIncludeExpedient, $modelExpediente, false, $dataUser);
                        if ($includeInExpedient['status'] == false) {
                            $errors[] = $includeInExpedient;
                            $saveValidate = false;
                        }
                        /** Fin Procesar inclusion de radicados al expediente creado */
                    } else {
                        $saveValidate = false;
                        $errors[] = $modelExpediente->getErrors();
                    }
                } else {
                    /** Procesar inclusion de radicados al expediente creado */
                    $radicadosIncludeExpedient = [];
                    $radicadosIncludeExpedient[] = ['id' => $modelRadicado->idRadiRadicado];
                    $dataUser = [
                        'idUser' => $userCreador->user->id,
                        'idGdTrdDependenciaUser' => $userCreador->user->gdTrdDependencia->idGdTrdDependencia
                    ];
                    $includeInExpedient = HelperExpedient::includeInExpedient($radicadosIncludeExpedient, $findExpediente, false, $dataUser);
                    if ($includeInExpedient['status'] == false) {
                        $errors[] = $includeInExpedient;
                        $saveValidate = false;
                    }
                }


                // Guarda la actualización del consecutivo del numero de radicado
                $estructura['modelCgTiposRadicados']->save();

                /***  Notificacion  ***/
                HelperNotification::addNotification(
                    $dataHelper['model']->userCgProveedorExterno0->id, //Id user creador
                    $userTramitador->idUser, // Id user notificado
                    Yii::t('app','messageNotification')['createOrReassingFile'].$modelRadicado->numeroRadiRadicado, //Notificacion
                    Yii::$app->params['routesFront']['viewRadicado'], // url
                    $modelRadicado->idRadiRadicado // id radicado
                );
                /***  Fin Notificacion  ***/

                if ($idTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada']) {

                    $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelRadicado->idRadiRadicado));

                    // Envia la notificación de correo electronico al usuario de tramitar
                    $headMailText = Yii::t('app', 'headMailTextRadicado', [
                        'numRadicado' => $modelRadicado->numeroRadiRadicado,
                    ]);

                    $textBody = Yii::t('app', 'textBodyAsignacionRadicado', [
                        'numRadicado' => $modelRadicado->numeroRadiRadicado,
                        'asunto' => $modelRadicado->asuntoRadiRadicado,
                        'user' => $userDetallesCreador->nombreUserDetalles . ' ' . $userDetallesCreador->apellidoUserDetalles,
                        'nameDependencia' => $modelDependencia->nombreGdTrdDependencia,
                        'dias' => $calcularfechaVencimiento['diasRestantes'],
                    ]);

                    $bodyMail = 'radicacion-html';
                    HelperCorreoAsync::radicacion($userTramitador->user->email, $headMailText, $textBody, $bodyMail, $dataBase64Params);
                }

            } else {
                $saveValidate = false;
                $errors[] = $modelRadicado->getErrors();
            }

            $fileUpload = UploadedFile::getInstanceByName('file');

            if($fileUpload){                

                if(isset($fileUpload->error) && $fileUpload->error === 1) {
                    $saveValidate = false;
                    $errors[] = $fileUpload->error;
                }

                if ($saveValidate) {
                    if($fileUpload) {
                        $resultado = HelperFiles::validateCgTamanoArchivo($fileUpload);
                        if(!$resultado['ok']) {
                            $saveValidate = false;
                            $errors[] = $resultado;
                        }
                    }
                }

                if ($saveValidate) {
                    $rutaOk = true;
                    $modelTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'attachmentMain']);
                    $idTransacion = $modelTransacion->idCgTransaccionRadicado;
                    $validationExtension = ['pdf','png','jpg'];
                    if (!in_array($fileUpload->extension, $validationExtension)) {
                        $saveValidate = false;
                        $errors[] = 'Extension '.$fileUpload->extension .' no valida';
                    }
                }
            
                if ($saveValidate) {
                    $nombreRadiDocumentoPrincipal = $fileUpload->name;
                    $modelRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $modelRadicado->idRadiRadicado])->one();
                    $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
                    $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;
                    $nombreArchivo = $modelRadicado->numeroRadiRadicado;
                    $pathPlantilla = date("Y") . "/" . $codigoGdTrdDependencia;

                    $createDirectoryResponse = HelperBodega::createDirectory($pathPlantilla);
                    if (!$createDirectoryResponse['status']) {
                        $saveValidate = false;
                        $errors[] = $createDirectoryResponse['errors']['error'];
                    }
                }

                if ($saveValidate) {
                    $nombreValido = trim(strtoupper($nombreRadiDocumentoPrincipal));

                    $nombreArchivo = $nombreArchivo . '-1.' . $fileUpload->extension;

                    $modelRadiDocumentosPrincipales = new RadiDocumentos;
                    $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
                    $modelRadiDocumentosPrincipales->idUser = $modelRadicado->user_idCreador;
                    $modelRadiDocumentosPrincipales->nombreRadiDocumento = $nombreArchivo;
                    $modelRadiDocumentosPrincipales->rutaRadiDocumento = $pathPlantilla;
                    $modelRadiDocumentosPrincipales->extencionRadiDocumento = $fileUpload->extension;
                    $modelRadiDocumentosPrincipales->numeroRadiDocumento = 1;
                    $modelRadiDocumentosPrincipales->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
                    $modelRadiDocumentosPrincipales->descripcionRadiDocumento = 'Documento soporte de la solicitud ingresada en ' . $request['sistemaExterno'];
                    $modelRadiDocumentosPrincipales->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $tamano = $fileUpload->size / 1000;
                    $modelRadiDocumentosPrincipales->tamanoRadiDocumento = '' . $tamano . ' KB';
                    if ($modelRadiDocumentosPrincipales->save()) {

                        HelperBodega::saveUploadedFile($pathPlantilla, $nombreArchivo, $fileUpload);

                        if (!$modelRadiDocumentosPrincipales->save()) {
                            $saveValidate = false;
                            $errors[] = $modelRadiDocumentosPrincipales->getErrors();
                        }

                    } else {
                        $errors[] = $modelRadiDocumentosPrincipales->getErrors();
                        $saveValidate = false;
                    }
                }

                if ($saveValidate) {
                    HelperLog::logAddFiling(
                        $userCreador->user->id,
                        $userCreador->user->username,
                        $modelRadicado->idRadiRadicado,
                        $idTransacion,
                        Yii::$app->params['eventosLogTextRadicado']['shipping'].' '.$nombreValido .$modelRadicado->numeroRadiRadicado,
                        $modelRadiDocumentosPrincipales,
                        array()
                    );
                }
            }

            if($saveValidate) {

                $dataResponse = array(
                    'numeroRadicado' => $modelRadicado->numeroRadiRadicado,
                    'numeroCaso' => $modelRadicado->radiRadicadosDetalle0->numeroCasoExternoRadiradicadosDetalle,
                );

                $transaction->commit();

                if( array_key_exists( 'radicadoAsociado', $request ) ){
                    if( is_array($request['radicadoAsociado']) ){
                        // Busca los radicados para asociar
                        $modelAsociar = RadiRadicados::find()->where(['IN', 'numeroRadiRadicado', $request['radicadoAsociado'] ])->all();
                        foreach( $modelAsociar as $asociar ){
                            // Asigna los ids asociados al radicado
                            $modelRadiAsociado = new RadiRadicadosAsociados();
                            $idAsociadosAlRadicado[] = $asociar['idRadiRadicado'];
                            $numAsociadosAlRadicado[] = $asociar['numeroRadiRadicado'];
                            $modelRadiAsociado->idRadiAsociado = $asociar['idRadiRadicado'];
                            $modelRadiAsociado->idRadiCreado = $modelRadicado->idRadiRadicado;
                            $modelRadiAsociado->save();
                        }
                    }
                }

                $dataRadicados = '';
                $dataRadicados = 'Id Radicado: '.$modelRadicado->idRadiRadicado;
                $dataRadicados .= ', Número Radicado: '.$modelRadicado->numeroRadiRadicado;
                $dataRadicados .= ', Asunto Radicado: '.$modelRadicado->asuntoRadiRadicado;
                $dataRadicados .= ', Tipo Radicación: '.$modelRadicado->cgTipoRadicado->nombreCgTipoRadicado;
                $dataRadicados .= ', Tipo Documental: '.$modelRadicado->trdTipoDocumental->nombreTipoDocumental;
                $dataRadicados .= ', Remitente/Destinatario: '.$modelCliente->nombreCliente;
                $dataRadicados .= ', Usuario Tramitador: '.$userTramitador->nombreUserDetalles ." ". $userTramitador->apellidoUserDetalles;
                $dataRadicados .= ', Usuario Creador: '.$userDetallesCreador->nombreUserDetalles . ' ' . $userDetallesCreador->apellidoUserDetalles;
                $dataRadicados .= ', Fecha creación: '.$modelRadicado->creacionRadiRadicado;

                if(isset($idAsociadosAlRadicado)){
                    if(count($idAsociadosAlRadicado) > 0 ){
                        $dataRadicados .= ', Ids Radicados Asociados: '.implode(', ', $idAsociadosAlRadicado);
                        $dataRadicados .= ', Radicados Asociados: '.implode(', ', $numAsociadosAlRadicado);
                    }
                }

                // Observación del Log
                $observation = Yii::$app->params['eventosLogText']['crear'] . ', en la tabla radicados';
                // Transaccion de crear radicado
                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    $userDetallesCreador->idUser, //Id user
                    $userDetallesCreador->user->username, //username
                    Yii::$app->controller->route, //Modulo
                    $observation, //texto para almacenar en el evento
                    '',
                    $dataRadicados, //Data
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria   ***/

                $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New'];

                /***    Log de Radicados  ***/
                HelperLog::logAddFiling(
                    $userDetallesCreador->idUser, //Id user
                    $userDetallesCreador->user->username, //username
                    $modelRadicado->idRadiRadicado, //Id radicado
                    $idTransacion->idCgTransaccionRadicado,
                    $observationFiling, //observación
                    $modelRadicado,
                    array() //No validar estos campos
                );

                /***  Notificacion  ***/
                HelperNotification::addNotification(
                    $userDetallesCreador->idUser, //Id user creador
                    $userTramitador->idUser, // Id user notificado
                    Yii::t('app','messageNotification')['createOrReassingFile'].$modelRadicado->numeroRadiRadicado, //Notificacion
                    Yii::$app->params['routesFront']['viewRadicado'], // url
                    $modelRadicado->idRadiRadicado // id radicado
                );
                /***  Fin Notificacion  ***/

                $response = [
                    'message' => 'OK',
                    'data' => $dataResponse,
                    'status' => 200,
                ];

            } else {

                $transaction->rollBack();

                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $errors,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            }

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        return $response;
    }

    /** Servicio para actualizar la información de un cliente */
    public function actionUpdateClient() 
    {
        $headers = getallheaders();
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();

            $requestValidate = HelperExternos::validarJson($request, 'updateClientExternosMedicinaLegal');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            $modelCliente = Clientes::findOne(['numeroDocumentoCliente' => $request['numeroDocumentoCliente']]);
            if ($modelCliente) {
                $modelCliente->attributes = $request;
                if($modelCliente->save()) {
                    $response = [
                        'message' => 'OK',
                        'data' => [
                            'numeroCasoExterno' => $request['numeroCasoExterno']
                        ],
                        'status' => 200,
                    ];
                } else {
                    $response = [
                        'message' => 'error',
                        'data' => [
                            'error' => Yii::$app->params['errorProveedorExterno'],
                            'numeroCasoExterno' => $request['numeroCasoExterno']
                        ],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                }

            } else {
                $response = [
                    'message' => 'error',
                    'data' => [
                        'error' => Yii::$app->params['errorProveedorExterno'],
                        'numeroCasoExterno' => $request['numeroCasoExterno']
                    ],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            }

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        return $response;
    }

    /** Servicio para crear un usuario externo este usuario debe ser parte de una dependencia configurada en el sistema */
    public function actionCreateExternalUser() 
    {
        $headers = getallheaders();
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();

            $requestValidate = HelperExternos::validarJson($request, 'createExternalUserMedicinaLegal');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            $saveDataValid = true;
            $user = new User();
            $userDetalles = new UserDetalles();
            $fecha_actual = date("Y-m-d");

            $transaction = Yii::$app->db->beginTransaction();

            $user->attributes = $request;

            if (!empty($request['idGdTrdDependencia'])) {
                $user->idGdTrdDependencia = $request['idGdTrdDependencia'];
            } else {
                $userCreador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);
                $user->idGdTrdDependencia = $userCreador->user->gdTrdDependencia->idGdTrdDependencia;
            }

            $user->username = $request['numeroDocumentoIdentidad'];
            $user->idRol = Yii::$app->params['idRoles']['Externo'];
            $password = 'externoUser123';
            $user->setPassword($password);
            $user->generateAuthKey();
            $user->accessToken = $user->generateAccessToken();
            $user->fechaVenceToken = date("Y-m-d",strtotime($fecha_actual."+ ".Yii::$app->params['TimeExpireToken']." days"));
            $user->status = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $user->idUserTipo = Yii::$app->params['tipoUsuario']['Externo'];

            $user->email = $request['correoElectronico'];

            if ($user->save()) {
                $userDetalles->attributes = $request;
                $userDetalles->documento = (string) $request['numeroDocumentoIdentidad'];
                $userDetalles->nombreUserDetalles = $request['primerNombre'] .' '. $request['segundoNombre'];
                $userDetalles->apellidoUserDetalles = $request['primerApellido'] .' '. $request['segundoApellido'];
                $userDetalles->cargoUserDetalles = 'Externo';
                $userDetalles->idUser = $user->id;
                $userDetalles->creacionUserDetalles = date('Y-m-d H:i:s');
                if (!$userDetalles->save()) {
                    $saveDataValid = false;
                }

            } else {
                $saveDataValid = false;
            }

            if ($saveDataValid) {
                $ususario = User::findOne(['id' => $user->id]);
                $rol = Roles::findOne(['idRol' => $ususario->idRol]);
                $ususarioDetalle = UserDetalles::findOne(['idUser' => $user->id]);
                $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $ususario->idGdTrdDependencia]);
                ($ususario->ldap) == 0 ? $autenticacion = 'Base de datos' : $autenticacion ='Directorio activo (LDAP)';

                $dataUsuarios = 'Id Usuario: '.$user->id;
                $dataUsuarios .= ', Usuario: '.$ususario->username;
                $dataUsuarios .= ', Nombre Usuario: '.$ususarioDetalle->nombreUserDetalles.' '.$ususarioDetalle->apellidoUserDetalles;
                $dataUsuarios .= ', Id Tipo identificación: '.$ususarioDetalle->idTipoIdentificacion;
                $dataUsuarios .= ', Tipo Identificación: '.$ususarioDetalle->tipoIdentificacion->nombreTipoIdentificacion;
                $dataUsuarios .= ', Número de documento: '.$ususarioDetalle->documento;
                $dataUsuarios .= ', Dependencia asignada: '.$dependencia->codigoGdTrdDependencia.' - '.$dependencia->nombreGdTrdDependencia;
                $dataUsuarios .= ', Cargo: '.$ususarioDetalle->cargoUserDetalles;
                $dataUsuarios .= ', Correo Electrónico: '.$ususario->email;
                $dataUsuarios .= ', Id Rol: '.$ususario->idRol;
                $dataUsuarios .= ', Nombre Rol: '.$rol->nombreRol;
                $dataUsuarios .= ', Id Tipo de Usuario: '.$ususario->idUserTipo;
                $dataUsuarios .= ', Nombre Tipo Usuario: '.Yii::$app->params['tipoUsuarioText'][$ususario->idUserTipo];
                $dataUsuarios .= ', Método de Autenticación: '.$autenticacion;
                $dataUsuarios .= ', Estado: '.CgEstados::getTextoEstado('statusTodoText',$ususario->status);
                $dataUsuarios .= ', Fecha creación: '.date("Y-m-d H:i:s", $ususario->created_at);

                $asunto = Yii::$app->params['eventosLogText']['crear'] . ", tabla user";

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    $user->id, //Id user
                    $user->username, //username
                    Yii::$app->controller->route, //Modulo
                    $asunto, //texto para almacenar en el evento
                    '',
                    $dataUsuarios, //Data
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria   ***/

                $transaction->commit();

                $headMailText = Yii::t('app', 'headMailTextRegistro');
                $textBody = Yii::t('app', 'textBodyRegistro') . $user->username;
                HelperCorreoAsync::registro($user->email, $headMailText, $textBody);

                $response = [
                    'message' => "Ok",
                    'status' => 200,
                ];
            } else {
                $transaction->rollBack();
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => array_merge($user->getErrors(), $userDetalles->getErrors()),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            }

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        Yii::$app->response->statusCode = 200;
        return $response;
    }

    /** Servicio para obtener la información que exista en orfeo y retornarla al servicio que consumira medicina legal */
    public function actionInformationRequirements($numerocaso, $radicadoExterno) 
    {
        $headers = getallheaders();
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();

            $modelRadiRadicadosDetalle = RadiRadicadosDetalle::find()
                ->where(['numeroCasoExternoRadiradicadosDetalle' => $numerocaso])
                ->andWhere(['radicadoExternoRadiradicadosDetalle' => $radicadoExterno])
                ->all();

            $data = [];
            $tiposRadicados = [];
            $modelCgTiposRadicados = CgTiposRadicados::find()->all();
            foreach ($modelCgTiposRadicados as $key => $tipoRadicado) {
                $tiposRadicados[$tipoRadicado->idCgTipoRadicado] = $tipoRadicado->nombreCgTipoRadicado;
            }

            foreach ($modelRadiRadicadosDetalle as $key => $detalle) {
                $modelCliente = Clientes::find()->where(['idCliente' => $detalle->idRadiRadicado0->radiRemitentes->idRadiPersona])->one();
                $expediente = $detalle->idRadiRadicado0->gdExpedienteInclusion;
                $radiResponsables = RadiResponsables::findOne(['idRadiRadicado' => $detalle->idRadiRadicado0]);

                $numeroExpediente = null;
                $nombreExpediente = null;
                if ($expediente) {
                    $numeroExpediente = $expediente->gdExpediente->numeroGdExpediente;
                    $nombreExpediente = $expediente->gdExpediente->nombreGdExpediente;
                }

                $respuesta = $detalle->idRadiRadicado0->radiDocumentosPrincipales0;
                $radiRespuesta = null;
                if ($respuesta) {
                    $radiRespuesta = RadiRadicados::find()->where(['idRadiRadicado' => $respuesta->idRadiRadicado])->one();
                }

                $numeroRadicadoRespuesta = null;
                $fechaRespuesta = null;
                if ($radiRespuesta) {
                    $numeroRadicadoRespuesta = $radiRespuesta->numeroRadiRadicado;
                    $fechaRespuesta = $radiRespuesta->creacionRadiRadicado;
                }

                $data[] = [
                    'tipoRadicado' => $detalle->idRadiRadicado0->cgTipoRadicado->nombreCgTipoRadicado,
                    'numeroRadicado' => $detalle->idRadiRadicado0->numeroRadiRadicado,
                    'fechaCreacion' => $detalle->idRadiRadicado0->creacionRadiRadicado,
                    'cliente' => $modelCliente->nombreCliente,
                    'asunto' => $detalle->idRadiRadicado0->asuntoRadiRadicado,
                    'tipoDocumental' => $detalle->idRadiRadicado0->trdTipoDocumental->nombreTipoDocumental,
                    'fechaVencimiento' => $detalle->idRadiRadicado0->fechaVencimientoRadiRadicados,
                    'estado' => CgEstados::getTextoEstado('statusTodoText', $detalle->idRadiRadicado0->estadoRadiRadicado),
                    'numeroExpediente' => $numeroExpediente,
                    'nombreExpediente' => $nombreExpediente,
                    'dependenciaTramitadora' => $radiResponsables->idTrdDepeUserTramitador0->nombreGdTrdDependencia,
                    'usuarioTramitador' => $radiResponsables->userIdTramitador->userDetalles->nombreUserDetalles .' '. $radiResponsables->userIdTramitador->userDetalles->apellidoUserDetalles,
                    'tieneRespuesta' => $respuesta ? 'Si' : 'No',
                    'numeroRadicadoRespuesta' => $numeroRadicadoRespuesta,
                    'fechaRespuesta' => $fechaRespuesta
                ];
            }

            $response = [
                'message' => 'OK',
                'data' => $data,
                'status' => 200,
            ];

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        return $response;
    }

    /** Servicio para la carga de un documento al expediente */
    public function actionUploadDocument() 
    {
        $headers = getallheaders();
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->getBodyParam('numeroCasoExterno');

            if(!isset($request) || empty($request)) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => 'Campo numero de caso externo es obligatorio',
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            $saveValidate = true;

            $modelRadiRadicadosDetalle = RadiRadicadosDetalle::find()
                ->where(['numeroCasoExternoRadiradicadosDetalle' => $request])
                ->one();
            if ($modelRadiRadicadosDetalle) {
                $modelRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $modelRadiRadicadosDetalle->idRadiRadicado])->one();

                $userCreador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);

                $fileUpload = UploadedFile::getInstanceByName('file');

                if(isset($fileUpload->error) && $fileUpload->error === 1) {
                    $saveValidate = false;
                    $errors[] = $fileUpload->error;
                }

                if ($saveValidate) {
                    if($fileUpload) {
                        $resultado = HelperFiles::validateCgTamanoArchivo($fileUpload);
                        if(!$resultado['ok']) {
                            $saveValidate = false;
                            $errors[] = $resultado;
                        }
                    }
                }

                if ($saveValidate) {
                    $rutaOk = true;
                    $modelTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'attachmentMain']);
                    $idTransacion = $modelTransacion->idCgTransaccionRadicado;
                    $validationExtension = ['pdf', 'png'];
                    if (!in_array($fileUpload->extension, $validationExtension)) {
                        $saveValidate = false;
                        $errors[] = 'Extension '.$fileUpload->extension .' no valida';
                    }
                }

                if ($saveValidate) {
                    $nombreRadiDocumentoPrincipal = $fileUpload->name;
                    $modelRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $modelRadicado->idRadiRadicado])->one();
                    $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador]);
                    $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;
                    $nombreArchivo = $modelRadicado->numeroRadiRadicado;

                    $pathPlantilla = date("Y") . "/" . $codigoGdTrdDependencia;

                    $createDirectoryResponse = HelperBodega::createDirectory($pathPlantilla);
                    if (!$createDirectoryResponse['status']) {
                        $saveValidate = false;
                        $errors[] = $createDirectoryResponse['errors']['error'];
                    }
                }

                /** Se consulta los radicados con base al no.caso del sistema externo **/
                $maxAnexos = RadiDocumentos::find()
                    ->select(['numeroRadiDocumento'])
                    ->where(['idRadiRadicado' => $modelRadicado->idRadiRadicado])
                    ->orderBy(['numeroRadiDocumento' => SORT_DESC])->one();

                if(isset($maxAnexos)){ 
                    $anexo = (int) $maxAnexos->numeroRadiDocumento+1;
                    $maxAnexos = $anexo; 
                }
                else{ $maxAnexos = 1; }

                if(isset($request['sistemaExterno'])){
                    $sistemaExterno = $request['sistemaExterno'];
                    $obserAnex = ' en '.$sistemaExterno;
                }
                else{  $obserAnex = ''; }

                if ($saveValidate) {
                    $nombreValido = trim(strtoupper($nombreRadiDocumentoPrincipal));

                    $nombreArchivo = $nombreArchivo . '-' . $maxAnexos . '.' . $fileUpload->extension;

                    $modelRadiDocumentosPrincipales = new RadiDocumentos;
                    $modelRadiDocumentosPrincipales->idRadiRadicado = $modelRadicado->idRadiRadicado;
                    $modelRadiDocumentosPrincipales->idUser = $modelRadicado->user_idCreador;
                    $modelRadiDocumentosPrincipales->nombreRadiDocumento = $nombreArchivo;
                    $modelRadiDocumentosPrincipales->rutaRadiDocumento = $pathPlantilla;
                    $modelRadiDocumentosPrincipales->extencionRadiDocumento = $fileUpload->extension;
                    $modelRadiDocumentosPrincipales->numeroRadiDocumento = $maxAnexos;
                    $modelRadiDocumentosPrincipales->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
                    $modelRadiDocumentosPrincipales->descripcionRadiDocumento = 'Documento soporte de la solicitud ingresada ' . $obserAnex;
                    $modelRadiDocumentosPrincipales->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $tamano = $fileUpload->size / 1000;
                    $modelRadiDocumentosPrincipales->tamanoRadiDocumento = '' . $tamano . ' KB';
                    if ($modelRadiDocumentosPrincipales->save()) {
                        HelperBodega::saveUploadedFile($pathPlantilla, $nombreArchivo, $fileUpload);

                        if (!$modelRadiDocumentosPrincipales->save()) {
                            $saveValidate = false;
                            $errors[] = $modelRadiDocumentosPrincipales->getErrors();
                        }

                    } else {
                        $errors[] = $modelRadiDocumentosPrincipales->getErrors();
                        $saveValidate = false;
                    }
                }

                if ($saveValidate) {
                    HelperLog::logAddFiling(
                        $userCreador->user->id,
                        $userCreador->user->username,
                        $modelRadicado->idRadiRadicado,
                        $idTransacion,
                        Yii::$app->params['eventosLogText']['crear'].' '.$nombreValido .$modelRadicado->numeroRadiRadicado,
                        $modelRadiDocumentosPrincipales,
                        array()
                    );
                }

                if(isset($modelRadicado->radiRadicadosDetalles)){
                    $numeroCaso = $modelRadicado->radiRadicadosDetalles->numeroCasoExternoRadiradicadosDetalle;
                }else{
                    $numeroCaso = $request;
                }
                
                if($saveValidate) {
                    $dataResponse = array(
                        'numeroRadicado' => $modelRadicado->numeroRadiRadicado,
                        'numeroCaso' => $numeroCaso,
                    );

                    $response = [
                        'message' => 'OK',
                        'data' => $dataResponse,
                        'status' => 200,
                    ];

                } else {
                    $response = [
                        'message' => Yii::$app->params['errorProveedorExterno'],
                        'data' => $errors,
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                }

            } else {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => 'numeroCasoExterno no exise',
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            }

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        return $response;
    }

    /** Servicio para crear un usuario interno en el sistema de Orfeo, el cual queda como estado pendiente validar */
    public function actionCreateInternalUser() 
    {
        $headers = getallheaders();
        $dataHelper = HelperExternos::validateToken($headers);
        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();
            $requestValidate = HelperExternos::validarJson($request, 'createInternalUserMedicinaLegal');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];

                return $response;
            }

            $saveDataValid = true;

            $userCreador = UserDetalles::findOne(['idUser' => $dataHelper['model']->userCgCreadorProveedorExterno]);
            $idDependencia = $userCreador->user->gdTrdDependencia->idGdTrdDependencia;

            $dependencia = explode(',', $request['dependencia']);
            $findGdTrdDependencia = GdTrdDependencias::find()->where(['nombreGdTrdDependencia' => $dependencia[2]])->one();
            if ($findGdTrdDependencia) {
                $idDependencia = $findGdTrdDependencia->idGdTrdDependencia;
            }

            $transaction = Yii::$app->db->beginTransaction();

            $findUserDetalles = UserDetalles::find()->where(['documento' => $request['documentoIdentidad']])->one();
            if ($findUserDetalles) {
                $user = User::find()->where(['id' => $findUserDetalles->idUser])->one();
                $userDetalles = $findUserDetalles;
                $userDetalles->nombreUserDetalles = $request['nombre'];
                $userDetalles->apellidoUserDetalles = $request['apellido'];
                $userDetalles->cargoUserDetalles = $request['cargo'];
                if (!$userDetalles->save()) {
                    $saveDataValid = false;
                }

            } else {
                $fecha_actual = date("Y-m-d");
                $user = new User();
                $userDetalles = new UserDetalles();
                $user->attributes = $request;
                $user->idGdTrdDependencia = $idDependencia;
                $user->username = $request['usuario'];
                $user->idRol = Yii::$app->params['idRoles']['PendienteValidar'];
                $password = 'internoUser123';
                $user->setPassword($password);
                $user->generateAuthKey();
                $user->accessToken = $user->generateAccessToken();
                $user->fechaVenceToken = date("Y-m-d", strtotime($fecha_actual."+ ".Yii::$app->params['TimeExpireToken']." days"));
                $user->status = CgEstados::getCodigoEstado('statusTodoText', 'PendienteValidar');
                $user->idUserTipo = Yii::$app->params['tipoUsuario']['Pendiente validar'];
                $user->email = $request['correo'];
                if ($user->save()) {
                    $userDetalles->attributes = $request;
                    $userDetalles->documento = (string) $request['documentoIdentidad'];
                    $userDetalles->nombreUserDetalles = $request['nombre'];
                    $userDetalles->apellidoUserDetalles = $request['apellido'];
                    $userDetalles->cargoUserDetalles = $request['cargo'];
                    $userDetalles->idTipoIdentificacion = $request['tipoDocumento'];
                    $userDetalles->idUser = $user->id;
                    $userDetalles->creacionUserDetalles = date('Y-m-d H:i:s');
                    if (!$userDetalles->save()) {
                        $saveDataValid = false;
                    }

                } else {
                    $saveDataValid = false;
                }
            }

            if ($saveDataValid) {
                $ususario = User::findOne(['id' => $user->id]);
                $rol = Roles::findOne(['idRol' => $ususario->idRol]);
                $ususarioDetalle = UserDetalles::findOne(['idUser' => $user->id]);
                $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $ususario->idGdTrdDependencia]);
                ($ususario->ldap) == 0 ? $autenticacion = 'Base de datos' : $autenticacion ='Directorio activo (LDAP)';

                $dataUsuarios = 'Id Usuario: '.$user->id;
                $dataUsuarios .= ', Usuario: '.$ususario->username;
                $dataUsuarios .= ', Nombre Usuario: '.$ususarioDetalle->nombreUserDetalles.' '.$ususarioDetalle->apellidoUserDetalles;
                $dataUsuarios .= ', Id Tipo identificación: '.$ususarioDetalle->idTipoIdentificacion;
                $dataUsuarios .= ', Tipo Identificación: '.$ususarioDetalle->tipoIdentificacion->nombreTipoIdentificacion;
                $dataUsuarios .= ', Número de documento: '.$ususarioDetalle->documento;
                $dataUsuarios .= ', Dependencia asignada: '.$dependencia->codigoGdTrdDependencia.' - '.$dependencia->nombreGdTrdDependencia;
                $dataUsuarios .= ', Cargo: '.$ususarioDetalle->cargoUserDetalles;
                $dataUsuarios .= ', Correo Electrónico: '.$ususario->email;
                $dataUsuarios .= ', Id Rol: '.$ususario->idRol;
                $dataUsuarios .= ', Nombre Rol: '.$rol->nombreRol;
                $dataUsuarios .= ', Id Tipo de Usuario: '.$ususario->idUserTipo;
                $dataUsuarios .= ', Nombre Tipo Usuario: '.Yii::$app->params['tipoUsuarioText'][$ususario->idUserTipo];
                $dataUsuarios .= ', Método de Autenticación: '.$autenticacion;
                $dataUsuarios .= ', Estado: '.CgEstados::getTextoEstado('statusTodoText',$ususario->status);
                $dataUsuarios .= ', Fecha creación: '.date("Y-m-d H:i:s", $ususario->created_at);

                $asunto = Yii::$app->params['eventosLogText']['crear'] . ", tabla user";

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    $user->id, //Id user
                    $user->username, //username
                    Yii::$app->controller->route, //Modulo
                    $asunto, //texto para almacenar en el evento
                    '',
                    $dataUsuarios, //Data
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria   ***/

                $transaction->commit();

                $headMailText = Yii::t('app', 'headMailTextRegistro');
                $textBody = Yii::t('app', 'textBodyRegistro') . $user->username;
                HelperCorreoAsync::registro($user->email, $headMailText, $textBody);

                $response = [
                    'message' => "Ok",
                    'data' => $userDetalles,
                    'status' => 200,
                ];
            } else {
                $transaction->rollBack();
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => array_merge($user->getErrors(), $userDetalles->getErrors()),
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            }

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

        return $response;
    }
}
