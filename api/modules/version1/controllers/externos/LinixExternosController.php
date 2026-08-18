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

use yii\web\Controller;
use yii\web\UploadedFile;
use yii\helpers\FileHelper;
use Yii;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\auth\CompositeAuth;
use api\components\HelperExternos;
use api\components\HelperNotification;
use api\components\HelperRadicacion;
use api\components\HelperLog;
use api\components\HelperFiles;
use api\components\HelperEncryptAes;
use api\components\HelperIndiceElectronico;

/*** Modelos ***/
use api\models\CgTiposRadicados;
use api\models\CgTramites;
use api\models\GdTrdTiposDocumentales;
use api\models\CgMediosRecepcion;
use api\models\GdTrdDependencias;
use api\models\CgNumeroRadicado;
use common\models\User;
use api\models\UserDetalles;
use api\models\RadiRadicados;
use api\models\RadiRemitentes;
use api\models\NivelGeografico1;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\Clientes;
use api\models\RadiDocumentos;
use api\models\CgTransaccionesRadicados;
use api\models\RadiRadicadosAsociados;
use api\models\GdExpedientesInclusion;
use api\models\CgEstados;
use api\models\RadiResponsables;
use api\models\RadiRadicadosDetalle;
use api\modules\version1\controllers\radicacion\DocumentosController;

/*** Controladores ***/
use api\modules\version1\controllers\radicacion\RadicadosController;

/**
 * radicados externos controller for the `version1` module
 */
class LinixExternosController extends Controller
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
                    'procesamiento-tercero'      => ['POST'],
                    'radicacion-credito'    => ['POST'],
                ],
            ],
        ];
    }

    /**
     * [Método para procesamiento de Tercero Cooacueducto]
     * @param  [var] $request [Parámetros recibidos método por post o put]
     * @return [
     *   [string]  $messenge  [Mensaje de Error o successSave]
     *   [array]   $data      [Campos con Error o vacio]
     *   [boolean] $status    [Estado de validación]
     * ]
    */
    public function actionProcesamientoTercero() 
    {

        /*** Recupera toda la información que viaja por las cabeceras ***/
        $headers = getallheaders();
        /*** Helper que valida si el token existe y es valido ***/
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();

            $requestValidate = HelperExternos::validarJson($request, 'clienteExternoLinix');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return $response;
            }

            $transaction = Yii::$app->db->beginTransaction();

            /** Validación de usuario tramitador busca información */
            $modelCliente = Clientes::findOne(['codigoLinix' => $request['codigoLinix']]);
            if(!$modelCliente){ $modelCliente = new Clientes(); }

            $dataResul = self::asignarAttributesTercero($request, $modelCliente);

            if($dataResul == false){
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => Yii::$app->params['errorProveedorExternoTextTramitadorCreadorSimilar'],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return $response;

            }

            $modelCliente->attributes = $dataResul;
            if (!$modelCliente->save()) {

                $transaction->rollBack();
                $response = [
                    'message' => Yii::$app->params['errorValidacion'],
                    'data'    => $model->getErrors(),
                    'status'  => false //Yii::$app->params['statusErrorValidacion'],
                ];
                return $response;
            }

            $transaction->commit();

            $response = [
                'message' => Yii::$app->params['successProveedorExterno'],
                'data' => [],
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

    /**
     * [Método para Asignar Atributos al Modelos Clientes]
     * @param  [var] $data  [Parámetros recibidos array de CreacionTercero o ActualizacionTercero]
     * @param  [var] $model [Parámetros attributos por defecto de Clientes]
     * @return [
     *   [array]   $data    [Atributos del Modelo]
     * ]
    */
    public static function asignarAttributesTercero($data,$model)
    {
 
        $Nempresa = $data['nombreTercero']   ?? '';
        $nombreCliente = explode(' ', $Nempresa);
        $Aempresa = $data['apellidoTercero'] ?? '';        
        $apellidoCliente = explode(' ', $Aempresa);
 
        if(isset($data['muniTercero'])){
 
            $municipio = NivelGeografico3::find()->where(['linixMunicipio' => $data['muniTercero'], 'linixDepartamento' => $data['DptoTercero']]);
            // return $municipio->createCommand()->getRawSql();
            $municipio = $municipio->one();            
            
            if($municipio != null){ 
                $departamento = NivelGeografico2::find()->where(['nivelGeografico2' => $municipio['idNivelGeografico2'] ?? 0])->one();
                $pais = NivelGeografico1::find()->where(['nivelGeografico1' => $departamento['idNivelGeografico1'] ?? 0])->one();
            }
            else{ return false; }
 
        }
        else{ return false; }
 
        return [
 
            'idTipoPersona'            => $model->idTipoPersona ??  Yii::$app->params['tipoPersonaText']['personaNatural'],
            'nombreCliente'            => (string) $nombreCliente[0],
            'primerApellidoCliente'    => (string) $apellidoCliente[0],
            'segundoNombreCliente'     => isset($nombreCliente[1]) ? $nombreCliente[1] : '--',
            'segundoApellidoCliente'   => isset($apellidoCliente[1]) ? $apellidoCliente[1] : '--',
            'numeroDocumentoCliente'   => (string) $data['numeroTercero'],
            'correoElectronicoCliente' => (string) $data['correoTercero'],
            'direccionCliente'         => (string) $data['direccionTercero'],
            'telefonoCliente'          => (string) $data['telefonoTercero'],
            'codigoLinix'              => (string) $data['codigoLinix'],
            'idNivelGeografico1'       => (int) $pais['nivelGeografico1'] ?? 0,
            'idNivelGeografico3'       => (int) $municipio['nivelGeografico3'] ?? 0,
            'idNivelGeografico2'       => (int) $departamento['nivelGeografico2'] ?? 0, 
        ];
    }

    /**
     * [Método para Creacion de Radicado Credito]
     * @param  [var] $request [Parámetros recibidos método por post o put]
     * @return [
     *   [string]  $messenge  [Mensaje de Error o successSave]
     *   [array]   $data      [Campos con Error o vacio]
     *   [boolean] $status    [Estado de validación]
     * ]
    */
    public function actionRadicacionCredito()
    { 
 
        /*** Recupera toda la información que viaja por las cabeceras ***/
        $headers = getallheaders();
        /*** Helper que valida si el token existe y es valido ***/
        $dataHelper = HelperExternos::validateToken($headers);

        if($dataHelper['Authorization'] && $dataHelper['token']) {
            $request = Yii::$app->request->post();

            $requestValidate = HelperExternos::validarJson($request, 'radicadoCreditoExternoLinix');
            if(count($requestValidate) > 0) {
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data' => $requestValidate,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return $response;
            }
      
            //Inicio de la transacción
            $transaction = Yii::$app->db->beginTransaction();
    
            /*** Radicado ***/  // Validar si el registro no existe 
            $modelRadi = RadiRadicadosDetalle::find()->where(['numeroRadicadoLinix' => $request['numeroRadicadoLinix']])->one();
            if(!$modelRadi){ 

                $modelRadiNew = new RadiRadicados(); 
                $idDependencia = $request['dependenciaCreador'];
                $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                $modelDependencia = GdTrdDependencias::findOne(['codigoGdTrdDependencia' => $idDependencia, 'estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

                /*** Número de radicado ***/
                $estructura = RadicadosController::generateNumberFiling(Yii::$app->params['idCgTipoRadicado']['radiCredito'], $modelCgNumeroRadicado, $modelDependencia);
                $estructura = $estructura['numeroRadiRadicado'];
            }
            else{ 
                $estructura = $modelRadi->idRadiRadicado0->numeroRadiRadicado; 
                $modelRadiNew = $modelRadi->idRadiRadicado0;
            } 
              
            /** Asigna los valores que llegan del servicio, al modelo de radicado */
            $dataRadi = self::asignarAttributesRadicado($request); 
            if(isset($dataRadi['status']) && $dataRadi['status'] == false){ return $dataRadi; }

            /** Asigna los valores que llegan del servicio, al modelo de clientes */
            $dataDir = self::asignarAttributesDirDirecciones($request);
            if(isset($dataDir['status']) && $dataDir['status'] == false){ return $dataDir; }

            /* Validamos información para pasarla al radicado*/
            $modelRadiNew->attributes = $dataRadi; 
            $modelRadiNew->numeroRadiRadicado = $estructura;
            $dataRadicados = '';

            /** Prosesar el errores */
            if (!$modelRadiNew->save()) {    
                $transaction->rollBack();
                $response = [
                    'message' => Yii::$app->params['errorProveedorExterno'],
                    'data'    => $modelRadiNew->getErrors(),
                    'status'  => false //Yii::$app->params['statusErrorValidacion'],
                ];
                return $response;
            } 
            else{

                /** Se asigna usuario responsanble del tramite del radicado **/
                $modelRadiResponsable = RadiResponsables::findOne(['idRadiRadicado' => $modelRadiNew->idRadiRadicado]);
                if(!$modelRadiResponsable){

                    $modelRadiResponsable = new RadiResponsables();
                    $modelRadiResponsable->idRadiRadicado = $modelRadiNew->idRadiRadicado;
                    $modelRadiResponsable->idDepeRadiResponsables = $dataRadi['idTrdDepeUserTramitador'];
                    $modelRadiResponsable->idUsersRadiResponsables = $dataRadi['user_idTramitador'];

                    if(!$modelRadiResponsable->save()){
                        $transaction->rollBack();
                        $response = [
                            'message' => Yii::$app->params['errorValidacion'],
                            'data'    => $modelRadiResponsable->getErrors(),
                            'status'  => false //Yii::$app->params['statusErrorValidacion'],
                        ];
                        return $response;
                    }
                }

                /** Se guarda información el detalle del radicado para tomar el radicado de linix **/
                $modelRadiDetalle = RadiRadicadosDetalle::findOne(['idRadiRadicado' => $modelRadiNew->idRadiRadicado]); 
                if(!$modelRadiDetalle){ $modelRadiDetalle = new RadiRadicadosDetalle; }

                $modelRadiDetalle->idRadiRadicado = $modelRadiNew->idRadiRadicado;
                $modelRadiDetalle->tipoRadiRadicado = $dataRadi['idCgTipoRadicado'];
                $modelRadiDetalle->numeroRadicadoLinix = $dataRadi['numeroRadicadoLinix'];

                if (!$modelRadiDetalle->save()) {
                    $transaction->rollBack();
                    $response = [
                        'message' => Yii::$app->params['errorValidacion'],
                        'data'    => $modelRadiDetalle->getErrors(),
                        'status'  => false //Yii::$app->params['statusErrorValidacion'],
                    ];
                    return $response;
                }

                /** Se asigna información del remitente asociado al radicado **/
                $modelRadiRemitentes = RadiRemitentes::findOne(['idRadiRadicado' => $modelRadiNew->idRadiRadicado]);
                if(!$modelRadiRemitentes){

                    $modelRadiRemitentes = new RadiRemitentes();
                    $modelRadiRemitentes->idRadiRadicado = $modelRadiNew->idRadiRadicado;
                    $modelRadiRemitentes->idRadiPersona = $dataDir['idCliente'];
                    $modelRadiRemitentes->idTipoPersona = 2; // significa que es tabla clientes

                    if(!$modelRadiRemitentes->save()){

                        $transaction->rollBack();
                        $response = [
                            'message' => Yii::$app->params['errorValidacion'],
                            'data'    => $modelRadiRemitentes->getErrors(),
                            'status'  => false //Yii::$app->params['statusErrorValidacion'],
                        ];
                        return $response;
                    }
                }

                $modelCliente = Clientes::findOne(['idCliente' => $dataDir['idCliente']]);

                $dataRadicados = 'Id Radicado: '.$modelRadiNew->idRadiRadicado;
                $dataRadicados .= ', Número Radicado: '.$modelRadiNew->numeroRadiRadicado;
                $dataRadicados .= ', Asunto Radicado: '.$modelRadiNew->asuntoRadiRadicado;
                $dataRadicados .= ', Tipo Radicación: '.$modelRadiNew->cgTipoRadicado->nombreCgTipoRadicado;
                $dataRadicados .= ', Tipo Documental: '.$modelRadiNew->trdTipoDocumental->nombreTipoDocumental;
                $dataRadicados .= ', Remitente/Destinatario: '.$modelCliente->nombreCliente;
                $dataRadicados .= ', Usuario Tramitador: '.$modelRadiResponsable->userIdTramitador->userDetalles->nombreUserDetalles ." ". $modelRadiResponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                $dataRadicados .= ', Usuario Creador: '.$modelRadiNew->userIdCreador->userDetalles->nombreUserDetalles . ' ' . $modelRadiNew->userIdCreador->userDetalles->apellidoUserDetalles;
                $dataRadicados .= ', Fecha creación: '.$modelRadiNew->creacionRadiRadicado;

                /******* Fin Consultar si es un registro nuevo o actualizable ******/
                $transaction->commit();

                $observation = Yii::$app->params['eventosLogText']['crear'] . ', en la tabla radicados';
                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);
                $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New'].' desde Linix con la integración realizada';

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true,
                    $modelRadiNew->userIdCreador->id, //Id user
                    $modelRadiNew->userIdCreador->username, // username
                    Yii::$app->controller->route, //Modulo
                    $observation, //texto para almacenar en el evento
                    '',
                    $dataRadicados, //Data
                    array() //No validar estos campos
                );

                /***    Log de Radicados  ***/
                HelperLog::logAddFiling(
                    $modelRadiNew->userIdCreador->id, //Id user
                    $modelRadiNew->userIdCreador->idGdTrdDependencia, // Id dependencia
                    $modelRadiNew->idRadiRadicado, //Id radicado
                    $idTransacion->idCgTransaccionRadicado,
                    $observationFiling, //observación
                    $modelRadiNew,
                    array() //No validar estos campos
                );

            }


            /** RETORNAR RESPUESTA SATISFACTORIA DEL SERVICIO */
            $response = [
                'message' => Yii::$app->params['successProveedorExterno'],
                'data'    => ['radicadoNo' => $modelRadiNew->numeroRadiRadicado],
                'status'  => true,
            ];
            return $response;

        } else {
            $response = [
                'message' => Yii::$app->params['statusErrorAuthorizationText'],
                'data' => Yii::$app->params['statusErrorAuthorizationText'],
                'status' => Yii::$app->params['statusErrorAuthorization']
            ];
        }

    }

    /**
     * [Método para Asignar Atributos al Modelos Radicado]
     * @param  [var] $data  [Parámetros recibidos array de CreacionTercero o ActualizacionTercero]
     * @param  [var] $model [Parámetros attributos por defecto de Radicado]
     * @return [
     *   [array]   $data    [Atributos del Modelo]
     * ]
     */
    public static function asignarAttributesRadicado($data)
    {

        $userCreador = UserDetalles::find()->where(['documento' => $data['usuarioCreador']])->one();
        if(!isset($userCreador)){
            $response = [
                'message' => Yii::$app->params['errorValidacion'].' '.Yii::$app->params['failedUser'], 
                'data'    => [],
                'status'  => false //Yii::$app->params['statusErrorValidacion'],
            ];
            return $response;
        }

        $userResponsable = UserDetalles::find()->where(['documento' => $data['usuarioResponsable']])->one();
        if(!isset($userResponsable)){
            $response = [
                'message' => Yii::$app->params['errorValidacion'].' '.Yii::$app->params['failedUserRes'], 
                'data'    => [],
                'status'  => false //Yii::$app->params['statusErrorValidacion'],
            ];
            return $response;
        }

        /*** Si existen los diasRestantes se toma si no el sistema validará de acuerdo al tipo documental ***/
        $modelTipoDoc = GdTrdTiposDocumentales::findOne(['idGdTrdTipoDocumental' => $data['tipoDocumental']]);
        if(isset($modelTipoDoc)) { $diasRestantes = $modelTipoDoc->diasTramiteTipoDocumental;  } 
        else { $diasRestantes = '15'; }

        $calcularfechaVencimiento = RadicadosController::calcularfechaVencimiento($data['tipoDocumental'], $diasRestantes);
        $data['fechaVencimientoRadiRadicados'] = date("Y-m-d H:i:s", strtotime($calcularfechaVencimiento['fechaFormatoDB']));
        
        return [
            'fechaVencimientoRadiRadicados' => $data['fechaVencimientoRadiRadicados'],            
            'asuntoRadiRadicado' => $data['asunto'],
            'idTrdTipoDocumental' => $data['tipoDocumental'],
            'idCgTipoRadicado' => Yii::$app->params['idCgTipoRadicado']['radiCredito'],
            'idCgMedioRecepcion' => Yii::$app->params['CgMedioRecepcionNumber']['asisgancionSistema'],
            'PrioridadRadiRadicados' => 1,
            'foliosRadiRadicado' => (string) 1,
            'isRadicado' => 1, 
            'creacionRadiRadicado' => date("Y-m-d"),
            'numeroRadicadoLinix' => $data['numeroRadicadoLinix'],
            /** Información del usuario creador y tramitador **/
            'user_idCreador' => $userCreador->idUser,
            'idTrdDepeUserCreador' => $userCreador->user->idGdTrdDependencia,
            'idTrdDepeUserTramitador' => $userResponsable->user->idGdTrdDependencia,
            'user_idTramitador' => $userResponsable->idUser,
        ];
    }

    /**
     * [Método para Asignar Atributos al Modelos SgdDirDrecciones]
     * @param  [var] $data  [Parámetros recibidos array de CreacionTercero o ActualizacionTercero]
     * @param  [var] $model [Parámetros attributos por defecto de Radicado]
     * @param  [var] $radi  [id Radicado]
     * @return [
     *   [array]   $data    [Atributos del Modelo]
     * ]
    */
    public static function asignarAttributesDirDirecciones($data)
    {   

        $modelClientes = Clientes::findOne(['codigoLinix' => $data['codigoLinix']]);
        if(!$modelClientes){ $modelClientes = Clientes::findOne(['numeroDocumentoCliente' => $data['numeroDocumento']]); }

        if(!isset($modelClientes)){
            $response = [
                'message' => Yii::$app->params['errorValidacion'].' '.Yii::$app->params['failedCodelinix'], 
                'data'    => [],
                'status'  => false //Yii::$app->params['statusErrorValidacion'],
            ];
            return $response;
        }

        return [
            'idCliente' => $modelClientes->idCliente,
            'codigoLinix' => $data['codigoLinix'],
        ];
    }
    
}
