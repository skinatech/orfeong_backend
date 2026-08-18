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

use api\components\correo\HelperCorreoAsync;
use api\components\HelperBodega;
use api\components\HelperDynamicForms;
use api\components\HelperConsecutivo;
use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\components\HelperValidatePermits;
use api\components\HelperRadicacion;
use api\components\HelperNotification;
use api\components\HelperWorkflow;
use yii\web\UploadedFile;
use api\components\HelperFiles;
use api\components\HelperExtraerTexto;

use api\models\CgMediosRecepcion;
use api\models\CgNumeroRadicado;
use api\models\CgTiposRadicados;
use api\models\Clientes;
use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;
use api\models\GdTrdDependencias;
use api\models\GdTrdTiposDocumentales;
use api\models\NivelGeografico1;
use api\models\NivelGeografico2;
use api\models\NivelGeografico3;
use api\models\RadiEnvios;
use api\models\RadiRadicados;
use api\models\TiposPersonas;
use api\models\UserDetalles;
use api\models\CgTiposRadicadosTransacciones;
use api\models\CgTransaccionesRadicados;
use api\models\CgHorarioLaboral;
use api\models\RolesOperaciones;
use api\models\RadiLogRadicados;
use api\components\HelperLog;
use api\models\RadiRadicadosAsociados;
use api\models\RadiRemitentes;
use api\models\RadiDocumentos;
use api\models\RadiRadicadoAnulado;
use api\models\CgDiasNoLaborados;
use api\models\GdExpedientesInclusion;
use api\models\GdFirmasQr;
use api\models\RadiDocumentosPrincipales;
use api\models\RadiInformados;
use api\models\FacturacionElectronica;
use api\models\RadiRadicadosDetallePqrs;
use api\models\ClientesCiudadanosDetalles;
use api\models\RadiEnviosDevolucion;
use api\models\CgMotivosDevolucion;
use api\models\CgClasificacionPqrs;
use api\models\Roles;
use api\models\CgConsecutivosRadicados;
use api\models\RadiDetallePqrsAnonimo;
use api\models\RadiResponsables;
use api\models\CgGruposUsuarios;
use api\models\ngConfigs;
use api\models\CgEstados;
use api\models\RadiRadicadosDetalle;
use api\models\RadiAcuseRecibo;
use api\modules\version1\controllers\radicacion\TransaccionesController;
use api\models\workflow\WfWorkflow;
use api\models\workflow\WfTipoRadicado;
use api\modules\version1\controllers\pdf\PdfController;

use Yii;
use DateTime;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;

use yii\helpers\FileHelper;

use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use common\models\User;
use api\models\CgGeneral;

use Webklex\PHPIMAP\ClientManager;

use api\modules\version1\controllers\correo\CorreoController;
use api\modules\version1\controllers\configuracionApp\ClientesController;
use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;

use api\components\HelperQueryDb;
use api\models\GdExpedientes;
use api\models\RolesTiposOperaciones;
use api\models\OcrDatos;

use PhpOffice\PhpSpreadsheet\IOFactory;
use api\models\workflow\WfWorkflowRadicado;
use api\models\workflow\WfNodo;
use api\models\workflow\WfResponsables;
use api\models\RadiDestinatarios;

use api\models\RadiDocumentosPrincipalesDatos;
use api\models\GdFirmasMultiples;

/**
 * RadicadosController implements the CRUD actions for RadiRadicados model.
 */
class RadicadosController extends Controller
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
                    'index-one' => ['GET'],
                    'list-radicados' => ['GET'],
                    'view' => ['GET'],
                    'get-document-datos-by-id' => ['POST'],
                    'verificar-existencia-radicado' => ['GET'],
                    'create' => ['POST'],
                    'update' => ['PUT'],
                    'change-status' => ['PUT'],
                    'get-remitente-by-email' => ['GET'],
                    'list-clientes' => ['GET'],
                    'comercial' => ['POST'],
                    'download-format' => ['POST'],
                    'get-document-versing-massive' => ['GET'],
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
     * Lists all RadiRadicados models.
     * @return mixed
     */
    public function actionIndex($request)
    {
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
        $flagAnulado= false;
        $limitRecords = Yii::$app->params['limitRecords'];

        //Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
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
                    elseif($key == 'idRadiPersona'){
                        if( isset($info) && !empty($info) ){
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }

                    } 
                    elseif ($key == 'idGdTrdTipoDocumental') {
                        if ($info !== null) {
                            $dataWhere[$key] =  $info;
                        }

                    }
                    elseif ($key == 'opcion') {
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
        if (!empty($dataSender)){

            $dataSenderExplode = explode(' ', $dataSender);

            if(count($dataSenderExplode) == 1){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 2){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            if(count($dataSenderExplode) == 3){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSenderExplode[0]])
                ->orWhere([Yii::$app->params['like'], 'segundoNombreCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'primerApellidoCliente', $dataSenderExplode[1]])
                ->orWhere([Yii::$app->params['like'], 'segundoApellidoCliente', $dataSenderExplode[2]])
                ->orWhere([Yii::$app->params['like'], 'numeroDocumentoCliente', $dataSenderExplode[0]])
                ->all();
            }

            // Valida Nombre completo del usuario 
            if(count($dataSenderExplode) == 4){
                $modelCliente = Clientes::find()
                ->where([Yii::$app->params['like'],'nombreCliente', $dataSender])->all();
            }

            if (!empty($modelCliente)){
                foreach($modelCliente as $infoCliente){
                    $idUser[] = $infoCliente->idCliente;
                }
            }

            # Validacion del nombre y apellido del usuario
            $expDataSender = explode(' ', $dataSender);

            if( count($expDataSender) > 1 ) {
                $name = $expDataSender[0];
                $surname = $expDataSender[1];

            } else {
                $name = $dataSender;
                $surname = $dataSender;
            }

            // $modelUser = UserDetalles::find()
            //     ->where([Yii::$app->params['like'],'nombreUserDetalles', $name])
            //     ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $surname])
            //     ->orWhere([Yii::$app->params['like'], 'documento', $dataSender])
            // ->all();

            // foreach($modelUser as $infoUser){
            //     $idUser[] = $infoUser->idUser;
            // }
        }

        # Nivel de busqueda del logueado
        $idNivelBusqueda = Yii::$app->user->identity->rol->idRolNivelBusqueda;

        # Relacionamiento de los radicados
        $relacionRadicados = RadiRadicados::find()->select([
            'radiRadicados.idRadiRadicado',
            'fechaVencimientoRadiRadicados',
            'numeroRadiRadicado',
            'PrioridadRadiRadicados',
            'isRadicado',
            'radiRadicados.idCgTipoRadicado',
            'estadoRadiRadicado',
            'creacionRadiRadicado',
            'nombreCgTipoRadicado',
            'nombreTipoDocumental',
            'asuntoRadiRadicado',
            'tipoPermisoRadiRadicado'
        ])->asArray();

        $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'gdTrdTiposDocumentales', ['radiRadicados' => 'idTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
        $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
        // $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'cgTiposRadicados', ['radiRadicados' => 'idCgTipoRadicado', 'cgTiposRadicados' => 'idCgTipoRadicado']);

        /** Establecer valor por defecto de radiGenerationType -> forma de creación del radicado */
        if (!isset($dataWhere['radiGenerationType'])) {
            $dataWhere['radiGenerationType'] =  Yii::$app->params['radiGenerationTypeDefault'];
        }

        # Validar si en los filtros se utilizó la opción por nivel de busqueda
        if (!isset($dataWhere['opcion'])) {
            // Por defecto se deben ver los radicados asignados al usuario logueado
            $dataWhere['opcion'] = Yii::$app->params['radiOptionSearchTypeDefault'];
        }

        // **Regla: Si el usuario logueado es de tipo de usuario de ventanilla unica o administrador de gestion documental, puede ver los radicados que creó así ya no sea el tramitador actual - SIN IMPORTAR EL NIVEL DE BUSQUEDA**
        if (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Ventanilla de Radicación'] || Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Administrador de Gestión Documental']) {
            $canViewRadiCreate = true;
        }else {
            $canViewRadiCreate = false;
        }

        // 1. Determinar si se necesitan los JOINs.
        $needsRadiResponsablesJoin = false;
        $needsUserDetallesJoin = false;

        // Si se usó el filtro de tramitador directo, se necesitan ambas tablas.
        if (isset($dataWhere['user_idTramitador'])) {
            $needsRadiResponsablesJoin = true;
            $needsUserDetallesJoin = true; 
        } elseif (isset($dataWhere['opcion'])) {
            // Si se usó la opción de búsqueda, verificamos los niveles.
            switch ($idNivelBusqueda) {
                case Yii::$app->params['searchLevelText']['Basico']:
                case Yii::$app->params['searchLevelText']['Intermedio']:
                    if (in_array($dataWhere['opcion'], [
                        Yii::$app->params['radiOptionSearchType']['byTramitadorUser'],
                        Yii::$app->params['radiOptionSearchType']['byRadiDependence'],
                        Yii::$app->params['radiOptionSearchType']['allRadi']
                    ])) {
                        $needsRadiResponsablesJoin = true;
                    }
                    break;
                case Yii::$app->params['searchLevelText']['Avanzado']:
                    if (in_array($dataWhere['opcion'], [
                        Yii::$app->params['radiOptionSearchType']['byTramitadorUser'],
                        Yii::$app->params['radiOptionSearchType']['byRadiDependence']
                    ])) {
                        $needsRadiResponsablesJoin = true;
                    }
                    break;
            }
        }

        if ($needsRadiResponsablesJoin) {
            $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
        }
        if ($needsUserDetallesJoin) {
            $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'userDetalles', ['radiResponsables' => 'idUsersRadiResponsables', 'userDetalles' => 'idUser']);
        }

        //Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'idRadiPersona': //remitente
                    $relacionRadicados->andWhere(['IN', 'radiRemitentes.' . $field, $idUser]);
                break;
                case 'numeroDocumentoCliente': //documento identidad del remitente
                    $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'clientes', ['radiRemitentes' => 'idRadiPersona', 'clientes' => 'idCliente']);
                    $relacionRadicados->andWhere([Yii::$app->params['like'], 'clientes.' . $field, trim($value)]);
                break;
                case 'user_idTramitador':
                    $relacionRadicados = $relacionRadicados->andWhere([ 'or', 
                        [ Yii::$app->params['like'],'userDetalles.nombreUserDetalles', $value ], 
                        [ Yii::$app->params['like'], 'userDetalles.apellidoUserDetalles', $value ],
                        [ Yii::$app->params['like'], 'userDetalles.documento', $value ] 
                    ]);
                break;
                case 'idGdTrdTipoDocumental':
                    $relacionRadicados->andWhere(['IN', 'gdTrdTiposDocumentales.' . $field, $value]);
                break;
                case 'fechaInicial':
                    $relacionRadicados->andWhere(['>=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeStart']]);
                break;
                case 'fechaFinal':
                    $relacionRadicados->andWhere(['<=', 'radiRadicados.creacionRadiRadicado', trim($value) . Yii::$app->params['timeEnd']]);
                break;
                case 'estadoRadiRadicado':
                    if ($value !== Yii::$app->params['radiOptionSearchType']['allRadi']) {
                        if($value == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')){
                            $flagAnulado = true;
                        }
                        $relacionRadicados->andWhere(['IN', 'radiRadicados.' . $field, $value]); 
                    }
                break;  
                case 'idCgMedioRecepcion':
                case 'idCgTipoRadicado':
                case 'estadoRadiRadicado':
                case 'idTrdDepeUserTramitador':
                    $relacionRadicados->andWhere(['IN', 'radiRadicados.' . $field, $value]);
                break;
                case 'numeroRadiRadicado':
                    $relacionRadicados->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, trim($value)]);
                break;
                case 'radiGenerationType':
                    if ($value == Yii::$app->params['radiGenerationType']['radicacion']) { // Radicación
                        $relacionRadicados->andWhere(['IS', 'radiRadicados.idRadiRadicadoPadre', null]);
                    } elseif ($value == Yii::$app->params['radiGenerationType']['combinacionCorrespondencia']) { // Combinacion de correspondencia
                        $relacionRadicados->andWhere(['IS NOT', 'radiRadicados.idRadiRadicadoPadre', null]);
                    }
                break;
                
                case 'opcion':

                    #Filtros por nivel de busqueda
                    switch($idNivelBusqueda){
                        case Yii::$app->params['searchLevelText']['Basico']:
                            if ($value == Yii::$app->params['radiOptionSearchType']['byTramitadorUser']) { //Por tramitador
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiInformados']) { //Por informados
                                $relacionRadicados->andWhere(['radiInformados.idUser' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDevueltos']) { //Devueltos al usuario
                                $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                                $relacionRadicados->andWhere('radiRadicados.user_idTramitadorOld is not null');
                            }
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDependence']) { //Por dependencia
                                $relacionRadicados->andWhere(['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['allRadi']) { //Por todos
                                $relacionRadicados->andWhere(['or',
                                    ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                                    ['radiInformados.idUser' => Yii::$app->user->identity->id],
                                    ['radiRadicados.user_idCreador' => Yii::$app->user->identity->id]
                                ]);
                            }
                        break;

                        case Yii::$app->params['searchLevelText']['Intermedio']:

                            if ($value == Yii::$app->params['radiOptionSearchType']['byTramitadorUser']) { //Por tramitador
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiInformados']) { //Por informados
                                $relacionRadicados->andWhere(['radiInformados.idUser' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDevueltos']) { //Devueltos al usuario
                                $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                                $relacionRadicados->andWhere('radiRadicados.user_idTramitadorOld is not null');
                            }
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDependence']) { //Por dependencia
                                $relacionRadicados->andWhere(['or',
                                    ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                                    ['radiRadicados.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia]
                                ]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['allRadi']) { //Por todos
                                $relacionRadicados->andWhere(['or',
                                    ['radiInformados.idUser' => Yii::$app->user->identity->id],
                                    ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia],
                                    ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                                    ['radiRadicados.user_idCreador' => Yii::$app->user->identity->id],
                                    ['radiRadicados.idTrdDepeUserCreador' => Yii::$app->user->identity->idGdTrdDependencia]
                                ]);
                            }

                        break;

                        case Yii::$app->params['searchLevelText']['Avanzado']:

                            if ($value == Yii::$app->params['radiOptionSearchType']['byTramitadorUser']) {//Por tramitador
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiInformados']) { //Por informado
                                $relacionRadicados->andWhere(['radiInformados.idUser' => Yii::$app->user->identity->id]);
                            } 
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDevueltos']) { //Devueltos al usuario
                                $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiResponsables', ['radiRadicados' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);
                                $relacionRadicados->andWhere(['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                                $relacionRadicados->andWhere('radiRadicados.user_idTramitadorOld is not null');
                            }
                            elseif ($value == Yii::$app->params['radiOptionSearchType']['byRadiDependence']) { //Por dependencia
                                $relacionRadicados->andWhere(['or',
                                    ['radiResponsables.idUsersRadiResponsables' => Yii::$app->user->identity->id],
                                    ['radiResponsables.idDepeRadiResponsables' => Yii::$app->user->identity->idGdTrdDependencia]
                                ]);
                            }
                        break;
                    }

                break;

                case 'isRadicado':
                    $relacionRadicados->andWhere(['radiRadicados.' . $field => $value]);
                break;
                case 'descriptionAttachment':
                    // Hace Join para filtrar por descripción de documento
                    $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiDocumentosPrincipales', ['radiRadicados' => 'idRadiRadicado', 'radiDocumentosPrincipales' => 'idRadiRadicado']);
                    $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiDocumentos', ['radiRadicados' => 'idRadiRadicado', 'radiDocumentos' => 'idRadiRadicado']);

                    // Aplicamos la condición con OR para que busque en ambas tablas
                    $relacionRadicados->andWhere([
                        'or',
                        [Yii::$app->params['like'], 'radiDocumentosPrincipales.nombreRadiDocumentoPrincipal', $value],
                        [Yii::$app->params['like'], 'radiDocumentos.descripcionRadiDocumento', $value]
                    ]);
                break;
                default: // asunto
                    $relacionRadicados->andWhere([Yii::$app->params['like'], 'radiRadicados.' . $field, $value]);
                break;
            }
        }

        if(!$flagAnulado){
            $relacionRadicados->andWhere(['<>', 'estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'inactivo')]);
        }
        # Solamente muestra radicados padre, los que tienen radicados padre (Hijos) se excluyen por el fallo de radiResponsables 
        if (empty($request['filterOperation'])){
            $relacionRadicados->andWhere(['IS', 'idRadiRadicadoPadre', null]);
        }

        # Orden descendente para ver los últimos registros creados
        $relacionRadicados->orderBy([
            'radiRadicados.creacionRadiRadicado' => SORT_DESC,
            'radiRadicados.PrioridadRadiRadicados' => SORT_DESC,
            'radiRadicados.idRadiRadicado' => SORT_DESC
        ]);

        # contar total de registros
        $conteoRadicados = $relacionRadicados->count();
        if($limitRecords){
            $conteoRadicados = min($conteoRadicados,$limitRecords);
        }
        # Limite de la consulta
        $relacionRadicados->limit(Yii::$app->params['limitRecords']);
        // si el usuario escoge un limite menor al configurado, entonces se usa ese limite
        if($limitRecords){
            $relacionRadicados->limit(min(Yii::$app->params['limitRecords'],$limitRecords));
        }
        // dd ($relacionRadicados->createCommand()->getRawSql());
        $modelRelation = $relacionRadicados->all();
        /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
        $modelRelation = array_reverse($modelRelation);

        # Transformación de formato de la fecha de vencimiento
        $expiredDate = '';

        # Configuracion general de los dias de notificación
        $configGeneral = ConfiguracionGeneralController::generalConfiguration();

        # Si la configuración esta activa devuelve el campo solicitado, sino emite un error
        if($configGeneral['status']){
            # Dias faltantes para obtener los proximos a vencer
            $daysParam = $configGeneral['data']['diasNotificacionCgGeneral'];
        } else {
            $daysParam = 2;
        }

        foreach ($modelRelation as $infoRelation) {
            /** Consultar si al radicado se le puede realizar una solicitud de anulacion */
            $radiRadicadoAnulado = RadiRadicadoAnulado::find()->select(['idRadiRadicadoAnulado'])
                ->where(['idRadicado' => $infoRelation['idRadiRadicado']])
                ->andWhere(['or',
                   ['idEstado' => CgEstados::getCodigoEstado('statusAnnulationText', 'SolicitudAnulacion')],
                   ['idEstado' => CgEstados::getCodigoEstado('statusAnnulationText', 'AceptacionAnulacion')]
                ])->limit(1)
            ->one();

            if ($radiRadicadoAnulado == null) {
                $canSolicitudAnulacion = true;
            } else {
                $canSolicitudAnulacion = false;
            }
            /** Fin Consultar si al radicado se le puede realizar una solicitud de anulacion */

            # Validación que evidencie que se ha cargado un anexo o documento al radicado.
            $modelDocument = RadiDocumentos::findOne(['idRadiRadicado' => $infoRelation['idRadiRadicado']]);

            if (!is_null($modelDocument)){
                $document = true;
            } else {
                $document = false;
            }

            # Información del remitente
            $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $infoRelation['idRadiRadicado']]);

            # Si hay más de un registro mostrará el texto de múltiple sino muestra la información del remitente
            if(count($remitentes) > 1) {

                $senderName = 'Múltiples Remitentes/Destinatarios';

                $sendersAddress = [];
                $sendersDocument = [];

                foreach($remitentes as $dataRemitente){

                    if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                        $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                        $sendersAddress[] = $modelRemitente->direccionCliente;
                        $sendersDocument[] = $modelRemitente->numeroDocumentoCliente;

                    } else {
                        $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                        $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);
                        $sendersAddress[] = $getDependency->nombreGdTrdDependencia;
                        $sendersDocument[] = $modelRemitente->userDetalles->documento;
                    }
                }

                $senderAddress = implode(", ",$sendersAddress);
                $senderDocument = implode(", ",$sendersDocument);

            } else {
                foreach($remitentes as $dataRemitente){

                    if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                        $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                        if($modelRemitente){
                            $nombreCliente = $modelRemitente->nombreCliente .' '. $modelRemitente->segundoNombreCliente .' '. $modelRemitente->primerApellidoCliente .' '. $modelRemitente->segundoApellidoCliente;
                            $direccionCliente = $modelRemitente->direccionCliente;
                            $numeroDocumentoCliente	= $modelRemitente->numeroDocumentoCliente;
                        }else{
                            $nombreCliente = '';
                            $direccionCliente = '';
                            $numeroDocumentoCliente	= '';
                        }

                        $senderName = $nombreCliente;
                        $senderAddress = $direccionCliente;
                        $senderDocument = $numeroDocumentoCliente;

                    } else {
                        $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                        $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);

                        $senderName = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles;
                        $senderAddress = $getDependency->nombreGdTrdDependencia;
                        $senderDocument = $modelRemitente->userDetalles->documento;
                    }
                }
            }

            //Se obtiene la traza del estado actual del radicado
            $modelLogRadicados = RadiLogRadicados::find()
                ->where(['idRadiRadicado' => $infoRelation['idRadiRadicado']])
                ->orderBy(['idRadiLogRadicado' => SORT_DESC])
                ->one();

            $transaccion = '';
            if(!empty($modelLogRadicados)){
                $transaccion = $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
            }

            # Se valida permisos de los radicados seleccionados, según el usuario logueado
            $usuarioresponsable = RadiResponsables::find()
                ->where(['idUsersRadiResponsables' => Yii::$app->user->identity->id])
                ->andWhere(['idRadiRadicado' => $infoRelation['idRadiRadicado']]);
            $usuarioresponsable = $usuarioresponsable->one();
            if($usuarioresponsable){
                $nombreUserDetalles = $usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                $nombreGdTrdDependencia = $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
            }else{
                $nombreUserDetalles = '';
                $nombreGdTrdDependencia = '';
            }
            $checkFile = RadiRadicados::findOne(['numeroRadiRadicado' => $infoRelation['numeroRadiRadicado']]);

            # Si es true, puede realizar cualquier acción al radicado, sino, solo puede visualizarlo en el dataTable
            if(!is_null($checkFile)){
                $modifyFile = true;
            } else {
                $modifyFile = false;
            }

            # Fecha de vencimiento
            $expiredDate = date('Y-m-d', strtotime($infoRelation['fechaVencimientoRadiRadicados']));

            $fechaVence = new DateTime($expiredDate);
            $dateToday = new DateTime();

            # Si cumple la condición, son los prestamos que estan próximos a vencer
            if($fechaVence >= $dateToday){

                $diff = $fechaVence->diff($dateToday);

                # Si la diferencia es menor o igual a '$daysParam' son proximos a vencer y quedan de color amarillo
                if ($diff->days <= $daysParam && $diff->days >= 0) {
                    $rowClass = Yii::$app->params['color']['amarillo'];
                } else {
                    $rowClass = ''; // Ningun color
                }

            } else {
                $rowClass = Yii::$app->params['color']['rojo'];
            }

            $dataBase64Params = array(
                str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['idRadiRadicado'])),
                str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRelation['numeroRadiRadicado'])),
            );

            $modelDocumentPrincipal = RadiDocumentosPrincipales::findOne([
                'idRadiRadicado' => $infoRelation['idRadiRadicado'],
                'imagenPrincipalRadiDocumento' => 10
            ]);
            if (!is_null($modelDocumentPrincipal)){
                $idRadiDocumentoPrincipal = $modelDocumentPrincipal['idradiDocumentoPrincipal'];
                
            }else{
                $idRadiDocumentoPrincipal = '';
            }

            $HelperConsecutivo = new HelperConsecutivo();
            $estadoRadiRadicado = $infoRelation['estadoRadiRadicado'];
            $dataList[] = array(
                'data'                          => $dataBase64Params,
                'id'                            => $infoRelation['idRadiRadicado'],
                'TipoRadicado'                  => $infoRelation['nombreCgTipoRadicado'],
                'numeroRadiRadicado'            => $HelperConsecutivo->numeroRadicadoXTipoRadicado($infoRelation['numeroRadiRadicado'], $infoRelation['idCgTipoRadicado'], $infoRelation['isRadicado']),
                'creacionRadiRadicado'          => $infoRelation['creacionRadiRadicado'],
                'asuntoRadiRadicado'            => (strlen($infoRelation['asuntoRadiRadicado']) > 150) ? mb_substr($infoRelation['asuntoRadiRadicado'], 0, 150) . '...' :  $infoRelation['asuntoRadiRadicado'],
                'nombreCliente'                 => $senderName,
                'direccionCliente'              => $senderAddress,
                'identificacionCliente'         => $senderDocument,
                'nombreTipoDocumental'          => $infoRelation['nombreTipoDocumental'],
                'fechaVencimientoRadiRadicados' => $expiredDate,
                'prioridadRadicados'            => Yii::t('app', 'statusPrioridadText')[$infoRelation['PrioridadRadiRadicados']],
                'canSolicitudAnulacion'         => $canSolicitudAnulacion,
                'usuarioTramitador'             => $nombreUserDetalles,
                'dependenciaTramitador'         => $nombreGdTrdDependencia,
                'radiUpdate'                    => $modifyFile,
                'validDocument'                 => $document,
                'tipoPermisoRadiRadicado'       => CgEstados::getTextoEstado('tipoPermisoRadicado', $infoRelation['tipoPermisoRadiRadicado']),
                'statusText'                    => Yii::t('app', $transaccion) . ' - ' .CgEstados::getTextoEstado('statusTodoText', $infoRelation['estadoRadiRadicado']),
                'status'                        => $infoRelation['estadoRadiRadicado'],
                'rowClass'                      => $rowClass,
                'idRadiDocumentoPrincipal'      => $idRadiDocumentoPrincipal,
                'rowSelect'                     => false,
                'idInitialList'                 => 0,
            );
        }

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexRadicado');
        // $formType['schema'][0]['fieldArray']['fieldGroup'][11]['defaultValue'] = $dataWhere['opcion'];

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            // 'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
            'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($modelRelation),'limitRecords' => $limitRecords]) : false,
            'status' => 200,
            'totalRecords' => $conteoRadicados
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionIndexOne($request)
    {
        //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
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
            $id = $request['id'];
            $model = $this->findModel($id);
            $clienteIdArr = [];  //Id del cliente o usuario

            if ($model->isRadicado == true || $model->isRadicado == 1) {
                $textNumeroRadicadoOConsecutivo = 'Número de radicado'; // Traducido en front
            } else {
                $textNumeroRadicadoOConsecutivo = 'Número de consecutivo'; // Traducido en front
            }

            $remitentesModel = RadiRemitentes::findAll(['idRadiRadicado' => $id]);
            $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
            $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
            $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
            $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
            $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
            $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

            foreach ($remitentesModel as $remitentes) {

                if($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                    $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);

                    $tipoPersona = $modelRemitente->idTipoPersona;
                    $nombreRemitente = $modelRemitente->nombreCliente;
                    $segundoNombreCliente = $modelRemitente->segundoNombreCliente;
                    $primerApellidoCliente = $modelRemitente->primerApellidoCliente;
                    $segundoApellidoCliente = $modelRemitente->segundoApellidoCliente;

                    $numeroDocumentoCliente = $modelRemitente->numeroDocumentoCliente;
                    $direccionCliente = $modelRemitente->direccionCliente;
                    $idNivelGeografico3 = (int) $modelRemitente->idNivelGeografico3;
                    $idNivelGeografico2 = (int) $modelRemitente->idNivelGeografico2;
                    $idNivelGeografico1 = (int) $modelRemitente->idNivelGeografico1;
                    $correoElectronicoCliente = $modelRemitente->correoElectronicoCliente;
                    $telefonoCliente = $modelRemitente->telefonoCliente;
                    $codigoSap = $modelRemitente->codigoSap;
                    // $clienteId = array( 'cliente' => (int) $modelRemitente->idCliente );
                    $clienteIdArr[] = array( 'cliente' => (int) $modelRemitente->idCliente );

                    /** Obtiene los datos de cliente detalle pqrs**/
                    $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelRemitente->idCliente]);

                } else {

                    $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
                    $dependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);
                    $modelNivelGeografico1 = NivelGeografico1::findOne(["nivelGeografico1" => $configNivelGeograficoPaisExplode[0]]);
                    $modelNivelGeografico2 = NivelGeografico2::findOne(["nivelGeografico2" => $configNivelGeograficoDepartamentoExplode[0]]);
                    $modelNivelGeografico3 = NivelGeografico3::findOne(["nivelGeografico3" => $configNivelGeograficoMunicipioExplode[0]]);

                    $tipoPersona = Yii::$app->params['tipoPersonaText']['funcionario'];
                    $nombreRemitente = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles;
                    $segundoNombreCliente = '';
                    $primerApellidoCliente = '';
                    $segundoApellidoCliente = '';

                    $numeroDocumentoCliente = $modelRemitente->userDetalles->documento;
                    $direccionCliente = $dependencias->nombreGdTrdDependencia;
                    $idNivelGeografico3 = (int) $modelNivelGeografico3->nivelGeografico3;
                    $idNivelGeografico2 = (int) $modelNivelGeografico2->nivelGeografico2;
                    $idNivelGeografico1 = (int) $modelNivelGeografico1->nivelGeografico1;
                    $correoElectronicoCliente = $modelRemitente->email;
                    $telefonoCliente = '';
                    $codigoSap = '';
                    // $clienteId = array( 'user' => (int) $modelRemitente->id );
                    $clienteIdArr[] = array( 'user' => (int) $modelRemitente->id );
                }
            }

            $fechaActual = Date("Y-m-d");
            $fechaVencimiento = Date("Y-m-d",strtotime($model['fechaVencimientoRadiRadicados']));

            /** Validar dias restantes entre fecha actual y fecha de vencimiento solo si la fecha de vencimiento es mayor o igual a la actual */
            if ($fechaVencimiento >= $fechaActual) {
                $fechaDesde = $fechaActual . ' ' . Date('H:i:s');
                $fechaHasta = $fechaVencimiento . ' 23:59:59';
                $diasRestantes = HelperRadicacion::calcularDiasEntreFechas($fechaDesde, $fechaHasta);
            } else {
                $diasRestantes = 0;
            }
            // verifica las dependencias y los usuarios responsables
            $id_usuarios = []; $id_dependencias = [];
            $usuarioresponsables = RadiResponsables::find()->where(['idRadiRadicado'=> $id])->all();
            foreach($usuarioresponsables as $usuarior){
                array_push($id_usuarios, $usuarior->idUsersRadiResponsables);
                array_push($id_dependencias, $usuarior->idDepeRadiResponsables);
            }

            $formatoFechaVencimiento = self::formatoFechaVencimiento($fechaVencimiento);

            $arrayRadicadosAsociados = [];
            $radiAsociados = RadiRadicadosAsociados::find()->where(['idRadiCreado' => $id])->all();

            foreach($radiAsociados as $key => $value){
                array_push($arrayRadicadosAsociados,$value['idRadiAsociado']);
            }

            $autorizacionRadiRadicados = null;
            if($model->autorizacionRadiRadicados === Yii::$app->params['autorizacionRadiRadicado']['text']['correo']){
                $autorizacionRadiRadicados = true;
            }else if($model->autorizacionRadiRadicados === Yii::$app->params['autorizacionRadiRadicado']['text']['fisico']){
                $autorizacionRadiRadicados = false;
            }

            //detecion del flujo de trabajo en el radicado
            $relacionWorkflowRadicado =  WfWorkflowRadicado::findOne([
                'idRadiRadicado' => $model->idRadiRadicado
            ]);

            if($relacionWorkflowRadicado){
                $idWfWorkflow = ($relacionWorkflowRadicado->idWfWorkflow != 0) ? $relacionWorkflowRadicado->idWfWorkflow : '';
                $estadoWfWorkflowRadicado = ($relacionWorkflowRadicado->estadoWfWorkflowRadicado == Yii::$app->params['statusTodoText']['Activo']) ? true : false;
            }
            else{
                $idWfWorkflow = '';
                $estadoWfWorkflowRadicado = false;
            }

            $data = [
                'numeroRadiRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado),
                'RadiRadicadoHijos' => $arrayRadicadosAsociados,
                'idCliente' => $clienteIdArr,
                'idTipoPersona' => $tipoPersona,
                'nombreCliente' => $nombreRemitente,
                'segundoNombreCliente' => $segundoNombreCliente,
                'primerApellidoCliente' => $primerApellidoCliente,
                'segundoApellidoCliente' => $segundoApellidoCliente,
                'numeroDocumentoCliente' => $numeroDocumentoCliente,
                'direccionCliente' => $direccionCliente,
                'idNivelGeografico3' => $idNivelGeografico3,
                'idNivelGeografico2' => $idNivelGeografico2,
                'idNivelGeografico1' => $idNivelGeografico1,
                'correoElectronicoCliente' => $correoElectronicoCliente,
                'telefonoCliente' => $telefonoCliente,
                'codigoSap' => $codigoSap,
                'idTrdTipoDocumental' => $model->idTrdTipoDocumental,
                'idCgTipoRadicado' => $model->idCgTipoRadicado,
                'PrioridadRadiRadicados' => $model->PrioridadRadiRadicados,
                'idCgMedioRecepcion' => $model->idCgMedioRecepcion,
                'asuntoRadiRadicado' => $model->asuntoRadiRadicado,
                'fechaVencimientoRadiRadicados' => $formatoFechaVencimiento['formatoFrontend'],
                'diasRestantes' => $diasRestantes,
                'foliosRadiRadicado' => $model->foliosRadiRadicado,
                'idTrdDepeUserTramitador' => $id_dependencias,
                'idGdTrdSerie' => $model->idGdTrdSerie,
                'idGdTrdSubserie' => $model->idGdTrdSubserie,
                'user_idTramitador' => $id_usuarios,
                'radicadoOrigen' => $model->radicadoOrigen,
                'descripcionAnexoRadiRadicado' => $model->descripcionAnexoRadiRadicado,
                'fechaDocumentoRadiRadicado' => ($model->fechaDocumentoRadiRadicado ? $model->fechaDocumentoRadiRadicado.'T05:00:00.000Z' : null),
                'observacionRadiRadicado' => $model->observacionRadiRadicado,
                'autorizacionRadiRadicados' => $autorizacionRadiRadicados,
                'creacionRadiRadicado' => $model->creacionRadiRadicado,
                'idCgWorkflow' => $idWfWorkflow,
                'estadoWfWorkflowRadicado' => $estadoWfWorkflowRadicado,
                'tipoPermisoRadiRadicado' => $model->tipoPermisoRadiRadicado,
                'actosAdministrativosDiasParaExpiracion' => $model->getActosAdministrativosPlazoExpiracion(),
                'actosAdministrativosVencido' => $model->getActosAdministrativosVencido(),
                'isTipoActosAdministrativos' => $model->isTipoActosAdministrativos(),
                'clasificacionRadiRadicado' => $model->clasificacionRadiRadicado ?? '',
            ];

            if(!empty($modelClienteCiudadano)){
                $data['idUser'] = $modelClienteCiudadano->idUser;
                $data['idTipoIdentificacion'] = $modelClienteCiudadano->idTipoIdentificacion;
                $data['generoClienteCiudadanoDetalle'] = $modelClienteCiudadano->generoClienteCiudadanoDetalle;
                $data['rangoEdadClienteCiudadanoDetalle'] = $modelClienteCiudadano->rangoEdadClienteCiudadanoDetalle;
                $data['vulnerabilidadClienteCiudadanoDetalle'] = $modelClienteCiudadano->vulnerabilidadClienteCiudadanoDetalle;
                $data['etniaClienteCiudadanoDetalle'] = $modelClienteCiudadano->etniaClienteCiudadanoDetalle;
            }

            /** Verificar si el usuario puede modificar el radicado */
            $transacciones = [];
            $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $model->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
            if (!empty($userresponsable)) {
                $transacciones[] = [ 'icon' => 'save', 'title' => 'Guardar', 'action' => 'save', 'data' => '' ];
            }

            # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
            $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);
            # Se valida si el usuario logueado es de tipo JEFE
            $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

            /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
            $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $model, 'update');

            // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
            //$transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
            $radicadoTransacciones = $this::radicadoTransacciones($model->idCgTipoRadicado, false, $ignoreTransacions);
            $arrayCgTiposRadicados[0]['idCgTipoRadicado'] = $model->idCgTipoRadicado;
            $transaccionesValidateResoluciones = $this->validandoBotonDetalleResoluciones($arrayCgTiposRadicados, $radicadoTransacciones);

            foreach ($transaccionesValidateResoluciones as $value) {
                $transacciones[] = $value;
            }

            $transacciones = $this->validaActosAdministrativosTransacciones($model,$transacciones);

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $data,
                'dataTransacciones' => $transacciones,
                'textNumeroRadicadoOConsecutivo' => $textNumeroRadicadoOConsecutivo,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Lists básico radicados seleccionados
     * @return mixed
     */
    public function actionListRadicados($request)
    {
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
        
        $dataList = [];
        $radiRadicados = [];

        if (isset($request['radicados']) && is_array($request['radicados'])) {
            $arrayWhereRadi = [];
            foreach ($request['radicados'] as $value) {
                $arrayWhereRadi[] = $value['id'];
            }

            $radiRadicados = RadiRadicados::find()
                ->where(['IN', 'idRadiRadicado', $arrayWhereRadi])
                ->all();
        }

        foreach ($radiRadicados as $radicado) {
            $dataList[] = array(
                'id'                    => $radicado->idRadiRadicado,
                'numeroRadiRadicado'    => $radicado->numeroRadiRadicado,
                'asuntoRadiRadicado'    => $radicado->asuntoRadiRadicado,
                'tipoRadicado'          => $radicado->cgTipoRadicado->nombreCgTipoRadicado,
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataList,
            'count' => count($dataList),
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Displays a single User model.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($request)
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            //*** Inicio desencriptación GET ***//
            $decrypted = HelperEncryptAes::decryptGET($request, true);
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
            
            $id = $request['id'];
            $data = [];
            $dataUserTramitador = [];
            $dataHistorico = [];
            $posicion = 1;

            # Consulta en RadiRadicados
            $model = $this->findModel($id);

            $modelTransaccion =  CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'view']);
            $idTransacion = $modelTransaccion->idCgTransaccionRadicado;

            /**
            * Agregar funcionalidad para acuse de recibo
            */
            //asignar el botón de donde viene en base a la url anterior que llega del front
            $buttonAction = '';
            if(!empty($request['previousUrl'])){
                if($request['previousUrl'] == '/filing/filing-index/false'){
                    $buttonAction = 'radicación estandar';
                }elseif($request['previousUrl'] == '/Dashboard' || $request['previousUrl'] == ''){
                    $buttonAction = 'dashboard';
                }else{
                    $buttonAction = 'campana de notificación';
                }
            }

            //buscar si existe información en las tablas
            $radiAcuseRecibo = RadiAcuseRecibo::findOne(['idRadiRadicado' => $id, 'idUserAbrio' => Yii::$app->user->identity->id]);
            $esResponsable = RadiResponsables::findOne(['idRadiRadicado' => $model->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);

            $rutaVerRadicadosConfidenciales = 'version1%radicacion%radicados%confidential-documents';
            if (    // Si el radicado es confidencial, el usuario debe ser responsable, o tener permiso para ver radicados confidenciales
                $model->tipoPermisoRadiRadicado === CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial')
                && empty($esResponsable)
                && !HelperValidatePermits::validateUserPermits($rutaVerRadicadosConfidenciales, Yii::$app->user->identity->rol->rolesTiposOperaciones)
            ) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'accessDenied')[1],
                    'data' => [],
                    'status' => Yii::$app->params['statusErrorAccessDenied'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            //actualizar la información desde donde se abrio y la fecha de apertura
            if (!empty($radiAcuseRecibo) && !empty($esResponsable) && empty($radiAcuseRecibo->fechaAbrioRadiAcuseRecibo)) {
                $radiAcuseRecibo->ubicacionAperturaRadiAcuseRecibo = $buttonAction;
                $radiAcuseRecibo->fechaAbrioRadiAcuseRecibo = date('Y-m-d H:i:s');
                $radiAcuseRecibo->save();
            }

            $workflowValidation = HelperWorkflow::validarPasoNodoByIdTransaccion($model->idRadiRadicado, $idTransacion);
            if(!empty($workflowValidation['workflow']) && $workflowValidation['workflow']['status'] == false){
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $workflowValidation['workflow']['message'],
                    'data' => ['error' => [ $workflowValidation['workflow']['message']]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            if ($model->isRadicado == true || $model->isRadicado == 1) {
                $eventLogText = Yii::$app->params['eventosLogText']['View'].' Id: '.$model->idRadiRadicado.' del Radicado: '.$model->numeroRadiRadicado; //texto para almacenar en el evento
            } else {
                $eventLogText = Yii::$app->params['eventosLogText']['View'].' Id: '.$model->idRadiRadicado.' del Consecutivo: '.$model->numeroRadiRadicado; //texto para almacenar en el evento
            }

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                $eventLogText,
                [], //DataOld
                [], //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/


            # DETALLES DEL RADICADO

            # Información del tramitador
            $modeluser = ''; $modeldependencia = ''; $idDepe = 0;
            $userresponsables = RadiResponsables::find()->where(['idRadiRadicado'=> $model->idRadiRadicado])->all();
            foreach($userresponsables as $userresponsable){
                $modeluser .= $userresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$userresponsable->userIdTramitador->userDetalles->apellidoUserDetalles. ', ';
                if($userresponsable->idDepeRadiResponsables != $idDepe){
                    $modeldependencia .= $userresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia. ', ';
                    $idDepe = $userresponsable->idDepeRadiResponsables;
                }
            }

            # Numero radicado asociado
            $modelRadiAsociado = RadiRadicadosAsociados::find()
                ->where(['idRadiCreado' => $model->idRadiRadicado])
            ->all();
            
            $arrayRadicadosAsociados = []; //Agrupa los radicados asociados, según el radicado seleccionado
            $arrayRadicadosAsociadosid = [];
            $arrayRadicadosAsociadosFecha = [];
            foreach($modelRadiAsociado as $radiAsociado){

                $modelRadicado = RadiRadicados::find()->select(['numeroRadiRadicado', 'idRadiRadicado'])->where(['idRadiRadicado' => $radiAsociado->idRadiAsociado])->one();

                if(!is_null($modelRadicado)) {
                    $arrayRadicadosAsociados[] = $modelRadicado->numeroRadiRadicado;
                    $arrayRadicadosAsociadosid[] = $modelRadicado->idRadiRadicado;

                    // Se valida si el radicado asociado - respuesta tiene ya documento definitivo firmado
                    $mainDocumentSign = RadiDocumentosPrincipales::find()->select(['*'])
                    ->where(['idRadiRadicado' => $radiAsociado->idRadiCreado])
                    ->andWhere(['or',
                        ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['Firmado']],
                        ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['FirmadoFisicamente']],
                        ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['firmadoDigitalmente']]
                    ])
                    ->andWhere(['=', 'extensionRadiDocumentoPrincipal', 'pdf'])
                    ->one();                    
                
                    if(!is_null($mainDocumentSign)) {
                        $arrayRadicadosAsociadosFecha[] = $mainDocumentSign->creacionRadiDocumentoPrincipal;
                    } 
                }
                
            }

            # Prioridad del radicado
            if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }


            # Informacion del remitente ya sea un cliente o usuario (funcionario)
            $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $model->idRadiRadicado]);

            # Información del remitente en caso de ser anonimo en el proceso de PQRS
            $remitenteAnonimo = RadiDetallePqrsAnonimo::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
            if($remitenteAnonimo){

                $direccionCliente = $remitenteAnonimo->direccionRadiDetallePqrsAnonimo;
                $idNivelGeografico3 = $remitenteAnonimo->idNivelGeografico3;
                $idNivelGeografico2 = $remitenteAnonimo->idNivelGeografico2;
                $idNivelGeografico1 = $remitenteAnonimo->idNivelGeografico1;
                $correoElectronicoCliente = $remitenteAnonimo->emailRadiDetallePqrsAnonimo;

                # Consulta del País, departamento y municipio
                $modelNivelGeografico1 = NivelGeografico1::findOne(["nivelGeografico1" => $idNivelGeografico1]);
                $modelNivelGeografico2 = NivelGeografico2::findOne(["nivelGeografico2" => $idNivelGeografico2]);
                $modelNivelGeografico3 = NivelGeografico3::findOne(["nivelGeografico3" => $idNivelGeografico3]);

                $data[] = array('alias' => 'Dirección de Correspondencia', 'value' => $direccionCliente);
                $data[] = array('alias' => 'Municipio', 'value' => $modelNivelGeografico3->nomNivelGeografico3);
                $data[] = array('alias' => 'Departamento', 'value' => $modelNivelGeografico2->nomNivelGeografico2);
                $data[] = array('alias' => 'País', 'value' => $modelNivelGeografico1->nomNivelGeografico1);
                $data[] = array('alias' => 'Correo electrónico', 'value' => $correoElectronicoCliente);

            }
            else{

                $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
                $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
                $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
                $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
                $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
                $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

                foreach($remitentes as $dataRemitente){

                    if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                        # Se obtiene la información del cliente
                        $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                        if($modelRemitente){
                            $nombreRemitente = $modelRemitente->fullName;
                            $numeroDocumentoCliente = $modelRemitente->numeroDocumentoCliente;
                            $direccionCliente = $modelRemitente->direccionCliente;
                            $idNivelGeografico3 = $modelRemitente->idNivelGeografico3;
                            $idNivelGeografico2 = $modelRemitente->idNivelGeografico2;
                            $idNivelGeografico1 = $modelRemitente->idNivelGeografico1;
                            $correoElectronicoCliente = $modelRemitente->correoElectronicoCliente;
                            $telefonoCliente = $modelRemitente->telefonoCliente;
                            //$codigoSap = $modelRemitente->codigoSap;
                        }else{
                            $nombreRemitente = '';
                            $numeroDocumentoCliente = '';
                            $direccionCliente = '';
                            $idNivelGeografico3 = $configNivelGeograficoMunicipioExplode[0];
                            $idNivelGeografico2 = $configNivelGeograficoDepartamentoExplode[0];
                            $idNivelGeografico1 = $configNivelGeograficoPaisExplode[0];
                            $correoElectronicoCliente = '';
                            $telefonoCliente = '';
                        }


                    } else {

                        # Se obtiene la información del usuario o funcionario
                        $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                        $dependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);

                        $nombreRemitente = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles;
                        $numeroDocumentoCliente = $modelRemitente->userDetalles->documento;
                        $direccionCliente = $dependencias->nombreGdTrdDependencia;
                        $idNivelGeografico3 = $configNivelGeograficoMunicipioExplode[0];
                        $idNivelGeografico2 = $configNivelGeograficoDepartamentoExplode[0];
                        $idNivelGeografico1 = $configNivelGeograficoPaisExplode[0];
                        $correoElectronicoCliente = $modelRemitente->email;
                        $telefonoCliente = '';
                        $codigoSap = '';
                    }

                    # Consulta del País, departamento y municipio
                    $modelNivelGeografico1 = NivelGeografico1::findOne(["nivelGeografico1" => $idNivelGeografico1]);
                    $modelNivelGeografico2 = NivelGeografico2::findOne(["nivelGeografico2" => $idNivelGeografico2]);
                    $modelNivelGeografico3 = NivelGeografico3::findOne(["nivelGeografico3" => $idNivelGeografico3]);

                    $data[] = array('alias' => 'Tipo de persona', 'value' => $dataRemitente->idTipoPersona0->tipoPersona);
                    $data[] = array('alias' => 'Nombre', 'value' => $nombreRemitente);
                    $data[] = array('alias' => 'Documento Identificación', 'value' => $numeroDocumentoCliente);
                    $data[] = array('alias' => 'Dirección de Correspondencia', 'value' => $direccionCliente);
                    $data[] = array('alias' => 'Municipio', 'value' => $modelNivelGeografico3->nomNivelGeografico3);
                    $data[] = array('alias' => 'Departamento', 'value' => $modelNivelGeografico2->nomNivelGeografico2);
                    $data[] = array('alias' => 'País', 'value' => $modelNivelGeografico1->nomNivelGeografico1);
                    $data[] = array('alias' => 'Correo electrónico', 'value' => $correoElectronicoCliente);
                    $data[] = array('alias' => 'Teléfono de Contacto', 'value' => $telefonoCliente);
                    //$data[] = array('alias' => 'Código SAP', 'value' => $codigoSap);
                }
            }

            if ($model->isRadicado == true || $model->isRadicado == 1) {

                $HelperConsecutivo = new HelperConsecutivo();
                $HelperConsecutivo->numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado);

                $textFormView = 'Detalle del radicado'; //traducido en front
                $data[] = array('alias' => 'Número radicado', 'value' => $HelperConsecutivo->numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado,$model->isRadicado));
            } else {
                $textFormView = 'Detalle del consecutivo'; //traducido en front
                $data[] = array('alias' => 'Número consecutivo', 'value' => $model->numeroRadiRadicado);
            }
            $data[] = array('alias' => 'Fecha Radicación', 'value' => $model->creacionRadiRadicado);

            $numRadi = $model->numeroRadiRadicado;
            
             if (count($arrayRadicadosAsociados) == 1) {

                $data[] = array(
                    'alias' => 'Radicado Asociado',
                    'value' => $arrayRadicadosAsociados,
                    'show' => true,
                    'href' => '/admin/filing/view/' . base64_encode($arrayRadicadosAsociadosid[0])
                );
                if ($arrayRadicadosAsociadosFecha) {
                    $data[] = array('alias' => 'Fecha Radicado asociado', 'value' => $arrayRadicadosAsociadosFecha);
                }
            } elseif (count($arrayRadicadosAsociados) > 1) {
                $radicadosConEnlaces = [];
                foreach ($arrayRadicadosAsociados as $index => $radicado) {
                    $radicadosConEnlaces[] = [
                        'texto' => $radicado,
                        'enlace' => '/admin/filing/view/' . base64_encode($arrayRadicadosAsociadosid[$index])
                    ];
                }
                $data[] = array(
                    'alias' => 'Radicados Asociados',
                    'value' => $radicadosConEnlaces,
                    'show' => true,
                    'multiple' => true
                );

                if ($arrayRadicadosAsociadosFecha) {
                    $data[] = array('alias' => 'Fecha Radicado asociado', 'value' => implode(', ', $arrayRadicadosAsociadosFecha));
                }
            }
            
            $data[] = array('alias' => 'Tipo documental', 'value' => $model->trdTipoDocumental->nombreTipoDocumental);
            $data[] = array('alias' => 'Tipo radicado', 'value' => $model->cgTipoRadicado->nombreCgTipoRadicado);

            if($model->cgTipoRadicado->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                $radidetallesPqrst = RadiRadicadosDetallePqrs::findOne(["idRadiRadicado" => $id]);
                if(isset($radidetallesPqrst->UserCode)){
                    $usuaCode = $radidetallesPqrst->UserCode;
                }else{
                    $usuaCode = '';
                }
                $data[] = array('alias' => 'Codigo de Usuario', 'value' => $usuaCode);
            }

            $data[] = array('alias' => 'Prioridad', 'value' => $prioridad);
            $data[] = array('alias' => 'Medio Recepción', 'value' => $model->cgMedioRecepcion->nombreCgMedioRecepcion);
            $data[] = array('alias' => 'Fecha vencimiento', 'value' => ( $model->fechaVencimientoRadiRadicados ? date('Y-m-d', strtotime($model->fechaVencimientoRadiRadicados)) : null ));
            $data[] = array('alias' => 'Dependencia/s Tramitadora/s', 'value' => $modeldependencia);
            if ($model->idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                $serie = GdTrdSeries::find()->where(['idGdTrdSerie' => $model->idGdTrdSerie])->one();
                $data[] = array('alias' => 'Serie', 'value' => ($serie != null) ? $serie->nombreGdTrdSerie : '');
                $subserie = GdTrdSubseries::find()->where(['idGdTrdSubserie' => $model->idGdTrdSubserie])->one();
                $data[] = array('alias' => 'Subserie', 'value' => ($subserie != null) ? $subserie->nombreGdTrdSubserie : '');
            }
            $data[] = array('alias' => 'Usuario/s tramitador/es', 'value' => $modeluser);
            $data[] = array('alias' => 'Cantidad de envíos por correo', 'value' => $model->cantidadCorreosRadicado);
            $data[] = array('alias' => 'Radicado origen', 'value' => $model->radicadoOrigen);
            $data[] = array('alias' => 'Descripción del anexo', 'value' => $model->descripcionAnexoRadiRadicado);
            $data[] = array('alias' => 'Fecha documento Original', 'value' => ( $model->fechaDocumentoRadiRadicado ? date('Y-m-d', strtotime($model->fechaDocumentoRadiRadicado)) : null ));
            $data[] = array('alias' => 'Observación', 'value' => $model->observacionRadiRadicado);
            $data[] = array('alias' => 'Autoriza envío de correo', 'value' => ($model->autorizacionRadiRadicados == CgEstados::getCodigoEstado('statusTodoText', 'activo')) ? 'Si' : 'No' ); // Recibe el valor seleccionado por el usuario desde el frontent 'Si' o 'No' (default 'NO')
            
            $data[] = array('statuslimitText' => true, 'limitText' => 150, 'alias' => 'Asunto', 'value' => $model->asuntoRadiRadicado);
            $data[] = array('alias' => 'Firmado digitalmente', 'value' => ($model->firmaDigital == CgEstados::getCodigoEstado('statusTodoText', 'activo')) ? 'Si' : 'No' );

            $modelCgGeneral = CgGeneral::find()
                ->where(['estadoCgGeneral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->one();
            if ($model->idCgTipoRadicado === $modelCgGeneral->resolucionesIdCgGeneral && $model->radiRadicadosResoluciones) {
                $modelRadicadosResoluciones =  $model->radiRadicadosResoluciones;
                $data[] = array('alias' => 'Número resolución', 'value' => $modelRadicadosResoluciones->numeroRadiRadicadoResolucion);
                $data[] = array('alias' => 'Fecha resolución', 'value' => $modelRadicadosResoluciones->fechaRadiRadicadoResolucion);
                $data[] = array('alias' => 'Valor resolución', 'value' => $modelRadicadosResoluciones->valorRadiRadicadoResolucion);
            }

            // Data usuario tramitador
            $dataUserTramitador['usuarioTramitador'] = $modeluser;
            $dataUserTramitador['user_idTramitador'] = Yii::$app->user->identity->id; //verificar


            # TRAZABILIDAD DEL RADICADO
            /* Muestra el historico del radicado */
            $historicoRadicados = RadiLogRadicados::find()
                ->where(['idRadiRadicado' => $id])
                ->orderBy(['idRadiLogRadicado' => SORT_DESC])
                ->all();

            foreach($historicoRadicados as $historicoRadicado){

                $dataHistorico[] = array(
                    'iconTrans'     => $historicoRadicado->transaccion->iconCgTransaccionRadicado,
                    'transaccion'   => $historicoRadicado->transaccion->descripcionCgTransaccionRadicado,  //acción
                    'fecha'         => $historicoRadicado->fechaRadiLogRadicado,
                    'usuario'     => trim(($historicoRadicado->user->userDetalles->nombreUserDetalles ?? '') . ' ' .
                    ($historicoRadicado->user->userDetalles->apellidoUserDetalles ?? '')),
                    'dependencia'   => $historicoRadicado->dependencia->nombreGdTrdDependencia,
                    'observacion'   => $historicoRadicado->observacionRadiLogRadicado,
                );
            }

            /** Validar si el usuario logueado es tramitador o informado */
            $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $model->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
            $isUserInformado = false;

            if (empty($userresponsable)) {
                $isUserTramitador = false;
                $radiInformados = RadiInformados::find()
                    ->select(['idRadiInformado']) // Para que la consulta pese menos
                    ->where(['idRadiRadicado' => $id])
                    ->andWhere(['idUser' => Yii::$app->user->identity->id])
                    ->limit(1) // Para que la consulta pese menos
                ->one();
                if ($radiInformados != null) {
                    $isUserInformado = true;
                }
            } else {
                $isUserTramitador = true;
            }
            /** Validar si el usuario logueado es tramitador o informado */

            /* Validación de los perfiles con permiso de visualizar documentos confidenciales */

                # Id del rol del usuario logueado.
                $idRol = Yii::$app->user->identity->idRol;

                # Se obtiene el id de la operacion para mostrar los documentos confidenciales
                $modelOperation = RolesOperaciones::findOne(['nombreRolOperacion' => 'version1%radicacion%radicados%confidential-documents']);

                $idsRol = [];
                if(!is_null($modelOperation)){

                    # Se obtiene los roles con permiso
                    $modelTypeOperation = RolesTiposOperaciones::findAll(['idRolOperacion' => $modelOperation->idRolOperacion]);

                    foreach($modelTypeOperation as $dataType){
                        $idsRol[] = $dataType->idRol;
                    }
                }

            /* Fin validación de los perfiles con permiso de visualizar documentos confidenciales */

            // # DOCUMENTO DEL RADICADO ASOCIADOS
            // $documentosAsociados = [];
            // $radiDocumentosAsociados = RadiDocumentos::find()
            //     ->where(['idRadiRadicado' => $arrayRadicadosAsociadosid])
            //     ->orderBy(['creacionRadiDocumento' => SORT_DESC])
            // ->all();

            // foreach($radiDocumentosAsociados as $key => $radiDocumentoAsociado){

            //     /** Si el usuario logueado no es dueño del radicado pero ha sido informado, y el perfil tiene permiso de documentos confidenciales, puede ver todos los documentos */
            //     if ($isUserTramitador == true || $isUserInformado == true || in_array($idRol, $idsRol) || $idRol == Yii::$app->params['tipoUsuario']['Ventanilla de Radicación'] || $idRol == Yii::$app->params['tipoUsuario']['Administrador del Sistema']) {

            //         $descripcion = (string) $radiDocumentoAsociado['descripcionRadiDocumento'];

            //         $documentosAsociados[] = [
            //             'id'            => $radiDocumentoAsociado->idRadiDocumento,
            //             'icon'          => $radiDocumentoAsociado->extencionRadiDocumento,
            //             'nombre'        => $radiDocumentoAsociado->nombreRadiDocumento,
            //             'numDocumento'  => $radiDocumentoAsociado->numeroRadiDocumento,
            //             'descripcion'   => (strlen($descripcion) > 100) ? mb_convert_encoding(substr($descripcion, 0, 100), 'UTF-8', 'UTF-8') . '...' : $descripcion,
            //             'descripcionTitle' => $radiDocumentoAsociado->descripcionRadiDocumento,
            //             'tipodocumento' => $radiDocumentoAsociado->idGdTrdTipoDocumental0->nombreTipoDocumental,
            //             'usuario'       => $radiDocumentoAsociado->idUser0->nombreUserDetalles.' '.$radiDocumentoAsociado->idUser0->apellidoUserDetalles,
            //             'estado'        => ($radiDocumentoAsociado->estadoRadiDocumento == Yii::$app->params['statusTodoText']['Activo']) ? Yii::$app->params['statusTodoNumber'][10] : Yii::$app->params['statusTodoNumber'][0],
            //             'fecha'         => date("d-m-Y", strtotime($radiDocumentoAsociado->creacionRadiDocumento)),
            //             'isPdf'         => (strtolower($radiDocumentoAsociado->extencionRadiDocumento) == 'pdf') ? true : false,
            //             'isPublicoRadiDocumento' => ($radiDocumentoAsociado->isPublicoRadiDocumento == Yii::$app->params['SiNoNumber'][10]) ? 'Publico' : 'Confidencial',
            //             'statusIdPublic' => $radiDocumentoAsociado->publicoPagina,
            //             'statusTextPublic' => Yii::t('app', 'valuePageNumber')[$radiDocumentoAsociado->publicoPagina],
            //             'sistema' => Yii::$app->params['sistema'],
            //         ];
            //     }
            // }

            $documentos = [];
            $radiDocumentos = RadiDocumentos::find()
                ->where(['idRadiRadicado' => $id])
                ->orderBy(['creacionRadiDocumento' => SORT_DESC])
            ->all();

            foreach($radiDocumentos as $key => $radiDocumento){

                /** Si el usuario logueado no es dueño del radicado pero ha sido informado, y el perfil tiene permiso de documentos confidenciales, puede ver todos los documentos */
                if ($isUserTramitador == true || $isUserInformado == true || in_array($idRol, $idsRol) || $idRol == Yii::$app->params['tipoUsuario']['Ventanilla de Radicación'] || $idRol == Yii::$app->params['tipoUsuario']['Administrador del Sistema']|| $model->tipoPermisoRadiRadicado === CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico') ) {

                    $descripcion = (string) $radiDocumento['descripcionRadiDocumento'];
                    switch ($radiDocumento->estadoRadiDocumento){
                        case 0:
                            $status = Yii::$app->params['statusTodoNumber'][$radiDocumento->estadoRadiDocumento];
                        break;

                        case 1:
                            $status = Yii::$app->params['statusDocumentoPrincipalPqrsNumber'][$radiDocumento->estadoRadiDocumento];
                        break;

                        case 2:
                            $status = Yii::$app->params['statusDocumentoPrincipalPqrsNumber'][$radiDocumento->estadoRadiDocumento];
                        break;

                        case 10:
                            $status = Yii::$app->params['statusTodoNumber'][$radiDocumento->estadoRadiDocumento];
                        break;

                        default:
                            $status = Yii::$app->params['statusTodoNumber'][10];
                        break; 
                            
                    }

                    # Consulta la accion de la transaccion de estado rechazado para obtener su id
                    $validTransaction = false;
                    $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'signDocument']);
                    $rutaAccionCgTransaccionRadicado = $modelTransaction->rutaAccionCgTransaccionRadicado;
                    $validTransaction = HelperValidatePermits::validateUserPermits($rutaAccionCgTransaccionRadicado, Yii::$app->user->identity->rol->rolesTiposOperaciones);

                    if ($radiDocumento->estadoRadiDocumento === Yii::$app->params['statusDocumentoPrincipalPqrs']['Documento Principal PQRS'] && $validTransaction){
                        $combineDocument = true;
                    }else {
                        $combineDocument = false;
                    }

                    $documentos[] = [
                        'id'            => $radiDocumento->idRadiDocumento,
                        'icon'          => $radiDocumento->extencionRadiDocumento,
                        'nombre'        => $radiDocumento->nombreRadiDocumento,
                        'numDocumento'  => $radiDocumento->numeroRadiDocumento,
                        'descripcion'   => (strlen($descripcion) > 100) ? mb_convert_encoding(substr($descripcion, 0, 100), 'UTF-8', 'UTF-8') . '...' : $descripcion,
                        'descripcionTitle' => $radiDocumento->descripcionRadiDocumento,
                        'tipodocumento' => $radiDocumento->idGdTrdTipoDocumental0->nombreTipoDocumental,
                        'usuario'       => $radiDocumento->idUser0->nombreUserDetalles.' '.$radiDocumento->idUser0->apellidoUserDetalles,
                        'estado'        => $status,
                        'fecha'         => date("d-m-Y", strtotime($radiDocumento->creacionRadiDocumento)),
                        'isPdf'         => (strtolower($radiDocumento->extencionRadiDocumento) == 'pdf') ? true : false,
                        'combineDocument'  => $combineDocument,
                        'isAttachment'  => $combineDocument,
                        'isPublicoRadiDocumento' => ($model->tipoPermisoRadiRadicado === CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico')) ? 'Publico' : 'Confidencial',
                        'statusIdPublic' => $radiDocumento->publicoPagina,
                        'statusTextPublic' => Yii::t('app', 'valuePageNumber')[$radiDocumento->publicoPagina],
                        'sistema' => Yii::$app->params['sistema'],
                    ];
                }
            }

            


            # CORRESPONDENCIA DEL RADICADO
            $correspondencia = [];
            $radiCorrespondencia = RadiEnvios::findAll(['idRadiRadicado' => $id]);

            if(!is_null($radiCorrespondencia)){

                $i = 0;
                foreach($radiCorrespondencia as $key => $radiEnvios){

                  /*   switch($radiEnvios['estadoRadiEnvio']) {
                        case 6:
                            $estado = Yii::$app->params['statusTodoNumber'][6];
                        break;
                        case 7:
                            $estado = Yii::$app->params['statusTodoNumber'][7];
                        break;
                        case 8:
                            $estado = Yii::$app->params['statusTodoNumber'][8];
                        break;
                        case 9:
                            $estado = Yii::$app->params['statusTodoNumber'][9];
                        break;
                    } */

                    $estado = Yii::$app->params['statusTodoNumber'][$radiEnvios['estadoRadiEnvio']];

                    $descripcion = (string) $radiEnvios['observacionRadiEnvio'];

                    $correspondencia[$i] = [
                        'id'          => $radiEnvios['idRadiEnvio'],
                        'icon'        => $radiEnvios['extensionRadiEnvio'] ? 'description' : 'image_not_supported',
                        'guia'        => $radiEnvios['numeroGuiaRadiEnvio'],
                        'peso'        => $radiEnvios['pesoEnvio'] . ' KG',
                        'dimenciones' => $radiEnvios['medidasEnvioAt'] . 'X' . $radiEnvios['medidasEnvioAc'] . 'X' . $radiEnvios['medidasEnvioLg'] . ' Cm',
                        'estadoEnvio' => $estado,
                        'descripcion' => (strlen($descripcion) > 100) ? substr($descripcion, 0, 100) . '...' : $descripcion,
                        'regional'    => $radiEnvios->idCgRegional0->nombreCgRegional,
                        'proveedor'   => $radiEnvios->idCgProveedores0->nombreCgProveedor,
                        'servicio'    => $radiEnvios->idCgEnvioServicio0->nombreCgEnvioServicio,
                        'usuario'     => $radiEnvios->idUser0->userDetalles->nombreUserDetalles.' '.$radiEnvios->idUser0->userDetalles->apellidoUserDetalles,
                        'fecha'       => date("d-m-Y", strtotime($radiEnvios['creacionRadiEnvio'])),
                        'extension'   => $radiEnvios->extensionRadiEnvio,
                    ];

                    /** Consultar motivos de devolución */
                    if($radiEnvios['estadoRadiEnvio'] == CgEstados::getCodigoEstado('statusTodoText', 'Devuelto')) {
                        $radiEnviosDevolucion = RadiEnviosDevolucion::find()->where(['idRadiEnvio' => $radiEnvios['idRadiEnvio']])
                            ->orderBy(['idRadiEnvioDevolucion' => SORT_DESC])
                        ->one();
                        if ($radiEnviosDevolucion != null) {
                            $motivoDevolucion = CgMotivosDevolucion::find()->select(['nombreCgMotivoDevolucion'])
                                ->where(['idCgMotivoDevolucion' => $radiEnviosDevolucion->idCgMotivoDevolucion])
                            ->one();

                            $correspondencia[$i]['motivoDevolucion'] = $motivoDevolucion->nombreCgMotivoDevolucion;
                        }

                        /** Consultar Tiempo Transcurrido entre la radicación y la devolución documento */
                        $tiempoEntrega = HelperRadicacion::calcularDiasEntreFechas($radiEnvios['creacionRadiEnvio'], $radiEnviosDevolucion['fechaDevolucion']);
                        if($tiempoEntrega == 0){
                            $correspondencia[$i]['tiempoDevuelto'] = Yii::t('app', 'hoy');
                        }else{
                            if($tiempoEntrega == 1) {
                                $correspondencia[$i]['tiempoDevuelto'] = $tiempoEntrega . ' ' . Yii::t('app', 'día');
                            } else {
                                $correspondencia[$i]['tiempoDevuelto'] = $tiempoEntrega . ' ' . Yii::t('app', 'días');
                            }
                        }
                        /** Fin Consultar Tiempo Transcurrido entre la radicación y la devolución documento */
                    }
                    /** Fin Consultar motivos de devolución */

                    /** Consultar Tiempo Transcurrido entre la radicación y la entrega física de documento */
                    if($radiEnvios['estadoRadiEnvio'] == CgEstados::getCodigoEstado('statusTodoText', 'Entregado')) {
                        $tiempoEntrega = HelperRadicacion::calcularDiasEntreFechas($radiEnvios['creacionRadiEnvio'], $radiEnvios['creacionRadiEnvio']);
                        if($tiempoEntrega == 0){
                            $correspondencia[$i]['tiempoDevuelto'] = Yii::t('app', 'hoy');
                        }else{
                            if($tiempoEntrega == 1) {
                                $correspondencia[$i]['tiempoEntrega'] = $tiempoEntrega . ' ' . Yii::t('app', 'día');
                            } else {
                                $correspondencia[$i]['tiempoEntrega'] = $tiempoEntrega . ' ' . Yii::t('app', 'días');
                            }
                        }
                    }
                    /** Fin Consultar Tiempo Transcurrido entre la radicación y la entrega física de documento */
                    $i++;
                }
            }

            // Busca información del expediente
            $modelExpeInclu = GdExpedientesInclusion::find()->where(['idRadiRadicado' => $id ])->all();
            $nombreExpediente = [];
            $idExpediente = [];
            if( $modelExpeInclu ){
                foreach ($modelExpeInclu as $exclusion){
                    $nombreExpediente[] = $exclusion->gdExpediente->numeroGdExpediente.' - '.$exclusion->gdExpediente->nombreGdExpediente;
                    $idExpediente[] = array(str_replace(array('/', '+'), array('_', '-'), base64_encode($exclusion->gdExpediente->idGdExpediente)),);
                }
            }


            # DOCUMENTOS PRINCIPALES
            $modelDocPrincipal = RadiDocumentosPrincipales::find()
            ->select(['nombreRadiDocumentoPrincipal', 'MAX(estadoRadiDocumentoPrincipal) AS estadoRadiDocumentoPrincipal'])
            ->where(['idRadiRadicado' => $id])
            ->groupBy(['nombreRadiDocumentoPrincipal'])
            ->all();

            

            $dataDocPrincipal = [];
            if(!empty($modelDocPrincipal)){

                foreach($modelDocPrincipal as $key => $radiDocPrincipal){
                    // Valida si el usuario es propietario del adicado o admin
                    $isUserAdmin = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Administrador del Sistema']);
                    $userAuth = false;
                    if (!empty($userresponsable) || $isUserAdmin) {
                        $userAuth = true;
                    }

                    // valida documento principal firmado
                    $statusFirma = $radiDocPrincipal->estadoRadiDocumentoPrincipal;

                    // Obtener el código del estado para los diferentes tipos de firma
                    $codigoFirmado = CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado');
                    $codigoFirmadoFisicamente = CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente');
                    $codigoFirmadoDigitalmente = CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente');

                    // Verificar si alguno de los códigos de estado coincide con $statusFirma
                    $statusFirma = ($statusFirma == $codigoFirmado || $statusFirma == $codigoFirmadoFisicamente || $statusFirma == $codigoFirmadoDigitalmente) ? true : false;
                    // $statusFirma = ($statusFirma == 9 || $statusFirma == 13 || $statusFirma == 20) ? true : false;

                    
                    $dataDocPrincipal[] = [
                        'nombreDocPrincipal' => $radiDocPrincipal->nombreRadiDocumentoPrincipal,
                        'sistema' => Yii::$app->params['sistema'],
                        'statusFirma' => $statusFirma,
                        'userAuth' => $userAuth,
                        'combineDocument' => false,
                    ];
                }
            }

            // se verifica si el datadocprincipal viene vacio, si es asi se muestra los doc de los asociados
            $dataDocPrincipalRadiAsociado = [];
            if(empty($dataDocPrincipal)){

            # DOCUMENTOS PRINCIPALES RADIASOCIADO
                $modelDocPrincipalRadiAsociado = RadiDocumentosPrincipales::find()
                    ->select(['nombreRadiDocumentoPrincipal'])
                    ->where(['idRadiRadicado' => $arrayRadicadosAsociadosid])
                    ->groupBy(['nombreRadiDocumentoPrincipal'])
                ->all();

                $dataDocPrincipalRadiAsociado = [];
                if(!empty($modelDocPrincipalRadiAsociado)){
                   
                    foreach($modelDocPrincipalRadiAsociado as $key => $radiDocPrincipalAsociado){
                    
                        $dataDocPrincipalRadiAsociado[] = [
                            'nombreDocPrincipal' => $radiDocPrincipalAsociado->nombreRadiDocumentoPrincipal,
                            'sistema' => Yii::$app->params['sistema'],
                        ];
                    
                    }
                }else{
                    $idRadiRadicado = !empty($arrayRadicadosAsociadosid) ? $arrayRadicadosAsociadosid : $model->idRadiRadicado;

                    // Obtener los radicados asociados utilizando el ID correspondiente
                    $radiAsociados = RadiRadicadosAsociados::find()->where(['idRadiAsociado' => $idRadiRadicado])->all();
                 
                    foreach($radiAsociados as $radiAsociado){
                        
                        
                        $modelDocPrincipalRadiAsociado = RadiDocumentosPrincipales::find()
                            ->select(['nombreRadiDocumentoPrincipal'])
                            ->where(['idRadiRadicado' => $radiAsociado->idRadiCreado])
                            ->groupBy(['nombreRadiDocumentoPrincipal'])
                        ->all();
                        foreach($modelDocPrincipalRadiAsociado as $key => $radiDocPrincipalAsociado){
                    
                            $dataDocPrincipalRadiAsociado[] = [
                                'nombreDocPrincipal' => $radiDocPrincipalAsociado->nombreRadiDocumentoPrincipal,
                                'sistema' => Yii::$app->params['sistema'],
                            ];
                        
                            }
                        

                    
                    }
        
                }
            }

            # RADICADOS ARCHIVADOS
            $archivados[] = []; // GestionArchivoController::viewLocation($model,$id);

            $messages = [];

            #Verifica si el tipo de radicado es pqr
            $modelTipoRadicado = CgTiposRadicados::find()
                ->select(['idCgTipoRadicado'])
                ->where(['nombreCgTipoRadicado' => 'Pqrsd'])
            ->one();

             #Verifica si el tipo de radicado es salida
             $modelTipoRadicadosalida = CgTiposRadicados::find()
             ->select(['idCgTipoRadicado'])
             ->where(['nombreCgTipoRadicado' => 'Salida'])
         ->one();
            

           


            //Si el radicado es tipo PQRS
            if(isset($modelTipoRadicado)){
                if($model->idCgTipoRadicado ==  $modelTipoRadicado->idCgTipoRadicado){

                    //Determinar si enviar correo a cliente ciudadano
                    if($model->autorizacionRadiRadicados == Yii::$app->params['seguimientoViaPQRS']['text']['CorreoElectrónico']
                    ){
                        $messages[] = Yii::t('app', 'emailCitizen');
                    }else if($model->autorizacionRadiRadicados == Yii::$app->params['seguimientoViaPQRS']['text']['DirecciónFísica']){
                        $messages[] = Yii::t('app', 'noEmailCitizen');
                    }

                }
            }

            /** Validar si el radicado está finalizado */
            $isRadiFinalizado = ($model->estadoRadiRadicado == CgEstados::getCodigoEstado('statusTodoText', 'finalizado'));
            $onlyDownloadStatus = ($model->estadoRadiRadicado == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) ? true : false;

            $creacionRadiRadicado = date_create($model->creacionRadiRadicado);
            $fechaVencimientoRadiRadicados = date_create($model->fechaVencimientoRadiRadicados);
            $diasVencimiento = date_diff($creacionRadiRadicado, $fechaVencimientoRadiRadicados);

           

            
                $dataDocPrincipal = array_merge( $dataDocPrincipal, $dataDocPrincipalRadiAsociado);
           

            $creacionRadiRadicado = \DateTimeImmutable::createFromFormat('Y-m-d', $model->creacionRadiRadicado);

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' =>  'OK',
                'messageNotification' => $messages,
                'textFormView' => $textFormView,
                'data' => $data,
                'dataHistorico' => $dataHistorico,
                'nombreExpediente' => $nombreExpediente,
                'idExpediente' => $idExpediente,
                'numeroRadiRadicado' => $numRadi,
                'creacionRadiRadicado' => $creacionRadiRadicado,
                'diasVencimiento' => $diasVencimiento->format('%a'),
                'dataDocumentos' => $documentos,
                'dataCorrespondencia' => $correspondencia,
                'dataDocPrincipal' => $dataDocPrincipal,
                'dataUserTramitador' => $dataUserTramitador,
                'dataArchivados' => $archivados,
                'isUserTramitador' => $isUserTramitador,
                'isUserInformado' => $isUserInformado,
                'isRadiFinalizado' => $isRadiFinalizado,
                'onlyDownloadStatus' => $onlyDownloadStatus,
                'status' => 200,
            ];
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

    public function actionCiudadanoList()
    {

        $dataGenero = [];
        $dataRangoEdad = [];
        $dataVulnerabilidad = [];
        $dataEtnia = [];
        $dataTipoClasificacion = [];

        $modelTipoPersonal = TiposPersonas::find()
        ->where(['estadoPersona' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
        ->andWhere(['<>', 'idTipoPersona', Yii::$app->params['tipoPersonaText']['funcionario'] ])
        ->all();

        foreach ($modelTipoPersonal as $row) {
            $dataTipoPersonal[] = array(
                'id' => (int) $row['idTipoPersona'],
                'val' => $row['tipoPersona'],
            );
        }

        $generoClienteCiudadanoDetalle = Yii::$app->params['generoClienteCiudadanoDetalle'][0]['number'];
        foreach($generoClienteCiudadanoDetalle as $key => $value){
            $dataGenero[] = [
                'id' => $key,
                'val' => $value
            ];
        }

        $rangoEdadClienteCiudadanoDetalle = Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['number'];
        foreach($rangoEdadClienteCiudadanoDetalle as $key => $value){
            $dataRangoEdad[] = [
                'id' => $key,
                'val' => $value
            ];
        }

        $vulnerabilidadClienteCiudadanoDetalle = Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['number'];
        foreach($vulnerabilidadClienteCiudadanoDetalle as $key => $value){
            $dataVulnerabilidad[] = [
                'id' => $key,
                'val' => $value
            ];
        }

        $etniaClienteCiudadanoDetalle = Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['number'];
        foreach($etniaClienteCiudadanoDetalle as $key => $value){
            $dataEtnia[] = [
                'id' => $key,
                'val' => $value
            ];
        }

        $modelClasificacionPqr = CgClasificacionPqrs::find()
            ->where(['estadoCgClasificacionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all()
        ;
        foreach($modelClasificacionPqr as $clasificacion){
            $dataTipoClasificacion[] = [
                'id' => $clasificacion->idCgClasificacionPqrs,
                'val' => $clasificacion->nombreCgClasificacionPqrs
            ];
        }


        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => [],
            'dataGenero' => $dataGenero,
            'dataRangoEdad' => $dataRangoEdad,
            'dataVulnerabilidad' => $dataVulnerabilidad,
            'dataEtnia' => $dataEtnia,
            'dataTipoClasificacion' =>  $dataTipoClasificacion,
            'dataTipoPersona' => $dataTipoPersonal,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

    /**
     * Creates a new RadiRadicados model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return mixed
     */
    public function actionCreate($isMassive = false, $requestData = null, $fileUploadTemplateMassive = null)
    {

        if ($isMassive) {
            $idsParaLoadFormat = [];
            $requestData = $requestData;
        } else {
            $requestData = Yii::$app->request->post();
        }


        if ($isMassive || HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            if (!empty($requestData)) {

                ini_set('memory_limit', '3073741824');
                ini_set('max_execution_time', 90000);

                # Declaración de variables
                $request = $requestData['data'];
                $errores = [];
                $emailUsuario = [];
                $radicados = [];        // Guarda el modelo completo del radicado, esto es por cada remitente seleccionado
                $numerosRadicados = ''; // Guarda los numeros de radicados concatenados para el mensaje final del frontend
                $dataRadicados = '';    //Data para el log
                $isRadicado = false;
                $statusFileUpload = false;
                $fileUpload = null;
                $isRadicacionMail = false;
                $requestEmail = $requestData['dataEmail'];
                $observacionAdicional = '';  //Observacion adicional del log radicados
                $infoMailProcess = '';

                //Cambia el valor true - false de autorización a 0 - 10
                if(isset($request['autorizacionRadiRadicados'])){
                    if($request['autorizacionRadiRadicados']){
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['correo'];
                    }else {
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['fisico'];
                    }
                }else {
                    $request['autorizacionRadiRadicados'] = null;
                }

                # Transacción de crear radicado
                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);

                # Se aplica el calculo de la fecha de vencimiento
                $calcularfechaVencimiento = self::calcularfechaVencimiento($request['idTrdTipoDocumental'], $request['diasRestantes']);
                $request['fechaVencimientoRadiRadicados'] = date("Y-m-d H:i:s", strtotime($calcularfechaVencimiento['fechaFormatoDB']));

                # Se consulta el id del user para obtener su nombre
                $dependencias = $request['idTrdDepeUserTramitador'];
                $funcionarios = $request['user_idTramitador'];

                $request['idTrdDepeUserTramitador'] = '';
                $request['user_idTramitador'] = '';
                foreach($funcionarios as $func){
                    $emailUsuario = array_merge($emailUsuario, User::find()->where(['id' => $func])->all());
                }
                $modelUserDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);

                # Se consulta la información de la configuración realizada para el cliente al que se le esta implementando ORFEO NG
                $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia]);

                #Consulta el usuario y tipoDocumento para los clientes que no tienen usuario en la aplicación
                $idUserCiudadano = Yii::$app->params['clientesciudadanosdetalles']['idUser'];
                $idTipoIdentificacionCiudadano = Yii::$app->params['clientesciudadanosdetalles']['idTipoIdentificacion'];

                /** Comprueba si el remitente es nuevo */
                if(!empty($request['remitentes'][0]) && $request['remitentes'][0]['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']
                        && empty($request['remitentes'][0]['idCliente'])){
                    $request['field-validate'] = false;
                }

                /** Comprueba si el radicado esta repetido */
                if(isset($request['field-validate']) && $request['field-validate'] === true){

                    # llama función que actualiza los remitenes
                    $reply = self::updateRemitentes($request);
                    if(isset($reply['validUpdate']) && $reply['validUpdate'] == false){

                        //$transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $reply['model'],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }


                    if($request['field-validate'] === true) {
                        $modelRadicados = RadiRadicados::find()->select(['radiRemitentes.idRadiRadicado']);

                        if(isset($request['remitentes'])){

                            $remitente = $request['remitentes'][0];
                            $modelRadicados =  HelperQueryDb::getQuery('innerJoin', $modelRadicados, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
                            $modelRadicados->andWhere(['radiRemitentes.idTipoPersona' => $remitente['idTipoPersona']]);

                            if($remitente['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']){
                                $modelRadicados->andWhere(['radiRemitentes.idRadiPersona' => $remitente['idCliente']['cliente']]);
                            } else {
                                $modelRadicados->andWhere(['radiRemitentes.idRadiPersona' => $remitente['idCliente']['user']]);
                            }

                        }

                        if(isset($request['idCgTipoRadicado'])){
                            $modelRadicados->andWhere(['radiRadicados.idCgTipoRadicado' => $request['idCgTipoRadicado']]);
                        }

                        if(isset($request['idTrdTipoDocumental'])){
                            $modelRadicados->andWhere(['radiRadicados.idTrdTipoDocumental' => $request['idTrdTipoDocumental']]);
                        }

                        $fechaCreacion = date("Y-m-d");
                        $fechaCreacionInicial = $fechaCreacion .Yii::$app->params['timeStart'];
                        $fechaCreacionFinal = $fechaCreacion .Yii::$app->params['timeEnd'];
                        $modelRadicados->andWhere(['between', 'creacionRadiRadicado',  $fechaCreacionInicial,  $fechaCreacionFinal]);                       
                        $modelRadicado = $modelRadicados->all();    
                        
                        if(!empty($modelRadicado)){

                            if ($request['idCgTipoRadicado']== Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                                $msg = Yii::t('app', 'posibleDuplicateFiling');
                            } else {
                                $msg = Yii::t('app', 'posibleDuplicateFilingTmp');
                            }

                            /** Crear un nuevo acuse de recibo*/
                            foreach($funcionarios as $func){
                                foreach($modelRadicado as  $rad){
                                    $radiAcuseRecibo = new RadiAcuseRecibo();
                                    $radiAcuseRecibo->idRadiRadicado = $rad->idRadiRadicado;
                                    $radiAcuseRecibo->idUserEnvio = Yii::$app->user->identity->id;
                                    $radiAcuseRecibo->fechaEnvioRadiAcuseRecibo = date('Y-m-d H:i:s');
                                    $radiAcuseRecibo->idUserAbrio = $func;
                                    $radiAcuseRecibo->save();
                                }
                                
                            }

                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => $msg,
                                'data' => 'duplicate',
                                'status' => 200,
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                    }
                }

                /**
                 * Si se activa el boton de unico radicado, genera 1 radicado con muchos remitentes,
                 * sino realiza el proceso estandar del radicado
                 **/
                if($request['unicoRadiCgTipoRadicado'] === true){

                    //Inicio de la transacción
                    $transaction = Yii::$app->db->beginTransaction();

                    # Fecha documento
                    $request['fechaDocumentoRadiRadicado'] = explode('T', $request['fechaDocumentoRadiRadicado'])[0];

                    //Normaliza estructura de remitentes (cliente / user)
                    if (isset($request['remitentes']) && is_array($request['remitentes'])) {
                        foreach ($request['remitentes'] as &$remitente) {
                            if (isset($remitente['idCliente'])) {
                                if (isset($remitente['idCliente']['cliente'])) {
                                    $remitente['idRadiPersona'] = $remitente['idCliente']['cliente'];
                                } elseif (isset($remitente['idCliente']['user'])) {
                                    $remitente['idRadiPersona'] = $remitente['idCliente']['user'];
                                }
                            }
                        }
                        unset($remitente);
                    }

                    # Funcion que genera y crea un radicado con toda la información seleccionada
                    $dataOneFile = self::oneFile($request, $modelCgNumeroRadicado, $modelDependencia, $requestEmail, $statusFileUpload, $fileUpload);

                    # Se reasigna el modelo del radicado a la variable $model.
                    $model = $dataOneFile['model'];

                    // Si no se genera ningún error en el proceso de radicación se procede a hacer commit del
                    // número de radicación e inserción de cada uno de los radicados creados por el cliente
                    if (count($dataOneFile['errores']) == 0) {
                        $result = HelperRadicacion::createResponsables($model, $funcionarios, $dependencias);
                        if (!$result['status']) {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $result['errors'],
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }

                        # Se realiza las respectivas consultas para mostrarlo en el LOG
                        $usuarioslog = '';
                        $dependenciaslog = '';
                        $infoRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                        $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $model->idRadiRadicado]);
                        $usuarioresponsables = RadiResponsables::find()->where(['idRadiRadicado' => $infoRadicados->idRadiRadicado])->all();
                        $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $infoRadicados->user_idCreador]);
                        foreach ($usuarioresponsables as $usuarioresponsable) {
                            $usuarioslog .= ' - '.$usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                            $dependenciaslog .= ' - '. $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
                        }

                        $nombreRemitente = [];
                        foreach($remitentes as $dataRemitente){

                            if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                                # Se obtiene la información del cliente
                                $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                                $nombreRemitente[] = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';

                            } else {

                                # Se obtiene la información del usuario o funcionario
                                $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);

                                $nombreRemitente[] = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';
                            }
                        }

                        # Nombres de los remitentes
                        $nombresRemitentes = implode(", ", $nombreRemitente);

                        # Prioridad del radicado
                        if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

                        # Data del radicado para el log
                        $dataRadicados = self::dataLog($model, $prioridad, $nombresRemitentes, $infoRadicados);

                        # Informacion de los radicados asociados
                        if(isset($dataOneFile['idAsociado'])){

                            if(count($dataOneFile['idAsociado']) > 0 && count($dataOneFile['numeroAsociado']) > 0){
                                $dataRadicados .= ' Ids radicados asociados: '.implode(', ', $dataOneFile['idAsociado']);
                                $dataRadicados .= ', Radicados asociados: '.implode(', ', $dataOneFile['numeroAsociado']);

                                # Observación de los asociados para el log de radicados
                                $observacionAdicional .= ', Radicado(s) asociado(s): '. implode(", ",$dataOneFile['numeroAsociado']).', ';
                            }
                        }

                        # Información de correos procesados
                        if ($dataOneFile['isRadicacionMail'] == true) {
                            $dataRadicados .= ', ' . $dataOneFile['infoMailProcess'];
                        }

                        $transaction->commit();

                        $numerosRadicados .=  HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado) . ', ';

                        # Observacion para el log
                        $observation = ($dataOneFile['isRadicacionMail'] == true) ? Yii::$app->params['eventosLogText']['NewRadiMail'] : Yii::$app->params['eventosLogText']['crear'] . ', en la tabla radicados';

                        /***    Log de Auditoria  ***/
                        HelperLog::logAdd(
                            true,
                            Yii::$app->user->identity->id, //Id user
                            Yii::$app->user->identity->username, //username
                            Yii::$app->controller->route, //Modulo
                            $observation, //texto para almacenar en el evento
                            '',
                            $dataRadicados, //Data
                            array() //No validar estos campos
                        );
                        /***    Fin log Auditoria   ***/                       # Observación para el radiLog
                        if ($dataOneFile['model']->isRadicado == true || $dataOneFile['model']->isRadicado == 1) {
                            $isRadicado = true;
                            $observationFiling = ($dataOneFile['isRadicacionMail'] == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMail'] : Yii::$app->params['eventosLogTextRadicado']['New'].$observacionAdicional;
                            $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFile'];
                        } else {
                            $isRadicado = false;
                            $observationFiling = ($dataOneFile['isRadicacionMail'] == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMailTmp'] : Yii::$app->params['eventosLogTextRadicado']['NewTmp'].$observacionAdicional;
                            $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFileTmp'];
                        }

                        $observationFiling .= ' con los siguientes datos: Usuarios tramitadores: '. $usuarioslog;
                        $observationFiling .= ', Dependencia/s tramitadora/s: '.$dependenciaslog;
                        $observationFiling .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;

                        if( $model->clasificacionRadiRadicado != Yii::$app->params['clasificacionRadicadoText']['Sin clasificación']){
                            $observationFiling .= ', Se marco el radicado como ' . Yii::$app->params['clasificacionRadicadoNumber'][$model->clasificacionRadiRadicado];
                        }
                        /***    Log de Radicados  ***/
                        $workflowResponse = HelperLog::logAddFiling(
                            Yii::$app->user->identity->id, //Id user
                            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                            $model->idRadiRadicado, //Id radicado
                            $idTransacion->idCgTransaccionRadicado,
                            $observationFiling, //observación
                            $model,
                            array() //No validar estos campos
                        );

                        if($workflowResponse !== true){
                            return [
                                'status' => false,
                                'data' => [],
                                'errors' => ['error' => [$workflowResponse]],
                            ];
                        }

                        /***  Notificacion  ***/
                        foreach ($usuarioresponsables as $usuarioresponsable) {
                            HelperNotification::addNotification(
                                Yii::$app->user->identity->id, //Id user creador
                                $usuarioresponsable->idUsersRadiResponsables, // Id user notificado
                                $msgCreateOrReassingFile . HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado), //Notificacion
                                Yii::$app->params['routesFront']['viewRadicado'], // url
                                $model->idRadiRadicado // id radicado
                            );
                        }
                        /***  Fin Notificacion  ***/

                    } else {
                        $transaction->rollBack();
                    }

                    $transacciones = [];

                    /**
                     * Al generar un radicado con multiples remitentes, se debe redireccionar por el frontend al formulario de actualización.
                     * SOLO SI, EL ARREGLO DE RADICADOS GUARDADOS ES IGUAL 1, SE RECORRE EL ID PARA DEVOLVERLO AL INDEX-ONE (frontend)
                    **/
                    if (isset($model)) {

                        $idRadiRadicado = str_replace(array('/', '+'), array('_', '-'), base64_encode($model->idRadiRadicado));
                        $data = $model;
                        $formaRadicacion = Yii::$app->params['formFilingNumber']['Estandar'];

                        /* Transacciones que se pueden realizar al radicado */
                        # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
                        $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);

                        # Se valida si el usuario logueado es de tipo JEFE
                        $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

                        /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
                        $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $data, 'update');

                        // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
                        //$transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
                        $radicadoTransacciones = $this::radicadoTransacciones($data['idCgTipoRadicado'], false, $ignoreTransacions, 'update');

                        foreach ($radicadoTransacciones as $value) {
                            $transacciones[] = $value;
                        }
                        /* Transacciones que se pueden realizar al radicado */
                    }


                }
                // PROCESO DE RADICACIÓN ESTÁNDAR
                else {

                    if (is_array($request['remitentes']) && $request['remitentes'] != '') {

                        foreach ($request['remitentes'] as $key => $remitente) {

                            //Inicio de la transacción
                            $transaction = Yii::$app->db->beginTransaction();

                            # Fecha documento
                            $request['fechaDocumentoRadiRadicado'] = explode('T', $request['fechaDocumentoRadiRadicado'])[0];

                            $model = new RadiRadicados;
                            $model->esMasivoRadiRadicado = $isMassive ? 10 : 0;

                            if ($request['asuntoRadiRadicado']) {
                                $patron = '/[\x{1F600}-\x{1F64F}]|[\x{1F300}-\x{1F5FF}]|[\x{1F680}-\x{1F6FF}]|[\x{2600}-\x{26FF}]|[\x{2700}-\x{27BF}]/u';

                                // Reemplazar emojis por espacios en blanco
                                $newValue = preg_replace($patron, ' ', $request['asuntoRadiRadicado']);
                                $request['asuntoRadiRadicado'] = trim($newValue);
                            }


                            if (!isset($request['numeroRadiRadicado'])) {
                                // Se envia a la función de generar número de radicado la información de los modelos que se consultan
                                $estructura = self::generateNumberFiling($request['idCgTipoRadicado'], $modelCgNumeroRadicado, $modelDependencia);
                            }
                            $model->attributes = $request;
                            $model->numeroRadiRadicado = $estructura['numeroRadiRadicado'];

                            if (isset($request['tipoPermisoRadiRadicado'])) {
                                if ($request['tipoPermisoRadiRadicado']) {
                                    $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
                                } else {
                                    $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                                }
                            } else {
                                $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                            }              

                            # Prioridad del radicado
                            if ($request['PrioridadRadiRadicados'] == true) {$prioridad = 1;} else { $prioridad = 0;}
                            $model->PrioridadRadiRadicados = $prioridad;

                            # Información del creador del radicado
                            $model->user_idCreador = Yii::$app->user->identity->id;
                            $model->idTrdDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;

                            // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                            // siempre y cuando este no exista.
                            if ($remitente['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']) {

                                $verificarCliente = ClientesController::verificarCliente($remitente['numeroDocumentoCliente'], $remitente['correoElectronicoCliente'], false);

                                if ($verificarCliente['status'] == 'false') {

                                    # Se valida que si llega "0000" se debe asignar un consecutivo al documento de identidad
                                    if ($remitente['numeroDocumentoCliente'] == '0000' && $request['isNuevoRemitente']) {

                                        # Configuración general para obtener el consecutivo a asignar
                                        $modelCgGeneral = CgGeneral::findBySql(
                                            "SELECT * FROM " . CgGeneral::tableName()
                                            . " WHERE estadoCgGeneral = :estadoActivo FOR UPDATE",
                                            [":estadoActivo" => CgEstados::getCodigoEstado('statusTodoText', 'activo')]
                                        )->one();
                                        $numeroDocConsecutivo = (int) $modelCgGeneral->iniConsClienteCgGeneral + 1;
                                        $numeroDocConsecutivo = str_pad($numeroDocConsecutivo,11,'0', STR_PAD_LEFT);
                                        $remitente['numeroDocumentoCliente'] = (string) $numeroDocConsecutivo;

                                        # Una vez asignado el numero se actualiza el valor de la tabla
                                        $modelCgGeneral->iniConsClienteCgGeneral = $remitente['numeroDocumentoCliente'];
                                        $modelCgGeneral->save();
                                    }

                                    // Al modelo del cliente se le asigna el valor de lo que llega por POST
                                    $modelcliente = new Clientes;
                                    $modelcliente->attributes = $remitente;

                                    $modelcliente->primerApellidoCliente = $remitente['primerApellidoCliente'];

                                    if ($modelcliente->save()) {
                                        $idRemitente = $modelcliente->idCliente;
                                    } else {
                                        Yii::$app->response->statusCode = 200;
                                        $response = [
                                            'message' => Yii::t('app','errorValidacion'),
                                            'data' => $modelcliente->getErrors(),
                                            'status' => Yii::$app->params['statusErrorValidacion'],
                                        ];
                                        return HelperEncryptAes::encrypt($response, true);
                                    }

                                } else {
                                    $idRemitente = $remitente['idCliente']['cliente'];
                                }
                            } else {
                                if ($isMassive) {
                                    $modelUsermasive = UserDetalles::findOne(['documento' => $remitente['numeroDocumentoCliente']]);

                                    if (!empty($modelUsermasive)) {
                                        $idRemitente = $modelUsermasive->idUser;
                                    } else {
                                        Yii::$app->response->statusCode = 200;
                                        $response = [
                                            'message' => Yii::t('app', 'errorValidacion'),
                                            'data' => ['error' => [Yii::t('app', 'errorUpdateUser')]],
                                            'status' => Yii::$app->params['statusErrorValidacion'],
                                        ];
                                        return HelperEncryptAes::encrypt($response, true);
                                    }
                                }else if (isset($remitente['idCliente']['user'])) {
                                    $idRemitente = $remitente['idCliente']['user'];
                                }
                            }

                            // Si se guarda correctamente el radicado
                            if ($model->save()) {

                                if ($isMassive) {
                                    $idsParaLoadFormat[] = array('id' => $model->idRadiRadicado);
                                }

                                if(!$isMassive){

                                     //busar el Workflowpara obtener el id
                                    $relacionWorkflowRadicado =  new WfWorkflowRadicado();
                                    $relacionWorkflowRadicado->idRadiRadicado = $model->idRadiRadicado;
                                    if ($request['estadoWfWorkflowRadicado'] == true) {
                                        $relacionWorkflowRadicado->idWfWorkflow = $request['idCgWorkflow'];
                                        $relacionWorkflowRadicado->estadoWfWorkflowRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                    } else {
                                        $relacionWorkflowRadicado->estadoWfWorkflowRadicado = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                        $relacionWorkflowRadicado->idWfWorkflow = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                    }
                                    $relacionWorkflowRadicado->save();
                                }

                                $result = HelperRadicacion::createResponsables($model, $funcionarios, $dependencias);
                                if (!$result['status']) {
                                    $transaction->rollBack();
                                    Yii::$app->response->statusCode = 200;
                                    $response = [
                                        'message' => Yii::t('app', 'errorValidacion'),
                                        'data' => $result['errors'],
                                        'status' => Yii::$app->params['statusErrorValidacion'],
                                    ];
                                    return HelperEncryptAes::encrypt($response, true);
                                }

                                # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado
                                $modelRemitentes = new RadiRemitentes();
                                $modelRemitentes->idRadiRadicado = $model->idRadiRadicado;
                                $modelRemitentes->idRadiPersona = $idRemitente;
                                $modelRemitentes->idTipoPersona = $remitente['idTipoPersona'];

                                if (!$modelRemitentes->save()) {
                                    $errores[] = $modelRemitentes->getErrors();
                                }

                                #valida si es un PQRSD
                                if($request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){

                                    # Observación para el log de radicados
                                    $autorizacion = Yii::$app->params['SiNoNumber'][$model->autorizacionRadiRadicados];

                                    $observacionAdicional .= ', Autorización de envío de correo: '. $autorizacion;

                                    if($request['isNuevoRemitente'] == 1){

                                        $roles = Roles::find()->where([Yii::$app->params['like'],'nombreRol', Yii::$app->params['RolUserPqrs']])->one();

                                        //Generar una password aleatoria
                                        $password = substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 8);

                                        # Configuración general del id dependencia pqrs
                                        $configGeneral = ConfiguracionGeneralController::generalConfiguration();

                                        # Si la configuración esta activa devuelve el campo solicitado, sino emite un error
                                        if($configGeneral['status']){
                                            $idDependenciaUserPqrs = $configGeneral['data']['idDependenciaPqrsCgGeneral'];

                                        } else {

                                            Yii::$app->response->statusCode = 200;
                                            $response = [
                                                'message' => Yii::t('app','errorValidacion'),
                                                'data' => ['error' => [$configGeneral['message']]],
                                                'status' => Yii::$app->params['statusErrorValidacion'],
                                            ];
                                            return HelperEncryptAes::encrypt($response, true);
                                        }

                                        $model_user = new User;
                                        $model_user->username = $remitente['numeroDocumentoCliente'];
                                        $model_user->email = $remitente['correoElectronicoCliente'];
                                        $model_user->idRol = $roles['idRol'];
                                        $model_user->idGdTrdDependencia = $idDependenciaUserPqrs;
                                        $model_user->idUserTipo = Yii::$app->params['tipoUsuario']['Externo'];
                                        $model_user->setPassword($password);
                                        $model_user->generateAuthKey();
                                        $model_user->accessToken = $model_user->generateAccessToken();
                                        $model_user->intentos = ngConfigs::findOne(['name' => 'ConfigPasswordFailedAttempts'])->value;
                                        $model_user->fechaVenceToken = date("Y-m-d", strtotime(date("Y-m-d") . "+ " . Yii::$app->params['TimeExpireToken'] . " days"));
                                        $model_user->ldap = false;
                                        $model_user->status = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                        $model_user->generatePasswordResetToken();

                                        $token = $model_user->password_reset_token;

                                        if($model_user->save()){

                                            $modelDetalleCiudadano = new ClientesCiudadanosDetalles();
                                            $modelDetalleCiudadano->idCliente = $idRemitente;
                                            $modelDetalleCiudadano->idUser =  $model_user->id;
                                            $modelDetalleCiudadano->idTipoIdentificacion = $idTipoIdentificacionCiudadano;
                                            $modelDetalleCiudadano->generoClienteCiudadanoDetalle = Yii::$app->params['generoClienteCiudadanoDetalle'][0]['text']['N/A'];
                                            $modelDetalleCiudadano->rangoEdadClienteCiudadanoDetalle = $request['rangoEdadClienteCiudadanoDetalle'] ?? Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['text']['No'];
                                            $modelDetalleCiudadano->vulnerabilidadClienteCiudadanoDetalle =$request['vulnerabilidadClienteCiudadanoDetalle'] ?? Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['text']['Ninguno'];
                                            $modelDetalleCiudadano->etniaClienteCiudadanoDetalle = Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['text']['No'];
                                            $modelDetalleCiudadano->actEcomicaClienteCiudadanoDetalle = Yii::$app->params['actEcomicaClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->condDiscapacidadClienteCiudadanoDetalle = Yii::$app->params['condDiscapacidadClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->estratoClienteCiudadanoDetalle = Yii::$app->params['estratoClienteCiudadanoDetalle']['text']['0'];
                                            $modelDetalleCiudadano->grupoInteresClienteCiudadanoDetalle = Yii::$app->params['grupoInteresClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->grupoSisbenClienteCiudadanoDetalle = Yii::$app->params['grupoSisbenClienteCiudadanoDetalle']['text']['No tiene'];
                                            $modelDetalleCiudadano->escolaridadClienteCiudadanoDetalle = Yii::$app->params['escolaridadClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->estadoClienteCiudadanoDetalle = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                            $modelDetalleCiudadano->creacionClienteCiudadanoDetalle = date('Y-m-d H:i:s');

                                            if ($remitente['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['personaJuridica']) {
                                                $modelDetalleCiudadano->generoClienteCiudadanoDetalle =  Yii::$app->params['generoClienteCiudadanoDetalle'][0]['text']['N/A'];
                                                $modelDetalleCiudadano->rangoEdadClienteCiudadanoDetalle = Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['text']['No'];
                                                $modelDetalleCiudadano->vulnerabilidadClienteCiudadanoDetalle = Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['text']['Ninguno'];
                                                $modelDetalleCiudadano->etniaClienteCiudadanoDetalle =  Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['text']['No'];
                                                $modelDetalleCiudadano->actEcomicaClienteCiudadanoDetalle = Yii::$app->params['actEcomicaClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->condDiscapacidadClienteCiudadanoDetalle = Yii::$app->params['condDiscapacidadClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->estratoClienteCiudadanoDetalle = Yii::$app->params['estratoClienteCiudadanoDetalle']['text']['0'];
                                                $modelDetalleCiudadano->grupoInteresClienteCiudadanoDetalle = Yii::$app->params['grupoInteresClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->grupoSisbenClienteCiudadanoDetalle = Yii::$app->params['grupoSisbenClienteCiudadanoDetalle']['text']['No tiene'];
                                                $modelDetalleCiudadano->escolaridadClienteCiudadanoDetalle = Yii::$app->params['escolaridadClienteCiudadanoDetalle']['text']['No'];
                                            }

                                            if($modelDetalleCiudadano->save()){

                                                $mail = $remitente['correoElectronicoCliente'];
                                                $mailSubject = Yii::t('app', 'sendCitizenUserSubject');
                                                $textHead = Yii::t('app', 'sendCitizenUserHead');
                                                $textBody = Yii::t('app', 'sendCitizenUserBody', [
                                                    'documentoIdentidad' => $remitente['numeroDocumentoCliente']
                                                ]);
                                                $bodyMail = 'radicacion-html';
                                                $buttonLink = Yii::$app->params['urlBaseApiPublic'] . '/site/reset-password?token=' . $token . '&type=confirm';
                                                $nameButton = Yii::t('app', 'sendCitizenButtonLink');

                                                HelperCorreoAsync::sendEmail($mail, $textHead, $textBody, $bodyMail, [], $buttonLink, $mailSubject, $nameButton);
                                            } else {
                                                $errores[] = $modelDetalleCiudadano->getErrors();
                                            }

                                        }else{
                                            $errores[] = $model_user->getErrors();
                                        }

                                    }else{


                                        //Envio de notificación al cliente

                                        $headMailText  = Yii::t('app', 'headMailRegisterPqrs', [
                                            'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado)
                                        ]);

                                        $textBody  = Yii::t('app', 'textBodyRegisterPqrs', [
                                            'numRadicado'  => HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado),
                                            'asunto'       => $model->asuntoRadiRadicado
                                        ]);

                                        $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($model->idRadiRadicado));
                                        $bodyMail = 'radicacion-html';
                                        $subject = 'subjectRegisterPqrs';

                                        $file = [];

                                        $link =  Yii::$app->params['urlBaseApiPublic'] . 'site/login';
                                        $nameButtonLink = Yii::t('app', 'sendCitizenEnter');


                                        foreach ($emailUsuario as $emailUs) {
                                            // Envio de correo al destinatario.
                                            HelperCorreoAsync::radicacion($emailUs->email, $headMailText, $textBody, $bodyMail, $dataBase64Params);
                                        }
                                    }
                                }

                                # Generacion de pdf en caso de ser una radicacion email
                                
                                if (isset($requestEmail['mailBox']) && isset($requestEmail['dataEmail']) && isset($requestEmail['dataUserEmail'])) {
                                    $isRadicacionMail = true;
                                    // Valida si genera pdf estandar o plantilla para combinación y firma cuando es una pqrs
                                    $flgCustomeDocumentConfig = ngConfigs::findOne(['name' => 'flgCustomDocument']);

                                    $flgCustomeDocument = false;
                                    if (!empty($flgCustomeDocumentConfig)){
                                        if ($flgCustomeDocumentConfig->value === 'true'){
                                            $flgCustomeDocument = true;
                                        } 
                                    }
                                    
                                    if ($flgCustomeDocument && $request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){

                                        $pathPqrsTemplate = str_replace('\\', '/', Yii::getAlias('@frontend/web/plantillas/'));
                                        $templateName = 'plantilla_anexo_principal.docx'; // Nombre plantilla personalizada 
                                        $fullPathPqrsTemplate = $pathPqrsTemplate . $templateName; // Ruta Completa
                                        
                                        // Se realiza combinacion inicial de correspondencia
                                        $generateCustomPdfEmail = HelperRadicacion::generateCustomPdfEmail($model, $requestEmail['dataEmail'], $requestEmail['dataUserEmail'], $requestEmail['mailBox'], false);
                                        
                                    }else{
                                        if(Yii::$app->params['imapOptions']['oauth']){
                                            $generatePdfEmail = HelperRadicacion::generatePdfEmailOauth($model, $requestEmail['dataEmail'], $requestEmail['dataUserEmail'], $requestEmail['mailBox']);
                                        }else{
                                            $generatePdfEmail = HelperRadicacion::generatePdfEmail($model, $requestEmail['dataEmail'], $requestEmail['dataUserEmail'], $requestEmail['mailBox']);
                                        }
    
    
                                        if ($generatePdfEmail['status'] == false) {
                                            $errores[] = $generatePdfEmail['errors'];
                                        } else {
                                            $infoMailProcess = $generatePdfEmail['infoMailProcess'];
                                        }
                                    }

                                    
                                }

                                # Se valida si el(los) id(s) del radicado son correctos, para agregarlo a la relacion con el id radicado creado.
                                if (is_array($request['RadiRadicadoHijos']) && $request['RadiRadicadoHijos'] != '' && count($request['RadiRadicadoHijos']) > 0 ) {
                                    $IdRadicadoAsociados = [];
                                    foreach ($request['RadiRadicadoHijos'] as $radiAsociado) {

                                        $idRadiAsociado = $this->verificarRadicado($radiAsociado);

                                        if (isset($idRadiAsociado)) {
                                            $modelRadiAsociado = new RadiRadicadosAsociados();
                                            $modelRadiAsociado->idRadiAsociado = $idRadiAsociado;
                                            $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;
                                            $modelRadiAsociado->save();
                                            // Para la busqueda de los número de radicados en una sola consulta
                                            $IdRadicadoAsociados[] = $modelRadiAsociado->idRadiAsociado;
                                        }
                                    }

                                    /** Información para extraer o relacionar los numeros de radicados asociados al radicado principal **/
                                    $findOneAsociado = RadiRadicados::find()->where(['IN', 'idRadiRadicado', $IdRadicadoAsociados])->all();

                                    $idAsociadosAlRadicado = [];
                                    $numerosAsociadosAlRadicado = [];

                                    foreach ($findOneAsociado as $datoAsociados) {
                                        $idAsociadosAlRadicado[] = $datoAsociados->idRadiRadicado;
                                        $numerosAsociadosAlRadicado[] =  HelperConsecutivo::numeroRadicadoXTipoRadicado($datoAsociados->numeroRadiRadicado, $datoAsociados->idCgTipoRadicado, $datoAsociados->isRadicado);
                                    }
                                }

                                // Guarda la actualización del consecutivo del numero de radicado
                                $estructura['modelCgTiposRadicados']->save();

                                /**
                                 * Guardar y asociar el anexo subido
                                 */
                                if ($statusFileUpload == true) {
                                    $saveAnexUpload = self::saveAnexUpload($model, $fileUpload);
                                    if ($saveAnexUpload['status'] == false) {
                                        $transaction->rollBack();
                                        Yii::$app->response->statusCode = 200;
                                        $response = [
                                            'message' => Yii::t('app', 'errorValidacion'),
                                            'data' => $saveAnexUpload['errors'],
                                            'status' => Yii::$app->params['statusErrorValidacion'],
                                        ];
                                        return HelperEncryptAes::encrypt($response, true);
                                    }
                                }

                                $modelRadiRadicadosDetalle = new RadiRadicadosDetalle;
                                $modelRadiRadicadosDetalle->idRadiRadicado = $model->idRadiRadicado;
                                // $modelRadiRadicadosDetalle->tipoRadiRadicado = $model->idCgTipoRadicado;
                                if (!$modelRadiRadicadosDetalle->save()) {
                                    $errores[] = $modelRadiRadicadosDetalle->getErrors();
                                }

                            } else {
                                $errores[] = $model->getErrors();
                            }

                            // Si no se genera ningún error en el proceso de radicación se procede a hacer commit del
                            // generación en el número de radicación e inserción de cada uno de los radicados creados por el cliente
                            if (count($errores) == 0) {
                                $usuarioslog = ''; $dependenciaslog = '';
                                $infoRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                $remitentes = RadiRemitentes::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                $usuarioresponsables = RadiResponsables::find()->where(['idRadiRadicado'=> $infoRadicados->idRadiRadicado])->all();
                                $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $infoRadicados->user_idCreador]);
                                foreach ($usuarioresponsables as $usuarioresponsable) {
                                    $usuarioslog .= ' - '.$usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                                    $dependenciaslog .= ' - '. $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
                                }

                                if($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                                    # Se obtiene la información del cliente
                                    $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);
                                    $nombreRemitente = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$remitentes->idTipoPersona].')';

                                } else {

                                    # Se obtiene la información del usuario o funcionario
                                    $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
                                    $nombreRemitente = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$remitentes->idTipoPersona].')';
                                }

                                # Prioridad del radicado
                                if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

                                $dataRadicados = 'Id radicado: '.$model->idRadiRadicado;
                                if ($model->isRadicado == true || $model->isRadicado == 1) {
                                    $dataRadicados .= ', Número radicado: '.HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado);
                                    $dataRadicados .= ', ¿Está radicado?: Si';
                                } else {
                                    $dataRadicados .= ', Número consecutivo: '.HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado);
                                    $dataRadicados .= ', ¿Está radicado?: No';
                                }
                                $dataRadicados .= ', Asunto radicado: '.$model->asuntoRadiRadicado;
                                $dataRadicados .= ', Tipo radicado: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
                                $dataRadicados .= ', Tipo documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
                                $dataRadicados .= ', Prioridad: '.$prioridad;
                                $dataRadicados .= ', Remitente/Destinatario: '.$nombreRemitente;
                                $dataRadicados .= ', Radicado origen: '.$model->radicadoOrigen;
                                $dataRadicados .= ', Usuarios tramitadores: '. $usuarioslog;
                                $dataRadicados .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;
                                $dataRadicados .= ', Conteo de correos del radicado: '.$infoRadicados->cantidadCorreosRadicado;
                                $dataRadicados .= ', Fecha creación: '.$infoRadicados->creacionRadiRadicado;
                                $dataRadicados .= ', Estado: '.Yii::$app->params['statusTodoNumber'][$infoRadicados->estadoRadiRadicado];
                                $dataRadicados .= ', Fecha documento: '.$model->fechaDocumentoRadiRadicado;
                                $dataRadicados .= ', Descripción del anexo: '.$model->descripcionAnexoRadiRadicado;
                                $dataRadicados .= ', Observación: '.$model->observacionRadiRadicado;
                                $dataRadicados .= ', Clasificacion radicado: ' . $model->clasificacionRadiRadicado;

                                if(isset($idAsociadosAlRadicado)){
                                    if(count($idAsociadosAlRadicado) > 0 && count($numerosAsociadosAlRadicado) > 0){
                                        $dataRadicados .= ', Ids radicados asociados: '.implode(', ', $idAsociadosAlRadicado);
                                        $dataRadicados .= ', Radicados asociados: '.implode(', ', $numerosAsociadosAlRadicado);

                                        # Observación de los asociados para el log de radicados
                                        $observacionAdicional .= ', Radicado(s) asociado(s): '. implode(", ",$numerosAsociadosAlRadicado).', ';
                                    }
                                }

                                # Información de correos procesados
                                if ($isRadicacionMail == true) {
                                    $dataRadicados .= ', ' . $infoMailProcess;
                                }

                                $transaction->commit();

                                $radicados[] = $model;
                                $numerosRadicados .= HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado) . ', ';

                                $observation = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogText']['NewRadiMail'] : Yii::$app->params['eventosLogText']['crear'] . ', en la tabla radicados';

                                /***    Log de Auditoria  ***/
                                HelperLog::logAdd(
                                    true,
                                    Yii::$app->user->identity->id, //Id user
                                    Yii::$app->user->identity->username, //username
                                    Yii::$app->controller->route, //Modulo
                                    $observation, //texto para almacenar en el evento
                                    '',
                                    $dataRadicados, //Data
                                    array() //No validar estos campos
                                );
                                /***    Fin log Auditoria   ***/

                                # Observación para el radiLog
                                if ($model->isRadicado == true || $model->isRadicado == 1) {
                                    $isRadicado = true;
                                    $observationFiling = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMail'] : Yii::$app->params['eventosLogTextRadicado']['New'].$observacionAdicional;
                                    $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFile'];
                                } else {
                                    $isRadicado = false;
                                    $observationFiling = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMailTmp'] : Yii::$app->params['eventosLogTextRadicado']['NewTmp'].$observacionAdicional;
                                    $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFileTmp'];
                                }
                                $observationFiling .= ' con los siguientes datos: Usuarios tramitadores: '.$usuarioslog;
                                $observationFiling .= ', Dependencia/s tramitadora/s: '.$dependenciaslog;
                                $observationFiling .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;

                                $wfWorkflowRadicado = WfWorkflowRadicado::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                if($wfWorkflowRadicado){

                                    /***    Log de Radicados  ***/
                                    $worklowResponse = HelperLog::logAddFiling(
                                        Yii::$app->user->identity->id, //Id user
                                        Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                                        $model->idRadiRadicado, //Id radicado
                                        $idTransacion->idCgTransaccionRadicado,
                                        $observationFiling, //observación
                                        $model,
                                        array() //No validar estos campos
                                    );

                                    if(is_array($worklowResponse) && isset($worklowResponse['status']) && $worklowResponse['status'] !== true){
                                        return [
                                            'status' => false,
                                            'data' => [],
                                            'errors' => ['error' => [$worklowResponse['message']]],
                                        ];
                                    }
                                }
                                else{
                                    /***    Log de Radicados  ***/
                                    HelperLog::logAddFiling(
                                        Yii::$app->user->identity->id, //Id user
                                        Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                                        $model->idRadiRadicado, //Id radicado
                                        $idTransacion->idCgTransaccionRadicado,
                                        $observationFiling, //observación
                                        $model,
                                        array() //No validar estos campos
                                    );
                                }

                                foreach ($usuarioresponsables as $usuarioresponsable) {
                                    /***  Notificacion  ***/
                                    HelperNotification::addNotification(
                                        Yii::$app->user->identity->id, //Id user creador
                                        $usuarioresponsable->idUsersRadiResponsables, // Id user notificado
                                        $msgCreateOrReassingFile . HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado), //Notificacion
                                        Yii::$app->params['routesFront']['viewRadicado'], // url
                                        $model->idRadiRadicado // id radicado
                                    );
                                    /***  Fin Notificacion  ***/
                                }
                            } else {
                                $transaction->rollBack();
                            }
                        }

                    }

                    $transacciones = [];

                    /**
                     * Si se identifica que solo se genero un radicado, se clasifica como radicación estandar, porque solo se
                     * selecciono un remitente lo que quiere decir que se debe direccinar por el frontend al formulario de actualización.
                     * SOLO SI, EL ARREGLO DE RADICADOS GUARDADOS ES IGUAL 1, SE RECORRE EL ID PARA DEVOLVERLO AL INDEX-ONE (frontend)
                     */
                    if (count($radicados) == 1) {

                        /** Se hace el foreach por si el tipo de radicado es entrada, ya que solo en ese caso se debe notificar
                         * por correo electrónico al usuario tramitador sobre el radicado que se le asigno
                         */

                        foreach ($radicados as $keyradi => $infoRadicado) {

                            /**
                             * Si el radicado que se esta creando es de entrada se envia notificación al usuario responsable
                             * si el radicado es diferente quiere decir que el usuario logueado es el responsable y no se debe
                             * enviar la notificación de correo electrónico.
                             */
                            if ($request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiEntrada']) {

                                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRadicado->idRadiRadicado));

                                // Envia la notificación de correo electronico al usuario de tramitar
                                $headMailText = Yii::t('app', 'headMailTextRadicado', [
                                    'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($infoRadicado->numeroRadiRadicado, $infoRadicado->idCgTipoRadicado, $infoRadicado->isRadicado),
                                ]);

                                $textBody = Yii::t('app', 'textBodyAsignacionRadicado', [
                                    'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($infoRadicado->numeroRadiRadicado, $infoRadicado->idCgTipoRadicado, $infoRadicado->isRadicado),
                                    'asunto' => $infoRadicado->asuntoRadiRadicado,
                                    'user' => $modelUserDetalles->nombreUserDetalles . ' ' . $modelUserDetalles->apellidoUserDetalles,
                                    'nameDependencia' => $modelDependencia->nombreGdTrdDependencia,
                                    'dias' => $calcularfechaVencimiento['diasRestantes'],
                                ]);

                                $bodyMail = 'radicacion-html';

                                foreach ($emailUsuario as $emailUs) {
                                    HelperCorreoAsync::radicacion($emailUs->email, $headMailText, $textBody, $bodyMail, $dataBase64Params);
                                }
                            }

                            $idRadiRadicado = str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRadicado['idRadiRadicado']));

                            $data = $infoRadicado;

                            $formaRadicacion = Yii::$app->params['formFilingNumber']['Estandar'];


                        }

                        /* Transacciones que se pueden realizar al radicado */
                        # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
                        $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);

                        # Se valida si el usuario logueado es de tipo JEFE
                        $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

                        /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
                        $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $data, 'update');

                        // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
                        //$transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
                        $radicadoTransacciones = $this::radicadoTransacciones($data['idCgTipoRadicado'], false, $ignoreTransacions, 'update');

                        foreach ($radicadoTransacciones as $value) {
                            $transacciones[] = $value;

                        }
                        /* Transacciones que se pueden realizar al radicado */

                    }
                    /**
                    * Si llega más de una posición en el modelo de los radicados guardados, quiere decir que es radicación masiva
                    * porque llegó más de un remitente, lo que quiere decir que se debe direccinar por el frontend al Index
                    * SI, EL ARREGLO DE RADICADOS GUARDADOS ES MAYOR A 1, SE DEVUELVE AL INDEX (frontend)
                    */
                    elseif(count($radicados) > 1) {
                        $idRadiRadicado = '';
                        $data = [];
                        $formaRadicacion = Yii::$app->params['formFilingNumber']['Masiva'];;
                    }
                }

                # Envio de data y errores
                if(count($errores) == 0){

                    if ($isRadicado == true) {
                        $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'NoRadi') . $numerosRadicados;
                    } else {
                        $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'NoRadiTmp') . $numerosRadicados;
                    }

                    if ($isMassive) {
                        $requestTransaccionesPlantilla = [
                            'ButtonSelectedData' => $idsParaLoadFormat,
                            'dataForm' => [
                                'observacion' => '',
                                'idTipoDocumental' => '',
                                'nameFile' => $requestData['dataForm']['nameFile'],
                                'fileUpload' => [],
                                'listTipoDocumentalFilter' => ''
                            ]
                        ];

                        $responseLoadFormat = TransaccionesController::execLoadFormat($requestTransaccionesPlantilla, true, $fileUploadTemplateMassive, $requestData['dataForm']['nameFile']);

                        $requestCorrespondenceMatch['ButtonSelectedData'] = $responseLoadFormat['dataResponse'];
                        $requestCorrespondenceMatch['isNewFiling'] = false;
                        TransaccionesController::execCorrespondenceMatch($requestCorrespondenceMatch, true);
                    }

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => $message,
                        'idRadiRadicado' => $idRadiRadicado,
                        'data' => $data,
                        'dataTransacciones' => $transacciones,
                        'formaRadicacion' => $formaRadicacion,
                        'status' => 200,
                    ];
                    return HelperEncryptAes::encrypt($response, true);

                } else {

                    // $new_error Variable que contien el array de los errores
                    $new_error = [];
                    // Se recorren los $errores para que los muestre correctamente en el formulario ya que estan enviando arrays dentro de arrays
                    foreach ($errores as $key => $arr) {
                        // Verifica si es un array
                        if( is_array($arr) ){
                            // Recorre el array
                            foreach ($arr as $key => $value) {
                                // Asigna el valor dentro de un array pero en uno solo
                                $new_error[] = $value;
                            }
                        }else{
                            $new_error[] = $arr;
                        }
                    }

                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $new_error,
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

    /**
     * Updates an existing RadiRadicados model.
     * @param integer $idRadiRadicado
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate()
    {
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {

            $request = Yii::$app->request->post();
            $jsonSend = Yii::$app->request->getBodyParam('jsonSend');
            if (!empty($request)) {

                if (!empty($jsonSend)) {

                    //*** Inicio desencriptación POST, PUT ***//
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
                    //*** Fin desencriptación POST, PUT ***//
                }
                $id = $request['id'];

                $model = $this->findModel($id);

                // Igual de simple que el chequeo de documentoFirmado
                $autorizacionNueva = isset($request['autorizacionRadiRadicados'])
                    ? ($request['autorizacionRadiRadicados']
                        ? Yii::$app->params['autorizacionRadiRadicado']['text']['correo']
                        : Yii::$app->params['autorizacionRadiRadicado']['text']['fisico'])
                    : null;

                $soloCambioAutorizacion = $autorizacionNueva !== null && $autorizacionNueva != $model->autorizacionRadiRadicados;

                $documentoFirmado = RadiDocumentosPrincipales::find()
                    ->where([
                        'idRadiRadicado' => $id,
                        'estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado'),
                    ])
                    ->exists();

                if ($documentoFirmado) {

                    if ($soloCambioAutorizacion) {

                        $transaction = Yii::$app->db->beginTransaction();
                        $autorizacionOld = $model->autorizacionRadiRadicados;
                        $model->autorizacionRadiRadicados = $autorizacionNueva;

                        if ($model->save(true, ['autorizacionRadiRadicados'])) {

                            HelperLog::logAdd(
                                true,
                                Yii::$app->user->identity->id,
                                Yii::$app->user->identity->username,
                                Yii::$app->controller->route,
                                'Actualiza autorización de notificación por correo del radicado ' . $model->numeroRadiRadicado,
                                'Autorización anterior: ' . $autorizacionOld,
                                'Autorización nueva: ' . $autorizacionNueva,
                                array()
                            );

                            $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'edit']);
                            HelperWorkflow::FilingDataLog(
                                Yii::$app->user->identity->id,
                                Yii::$app->user->identity->idGdTrdDependencia,
                                $model->idRadiRadicado,
                                $modelTransaction->idCgTransaccionRadicado,
                                'Actualiza autorización de notificación por correo',
                                $model,
                                []
                            );

                            $transaction->commit();

                            /* Se calcula el usuario responsable para saber si tiene permiso de ver el botón Guardar */
                            $usuarioInfoTramitador = RadiResponsables::findOne([
                                'idRadiRadicado' => $model->idRadiRadicado,
                                'idUsersRadiResponsables' => Yii::$app->user->identity->id,
                            ]);

                            /* Transacciones que se pueden realizar por el tipo de radicado */
                            $transacciones = [];
                            if (!empty($usuarioInfoTramitador)) {
                                $transacciones[] = [
                                    'icon' => 'save',
                                    'title' => 'Guardar',
                                    'action' => 'save',
                                    'data' => ''
                                ];
                            }

                            # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
                            $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);
                            # Se valida si el usuario logueado es de tipo JEFE
                            $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

                            /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
                            $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $model);

                            $radicadoTransacciones = self::radicadoTransacciones($model->idCgTipoRadicado, false, $ignoreTransacions, 'update');

                            foreach ($radicadoTransacciones as $value) {
                                $transacciones[] = $value;
                            }

                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'successUpdate'),
                                'data' => $model,
                                'dataTransacciones' => $transacciones,
                                'status' => 200,
                            ];
                            return HelperEncryptAes::encrypt($response, true);

                        } else {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => ['error' => $model->getErrors()],
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                    }

                    // Si el documento está firmado y no es solo cambio de autorización, se mantiene el bloqueo
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'editSignedDocument'),
                        'data' => ['error' => [ Yii::t('app', 'editSignedDocument')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                //Cambia el valor true - false de autorización a 0 - 10
                if(isset($request['autorizacionRadiRadicados'])){
                    if($request['autorizacionRadiRadicados']){
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['correo'];
                    }else {
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['fisico'];
                    }
                }else {
                    $request['autorizacionRadiRadicados'] = null;
                }

                # Transaccion de actualizar
                $modelTransaction = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'edit']);
                $idTransaction = $modelTransaction->idCgTransaccionRadicado;

                $modelCgTiposRadicados = CgTiposRadicados::findOne(['idCgTipoRadicado' => $request['idCgTipoRadicado']]);
                $calcularfechaVencimiento = self::calcularfechaVencimiento($request['idTrdTipoDocumental'],$request['diasRestantes']);
                $request['fechaVencimientoRadiRadicados'] = date("Y-m-d H:i:s",strtotime($calcularfechaVencimiento['fechaFormatoDB']));

                # Fecha documento
                if (!is_null($request['fechaDocumentoRadiRadicado'])){
                    $request['fechaDocumentoRadiRadicado'] = explode('T', $request['fechaDocumentoRadiRadicado'])[0];
                }

                $transaction = Yii::$app->db->beginTransaction();
                $model = $this->findModel($id);                

                if (isset($request['tipoPermisoRadiRadicado'])) {
                    if ($request['tipoPermisoRadiRadicado']) {
                        $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
                    } else {
                        $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                    }
                } else {
                    $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                }

                # Información del usuario logueado
                $modelUser = User::findOne(['id' => Yii::$app->user->identity->id]);

                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $model->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                $usuarioInfoTramitador = UserDetalles::findOne(['idUser'=> $userresponsable->idUsersRadiResponsables]);
                $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $model->user_idCreador]);

                # Informacion del remitente para el log old
                $senderOld = RadiRemitentes::findAll(['idRadiRadicado' => $model->idRadiRadicado]);

                $senderName = []; // Array de los nombres de remitentes
                foreach($senderOld as $dataSenderOld){

                    if($dataSenderOld->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                        # Se obtiene la información del cliente
                        $modelRemitente = Clientes::findOne(['idCliente' => $dataSenderOld->idRadiPersona]);
                        $senderName[] = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$dataSenderOld->idTipoPersona].')';

                    } else {
                        # Se obtiene la información del usuario o funcionario
                        $modelRemitente = User::findOne(['id' => $dataSenderOld->idRadiPersona]);

                        $senderName[] = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$dataSenderOld->idTipoPersona].')';
                    }
                }

                $nombresRemitentes = implode(", ",$senderName);

                # Prioridad del radicado para el log old
                if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

                //Campos antiguos
                $idTrdTipoDocumentalOld = $model->idTrdTipoDocumental;
                $fechaVencimientoRadiRadicadosOld = $model->fechaVencimientoRadiRadicados;
                $radicadoOrigenOld = $model->radicadoOrigen;
                $asuntoRadiRadicadoOld = $model->asuntoRadiRadicado;
                $descripcionAnexoRadiRadicadoOld = $model->descripcionAnexoRadiRadicado;
                $foliosRadiRadicadoOld = $model->foliosRadiRadicado;
                $idTrdDepeUserTramitadorOld = $userresponsable->idDepeRadiResponsables;
                $user_idTramitadorOld = $userresponsable->idUsersRadiResponsables;
                $PrioridadRadiRadicadosOld = $model->PrioridadRadiRadicados;
                $idCgTipoRadicadoOld = $model->idCgTipoRadicado;
                $idCgMedioRecepcionOld = $model->idCgMedioRecepcion;
                $observacionRadiRadicadoOld = $model->observacionRadiRadicado;
                $autorizacionRadiRadicadosOld = $model->autorizacionRadiRadicados;

                $numeroFacturaOld  = $model->numeroFactura;
                $numeroContratoOld = $model->numeroContrato;
                $valorFacturaOld   = $model->valorFactura;

                # Data anterior
                $dataRadicadosOld = 'Id radicado: '.$model->idRadiRadicado;
                if ((boolean) $model->isRadicado == true) {
                    $dataRadicadosOld .= ', Número radicado: '.$model->numeroRadiRadicado;
                    $dataRadicadosOld .= ', Asunto radicado: '.$model->asuntoRadiRadicado;
                } else {
                    $dataRadicadosOld .= ', Número de consecutivo temporal: '.$model->numeroRadiRadicado;
                    $dataRadicadosOld .= ', Asunto: '.$model->asuntoRadiRadicado;
                }
                $nombreSerie = 'Sin serie';
                $nombreSubserie = 'Sin subserie';

                if (!empty($model->idGdTrdSerie)) {

                    $serie = GdTrdSeries::findOne($model->idGdTrdSerie);

                    if ($serie) {
                        $nombreSerie = $serie->nombreGdTrdSerie;
                    }
                }

                if (!empty($model->idGdTrdSubserie)) {

                    $subserie = GdTrdSubseries::findOne($model->idGdTrdSubserie);

                    if ($subserie) {
                        $nombreSubserie = $subserie->nombreGdTrdSubserie;
                    }
                }
                $dataRadicadosOld .= ', Tipo radicado: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
                $dataRadicadosOld .= ', Tipo documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
                $dataRadicadosOld .= ', Serie: '.$nombreSerie;
                $dataRadicadosOld .= ', Subserie: '.$nombreSubserie;
                $dataRadicadosOld .= ', Prioridad: '.$prioridad;
                $dataRadicadosOld .= ', Remitente/Destinatario: '.$nombresRemitentes;
                $dataRadicadosOld .= ', Radicado origen: '.$model->radicadoOrigen;
                $dataRadicadosOld .= ', Usuario tramitador: '.$usuarioInfoTramitador->nombreUserDetalles.' '.$usuarioInfoTramitador->apellidoUserDetalles;
                $dataRadicadosOld .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;
                $dataRadicadosOld .= ', Conteo de correos del radicado: '.$model->cantidadCorreosRadicado;
                $dataRadicadosOld .= ', Estado: '.CgEstados::getCodigoEstado('statusTodoText', $model->estadoRadiRadicado);
                $dataRadicadosOld .= ', Fecha documento: '.$model->fechaDocumentoRadiRadicado;
                $dataRadicadosOld .= ', Descripción del anexo: '.$model->descripcionAnexoRadiRadicado;
                $dataRadicadosOld .= ', Observación: '.$model->observacionRadiRadicado;
                $dataRadicadosOld .= ', Clasificacion radicado: ' . $model->clasificacionRadiRadicado;

                //buscar el workflow para obtener el id
                $relacionWorkflowRadicado =  WfWorkflowRadicado::findOne([
                    'idRadiRadicado' => $model->idRadiRadicado
                ]);
                if(empty($relacionWorkflowRadicado)){
                    $relacionWorkflowRadicado = new WfWorkflowRadicado();
                }
                $relacionWorkflowRadicado->idRadiRadicado = $model->idRadiRadicado;
                if ($request['estadoWfWorkflowRadicado'] == true) {
                    $relacionWorkflowRadicado->idWfWorkflow = $request['idCgWorkflow'];
                    $relacionWorkflowRadicado->estadoWfWorkflowRadicado = Yii::$app->params['statusTodoText']['Activo'];
                } else {
                    $relacionWorkflowRadicado->estadoWfWorkflowRadicado = Yii::$app->params['statusTodoText']['Inactivo'];
                    $relacionWorkflowRadicado->idWfWorkflow = 0;
                }
                $relacionWorkflowRadicado->save();

                # Si el tipo de usuario es 'Administrador de Gestión Documental', el nivel de busqueda es diferente a BÁSICO
                # y los tipos de radicados son ENTRADA o PQRSD, puede actualizar la data.
                if(!empty($userresponsable) or $modelUser->idUserTipo === Yii::$app->params['tipoUsuario']['Ventanilla de Radicación']) {

                    # Función que actualiza la data del radicado.
                    $reply = self::filedEntryAndPqrsd($request, $model, $transaction, $modelCgTiposRadicados, $dataRadicadosOld, $idTransaction);
                    //return var_export($reply);
                    if(!empty($reply['validUpdate']) && $reply['validUpdate']){

                        $dataVencimiento = [];
                        if(strtotime($fechaVencimientoRadiRadicadosOld) != strtotime($request['fechaVencimientoRadiRadicados'])){
                            $dataVencimiento = Yii::t('app', 'changeExpiration', [
                                'fecha' => $request['fechaVencimientoRadiRadicados']
                            ]);
                        }

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'successUpdate'),
                            'data' => $reply['model'],
                            'dataTransacciones' => $reply['transacciones'],
                            'dataVencimiento' => $dataVencimiento,
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);

                    } else {

                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => !empty($reply['model']) ? $reply['model'] : ['error' => $reply['decrypted']['message']],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                } else { //Cuando no cumple con la condición inicial, genera error

                    $validPermission = true;
                }
                #------------------- FIN de validación de radicado ENTRADA y PQRSD ---------------------#

                # Si el tipo de radicado es DIFERENTE a ENTRADA Y PQRSD, puede actualizarlo cualquier usuario que tenga permisos.
                if( $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiEntrada']
                   && $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs'] )
                {

                    # Función que actualiza la data del radicado.
                    $reply = self::differentsfiles($request, $model, $transaction, $modelCgTiposRadicados, $dataRadicadosOld, $idTransaction);

                    if($reply['validUpdate']){

                        $dataVencimiento = [];
                        if(strtotime($fechaVencimientoRadiRadicadosOld) != strtotime($request['fechaVencimientoRadiRadicados'])){
                            $dataVencimiento = Yii::t('app', 'changeExpiration', [
                                'fecha' => $request['fechaVencimientoRadiRadicados']
                            ]);
                        }

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'successUpdate'),
                            'data' => $reply['model'],
                            'dataTransacciones' => $reply['transacciones'],
                            'dataVencimiento' => $dataVencimiento,
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);

                    } else {

                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $reply['model'],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                }


                # Si el usuario es el tramitador, el tipo de radicado es IGUAL a ENTRADA Y PQRSD y el campo idTrdTipoDocumental antiguo es igual 0
                $userLogin = Yii::$app->user->identity->id;
                if( in_array($request['user_idTramitador'], $userLogin)
                        && $idTrdTipoDocumentalOld === 0
                        && ($request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiEntrada']
                        || $request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs'])
                ){

                    //Si se han hecho más modificaciones además de del tipo documental
                    if($request['radicadoOrigen'] != $radicadoOrigenOld
                            //|| $request['numeroRadiRadicado'] != $numeroRadiRadicadoOld
                            || $request['asuntoRadiRadicado'] != $asuntoRadiRadicadoOld
                            || $request['descripcionAnexoRadiRadicado'] != $descripcionAnexoRadiRadicadoOld
                            || $request['foliosRadiRadicado'] != $foliosRadiRadicadoOld
                            //|| $request['estadoRadiRadicado'] != $estadoRadiRadicadoOld
                            || $request['idTrdDepeUserTramitador'] != $idTrdDepeUserTramitadorOld
                            || $request['user_idTramitador'] != $user_idTramitadorOld
                            || $request['PrioridadRadiRadicados'] != $PrioridadRadiRadicadosOld
                            || $request['idCgTipoRadicado'] != $idCgTipoRadicadoOld
                            || $request['idCgMedioRecepcion'] != $idCgMedioRecepcionOld
                            //|| $request['cantidadCorreosRadicado'] != $cantidadCorreosRadicadoOld
                            || $request['observacionRadiRadicado'] != $observacionRadiRadicadoOld
                            || $request['autorizacionRadiRadicados'] != $autorizacionRadiRadicadosOld
                            || $request['autorizacionRadiRadicados'] != $autorizacionRadiRadicadosOld

                            || $request['numeroFactura']  != $numeroFacturaOld
                            || $request['numeroContrato'] != $numeroContratoOld
                            || $request['valorFactura']   != $valorFacturaOld
                    ){
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => ['error' => [Yii::t('app', 'onlyUpdateDocumentType')]],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                    # Función que actualiza la data del radicado.
                    $reply = self::differentsfiles($request, $model, $transaction, $modelCgTiposRadicados, $dataRadicadosOld, $idTransaction);

                    if($reply['validUpdate']){

                        $dataVencimiento = [];
                        if(strtotime($fechaVencimientoRadiRadicadosOld) != strtotime($request['fechaVencimientoRadiRadicados'])){
                            $dataVencimiento = Yii::t('app', 'changeExpiration', [
                                'fecha' => $request['fechaVencimientoRadiRadicados']
                            ]);
                        }

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'successUpdate'),
                            'data' => $reply['model'],
                            'dataTransacciones' => $reply['transacciones'],
                            'dataVencimiento' => $dataVencimiento,
                            'status' => 200,
                        ];
                        return HelperEncryptAes::encrypt($response, true);

                    } else {

                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $reply['model'],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                }

                #---------------- FIN de validación de radicado diferentes a ENTRADA y PQRSD ---------------#


                # Validación de permisos para el usuario que desea actualizar un radicado tipo ENTRADA o PQRS
                if($validPermission){

                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'accesoDenegado')]],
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

    /**
     * Función que genera el consecutivo del radicado según la configuración del sistema
     * @param $modelCgTiposRadicados [Modelo del tipo de radicado]
     * @param $modelDependencia [Modelo de la dependencia del radicado]
     * @return [array con modelo del consecutivo del radicado]
     **/
    public static function getConsecutivoRadicado($modelCgTiposRadicados, $modelDependencia, $isRadicado)
    {
        $anioActual = date('Y');

        switch (Yii::$app->params['tipoConsecutivoRadicado']) {
            case 'tipoRad':
                $idCgTipoRadicado = $modelCgTiposRadicados->idCgTipoRadicado;
                $idCgRegional     = null;
            break;
            case 'tipoRad&regional':
                $idCgTipoRadicado = $modelCgTiposRadicados->idCgTipoRadicado;
                $idCgRegional     = $modelDependencia->cgRegional->idCgRegional;
            break;
        }

        if ($isRadicado == true) {
            $isTemporal = 0;
        } else {
            $isTemporal = 1;
            $idCgTipoRadicado = null;
            $idCgRegional = null;
        }

        $modelCgConsecutivosRadicados = CgConsecutivosRadicados::find()
            ->where([
                'isTemporal'                => $isTemporal,
                'idCgTipoRadicado'          => $idCgTipoRadicado,
                'idCgRegional'              => $idCgRegional,
                'anioCgConsecutivoRadicado' => $anioActual,
            ])->one();

        if ($modelCgConsecutivosRadicados == null) {
            $modelCgConsecutivosRadicados = new CgConsecutivosRadicados;
            $modelCgConsecutivosRadicados->isTemporal                = $isTemporal;
            $modelCgConsecutivosRadicados->idCgTipoRadicado          = $idCgTipoRadicado;
            $modelCgConsecutivosRadicados->idCgRegional              = $idCgRegional;
            $modelCgConsecutivosRadicados->anioCgConsecutivoRadicado = $anioActual;
            $modelCgConsecutivosRadicados->cgConsecutivoRadicado     = 1;
        } else {
            $modelCgConsecutivosRadicados->cgConsecutivoRadicado = $modelCgConsecutivosRadicados->cgConsecutivoRadicado + 1;
        }

        return [
            'status' => true,
            'modelCgConsecutivosRadicados' => $modelCgConsecutivosRadicados
        ];
    }

    /**
     * Función para generar el número de radicado correspondiente al tipo de radicado que se esta recibiendo en el formulario
     * @param $tipoRadicado
     * @param $modelCgNumeroRadicado
     * @param $modelDependencia
     * @param $isRadicado [boolean] true: Indica si se generará un número de radicado definitivo, false: Indica si se generará un número de radicado temporal
     */
    public static function generateNumberFiling($tipoRadicado, $modelCgNumeroRadicado, $modelDependencia, $isRadicado = false)
    {

        $modelCgTiposRadicados = CgTiposRadicados::findOne(['idCgTipoRadicado' => $tipoRadicado]);
        
        if(!is_null($modelCgTiposRadicados)){

            /*
            if (Yii::$app->params['activateRadiTmp'] == false || $tipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $tipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs'] || $tipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiFactura'] || $tipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiCredito']) {
                $isRadicado = true;
            }
            */
            if (Yii::$app->params['activateRadiTmp'] == false || $modelCgTiposRadicados->radicadoDefinitivo == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                $isRadicado = true;
            }
            
            $getConsecutivoRadicado = self::getConsecutivoRadicado($modelCgTiposRadicados, $modelDependencia, $isRadicado);
            $modelCgConsecutivosRadicados = $getConsecutivoRadicado['modelCgConsecutivosRadicados'];

            $consecutivoRadi = $modelCgConsecutivosRadicados->cgConsecutivoRadicado;

            $estructura = explode('-', Yii::$app->params['estructuraRadicado'][$modelCgNumeroRadicado->estructuraCgNumeroRadicado]);

            $numeroRadiRadicado = '';
            $separador = Yii::$app->params['separadorEstructuraRadicado'];

            if ($isRadicado == false) {
                $consecutivoRadicado = str_pad($consecutivoRadi, "9", "0", STR_PAD_LEFT);
                $numeroRadiRadicado = 'TMP' . $separador . date('Y') . $separador . $consecutivoRadicado . $separador;
                // die(var_dump(json_encode($numeroRadiRadicado)));
            } else {

                $consecutivoRadicado = str_pad($consecutivoRadi, $modelCgNumeroRadicado->longitudConsecutivoCgNumeroRadicado, "0", STR_PAD_LEFT);

                foreach($estructura as $item){
                    switch($item){
                        case 'yyyy':
                            $numeroRadiRadicado .= date('Y') . $separador;
                        break;

                        case 'yyyymm':
                            $numeroRadiRadicado .= date('Ym') . $separador;
                        break;

                        case 'yyyymmdd':
                            $numeroRadiRadicado .= date('Ymd') . $separador;
                        break;

                        case 'depe':
                            $numeroRadiRadicado .= $modelDependencia->codigoGdTrdDependencia . $separador;
                        break;

                        case 'consecutivo':
                            $numeroRadiRadicado .=  $consecutivoRadicado . $separador;
                        break;

                        case 'tiporad':
                            $numeroRadiRadicado .= $modelCgTiposRadicados->codigoCgTipoRadicado . $separador;
                        break;

                        case 'regional':
                            $numeroRadiRadicado .= $modelDependencia->cgRegional->siglaCgRegional . $separador;
                        break;
                    }
                }
            }


            if ($separador != '') {
                $longitudSeparador = 0 - strlen($separador);
                $numeroRadiRadicado = substr($numeroRadiRadicado, 0, $longitudSeparador);
            }

            # Se (actualiza/crea) el consecutivo
            $modelCgConsecutivosRadicados->save();

            return [
                'modelCgTiposRadicados' => $modelCgTiposRadicados,
                'numeroRadiRadicado' => $numeroRadiRadicado,
            ];
        }
    }

    /**
     * Función que genera un único número de radicado para los tipos de radicado DIFERENTES a (ENTRADA, SALIDA Y PQRS)
     * @param $request [Array de la data de $request]
     * @param $modelCgNumeroRadicado [Modelo de la configuración del número radicado]
     * @param $requestEmail [Array de la configuración de radicacion email]
     * @return [Data que incluye los modelos, variables o errores del proceso]
     **/
    public static function oneFile($request, $modelCgNumeroRadicado, $modelDependencia, $requestEmail, $statusFileUpload, $fileUpload)
    {

        $errores = [];
        $isRadicacionMail = false;

        if (!isset($request['numeroRadiRadicado'])) {
            // Se envia a la función de generar número de radicado la información de los modelos que se consultan
            $estructura = self::generateNumberFiling($request['idCgTipoRadicado'], $modelCgNumeroRadicado, $modelDependencia);
        }

        $model = new RadiRadicados;
        $model->attributes = $request;

        if (isset($request['tipoPermisoRadiRadicado'])) {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
        } else {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
        }

        # Numero radicado unico
        $model->numeroRadiRadicado = $estructura['numeroRadiRadicado'];

        if (isset($request['tipoPermisoRadiRadicado'])) {
            if ($request['tipoPermisoRadiRadicado']) {
                $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
            } else {
                $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
            }
        } else {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
        }

        # Prioridad del radicado
        if ($request['PrioridadRadiRadicados'] == true) {
            $prioridad = 1;
        } else {
            $prioridad = 0;
        }
        $model->PrioridadRadiRadicados = $prioridad;

        # Informacion del creador
        $model->user_idCreador = Yii::$app->user->identity->id;
        $model->idTrdDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;

        # Validación de la información del remitente/destinatario
        $dataRemitente = [];
        if (is_array($request['remitentes']) && $request['remitentes'] != '') {

            foreach ($request['remitentes'] as $key => $remitente) {

                // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                // siempre y cuando este no exista.
                if ($remitente['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']) {

                    $verificarCliente = ClientesController::verificarCliente($remitente['numeroDocumentoCliente'], $remitente['correoElectronicoCliente']);

                    if ($verificarCliente['status'] == 'false') {

                        // Al modelo del cliente se le asigna el valor de lo que llega por POST
                        $modelcliente = new Clientes;
                        $modelcliente->attributes = $remitente;

                        if ($modelcliente->save()) {
                            $dataRemitente[] = [
                                'idRemitente' => $modelcliente->idCliente,
                                'idTypePerson' => $remitente['idTipoPersona']
                            ];
                        } else {
                            $errores[] = $modelcliente->getErrors();
                        }

                    } else {
                        $dataRemitente[] = [
                            'idRemitente' => $remitente['idCliente']['cliente'],
                            'idTypePerson' => $remitente['idTipoPersona']
                        ];
                    }

                } else {
                    if (isset($remitente['idCliente']['user'])) {
                        $dataRemitente[] = [
                            'idRemitente' => $remitente['idCliente']['user'],
                            'idTypePerson' => $remitente['idTipoPersona']
                        ];
                    }
                }
            }
        }

        // Si se guarda correctamente el radicado
        if ($model->save()) {

            $modeloRemitentes = [];
            foreach($dataRemitente as $data) {

                # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado
                $modelRemitentes = new RadiRemitentes();
                $modelRemitentes->idRadiRadicado = $model->idRadiRadicado;
                $modelRemitentes->idRadiPersona = $data['idRemitente'];
                $modelRemitentes->idTipoPersona = $data['idTypePerson'];

                if (!$modelRemitentes->save()) {
                    $errores = array_merge($errores, $modelRemitentes->getErrors());
                    break;
                }

                $modeloRemitentes[] = $modelRemitentes;
            }

            # Generacion de pdf en caso de ser una radicacion email
            $infoMailProcess = '';
            if (isset($requestEmail['mailBox']) && isset($requestEmail['dataEmail']) && isset($requestEmail['dataUserEmail'])) {
                $isRadicacionMail = true;

                $generatePdfEmail = HelperRadicacion::generatePdfEmail($model, $requestEmail['dataEmail'], $requestEmail['dataUserEmail'], $requestEmail['mailBox']);

                if ($generatePdfEmail['status'] == false) {
                    $errores[] = $generatePdfEmail['errors'];
                } else {
                    $infoMailProcess = $generatePdfEmail['infoMailProcess'];
                }
            }

            /**
             * Guardar y asociar el anexo subido
             */
            if ($statusFileUpload == true) {
                $saveAnexUpload = self::saveAnexUpload($model, $fileUpload);
                if ($saveAnexUpload['status'] == false) {
                    $errores[] = $saveAnexUpload['errors'];
                }
            }

            # Se valida si el(los) id(s) del radicado son correctos, para agregarlo a la relacion con el id radicado creado.
            $idAsociadosAlRadicado = [];
            $numerosAsociadosAlRadicado = [];

            if (is_array($request['RadiRadicadoHijos']) && $request['RadiRadicadoHijos'] != '' && count($request['RadiRadicadoHijos']) > 0 ) {

                $IdRadicadoAsociados = [];
                foreach ($request['RadiRadicadoHijos'] as $radiAsociado) {

                    $idRadiAsociado = self::verificarRadicado($radiAsociado);

                    if (isset($idRadiAsociado)) {
                        $modelRadiAsociado = new RadiRadicadosAsociados();
                        $modelRadiAsociado->idRadiAsociado = $idRadiAsociado;
                        $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;
                        $modelRadiAsociado->save();
                        // Para la busqueda de los número de radicados en una sola consulta
                        $IdRadicadoAsociados[] = $modelRadiAsociado->idRadiAsociado;
                    }
                }

                /** Información para extraer o relacionar los numeros de radicados asociados al radicado principal **/
                $findOneAsociado = RadiRadicados::find()->where(['IN', 'idRadiRadicado', $IdRadicadoAsociados])->all();

                foreach ($findOneAsociado as $datoAsociados) {
                    $idAsociadosAlRadicado[] = $datoAsociados->idRadiRadicado;
                    $numerosAsociadosAlRadicado[] = $datoAsociados->numeroRadiRadicado;
                }
            }

            // Guarda la actualización del consecutivo del numero de radicado
            $estructura['modelCgTiposRadicados']->save();

        } else {
            $errores[] = $model->getErrors();
        }

        return [
            'model' => $model,
            'remitente' => $modeloRemitentes,
            'errores' => $errores,
            'estructura' => $estructura,
            'idAsociado' => $idAsociadosAlRadicado,
            'numeroAsociado' => $numerosAsociadosAlRadicado,
            'isRadicacionMail' => $isRadicacionMail,
            'infoMailProcess' => $infoMailProcess
        ];

    }

    /**
     * Función que actualiza los radicados de (ENTRADA Y PQRS), cuando sea de tipo
     * 'Administrador de Gestion documental y el nivel de busqueda diferente a básico
     * @param $request [Array de la data de $request]
     * @param $model [Modelo del radicado]
     * @param $transaction [Inicialización de la transacción]
     * @param $modelCgTiposRadicados [Modelo del tipo de radicado]
     * @param $dataRadicadosOld [Información anterior para el log]
     * @param $idTransaction [Id de la transaccion de actualizar radicado]
     * @return [Data que incluye el modelo del radicado y la variable de validación]
     **/
    public static function filedEntryAndPqrsd($request, $model, $transaction, $modelCgTiposRadicados, $dataRadicadosOld, $idTransaction)
    {

        $validRemitente = false;    //Validación del remitente actualizado
        $observacionAdicional = '';  //Observacion adicional del log radicados

        $request['idTrdDepeUserTramitador'] = '';
        $request['user_idTramitador'] = '';
        # Actualización del radicado
        $model->attributes = $request;

        if ($request['tipoPermisoRadiRadicado']) {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
        } else {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
        }

        # Data del creador
        $model->user_idCreador = Yii::$app->user->identity->id;
        $model->idTrdDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;

        # Prioridad del radicado
        if($request['PrioridadRadiRadicados'] == true) { $prioridad = 1; } else { $prioridad = 0; }
        $model->PrioridadRadiRadicados = $prioridad;


        if (is_array($request['remitentes']) && $request['remitentes'] != '') {

            $dataSave = []; //Array de id del remitente y tipo persona

            foreach ($request['remitentes'] as $dataSender) {

                // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                // siempre y cuando este no exista.
                if($dataSender['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']){

                    // Se valida el correo y el documento que llegan por el formulario de radicación y si no existen se procede
                    // a validar si llega el campo id, para que asi se pueda buscar el cliente y poder actualizarlo, solo aplica
                    // para los clientes.
                    $verificarCliente = ClientesController::verificarCliente($dataSender['numeroDocumentoCliente'], $dataSender['correoElectronicoCliente']);

                    if($verificarCliente['status'] == 'false'){

                        if($verificarCliente['idCliente'] != ''){
                            $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;

                            $modelcliente->attributes = $dataSender;

                        } else {
                            // Al modelo del cliente se le asigna el valor de lo que llega por POST
                            $modelcliente = new Clientes;
                            $modelcliente->attributes = $dataSender;

                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;

                        }

                        /**
                         * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                         * no permitir guardar dicha información y debera arrojar error.
                        */
                        $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                        if($modelClienteDetalle){

                            if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username &&
                                ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or
                                $dataSender['nombreCliente'] != $modelClienteNombre or
                                $dataSender['direccionCliente'] != $modelClienteDireccion
                                )
                            ){

                                $transaction->rollBack();
                                $validUpdate = false;  //Se guardo correctamente
                                return [
                                    'validUpdate' => $validUpdate,
                                    'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                ];
                            }
                        }

                        if($modelcliente->save()){
                            $dataSave[] = [
                                'idRemitente' => $modelcliente->idCliente,
                                'idTipoPersona' => $dataSender['idTipoPersona']
                            ];

                        } else {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $modelcliente->getErrors(),
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }

                    } else {

                        if($dataSender['idCliente']['cliente'] != ''){
                            $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;

                            $modelcliente->attributes = $dataSender;

                            /**
                             * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                             * no permitir guardar dicha información y debera arrojar error.
                             */
                            $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                            if($modelClienteDetalle){

                                if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username &&
                                    ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or
                                    $dataSender['nombreCliente'] != $modelClienteNombre or
                                    $dataSender['direccionCliente'] != $modelClienteDireccion
                                    )
                                ){

                                    $transaction->rollBack();
                                    $validUpdate = false;  //Se guardo correctamente
                                    return [
                                        'validUpdate' => $validUpdate,
                                        'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                    ];
                                }
                            }

                            if(!$modelcliente->save()) {

                                $transaction->rollBack();
                                Yii::$app->response->statusCode = 200;
                                $response = [
                                    'message' => Yii::t('app', 'errorValidacion'),
                                    'data' => $modelcliente->getErrors(),
                                    'status' => Yii::$app->params['statusErrorValidacion'],
                                ];
                                return HelperEncryptAes::encrypt($response, true);
                            }
                        }

                        $dataSave[] = [
                            'idRemitente' => $dataSender['idCliente']['cliente'],
                            'idTipoPersona' => $dataSender['idTipoPersona']
                        ];

                        # Si es tipo PQRSD con cliente ciudadano, se agrega las actualizaciones
                        if(isset($modelcliente->clientesCiudadanosDetalles) && $modelcliente->clientesCiudadanosDetalles != null && $request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){

                            $modelClienteCiudadano = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);

                            $modelClienteCiudadano->attributes = $request;
                            $modelClienteCiudadano->idCliente =  $modelcliente->idCliente;

                            if(!$modelClienteCiudadano->save()) {

                                $transaction->rollBack();

                                Yii::$app->response->statusCode = 200;
                                $response = [
                                    'message' => Yii::t('app', 'errorValidacion'),
                                    'data' => $modelClienteCiudadano->getErrors(),
                                    'status' => Yii::$app->params['statusErrorValidacion'],
                                ];
                                return HelperEncryptAes::encrypt($response, true);
                            }

                            # Observación del cliente pqrs para el log de radicados
                            $observacionAdicional = ' Género: '. Yii::$app->params['generoClienteCiudadanoDetalle'][0]['number'][$modelClienteCiudadano->generoClienteCiudadanoDetalle];
                            $observacionAdicional .= ', Rango de edad: '.Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['number'][$modelClienteCiudadano->rangoEdadClienteCiudadanoDetalle];
                            $observacionAdicional .= ', Vulnerabilidad: '.Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['number'][$modelClienteCiudadano->vulnerabilidadClienteCiudadanoDetalle];
                            $observacionAdicional .= ', Etnia: '.Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['number'][$modelClienteCiudadano->etniaClienteCiudadanoDetalle];
                        }
                    }

                } else {
                    if(isset($dataSender['idCliente']['user'])){
                        $dataSave[] = [
                            'idRemitente' => $dataSender['idCliente']['user'],
                            'idTipoPersona' => $dataSender['idTipoPersona']
                        ];
                    }
                }

            }
        }

        # Datos para el log de radicado
        $clonedModel = clone $model; // Modelo clonado para ver los cambios en el Helper log

        $clonedModel->fechaVencimientoRadiRadicados = date("Y-m-d",strtotime($clonedModel->fechaVencimientoRadiRadicados)); // Formato para fecha segun BD.. sera comparado con el original
        $clonedModel->idTrdTipoDocumental = $clonedModel->trdTipoDocumental->nombreTipoDocumental;
        $clonedModel->idCgMedioRecepcion = $clonedModel->cgMedioRecepcion->nombreCgMedioRecepcion;

        # Almacenamiento de actualizaciones del radicado
        if ($model->save()) {

            # Remitente Anterior
            $radiRemitentesOld = RadiRemitentes::find()->select(['idRadiPersona','idTipoPersona'])->where(['idRadiRadicado' => (int) $model->idRadiRadicado])->all();

            # Se elimina el remitente asociado al radicado para posteriormente crearlo nuevamente
            $deleteRemitenteRadicado = RadiRemitentes::deleteAll(
                [
                    'AND',
                    ['idRadiRadicado' => (int) $model->idRadiRadicado]
                ]
            );

            # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado
            foreach($dataSave as $ids){

                $modelRemitentes = new RadiRemitentes();
                $modelRemitentes->idRadiRadicado = $model->idRadiRadicado;
                $modelRemitentes->idRadiPersona = $ids['idRemitente'];
                $modelRemitentes->idTipoPersona = $ids['idTipoPersona'];

                if(!$modelRemitentes->save()){

                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelRemitentes->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                foreach($radiRemitentesOld as $dataRemiOld){

                    # Valida si se actualizo el remitente respecto al tipo de persona
                    if ($dataRemiOld != null && ($dataRemiOld['idRadiPersona'] != $modelRemitentes->idRadiPersona || $dataRemiOld['idTipoPersona'] != $modelRemitentes->idTipoPersona)) {
                        $validRemitente = true;
                    }
                }
            }


            # Se eliminan los registros anteriores de los radicados hijos que le pertenecen al radicado padre
            $deleteRadiAsociado = RadiRadicadosAsociados::deleteAll(
                [
                    'AND',
                    ['idRadiCreado' => (int) $model->idRadiRadicado]
                ]
            );

            # Se valida si llegan los radicados hijos asociados a los padres, si esto es correcto quiere decir que se
            # deben asociar los radicados seleccionados al que se esta creando
            if(is_array($request['RadiRadicadoHijos']) && count($request['RadiRadicadoHijos']) > 0){

                $IdRadicadoAsociados = [];
                # Se actualiza los nuevos hijos del padre
                foreach ($request['RadiRadicadoHijos'] as $radiHijo){
                    $idRadicadoHijo = self::verificarRadicado($radiHijo);

                    if(isset($idRadicadoHijo)){
                        $modelRadiAsociado = new RadiRadicadosAsociados();
                        $modelRadiAsociado->idRadiAsociado = $idRadicadoHijo;
                        $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;
                        $modelRadiAsociado->save();
                        // Para la busqueda de los número de radicados en una sola consulta
                        $IdRadicadoAsociados[] = $modelRadiAsociado->idRadiAsociado;
                    }
                }

                /** Información para extraer o relacionar los numeros de radicados asociados al radicado principal **/
                $findOneAsociado = RadiRadicados::find()->where(['IN', 'idRadiRadicado', $IdRadicadoAsociados])->all();

                $idAsociadosAlRadicado = [];
                $numerosAsociadosAlRadicado = [];

                foreach ($findOneAsociado as $datoAsociados) {
                    $idAsociadosAlRadicado[] = $datoAsociados->idRadiRadicado;
                    $numerosAsociadosAlRadicado[] = $datoAsociados->numeroRadiRadicado;
                }
            }

            // Guarda la actualización del consecutivo del numero de radicado
            $modelCgTiposRadicados->save();

            # Consultas para la data del log actual
            $infoRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
            $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $model->idRadiRadicado]);
            $usuarioInfoTramitador = RadiResponsables::findOne(['idRadiRadicado'=> $infoRadicados->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
            $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $infoRadicados->user_idCreador]);

            $nombreRemitente = [];
            foreach($remitentes as $dataRemitente){

                if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                    # Se obtiene la información del cliente
                    $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                    $nombreRemitente[] = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';

                    # Valida si se actualizo el remitente respecto al nombre
                    $observacionAdicional .= ', Remitente/Destinatario: '.$modelRemitente->nombreCliente.'';
                    $observacionAdicional .= ', Cuenta de correo del Remitente/Destinatario: '.$modelRemitente->correoElectronicoCliente.'';

                } else {
                    # Se obtiene la información del usuario o funcionario
                    $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);

                    $nombreRemitente[] = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';
                }
            }

            $nombresRemitentes = implode(", ", $nombreRemitente);

            # Prioridad del radicado
            if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }
            $nombreSerieNuevo = 'Sin serie';
            $nombreSubserieNuevo = 'Sin subserie';

            if (!empty($model->idGdTrdSerie)) {
                $serieNuevo = GdTrdSeries::findOne($model->idGdTrdSerie);
                if ($serieNuevo) {
                    $nombreSerieNuevo = $serieNuevo->nombreGdTrdSerie;
                }
            }

            if (!empty($model->idGdTrdSubserie)) {
                $subserieNuevo = GdTrdSubseries::findOne($model->idGdTrdSubserie);
                if ($subserieNuevo) {
                    $nombreSubserieNuevo = $subserieNuevo->nombreGdTrdSubserie;
                }
            }
            $dataRadicados = 'Id radicado: '.$model->idRadiRadicado;
            $dataRadicados .= ', Número radicado: '.$model->numeroRadiRadicado;
            $dataRadicados .= ', Asunto radicado: '.$model->asuntoRadiRadicado;
            $dataRadicados .= ', Tipo radicado: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
            $dataRadicados .= ', Tipo documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
            $dataRadicados .= ', Serie: '.$nombreSerieNuevo;
            $dataRadicados .= ', Subserie: '.$nombreSubserieNuevo;
            $dataRadicados .= ', Prioridad: '.$prioridad;
            $dataRadicados .= ', Remitente/Destinatario: '.$nombresRemitentes;
            $dataRadicados .= ', Radicado origen: '.$model->radicadoOrigen;
            $dataRadicados .= ', Usuario tramitador: '.$usuarioInfoTramitador->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioInfoTramitador->userIdTramitador->userDetalles->apellidoUserDetalles;
            $dataRadicados .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;
            $dataRadicados .= ', Conteo de correos del radicado: '.$infoRadicados->cantidadCorreosRadicado;
            $dataRadicados .= ', Estado: '.CgEstados::getCodigoEstado('statusTodoText', $infoRadicados->estadoRadiRadicado);
            $dataRadicados .= ', Fecha documento: '.$model->fechaDocumentoRadiRadicado;
            $dataRadicados .= ', Descripción del anexo: '.$model->descripcionAnexoRadiRadicado;
            $dataRadicados .= ', Observación: '.$model->observacionRadiRadicado;

            # Autorización de correo
            if($model->autorizacionRadiRadicados){
                $autorizacion = Yii::$app->params['SiNoNumber'][$model->autorizacionRadiRadicados];
            }else{
                $autorizacion = Yii::$app->params['SiNoText']['No'];
            }
            $dataRadicados .= ', Autorización de envío de correo: '. $autorizacion;

            if(isset($idAsociadosAlRadicado)){
                if(count($idAsociadosAlRadicado) > 0 && count($numerosAsociadosAlRadicado) > 0){
                    $dataRadicados .= ', Ids radicados asociados: '.implode(', ', $idAsociadosAlRadicado);
                    $dataRadicados .= ', Radicados asociados: '.implode(', ', $numerosAsociadosAlRadicado);

                    # Observación de los asociados para el log de radicados
                    $observacionAdicional .= ', Radicado(s) asociado(s): '. implode(", ",$numerosAsociadosAlRadicado).', ';
                }
            }

            $transaction->commit();

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                true,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['Edit'] . ", en la tabla radicados", //texto para almacenar en el evento
                $dataRadicadosOld, //DataOld
                $dataRadicados, //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            // # Observación adicional para el log de radicados cuando el remitente se actualizo.
            // if($validRemitente){
            //     $observacionAdicional .= ', Remitente/Destinatario: '.$nombresRemitentes.', ';
            // }

            /***    Log de Radicados  ***/
            $workflowResponse = HelperLog::logAddFiling(
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                $model->idRadiRadicado, //Id radicado
                $idTransaction,
                Yii::$app->params['eventosLogTextRadicado']['Edit'] . $observacionAdicional, //observación
                $clonedModel,
                array() //No validar estos campos
            );
             if(is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true){
                
                if(!empty($transaction)){
                    $transaction->rollBack();
                }

                Yii::$app->response->statusCode = 500;
                $response = [
                    'message' => $workflowResponse['workflow']['message'],
                    'data'    => ['error' => $workflowResponse['workflow']['message']],
                    'status'  => ['problemas con el workflow'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            /* Transacciones que se pueden realizar por el tipo de radicado */
            $transacciones = [];
            if (!empty($usuarioInfoTramitador)) {
                $transacciones[] = [ 'icon' => 'save', 'title' => 'Guardar', 'action' => 'save', 'data' => '' ];
            }

            # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
            $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);
            # Se valida si el usuario logueado es de tipo JEFE
            $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

            /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
            $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $model);

            // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
            $transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
            $radicadoTransacciones = self::radicadoTransacciones($model->idCgTipoRadicado, false, $ignoreTransacions, 'update');

            foreach ($radicadoTransacciones as $value) {
                //if (in_array($value['action'], $transaccionesUpdate)) {
                    $transacciones[] = $value;
                //}
            }
            $validUpdate = true;  //Se guardo correctamente

            return [
                'validUpdate' => $validUpdate,
                'model' => $model,
                'transacciones' => $transacciones
            ];

        } else {

            $transacciones = [];
            $validUpdate = false; //Errores en el almacenamiento

            return [
                'validUpdate' => $validUpdate,
                'model' => $model->getErrors(),
                'transacciones' => $transacciones ?? []
            ];
        }
    }

    /**
     * Función que actualiza los radicados DIFERENTES a (ENTRADA Y PQRS),
     * y lo puede realizar cualquier tipo de usuario que tenga permisos en el radicado
     * @param $request [Array de la data de $request]
     * @param $model [Modelo del radicado]
     * @param $transaction [Inicialización de la transacción]
     * @param $modelCgTiposRadicados [Modelo del tipo de radicado]
     * @param $dataRadicadosOld [Información anterior para el log]
     * @param $idTransaction [Id de la transaccion de actualizar radicado]
     * @return [Data que incluye el modelo del radicado y la variable de validación]
     **/
    public static function differentsfiles($request, $model, $transaction, $modelCgTiposRadicados, $dataRadicadosOld, $idTransaction)
    {

        $validRemitente = false;    //Validación del remitente actualizado
        $observacionAdicional = '';  //Observacion adicional del log radicados

        # Actualización del radicado
        $model->attributes = $request;

        if ($request['tipoPermisoRadiRadicado']) {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
        } else {
            $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
        }

        # Datos Old del radicado
        $oldRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);

        # Data del creador
        $model->user_idCreador = Yii::$app->user->identity->id;
        $model->idTrdDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;

        # Prioridad del radicado
        if($request['PrioridadRadiRadicados'] == true) { $prioridad = 1; } else { $prioridad = 0; }
        $model->PrioridadRadiRadicados = $prioridad;


        if (is_array($request['remitentes']) && $request['remitentes'] != '') {

            $dataSave = []; //Array de id del remitente y tipo persona

            foreach ($request['remitentes'] as $dataSender) {

                // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                // siempre y cuando este no exista.
                if($dataSender['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']){

                    // Se valida el correo y el documento que llegan por el formulario de radicación y si no existen se procede
                    // a validar si llega el campo id, para que asi se pueda buscar el cliente y poder actualizarlo, solo aplica
                    // para los clientes.
                    $verificarCliente = ClientesController::verificarCliente($dataSender['numeroDocumentoCliente'], $dataSender['correoElectronicoCliente']);

                    if($verificarCliente['status'] == 'false'){

                        if($verificarCliente['idCliente'] != ''){
                            $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;

                            $modelcliente->attributes = $dataSender;

                        } else {
                            // Al modelo del cliente se le asigna el valor de lo que llega por POST
                            $modelcliente = new Clientes;
                            $modelcliente->attributes = $dataSender;

                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;
                        }

                        /**
                         * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                         * no permitir guardar dicha información y debera arrojar error.
                        */
                        $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                        if($modelClienteDetalle){

                            if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username &&
                                ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or
                                 $dataSender['nombreCliente'] != $modelClienteNombre or
                                 $dataSender['direccionCliente'] != $modelClienteDireccion
                                )
                            ){

                                $transaction->rollBack();
                                $validUpdate = false;  //Se guardo correctamente
                                return [
                                    'validUpdate' => $validUpdate,
                                    'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                ];
                            }
                        }

                        if($modelcliente->save()){
                            $dataSave[] = [
                                'idRemitente' => $modelcliente->idCliente,
                                'idTipoPersona' => $dataSender['idTipoPersona']
                            ];

                        } else {
                            $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $modelcliente->getErrors(),
                                'status' => Yii::$app->params['statusErrorValidacion'],
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }

                    } else {

                        if($dataSender['idCliente']['cliente'] != ''){
                            $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                            $modelClienteNombre = $modelcliente->nombreCliente;
                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;

                            $modelcliente->attributes = $dataSender;

                            /**
                             * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                             * no permitir guardar dicha información y debera arrojar error.
                            */
                            $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                            if($modelClienteDetalle){

                                if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username &&
                                    ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or
                                    $dataSender['nombreCliente'] != $modelClienteNombre or
                                    $dataSender['direccionCliente'] != $modelClienteDireccion
                                    )
                                ){

                                    $transaction->rollBack();
                                    $validUpdate = false;  //Se guardo correctamente
                                    return [
                                        'validUpdate' => $validUpdate,
                                        'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                    ];
                                }
                            }

                            if(!$modelcliente->save()) {

                                $transaction->rollBack();
                                Yii::$app->response->statusCode = 200;
                                $response = [
                                    'message' => Yii::t('app', 'errorValidacion'),
                                    'data' => $modelcliente->getErrors(),
                                    'status' => Yii::$app->params['statusErrorValidacion'],
                                ];
                                return HelperEncryptAes::encrypt($response, true);
                            }
                        }


                        $dataSave[] = [
                            'idRemitente' => $dataSender['idCliente']['cliente'],
                            'idTipoPersona' => $dataSender['idTipoPersona']
                        ];
                    }

                } else {
                    if(isset($dataSender['idCliente']['user'])){
                        $dataSave[] = [
                            'idRemitente' => $dataSender['idCliente']['user'],
                            'idTipoPersona' => $dataSender['idTipoPersona']
                        ];
                    }
                }
            }
        }


        # Datos para el log de radicado
        $clonedModel = clone $model; // Modelo clonado para ver los cambios en el Helper log

        $clonedModel->fechaVencimientoRadiRadicados = date("Y-m-d",strtotime($clonedModel->fechaVencimientoRadiRadicados)); // Formato para fecha segun BD.. sera comparado con el original
        $clonedModel->idTrdTipoDocumental = $clonedModel->trdTipoDocumental->nombreTipoDocumental;
        $clonedModel->idCgMedioRecepcion = $clonedModel->cgMedioRecepcion->nombreCgMedioRecepcion;

        # Almacenamiento de actualizaciones del radicado
        if ($model->save()) {

            # Remitente Anterior
            $radiRemitentesOld = RadiRemitentes::find()->select(['idRadiPersona','idTipoPersona'])->where(['idRadiRadicado' => (int) $model->idRadiRadicado])->all();

            # Se elimina el remitente asociado al radicado para posteriormente crearlo nuevamente
            $deleteRemitenteRadicado = RadiRemitentes::deleteAll(
                [
                    'AND',
                    ['idRadiRadicado' => (int) $model->idRadiRadicado]
                ]
            );

            # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado
            foreach($dataSave as $ids){

                $modelRemitentes = new RadiRemitentes();
                $modelRemitentes->idRadiRadicado = $model->idRadiRadicado;
                $modelRemitentes->idRadiPersona = $ids['idRemitente'];
                $modelRemitentes->idTipoPersona = $ids['idTipoPersona'];

                if(!$modelRemitentes->save()){

                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelRemitentes->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                foreach($radiRemitentesOld as $dataRemiOld){

                    # Valida si se actualizo el remitente
                    if ($dataRemiOld != null && ($dataRemiOld['idRadiPersona'] != $modelRemitentes->idRadiPersona || $dataRemiOld['idTipoPersona'] != $modelRemitentes->idTipoPersona)) {
                        $validRemitente = true;
                    }
                }
            }


            # Se eliminan los registros anteriores de los radicados hijos que le pertenecen al radicado padre
            $deleteRadiAsociado = RadiRadicadosAsociados::deleteAll(
                [
                    'AND',
                    ['idRadiCreado' => (int) $model->idRadiRadicado]
                ]
            );

            # Se valida si llegan los radicados hijos asociados a los padres, si esto es correcto quiere decir que se
            # deben asociar los radicados seleccionados al que se esta creando
            if(is_array($request['RadiRadicadoHijos']) && count($request['RadiRadicadoHijos']) > 0){

                $IdRadicadoAsociados = [];

                # Se actualiza los nuevos hijos del padre
                foreach ($request['RadiRadicadoHijos'] as $radiHijo){

                    $idRadicadoHijo = self::verificarRadicado($radiHijo);

                    if(isset($idRadicadoHijo)){
                        $modelRadiAsociado = new RadiRadicadosAsociados();
                        $modelRadiAsociado->idRadiAsociado = $idRadicadoHijo;
                        $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;
                        $modelRadiAsociado->save();
                        // Para la busqueda de los número de radicados en una sola consulta
                        $IdRadicadoAsociados[] = $modelRadiAsociado->idRadiAsociado;
                    }
                }

                /** Información para extraer o relacionar los numeros de radicados asociados al radicado principal **/
                $findOneAsociado = RadiRadicados::find()->where(['IN', 'idRadiRadicado', $IdRadicadoAsociados])->all();

                $idAsociadosAlRadicado = [];
                $numerosAsociadosAlRadicado = [];

                foreach ($findOneAsociado as $datoAsociados) {
                    $idAsociadosAlRadicado[] = $datoAsociados->idRadiRadicado;
                    $numerosAsociadosAlRadicado[] = $datoAsociados->numeroRadiRadicado;
                }
            }

            // Guarda la actualización del consecutivo del numero de radicado
            $modelCgTiposRadicados->save();

            # Consultas para la data del log actual
            $infoRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
            $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $model->idRadiRadicado]);
            $usuarioInfoTramitador = RadiResponsables::findOne(['idRadiRadicado'=> $infoRadicados->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
            $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $infoRadicados->user_idCreador]);


            $nombreRemitente = [];
            foreach($remitentes as $dataRemitente){

                if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                    # Se obtiene la información del cliente
                    $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                    $nombreRemitente[] = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';

                    # Valida si se actualizo el remitente respecto al nombre
                    $observacionAdicional .= ', Remitente/Destinatario: '.$modelRemitente->nombreCliente.'';
                    $observacionAdicional .= ', Cuenta de correo del Remitente/Destinatario: '.$modelRemitente->correoElectronicoCliente.'';

                } else {
                    # Se obtiene la información del usuario o funcionario
                    $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);

                    $nombreRemitente[] = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';
                }
            }

            $nombresRemitentes = implode(", ", $nombreRemitente);

            # Prioridad del radicado
            if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

            $dataRadicados = 'Id radicado: '.$model->idRadiRadicado;
            if ((boolean) $model->isRadicado == true) {
                $dataRadicados .= ', Número radicado: '.$model->numeroRadiRadicado;
                $dataRadicados .= ', Asunto radicado: '.$model->asuntoRadiRadicado;
            } else {
                $dataRadicados .= ', Número de consecutivo: '.$model->numeroRadiRadicado;
                $dataRadicados .= ', Asunto: '.$model->asuntoRadiRadicado;
            }
            $dataRadicados .= ', Tipo radicado: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
            $dataRadicados .= ', Tipo documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
            $dataRadicados .= ', Prioridad: '.$prioridad;
            $dataRadicados .= ', Remitente/Destinatario: '.$nombresRemitentes;
            $dataRadicados .= ', Radicado origen: '.$model->radicadoOrigen;
            $dataRadicados .= ', Usuario tramitador: '.$usuarioInfoTramitador->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioInfoTramitador->userIdTramitador->userDetalles->apellidoUserDetalles;
            $dataRadicados .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;
            $dataRadicados .= ', Conteo de correos del radicado: '.$infoRadicados->cantidadCorreosRadicado;
            $dataRadicados .= ', Estado: '.Yii::$app->params['statusTodoNumber'][$infoRadicados->estadoRadiRadicado];
            $dataRadicados .= ', Fecha documento: '.$model->fechaDocumentoRadiRadicado;
            $dataRadicados .= ', Descripción del anexo: '.$model->descripcionAnexoRadiRadicado;
            $dataRadicados .= ', Observación: '.$model->observacionRadiRadicado;

            if(isset($idAsociadosAlRadicado)){
                if(count($idAsociadosAlRadicado) > 0 && count($numerosAsociadosAlRadicado) > 0){
                    $dataRadicados .= ', Ids radicados asociados: '.implode(', ', $idAsociadosAlRadicado);
                    $dataRadicados .= ', Radicados asociados: '.implode(', ', $numerosAsociadosAlRadicado);

                    # Observación de los asociados para el log de radicados
                    $observacionAdicional .= ', Radicado(s) asociado(s): '. implode(", ",$numerosAsociadosAlRadicado).', ';
                }
            }


            # actualizacion tipo documental en los anexos del radicado
            if($model->idTrdTipoDocumental != $oldRadicados->idTrdTipoDocumental){

                # actualizacion de tipo documental para radi documentos
                $modelRadiDocumentos  = RadiDocumentos::find()->where(['idRadiRadicado' => $model->idRadiRadicado])->all();

                foreach($modelRadiDocumentos as $documento){

                    $documento->idGdTrdTipoDocumental = $model->idTrdTipoDocumental;

                    if(!$documento->save()){
                        $transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $documento->getErrors(),
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                }
            }

            $transaction->commit();

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                true,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['Edit'] . ", en la tabla radicados", //texto para almacenar en el evento
                $dataRadicadosOld, //DataOld
                $dataRadicados, //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            # Observación adicional para el log de radicados cuando el remitente se actualizo.
            // if($validRemitente){
            //     $observacionAdicional .= ', Remitente/Destinatario: '.$nombresRemitentes.', ';
            // }

            if ((boolean) $model->isRadicado == true) {
                $eventLogTextEdit = Yii::$app->params['eventosLogTextRadicado']['Edit'];
            } else {
                $eventLogTextEdit = Yii::$app->params['eventosLogTextRadicado']['EditTmp'];
            }

            /***    Log de Radicados  ***/
            $workflowResponse = HelperLog::logAddFiling(
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                $model->idRadiRadicado, //Id radicado
                $idTransaction,
                $eventLogTextEdit . $observacionAdicional, //observación
                $clonedModel,
                array() //No validar estos campos
            );
            if($workflowResponse !== true){
                return [
                    'status' => false,
                    'data' => [],
                    'errors' => ['error' => [$workflowResponse]],
                ];
            }

            /* Transacciones que se pueden realizar por el tipo de radicado */
            $transacciones = [];
            if (!empty($usuarioInfoTramitador)) {
                $transacciones[] = [ 'icon' => 'save', 'title' => 'Guardar', 'action' => 'save', 'data' => '' ];
            }

            # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
            $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);
            # Se valida si el usuario logueado es de tipo JEFE
            $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

            /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
            $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $model);

            // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
            $transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
            $radicadoTransacciones = self::radicadoTransacciones($model->idCgTipoRadicado, false, $ignoreTransacions, 'update');

            foreach ($radicadoTransacciones as $value) {
                //if (in_array($value['action'], $transaccionesUpdate)) {
                    $transacciones[] = $value;
                //}
            }

            $validUpdate = true;  //Se guardo correctamente

            return [
                'validUpdate' => $validUpdate,
                'model' => $model,
                'transacciones' => $transacciones
            ];

        } else {

            $transacciones = [];
            $validUpdate = false; //Errores en el almacenamiento

            return [
                'validUpdate' => $validUpdate,
                'model' => $model->getErrors(),
                'transacciones' => $transacciones ?? []
            ];
        }
    }

    public function actionChangeStatus()
    {
        $errors = [];
        $dataResponse = [];
        $dataExplode = "";
        $jsonSend = Yii::$app->request->getBodyParam('jsonSend');

        if (!empty($jsonSend)) {

            //*** Inicio desencriptación POST, PUT ***//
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
            //*** Fin desencriptación POST, PUT ***//

            $saveDataValid = true;
            $transaction = Yii::$app->db->beginTransaction();

            foreach ($request as $value) {
                $dataExplode = explode('|', $value);

                $model = $this->findModel($dataExplode[0]);
                if ($model->status == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                    $model->status = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                } else {
                    $model->status = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                }

                if($model->save()) {
                    $dataResponse[] = array('id' => $model->id, 'status' => $model->status, 'statusText' => Yii::t('app','statusTodoNumber')[$model->status], 'idInitialList' => $dataExplode[1] * 1);

                        /***  log Auditoria ***/
                        if(!Yii::$app->user->isGuest) {
                            HelperLog::logAdd(
                                false,
                                Yii::$app->user->identity->id, //Id user
                                Yii::$app->user->identity->username, //username
                                Yii::$app->controller->route, //Modulo
                                Yii::$app->params['eventosLogText']['Update'].' User',// texto para almacenar en el evento
                                [],
                                [$model], //Data
                                array() //No validar estos campos
                            );
                        }
                        /***   Fin log Auditoria   ***/

                } else {
                    $errs[] = $model->getErrors();
                    $saveDataValid = false;
                }
            }

            if ($saveDataValid) {

                $transaction->commit();

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'successChangeStatus'),
                    'data' => $dataResponse,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            } else {
                $transaction->rollBack();
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => $errs,
                    'status' => Yii::$app->params['statusErrorValidacion'],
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
    }

    /**
     * Finds the RadiRadicados model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $idRadiRadicado
     * @return RadiRadicados the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($idRadiRadicado)
    {
        if (($model = RadiRadicados::findOne($idRadiRadicado)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('The requested page does not exist.');
    }

    /**
     * Funcion que obtiene el modelo del log para la data actual y anterior.
     * @param $model [Modelo de la tabla]
     * @return $dataLog [String] [Información del modelo]
    **/
    protected function dataLog($model, $prioridad, $nombresRemitentes, $infoRadicados)
    {

        if(!is_null($model)){

            # Valores del modelo se utiliza para el log
            $labelModel = $model->attributeLabels();
            $dataLog = '';

            foreach ($model as $key => $value) {
                $usuarioslog = ''; $dependenciaslog = '';
                $usuarioresponsables = RadiResponsables::find()->where(['idRadiRadicado'=> $model->idRadiRadicado])->all();
                foreach ($usuarioresponsables as $usuarioresponsable) {
                    $usuarioslog .= ' - '.$usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                    $dependenciaslog .= ' - '. $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
                }

                switch ($key) {
                    case 'idRadiRadicado':
                        $dataLog .= $labelModel[$key].': '.$model->idRadiRadicado.', ';
                        $dataLog .= 'Remitente/Destinatario: '.$nombresRemitentes.', ';
                    break;
                    case 'numeroRadiRadicado':
                        if ($model->isRadicado == true || $model->isRadicado == 1) {
                            $dataLog .= $labelModel[$key].': '.$model->numeroRadiRadicado.', ';
                        } else {
                            $dataLog .= 'Número de consecutivo: '.$model->numeroRadiRadicado.', ';
                        }
                    break;
                    case 'estadoRadiRadicado':
                        $dataLog .= $labelModel[$key].': '.Yii::$app->params['statusTodoNumber'][$infoRadicados->estadoRadiRadicado].', ';
                    break;
                    case 'idTrdTipoDocumental':
                        $dataLog .= $labelModel[$key].': '.$model->trdTipoDocumental->nombreTipoDocumental.', ';
                    break;
                    case 'user_idCreador':
                        $dataLog .= $labelModel[$key].': '.$model->userIdCreador->userDetalles->nombreUserDetalles." ".$model->userIdCreador->userDetalles->apellidoUserDetalles.', ';
                    break;
                    case 'idTrdDepeUserCreador':
                        $dataLog .= $labelModel[$key].': '.$model->idTrdDepeUserCreador0->nombreGdTrdDependencia.', ';
                    break;
                    case 'user_idTramitador':
                        $dataLog .= $labelModel[$key].': '.$usuarioslog.', ';
                    break;
                    case 'idTrdDepeUserTramitador':
                        $dataLog .= $labelModel[$key].': '.$dependenciaslog.', ';
                    break;
                    case 'idCgTipoRadicado':
                        $dataLog .= $labelModel[$key].': '.$model->cgTipoRadicado->nombreCgTipoRadicado.', ';
                    break;
                    case 'idCgMedioRecepcion':
                        $dataLog .= $labelModel[$key].': '.$model->cgMedioRecepcion->nombreCgMedioRecepcion.', ';
                    break;
                    case 'PrioridadRadiRadicados':
                        $dataLog .= $labelModel[$key].': '.$prioridad.', ';
                    break;
                    case 'creacionRadiRadicado':
                        $dataLog .= $labelModel[$key].': '.$infoRadicados->creacionRadiRadicado.', ';
                    break;
                    case 'cantidadCorreosRadicado':
                        $dataLog .= $labelModel[$key].': '.$infoRadicados->cantidadCorreosRadicado.', ';
                    break;
                    default:
                        $dataLog .= $labelModel[$key].': '.$value.', ';
                    break;
                }
            }

            return $dataLog;
        }
    }

    public function actionIndexListRadicado()
    {

        $modelMedios = CgTiposRadicados::find()
            ->where(['estadoCgTipoRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        foreach ($modelMedios as $row) {
            $data[] = array(
                "id" => (int) $row['idCgTipoRadicado'],
                "val" => $row['nombreCgTipoRadicado'],
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data ?? [],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionIndexListMedioRecepcion()
    {
        $data = [];

        $modelMedios = CgMediosRecepcion::find()
            ->where(['estadoCgMedioRecepcion' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        foreach ($modelMedios as $row) {
            $data[] = array(
                "id" => (int) $row['idCgMedioRecepcion'],
                "val" => $row['nombreCgMedioRecepcion'],
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /* Listado de series a partir de la dependencia */
    public function actionIndexListSeries($request)
    {

        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        $idCgTipoRadicado = $request['idCgTipoRadicado'];
        $idDependencia    = $request['idTrdDepeUserTramitador'];
        $idRadiRadicado   = $request['idRadiRadicado'] ?? null;

        if(is_countable($idDependencia)){
            if(count($idDependencia) == 1) {
                if (is_string($idDependencia[0])) {
                    $idDependencia[0] = Yii::$app->user->identity->idGdTrdDependencia;
                }
            }
        }

        $currentIdGdTrdSerie = null;
        if ($idRadiRadicado) {
            $radicado = $this->findModel($idRadiRadicado);
            $currentIdGdTrdSerie = $radicado->idGdTrdSerie;
        }

        $modelRelation = GdTrdSeries::find()->select(['gdTrdSeries.idGdTrdSerie', 'gdTrdSeries.nombreGdTrdSerie']);
        $modelRelation = HelperQueryDb::getQuery('innerJoin', $modelRelation, 'gdTrd', ['gdTrdSeries' => 'idGdTrdSerie', 'gdTrd' => 'idGdTrdSerie']);

        if($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiSalida']){
            $modelRelation = HelperQueryDb::getQuery('innerJoin', $modelRelation, 'gdTrdDependencias', ['gdTrd' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);
            $modelRelation = $modelRelation->where(['or',
                ['gdTrdDependencias.idGdTrdDependencia' => $idDependencia],
                ['gdTrdDependencias.codigoGdTrdDepePadre' => $idDependencia],
            ]);
        } else {
            $modelRelation = $modelRelation->where(['gdTrd.idGdTrdDependencia' => $idDependencia]);
        }

        $modelRelation->groupBy(['gdTrdSeries.idGdTrdSerie', 'gdTrdSeries.nombreGdTrdSerie']);
        $modelRelation = $modelRelation->andWhere(['gdTrdSeries.estadoGdTrdSerie' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        $dataList = [];
        foreach ($modelRelation as $row) {

            $dataList[] = [
                'id'  => (int) $row['idGdTrdSerie'],
                'val' => $row['nombreGdTrdSerie'],
            ];
        }

        if ($currentIdGdTrdSerie) {
            $found = false;
            foreach ($dataList as $item) {
                if ($item['id'] === (int) $currentIdGdTrdSerie) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $currentSerie = GdTrdSeries::findOne($currentIdGdTrdSerie);
                if ($currentSerie) {
                    $dataList[] = [
                        'id'  => (int) $currentSerie->idGdTrdSerie,
                        'val' => $currentSerie->nombreGdTrdSerie,
                    ];
                }
            }
        }

        # Si la consulta no tiene configurada tipos documentales, muestra un mensaje de alerta.
        if(count($dataList) == 0 && ($idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) ) {

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'noTrdData')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);

        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataList' => $dataList, // Series
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /* Listado de subseries a partir de la dependencia */
    public function actionIndexListSubseries($request)
    {

        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        $idCgTipoRadicado = $request['idCgTipoRadicado'];
        $idDependencia    = $request['idTrdDepeUserTramitador'];
        $idGdTrdSerie     = $request['idGdTrdSerie'];
        $idRadiRadicado   = $request['idRadiRadicado'] ?? null;

        $currentIdGdTrdSubserie = null;
        if ($idRadiRadicado) {
            $radicado = $this->findModel($idRadiRadicado);
            $currentIdGdTrdSubserie = $radicado->idGdTrdSubserie;
        }

        $modelRelation = GdTrdSubseries::find()->select(['gdTrdSubseries.idGdTrdSubserie', 'gdTrdSubseries.nombreGdTrdSubserie']);
        $modelRelation = HelperQueryDb::getQuery('innerJoin', $modelRelation, 'gdTrd', ['gdTrdSubseries' => 'idGdTrdSubserie', 'gdTrd' => 'idGdTrdSubserie']);

        if($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiSalida']){
            $modelRelation = HelperQueryDb::getQuery('innerJoin', $modelRelation, 'gdTrdDependencias', ['gdTrd' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);
            $modelRelation = $modelRelation->where(['or',
                ['gdTrdDependencias.idGdTrdDependencia' => $idDependencia],
                ['gdTrdDependencias.codigoGdTrdDepePadre' => $idDependencia],
            ]);
        } else {
            $modelRelation = $modelRelation->where(['gdTrd.idGdTrdDependencia' => $idDependencia]);
        }

        $modelRelation = $modelRelation->andWhere(['gdTrd.idGdTrdSerie' => $idGdTrdSerie]);
        $modelRelation->groupBy(['gdTrdSubseries.idGdTrdSubserie', 'gdTrdSubseries.nombreGdTrdSubserie']);
        $modelRelation = $modelRelation->andWhere(['gdTrd.estadoGdTrd' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        $dataList = [];
        foreach ($modelRelation as $row) {

            $dataList[] = [
                'id'  => (int) $row['idGdTrdSubserie'],
                'val' => $row['nombreGdTrdSubserie'],
            ];
        }

        if ($currentIdGdTrdSubserie) {
            $found = false;
            foreach ($dataList as $item) {
                if ($item['id'] === (int) $currentIdGdTrdSubserie) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $currentSubserie = GdTrdSubseries::findOne($currentIdGdTrdSubserie);
                if ($currentSubserie) {
                    $dataList[] = [
                        'id'  => (int) $currentSubserie->idGdTrdSubserie,
                        'val' => $currentSubserie->nombreGdTrdSubserie,
                    ];
                }
            }
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataList' => $dataList, // Subseries
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /* Listado de tipos documentales dependiendo del tipo de radicado */
    public function actionIndexListTipoDocumental()
    {

        $jsonSend = Yii::$app->request->post('jsonSend');
        if (!empty($jsonSend)) {

            //*** Inicio desencriptación POST ***//
            $decrypted = HelperEncryptAes::decrypt($jsonSend, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];    
            } else {
                $request['idCgTipoRadicado'] = 1;
            }
        } else {
            $request['idCgTipoRadicado'] = 1;
        }

        $idGdTrdSerie    = $request['idGdTrdSerie'];
        $idGdTrdSubserie = $request['idGdTrdSubserie'];
        $idRadiRadicado  = $request['idRadiRadicado'] ?? null;

        $currentIdTrdTipoDocumental = null;
        if ($idRadiRadicado) {
            $radicado = $this->findModel($idRadiRadicado);
            $currentIdTrdTipoDocumental = $radicado->idTrdTipoDocumental;
        }

        $idCgTipoRadicado = $request['idCgTipoRadicado'];
        if ((int) $request['idTrdDepeUserTramitador'] != 0) {
            $idDependencia = $request['idTrdDepeUserTramitador'];
        } else {
            $idDependencia = Yii::$app->user->identity->idGdTrdDependencia;
        }


        if($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){
            $modelDocumentales = GdTrdTiposDocumentales::find()->select(['gdTrdTiposDocumentales.idGdTrdTipoDocumental', 'gdTrdTiposDocumentales.nombreTipoDocumental']);
            // $modelDocumentales = HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'gdTrd', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'gdTrd' => 'idGdTrdTipoDocumental']);
            $modelDocumentales = HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'cgTipoRadicadoDocumental', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'cgTipoRadicadoDocumental' => 'idGdTrdTipoDocumental']);
            // $modelDocumentales = $modelDocumentales->where(['gdTrd.idGdTrdDependencia' => $idDependencia]);
            $modelDocumentales = $modelDocumentales->groupBy(['gdTrdTiposDocumentales.idGdTrdTipoDocumental', 'gdTrdTiposDocumentales.nombreTipoDocumental']);
            $modelDocumentales = $modelDocumentales->all();

        }
        elseif($request['noSerie'] === true){
            $modelDocumentales = GdTrdTiposDocumentales::find()->select(['gdTrdTiposDocumentales.idGdTrdTipoDocumental', 'gdTrdTiposDocumentales.nombreTipoDocumental']);
            $modelDocumentales = $modelDocumentales->where(['gdTrdTiposDocumentales.estadoTipoDocumental' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
            $modelDocumentales = $modelDocumentales->all();
        }
        else{

            $modelDocumentales = GdTrdTiposDocumentales::find()->select(['gdTrdTiposDocumentales.idGdTrdTipoDocumental', 'gdTrdTiposDocumentales.nombreTipoDocumental']);
            $modelDocumentales = HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'gdTrd', ['gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental', 'gdTrd' => 'idGdTrdTipoDocumental']);

            if($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiSalida']){

                HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'gdTrdDependencias', ['gdTrd' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);

                $modelDocumentales = $modelDocumentales->where(['or',
                ['gdTrdDependencias.idGdTrdDependencia' => $idDependencia],
                ['gdTrdDependencias.codigoGdTrdDepePadre' => $idDependencia],
                ]);

            }else{

                $modelDocumentales = $modelDocumentales->where(['gdTrd.idGdTrdDependencia' => $idDependencia]);
            }

            if($idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['radiPqrs']){
                $modelDocumentales = $modelDocumentales->andWhere(['gdTrd.idGdTrdSerie' => $idGdTrdSerie]);
                $modelDocumentales = $modelDocumentales->andWhere(['gdTrd.idGdTrdSubserie' => $idGdTrdSubserie]);
            }

            $modelDocumentales->groupBy(['gdTrdTiposDocumentales.idGdTrdTipoDocumental', 'gdTrdTiposDocumentales.nombreTipoDocumental']);
            $modelDocumentales = $modelDocumentales->andWhere(['gdTrd.estadoGdTrd' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all();
        }

        # Si la consulta no tiene configurada tipos documentales, muestra un mensaje de alerta.
        if(count($modelDocumentales) == 0 && ($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']) ) {

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'noTrdData')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);

        }

        $dataDocumentales = [];
        foreach ($modelDocumentales as $row) {

            if($row->idGdTrdTipoDocumental === 0 && $row->nombreTipoDocumental == 'Sin tipo documental'){

                if($idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs'] || $idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiSalida']){
                    $dataDocumentales[] = array(
                        "id" => (int) $row['idGdTrdTipoDocumental'],
                        "val" => $row['nombreTipoDocumental'],
                    );
                }

            } else {
                $dataDocumentales[] = array(
                    "id" => (int) $row['idGdTrdTipoDocumental'],
                    "val" => $row['nombreTipoDocumental'],
                );
            }


        }

        if ($currentIdTrdTipoDocumental) {
            $found = false;
            foreach ($dataDocumentales as $item) {
                if ($item['id'] === (int) $currentIdTrdTipoDocumental) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $currentTipoDocumental = GdTrdTiposDocumentales::findOne($currentIdTrdTipoDocumental);
                if ($currentTipoDocumental) {
                    $dataDocumentales[] = [
                        'id'  => (int) $currentTipoDocumental->idGdTrdTipoDocumental,
                        'val' => $currentTipoDocumental->nombreTipoDocumental,
                    ];
                }
            }
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataDocumentales' => $dataDocumentales, // Tipos de Documentos
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

    /* Listado de clientes */
    public function actionListClientes($request)
    {
        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        $idCgTipoRadicado = $request['idCgTipoRadicado'];
        $radicacionEmail = $request['radicacionEmail'];

        /**
         * Validar en los tipos de radicados comunicación interna, la lista de destinatarios debería contener solo funcionarios NO clientes
         * Nota: No incluir dicho cambio para radicación mail
         */

        $modelClientes = [];
        if($idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['comunicacionInterna'] || $radicacionEmail == true){
            $modelClientes = Clientes::find()->all();
        }

        $modelUser = UserDetalles::find()
            ->where(['estadoUserDetalles' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        # Listado de clientes y funcionarios
        foreach ($modelClientes as $row) {
            $dataClientes[] = array(
                "id" => array( 'cliente' => (int) $row['idCliente'] ),
                "val" => $row['nombreCliente'] . ' - ' . $row['numeroDocumentoCliente'].' - (Cliente)',
            );
        }
        foreach ($modelUser as $row) {
            $dataClientes[] = array(
                "id" => array( 'user' => (int) $row['idUser'] ),
                "val" => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'] . ' - ' . $row['documento'].' - (Funcionario)',
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataClientes' => $dataClientes, // Listado de clientes
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

    /* Listado de clientes */
    public function actionListClientesNotEncrypt($request)
    {
        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        $idCgTipoRadicado = $request['idCgTipoRadicado'];
        $radicacionEmail = $request['radicacionEmail'];
        $consultarCliente = $request['searchClient'];
        $dataClientes = [];

        /**
         * Validar en los tipos de radicados comunicación interna, la lista de destinatarios debería contener solo funcionarios NO clientes
         * Nota: No incluir dicho cambio para radicación mail
         */

        $modelClientes = [];
        if($idCgTipoRadicado != Yii::$app->params['idCgTipoRadicado']['comunicacionInterna'] || $radicacionEmail == true){

            $modelClientes = Clientes::find()->where(['estadoCliente' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->andWhere(['or', [Yii::$app->params['like'], 'nombreCliente', $consultarCliente], [
                    Yii::$app->params['like'],
                    'numeroDocumentoCliente',
                    $consultarCliente
                ],])->limit(Yii::$app->params['limitRecordsSmall'])->all();
        }

        $modelUser = UserDetalles::find()
            ->where(['estadoUserDetalles' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andWhere([Yii::$app->params['like'], 'nombreUserDetalles', $consultarCliente])
            ->orWhere([Yii::$app->params['like'], 'apellidoUserDetalles', $consultarCliente])
            ->limit(Yii::$app->params['limitRecordsSmall'])
            ->all();

        # Listado de clientes y funcionarios
        foreach ($modelClientes as $row) {
            $dataClientes[] = array(
                "id" => array( 'cliente' => (int) $row['idCliente'] ),
                "val" => $row['nombreCliente'] . ' ' . $row['segundoNombreCliente'] . ' ' . $row['primerApellidoCliente'] . ' ' . $row['segundoApellidoCliente'] . ' - ' . $row['numeroDocumentoCliente'].' - (Cliente)',
            );
        }
        foreach ($modelUser as $row) {
            $dataClientes[] = array(
                "id" => array( 'user' => (int) $row['idUser'] ),
                "val" => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'] . ' - ' . $row['documento'].' - (Funcionario)',
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataClientes' => $dataClientes, // Listado de clientes
            'status' => 200,
        ];
        return $response;

    }

    /* Listados de los select del formulario de radicación */
    public function actionIndexGeneralFilingLists()
    {
        $dataMediosRecepcion = [];
        $dataRadicado = [];
        $dataDocumentales = [];
        $dataRadiUnico = [];

        $modelNumRadicados = RadiRadicados::find()
        ->select(['numeroRadiRadicado','idRadiRadicado','asuntoRadiRadicado'])
        ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
        ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'finalizado')])
        ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Archivado')])
        ->all();

        $modelClientes = Clientes::find()->all();

        $modelUser = UserDetalles::find()
            ->where(['estadoUserDetalles' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        $modelMedios = CgMediosRecepcion::find()
            ->where(['estadoCgMedioRecepcion' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        $modelRadicados = CgTiposRadicados::find();
            //->innerJoin('rolesTipoRadicado', 'cgTiposRadicados.idCgTipoRadicado = rolesTipoRadicado.idCgTipoRadicado');
        $modelRadicados = HelperQueryDb::getQuery('innerJoin', $modelRadicados, 'rolesTipoRadicado', ['cgTiposRadicados' => 'idCgTipoRadicado', 'rolesTipoRadicado' => 'idCgTipoRadicado']);
        $modelRadicados =  $modelRadicados->where(['rolesTipoRadicado.idRol' => Yii::$app->user->identity->idRol])
            ->Andwhere(['estadoCgTipoRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        $modelDocumentales = GdTrdTiposDocumentales::find();
            //->innerJoin('rolesTipoDocumental', 'gdTrdTiposDocumentales.idGdTrdTipoDocumental = rolesTipoDocumental.idGdTrdTipoDocumental')
        $modelDocumentales = HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'rolesTipoDocumental', ['rolesTipoDocumental' => 'idGdTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $modelDocumentales = $modelDocumentales->where(['rolesTipoDocumental.idRol' => Yii::$app->user->identity->idRol])->all();

        $modelNivelGeografico1 = NivelGeografico1::find()->where(["estadoNivelGeografico1" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        // $modelNivelGeografico2 = NivelGeografico2::find()->where(["estadoNivelGeografico2" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $modelNivelGeografico2 = [];
        //$modelNivelGeografico3 = NivelGeografico3::find()->where(["estadoNivelGeografico3" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $modelNivelGeografico3 = [];

        $modelTipoPersonal = TiposPersonas::find()
            ->where(['estadoPersona' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        foreach ($modelNumRadicados as $row) {
            $dataNumRadicados[] = array(
                "id" => (int) $row['idRadiRadicado'],
                "val" => $row['numeroRadiRadicado'] . ' - ' . $row['asuntoRadiRadicado'],
            );
        }

        foreach ($modelMedios as $row) {
            $dataMediosRecepcion[] = array(
                "id" => (int) $row['idCgMedioRecepcion'],
                "val" => $row['nombreCgMedioRecepcion'],
            );
        }

        foreach ($modelRadicados as $row) {
            $dataRadicado[] = array(
                "id" => (int) $row['idCgTipoRadicado'],
                "val" => $row['nombreCgTipoRadicado'],
            );
        }

        foreach ($modelRadicados as $row) {
            $dataRadiUnico[$row['codigoCgTipoRadicado']] = $row['unicoRadiCgTipoRadicado'];
        }

        foreach ($modelDocumentales as $row) {
            $dataDocumentales[] = array(
                "id" => (int) $row['idGdTrdTipoDocumental'],
                "val" => $row['nombreTipoDocumental'],
            );
        }

        # Listado de clientes y funcionarios
        foreach ($modelClientes as $row) {
            $dataClientes[] = array(
                "id" => array( 'cliente' => (int) $row['idCliente'] ),
                "val" => $row['nombreCliente'] . ' - ' . $row['numeroDocumentoCliente'].' - (Cliente)',
            );
        }
        foreach ($modelUser as $row) {
            $dataClientes[] = array(
                "id" => array( 'user' => (int) $row['idUser'] ),
                "val" => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'] . ' - ' . $row['documento'].' - (Funcionario)',
            );
        }

        $dataNivelGeografico1 = [];
        foreach ($modelNivelGeografico1 as $row) {
            $dataNivelGeografico1[] = array(
                "id" => (int) $row['nivelGeografico1'],
                "val" => $row['nomNivelGeografico1'],
            );
        }
        $dataNivelGeografico2 = [];
        foreach ($modelNivelGeografico2 as $row) {
            $dataNivelGeografico2[] = array(
                "id" => (int) $row['nivelGeografico2'],
                "val" => $row['nomNivelGeografico2'],
            );
        }
        $dataNivelGeografico3 = [];
        foreach ($modelNivelGeografico3 as $row) {
            $dataNivelGeografico3[] = array(
                "id" => (int) $row['nivelGeografico3'],
                "val" => $row['nomNivelGeografico3'],
            );
        }

        foreach ($modelTipoPersonal as $row) {
            $dataTipoPersonal[] = array(
                "id" => (int) $row['idTipoPersona'],
                "val" => $row['tipoPersona'],
            );
        }

        $dataUserLogin = [
            'id' => Yii::$app->user->identity->id,
            'idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia,
        ];

        # Se valida si el usuario logueado tiene permisos para actualizar el código SAP del cliente en el formulario de radicadión
        $permissionsUpdateSapCode = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsUpdateSapCode'], Yii::$app->user->identity->rol->rolesTiposOperaciones);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataUserLogin' => $dataUserLogin, //Data del usuario logueado
            'dataNumRadicados' => $dataNumRadicados ?? [],// Numeros de Radicados para select multiple
            'dataClientes' => $dataClientes ?? [], // Array Informacion del Cliente
            'dataMediosRecepcion' => $dataMediosRecepcion, // Tipos de medios de Recepcion
            'dataTipoPersonal' => $dataTipoPersonal, // Tipo de Persona
            'dataRadicado' => $dataRadicado, // Tipos de Radicado
            'dataRadiUnico' => $dataRadiUnico, // unico radicado
            'dataDocumentales' => $dataDocumentales, // Tipos de Documentos
            'dataNivelGeografico1' => $dataNivelGeografico1 ?? [], // Paises
            "dataNivelGeografico2" => $dataNivelGeografico2 ?? [], // Departamentos
            "dataNivelGeografico3" => $dataNivelGeografico3 ?? [], // Ciudades - municipios
            'permissionsUpdateSapCode' => $permissionsUpdateSapCode, // Permiso para actualizar código SAP
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /* Listados de los select del formulario de radicación */
    public function actionIndexGeneralFilingListsNotEncrypt()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        $dataMediosRecepcion = [];
        $dataRadicado = [];
        $dataDocumentales = [];
        $dataRadiUnico = [];
        $FlujoTrabajo = [];

        $modelNumRadicados = RadiRadicados::find()
        ->select(['numeroRadiRadicado','idRadiRadicado','asuntoRadiRadicado'])
        ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
        ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'finalizado')])
        ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Archivado')])
        ->orderBy(['idRadiRadicado' => SORT_DESC])
        ->limit(1000);
        //->all();

        $modelClientes = Clientes::find()->all();

        $modelUser = UserDetalles::find()
            ->where(['estadoUserDetalles' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        $modelMedios = CgMediosRecepcion::find()
            ->where(['estadoCgMedioRecepcion' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

        $modelRadicados = CgTiposRadicados::find();
            //->innerJoin('rolesTipoRadicado', 'cgTiposRadicados.idCgTipoRadicado = rolesTipoRadicado.idCgTipoRadicado');
        $modelRadicados = HelperQueryDb::getQuery('innerJoin', $modelRadicados, 'rolesTipoRadicado', ['cgTiposRadicados' => 'idCgTipoRadicado', 'rolesTipoRadicado' => 'idCgTipoRadicado']);
        $modelRadicados =  $modelRadicados->where(['rolesTipoRadicado.idRol' => Yii::$app->user->identity->idRol])
            ->Andwhere(['estadoCgTipoRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        
        $modelRadicadosDefinitivos = CgTiposRadicados::find();
            //->innerJoin('rolesTipoRadicado', 'cgTiposRadicados.idCgTipoRadicado = rolesTipoRadicado.idCgTipoRadicado');
        $modelRadicadosDefinitivos = HelperQueryDb::getQuery('innerJoin', $modelRadicadosDefinitivos, 'rolesTipoRadicado', ['cgTiposRadicados' => 'idCgTipoRadicado', 'rolesTipoRadicado' => 'idCgTipoRadicado']);
        $modelRadicadosDefinitivos =  $modelRadicadosDefinitivos->where(['rolesTipoRadicado.idRol' => Yii::$app->user->identity->idRol])
            ->Andwhere(['estadoCgTipoRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->Andwhere(['radicadoDefinitivo' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        $modelWorkflows = WfWorkflow::find()->where(['estadoWfWorkflow' => Yii::$app->params['statusTodoText']['Activo']])->all();

        $modelWorkflows = WfWorkflow::find()->where(['estadoWfWorkflow' => Yii::$app->params['statusTodoText']['Activo']])->all();

        $modelDocumentales = GdTrdTiposDocumentales::find();
            //->innerJoin('rolesTipoDocumental', 'gdTrdTiposDocumentales.idGdTrdTipoDocumental = rolesTipoDocumental.idGdTrdTipoDocumental')
        $modelDocumentales = HelperQueryDb::getQuery('innerJoin', $modelDocumentales, 'rolesTipoDocumental', ['rolesTipoDocumental' => 'idGdTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $modelDocumentales = $modelDocumentales->where(['rolesTipoDocumental.idRol' => Yii::$app->user->identity->idRol])->all();

        $modelNivelGeografico1 = NivelGeografico1::find()->where(["estadoNivelGeografico1" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        // $modelNivelGeografico2 = NivelGeografico2::find()->where(["estadoNivelGeografico2" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $modelNivelGeografico2 = [];
        //$modelNivelGeografico3 = NivelGeografico3::find()->where(["estadoNivelGeografico3" => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();
        $modelNivelGeografico3 = [];

        $modelTipoPersonal = TiposPersonas::find()
            ->where(['estadoPersona' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all();

        foreach ($modelNumRadicados->asArray()->each(10) as $row) {
            $dataNumRadicados[] = array(
                "id" => (int) $row['idRadiRadicado'],
                "val" => $row['numeroRadiRadicado'] . ' - ' . $row['asuntoRadiRadicado'],
            );
        }

        foreach ($modelMedios as $row) {
            $dataMediosRecepcion[] = array(
                "id" => (int) $row['idCgMedioRecepcion'],
                "val" => $row['nombreCgMedioRecepcion'],
            );
        }

        foreach ($modelRadicados as $row) {
            $dataRadicado[] = array(
                "id" => (int) $row['idCgTipoRadicado'],
                "val" => $row['nombreCgTipoRadicado'],
            );
        }

        $dataRadicadoDefinitivo = [];
        foreach ($modelRadicadosDefinitivos as $row) {
            $dataRadicadoDefinitivo[] = array(
                "id" => (int) $row['idCgTipoRadicado'],
                "val" => $row['nombreCgTipoRadicado'],
            );
        }

        foreach ($modelWorkflows as $flujo) {
            $FlujoTrabajo[] = array(
                "id" => (int) $flujo['idWfWorkflow'],
                "val" => $flujo['identificadorWfWorkflow'],
            );
        }

        foreach ($modelRadicados as $row) {
            $dataRadiUnico[$row['codigoCgTipoRadicado']] = $row['unicoRadiCgTipoRadicado'];
        }

        foreach ($modelDocumentales as $row) {
            $dataDocumentales[] = array(
                "id" => (int) $row['idGdTrdTipoDocumental'],
                "val" => $row['nombreTipoDocumental'],
            );
        }

        # Listado de clientes y funcionarios
        foreach ($modelClientes as $row) {
            $dataClientes[] = array(
                "id" => array( 'cliente' => (int) $row['idCliente'] ),
                "val" => $row['nombreCliente'] . ' - ' . $row['numeroDocumentoCliente'].' - (Cliente)',
            );
        }
        foreach ($modelUser as $row) {
            $dataClientes[] = array(
                "id" => array( 'user' => (int) $row['idUser'] ),
                "val" => $row['nombreUserDetalles'].' '.$row['apellidoUserDetalles'] . ' - ' . $row['documento'].' - (Funcionario)',
            );
        }

        $dataNivelGeografico1 = [];
        foreach ($modelNivelGeografico1 as $row) {
            $dataNivelGeografico1[] = array(
                "id" => (int) $row['nivelGeografico1'],
                "val" => $row['nomNivelGeografico1'],
            );
        }
        $dataNivelGeografico2 = [];
        foreach ($modelNivelGeografico2 as $row) {
            $dataNivelGeografico2[] = array(
                "id" => (int) $row['nivelGeografico2'],
                "val" => $row['nomNivelGeografico2'],
            );
        }
        $dataNivelGeografico3 = [];
        foreach ($modelNivelGeografico3 as $row) {
            $dataNivelGeografico3[] = array(
                "id" => (int) $row['nivelGeografico3'],
                "val" => $row['nomNivelGeografico3'],
            );
        }

        foreach ($modelTipoPersonal as $row) {
            $dataTipoPersonal[] = array(
                "id" => (int) $row['idTipoPersona'],
                "val" => $row['tipoPersona'],
            );
        }
        $TrdViaticos = [
            'serie' => Yii::$app->params['TrdViaticos']['serie'],
            'subserie' => Yii::$app->params['TrdViaticos']['subserie'],
        ];

        $dataUserLogin = [
            'id' => Yii::$app->user->identity->id,
            'idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia,
        ];

        # Se valida si el usuario logueado tiene permisos para actualizar el código SAP del cliente en el formulario de radicadión
        $permissionsUpdateSapCode = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsUpdateSapCode'], Yii::$app->user->identity->rol->rolesTiposOperaciones);

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataUserLogin' => $dataUserLogin, //Data del usuario logueado
            'dataNumRadicados' => $dataNumRadicados ?? [],// Numeros de Radicados para select multiple
            'dataClientes' => $dataClientes ?? [], // Array Informacion del Cliente
            'dataMediosRecepcion' => $dataMediosRecepcion, // Tipos de medios de Recepcion
            'dataTipoPersonal' => $dataTipoPersonal, // Tipo de Persona
            'dataRadicado' => $dataRadicado, // Tipos de Radicado
            'dataRadiUnico' => $dataRadiUnico, // unico radicado
            'dataDocumentales' => $dataDocumentales, // Tipos de Documentos
            'dataNivelGeografico1' => $dataNivelGeografico1 ?? [], // Paises
            "dataNivelGeografico2" => $dataNivelGeografico2 ?? [], // Departamentos
            "dataNivelGeografico3" => $dataNivelGeografico3 ?? [], // Ciudades - municipios
            'permissionsUpdateSapCode' => $permissionsUpdateSapCode, // Permiso para actualizar código SAP'
            'dataRadicadoDefinitivo' =>  $dataRadicadoDefinitivo,           
            'workflow' => $FlujoTrabajo,
            'dataViaticos' => $TrdViaticos,
            'status' => 200,
        ];
        return $response;
    }

    public function actionIndexListFlujos()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        $valoresFlujos = [];
        $FlujoTrabajo = [];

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

            $modelFlujosTipo = WfTipoRadicado::findAll(['idCgTipoRadicado' => $request['idCgTipoRadicado']]);
            foreach($modelFlujosTipo as $key => $val){
                $modelWorkflows = WfWorkflow::find()
                ->where(['estadoWfWorkflow' => Yii::$app->params['statusTodoText']['Activo']])
                ->andWhere(['IN', 'idWfWorkflow', $val['idWfWorkflow']])
                ->one();

                if (!is_null($modelWorkflows)) {
                    $FlujoTrabajo[] = array(
                        "id" => (int) $modelWorkflows->idWfWorkflow,
                        "val" => $modelWorkflows->identificadorWfWorkflow,
                    );
                }
            }         

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'workflow' => $FlujoTrabajo,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionVerificarCorreoCliente()
    {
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

            $user = User::find()
                ->where(['email' => $request['correoElectronicoCliente']])
                ->andWhere(['<>', 'idUserTipo', Yii::$app->params['tipoUsuario']['Externo']])
                ->one();

            if (!is_null($user)) {

                $email = $user->email;

                if($email!=''){

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'emailAnotherFuncionario'),
                        'data' => ['available' => false, 'correoElectronicoCliente' => ''],
                        'status' => 200,
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }

            }
           
            $cliente = Clientes::find()->where(['correoElectronicoCliente' => $request['correoElectronicoCliente']])->one();

            if (isset($cliente)) {

                $correo = $cliente->correoElectronicoCliente;

                if($correo!=''){

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'emailAnotherClient'),
                        'data' => ['available' => false, 'correoElectronicoCliente' => $request['correoElectronicoCliente']],
                        'status' => 200,
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }

            }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => ['available' => true],
                'status' => 200,
            ];

            return HelperEncryptAes::encrypt($response, true);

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

    public function actionVerificarIdentificacionCliente()
    {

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

            if ($request['numeroDocumentoCliente'] != '0000') {
               
           

                $cliente = Clientes::find()->where(['numeroDocumentoCliente' => $request['numeroDocumentoCliente']])->one();

                if (isset($cliente)) {

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'identificationAnother'),
                        'data' => ['available' => false, 'numeroDocumentoCliente' => $request['numeroDocumentoCliente']],
                        'status' => 200,
                    ];

                    return HelperEncryptAes::encrypt($response, true);
                }

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => ['available' => true],
                    'status' => 200,
                ];

                return HelperEncryptAes::encrypt($response, true);
                
            }else{

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => ['available' => true],
                    'status' => 200,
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

    public function actionNivelGeografico1()
    {
        //*** Fin desencriptación POST ***//
        $dataNivelGeografico1 = [];
        $modelNivelGeografico1 = NivelGeografico1::find()
        ->where(["estadoNivelGeografico1" => CgEstados::getCodigoEstado('statusTodoText', 'activo') ])
        ->orderBy(['nomNivelGeografico1' => SORT_ASC])
        ->all();

        foreach ($modelNivelGeografico1 as $row) {
            $dataNivelGeografico1[] = array(
                "id" => (int) $row['nivelGeografico1'],
                "val" => $row['nomNivelGeografico1'],
            );
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'dataNivelGeografico1' => $dataNivelGeografico1 ?? [],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);

    }

    public function actionNivelGeografico2()
    {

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
            $dataNivelGeografico2 = [];
            $modelNivelGeografico2 = NivelGeografico2::find()
            ->where(["estadoNivelGeografico2" => CgEstados::getCodigoEstado('statusTodoText', 'activo') ])
            ->andWhere(['IN', 'idNivelGeografico1', $request['idNivelGeografico1'] ])
            ->orderBy(['nomNivelGeografico2' => SORT_ASC])
            ->all();

            foreach ($modelNivelGeografico2 as $row) {
                $dataNivelGeografico2[] = array(
                    "id" => (int) $row['nivelGeografico2'],
                    "val" => $row['nomNivelGeografico2'],
                );
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'dataNivelGeografico2' => $dataNivelGeografico2 ?? [],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionNivelGeografico3()
    {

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

            $dataNivelGeografico3 = [];
            $modelNivelGeografico3 = NivelGeografico3::find()
            ->where(["estadoNivelGeografico3" => CgEstados::getCodigoEstado('statusTodoText', 'activo') ])
            ->andWhere(['IN', 'idNivelGeografico2', $request['idNivelGeografico2'] ])
            ->orderBy(['nomNivelGeografico3' => SORT_ASC])
            ->all();

            foreach ($modelNivelGeografico3 as $row) {
                $dataNivelGeografico3[] = array(
                    "id" => (int) $row['nivelGeografico3'],
                    "val" => $row['nomNivelGeografico3'],
                );
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'dataNivelGeografico3' => $dataNivelGeografico3 ?? [],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionDatosFlujo(){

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

            if(isset($request['workflow'])){

                if($request['workflow'] == true) {
                    $flujo = WfNodo::findOne(['idWfWorkflowNodo' => $request['idworkflow'], 'identificadorWfNodo' => 'Crear Radicado']);

                    if($flujo){
                        $wfResponsables = WfResponsables::findOne(['idWfNodo' => $flujo->idWfNodo]);

                        $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $wfResponsables->wfDependenciaTramitador]);
                        $dataGdTrdDependenciaDefault = $modelDependencia->idGdTrdDependencia;

                        $funcionarios = UserDetalles::findOne(['idUser' => $wfResponsables->wfUsuarioTramitador]);
                        $datafuncionarioDefault = $funcionarios->idUser;
                    }

                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'funcionariosdefault' => $datafuncionarioDefault ?? '',
                'dependenciasdefault' => $dataGdTrdDependenciaDefault ?? '',
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

    }

    public function actionFuncionariosRadicado()
    {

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
            $users = [];
            $codigoTipoRadicado = CgTiposRadicados::findOne(['idCgTipoRadicado' => $request['idCgTipoRadicado']]);

            # Si es diferente al tipo radicado Entrada y Pqrs mostrará solo el usuario logueado, de lo contrario muestra los usuarios segun la dependencia tramitadora.
            if(
                $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiEntrada'] &&
                $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs'] &&
                $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiSalida'] &&
                $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['comunicacionInterna']
            ){
                $funcionarios = UserDetalles::find()
                    ->select(['userDetalles.idUser', 'userDetalles.nombreUserDetalles', 'userDetalles.apellidoUserDetalles', 'userDetalles.cargoUserDetalles']);
                $funcionarios = HelperQueryDb::getQuery('innerJoin', $funcionarios, 'user', ['userDetalles' => 'idUser', 'user' => 'id']);
                $funcionarios = HelperQueryDb::getQuery('innerJoin', $funcionarios, 'gdTrdDependencias', ['user' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);
                //grupos de usuarios
                $groupUser = UserDetalles::find()
                    ->select(['userDetalles.idUser', 'userDetalles.nombreUserDetalles', 'userDetalles.apellidoUserDetalles', 'userDetalles.cargoUserDetalles']);
                $groupUser = HelperQueryDb::getQuery('innerJoin', $groupUser, 'cgTiposGruposUsuarios', ['userDetalles' => 'idUser', 'cgTiposGruposUsuarios' => 'idUser']);
                foreach ($request['idTrdDepeUserTramitador'] as $idDependencias) {
                    $separar = explode("/", $idDependencias);
                    if(count($separar) == 1) {
                        $users = array_merge($users, $funcionarios->Where(['user.idGdTrdDependencia' => $idDependencias])->andWhere(['user.status' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all());
                    } else {
                        $usuarios = $groupUser->Where(['cgTiposGruposUsuarios.idCgGrupoUsuarios' => (int)$separar[1]])->all();
                        $us = [];
                        foreach ($usuarios as $usuario) {
                            if(!in_array($usuario, $users)) {
                                $us[] = $usuario;
                            }
                        }
                        $users = array_merge($users, $us);
                    }
                }
            } else {
                $funcionarios = UserDetalles::find()
                    ->select(['userDetalles.idUser', 'userDetalles.nombreUserDetalles', 'userDetalles.apellidoUserDetalles', 'userDetalles.cargoUserDetalles']);
                $funcionarios = HelperQueryDb::getQuery('innerJoin', $funcionarios, 'user', ['userDetalles' => 'idUser', 'user' => 'id']);
                $funcionarios = HelperQueryDb::getQuery('innerJoin', $funcionarios, 'gdTrdDependencias', ['user' => 'idGdTrdDependencia', 'gdTrdDependencias' => 'idGdTrdDependencia']);
                //grupos de usuarios
                $groupUser = UserDetalles::find()
                    ->select(['userDetalles.idUser', 'userDetalles.nombreUserDetalles', 'userDetalles.apellidoUserDetalles', 'userDetalles.cargoUserDetalles']);
                $groupUser = HelperQueryDb::getQuery('innerJoin', $groupUser, 'cgTiposGruposUsuarios', ['userDetalles' => 'idUser', 'cgTiposGruposUsuarios' => 'idUser']);

                if($request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiSalida'] && $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['comunicacionInterna']) {

                    if(is_array($request['idTrdDepeUserTramitador'])){
                        foreach ($request['idTrdDepeUserTramitador'] as $idDependencias) {
                            $separar = explode("/", $idDependencias);
                            if(count($separar) == 1) {
                                $users = array_merge($users, $funcionarios->Where(['user.idGdTrdDependencia' => $idDependencias, 'userDetalles.prioritarioUserDetalles' => 10])->andWhere(['user.status' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all());
                            } else {
                                $usuarios = $groupUser->Where(['cgTiposGruposUsuarios.idCgGrupoUsuarios' => (int)$separar[1]])->all();
                                $us = [];
                                foreach ($usuarios as $usuario) {
                                    if(!in_array($usuario, $users)) {
                                        $us[] = $usuario;
                                    }
                                }
                                $users = array_merge($users, $us);
                            }
                        }
                        $datafuncionarios[] = array(
                            "id" => "todos",
                            "val" => "todos los funcionarios",
                        );
                    }

                } else {
                    $users = array_merge($users, $funcionarios->Where(['user.id' => Yii::$app->user->identity->id])->andWhere(['user.status' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->all());
                }
            }
            $codigoTipoRadicado = $codigoTipoRadicado['codigoCgTipoRadicado'];
            if (isset($users)) {
                foreach ($users as $row) {
                    $datafuncionarios[] = array(
                        "id" => (int) $row['idUser'],
                        "val" => $row['nombreUserDetalles'] . ' ' . $row['apellidoUserDetalles'] . ' - ' . $row['cargoUserDetalles'],
                    );
                }
            } else {
                $datafuncionarios[] = array(
                    "id" => "",
                    "val" => Yii::t('app', 'noDependenciesFound'),
                );
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'funcionarios' => $datafuncionarios ?? [],
                'codiTipoRadicado' => $codigoTipoRadicado ?? 0,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionDependenciasRadicado()
    {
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
            $codigoTipoRadicado = 0;    $dataGdTrdDependenciasTemp = [];

            // Si el tipo de radicado es entrada se deben traer todas las dependencias siempre y cuando exista registro
            // en la tabla trd y se encuentre activa para esa dependencia.
            if (!empty($request['idGdTrdTipoDocumental']) && !empty($request['idCgTipoRadicado'])) {

                $idGdTrdTipoDocumental = $request["idGdTrdTipoDocumental"];

                $codigoTipoRadicado = CgTiposRadicados::findOne(['idCgTipoRadicado' => $request['idCgTipoRadicado']]);

                # Si el tipo de radicado es diferente a entrada y pqrs solo se debe listar la dependencia a la que pertenece el usuario
                if($request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiEntrada']
                    && $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs'])
                { // Diferente de entrada y pqrs

                    $GdTrdDependenciasAll =   [];
                    $relatedDependency =   [];
                    $unrelatedDependency =   [];

                    $GdTrdDependencias = GdTrdDependencias::find();
                        //->innerJoin('gdTrd', 'gdTrdDependencias.idGdTrdDependencia = gdTrd.idGdTrdDependencia')
                        $GdTrdDependencias = HelperQueryDb::getQuery('innerJoin', $GdTrdDependencias, 'gdTrd', ['gdTrdDependencias' => 'idGdTrdDependencia', 'gdTrd' => 'idGdTrdDependencia']);
                        $GdTrdDependencias =  $GdTrdDependencias->where(['gdTrdDependencias.idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia])
                    ->all();

                } else {
                    # Si es tipo radicado es entrada o pqrs, muestra primero las dependencias activas que se relaciona con el tipo documental, y luego muestra las demás

                    $GdTrdDependencias =   [];

                    # Consulta de dependencias que se relacionan con el tipo documental
                    $relatedDependency = GdTrdDependencias::find();
                        $relatedDependency = HelperQueryDb::getQuery('leftJoin', $relatedDependency, 'gdTrd', ['gdTrdDependencias' => 'idGdTrdDependencia', 'gdTrd' => 'idGdTrdDependencia']);
                        $relatedDependency = $relatedDependency->where(['gdTrd.estadoGdTrd' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                        $relatedDependency = $relatedDependency->andWhere(['gdTrdDependencias.estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                        $relatedDependency = $relatedDependency->andWhere(['gdTrd.idGdTrdTipoDocumental' => $idGdTrdTipoDocumental])
                    ->all();

                    # Consulta de dependencias que no se relacionan con el tipo documental
                    $unrelatedDependency = GdTrdDependencias::find();
                        $unrelatedDependency = HelperQueryDb::getQuery('leftJoin', $unrelatedDependency, 'gdTrd', ['gdTrdDependencias' => 'idGdTrdDependencia', 'gdTrd' => 'idGdTrdDependencia']);
                        $unrelatedDependency = $unrelatedDependency->where(['gdTrd.estadoGdTrd' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                        $unrelatedDependency = $unrelatedDependency->andWhere(['gdTrdDependencias.estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                        $unrelatedDependency = $unrelatedDependency->andWhere(['<>', 'gdTrd.idGdTrdTipoDocumental', $idGdTrdTipoDocumental])
                    ->all();

                    # Consulta de dependencias faltantes que no se relacionan con la TRD
                    $GdTrdDependenciasAll =   GdTrdDependencias::find()
                        ->where(['estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->all();
                }

                $codigoTipoRadicado = $codigoTipoRadicado['codigoCgTipoRadicado'];

                $gruposUsiarios = CgGruposUsuarios::findAll(["estadoCgGrupoUsuarios" => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

                # Se valida cada consulta del modelo y se organiza el listado dependiendo del tipo radicado
                if (isset($GdTrdDependencias) || isset($relatedDependency) || isset($unrelatedDependency) ) {

                    foreach ($GdTrdDependencias as $key => $row) {
                        $dataGdTrdDependenciasTemp[$row['idGdTrdDependencia']] = array(
                            "id" => (int) $row['idGdTrdDependencia'],
                            "val" => $row['nombreGdTrdDependencia'] . ' - ' . $row['codigoGdTrdDependencia'],
                        );
                    }

                    foreach ($relatedDependency as $key => $row) {
                        $dataGdTrdDependenciasTemp[$row['idGdTrdDependencia']] = array(
                            "id" => (int) $row['idGdTrdDependencia'],
                            "val" => $row['nombreGdTrdDependencia'] . ' - ' . $row['codigoGdTrdDependencia'],
                        );
                    }

                    foreach ($unrelatedDependency as $key => $row) {
                        $dataGdTrdDependenciasTemp[$row['idGdTrdDependencia']] = array(
                            "id" => (int) $row['idGdTrdDependencia'],
                            "val" => $row['nombreGdTrdDependencia'] . ' - ' . $row['codigoGdTrdDependencia'],
                        );
                     }

                    if(count($GdTrdDependenciasAll) > 0){
                        foreach($GdTrdDependenciasAll as $key => $row){
                            $dataGdTrdDependenciasTemp[$row['idGdTrdDependencia']] = array(
                                "id" => (int) $row['idGdTrdDependencia'],
                                "val" => $row['nombreGdTrdDependencia'] . ' - ' . $row['codigoGdTrdDependencia'],
                            );
                        }
                    }

                    foreach($dataGdTrdDependenciasTemp as $key => $row){
                        $dataGdTrdDependencias[] = array(
                            "id" => (int) $row['id'],
                            "val" => $row['val']
                        );
                    }

                    // if($gruposUsiarios){
                    //     foreach ($gruposUsiarios as $group){
                    //         $dataGdTrdDependencias[] = array(
                    //             "id" => (int) $group->idCgGrupoUsuarios,
                    //             "val" => "Grupo de usuarios: ". $group->nombreCgGrupoUsuarios
                    //         );
                    //     }
                    // }
                } else {

                    $dataGdTrdDependencias[] = array(
                        "id" => "",
                        "val" => Yii::t('app', 'noDependenciesFound'),
                    );
                }

            }else{

                if(!empty($request['idCgTipoRadicado'])){
                    $codigoTipoRadicado = CgTiposRadicados::findOne(['idCgTipoRadicado' => $request['idCgTipoRadicado']]);
                    $codigoTipoRadicado = $codigoTipoRadicado['codigoCgTipoRadicado'];
                }

                $dataGdTrdDependencias = [];

                # Consulta de dependencias faltantes que no se relacionan con la TRD
                if($request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiEntrada'] && $request['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                    $GdTrdDependenciasAll =   GdTrdDependencias::find()
                    ->where(['estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->andWhere(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia])
                    ->all();
                } else {
                    $GdTrdDependenciasAll =   GdTrdDependencias::find()
                        ->where(['estadoGdTrdDependencia' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                        ->all();
                    $gruposUsiarios = CgGruposUsuarios::findAll(["estadoCgGrupoUsuarios" => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

                    if($gruposUsiarios){
                        foreach ($gruposUsiarios as $group){
                            $dataGdTrdDependencias[] = array(
                                "id" => (int) $group->idCgGrupoUsuarios,
                                "val" => "Grupo de usuarios: ". $group->nombreCgGrupoUsuarios
                            );
                        }
                    }

                }
                foreach($GdTrdDependenciasAll as $row){
                    $dataGdTrdDependencias[] = array(
                        "id" => (int) $row['idGdTrdDependencia'],
                        "val" => $row['nombreGdTrdDependencia'] . ' - ' . $row['codigoGdTrdDependencia']
                    );
                }
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'dependencias' => $dataGdTrdDependencias ?? [],
                'codiTipoRadicado' => $codigoTipoRadicado,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionVencimientoRadicado()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');

        if (!empty($jsonSend)) {

            //*** Inicio desencriptación POST ***//U2FsdGVkX1+xaTt20oM3tiXPBxFFakyilO1Y49nSSQzI3tPV1DbSbVqbKWAkxYKv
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


            if(isset($request['tipoInput']) && $request['tipoInput'] == 'select'){
                $request['diasRestantes'] = '';
            }

            $fechaCreacion = null;
            if(isset($request['fechaDocumentoRadiRadicado'])){
                $fechaCreacion =  date("d-m-Y", strtotime($request['fechaDocumentoRadiRadicado']));
            }

            if(empty($request['fechaDocumentoRadiRadicado'])){
                $request['fechaDocumentoRadiRadicado'] = 0;
            }
            
            $dependencia = []; $usuario = [];
            if($request['workflow'] == true) {
                if ($request['idworkflow'] != '') {
                    $flujo = WfWorkflow::findOne(['idWfWorkflow' => $request['idworkflow']]);
                    $request['diasRestantes'] = $flujo->diasTerminoWfWorkflow;

                    $modelNodo = WfNodo::findOne(['idWfWorkflowNodo' => $flujo->idWfWorkflow, 'identificadorWfNodo' => 'Crear Radicado']);
                    if(!empty($modelNodo)) {
                        $responsable = WfResponsables::findOne(['idWfWorkflow' => $flujo->idWfWorkflow, 'idWfNodo' =>$modelNodo->idWfNodo]);
                        array_push($dependencia, $responsable->wfDependenciaTramitador);
                        array_push($usuario, $responsable->wfUsuarioTramitador);
                    }
                }
            }

            $calcularfechaVencimiento = self::calcularfechaVencimiento($request['idGdTrdTipoDocumental'],$request['diasRestantes'], $fechaCreacion);

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'fechaVencimientoRadiRadicados' => $calcularfechaVencimiento['fechaVencimientoRadiRadicados'] ?? Yii::t('app', 'specifyingDate'),
                'diasRestantes' => $calcularfechaVencimiento['diasRestantes'],
                'dependencia' => $dependencia,
                'usuario' => $usuario,
                'status' => 200,
            ];

            //return $response;
            return HelperEncryptAes::encrypt($response, true);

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

    # Adicionar dias termino en fecha vencimiento de radicado
    public function actionDiasTerminoRespuestaParcial()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');

        if (!empty($jsonSend)) {

            //*** Inicio desencriptación POST ***//U2FsdGVkX1+xaTt20oM3tiXPBxFFakyilO1Y49nSSQzI3tPV1DbSbVqbKWAkxYKv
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

            $dias = null;
            $fechaCreacion = null;

            if(isset($request['diasNuevoTermino'])){
                $dias = $request['diasNuevoTermino'];
            }
            
            if(isset($request['fechaVencimientoRadicado'])){
                $fechaCreacion =  date("d-m-Y", strtotime($request['fechaVencimientoRadicado']));
            }

            // Retorna una fecha apartir de dias adicionales al termino 
            $fecha = self::formatoFechaVencimiento($fechaCreacion, $dias);

            // Cambia formato al front de D-M-Y a Y-M-D
            $fechaFormteada = date("Y-m-d", strtotime($fecha['formatoBaseDatos']));
            $fecha['formatoBaseDatos'] = $fechaFormteada;

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'fechas' => $fecha,
                'status' => 200,
            ];

            //return $response;
            return HelperEncryptAes::encrypt($response, true);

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

    /* Información de los remitentes destinatarios, si es un cliente o funcionario */
    public function actionDestinatario()
    {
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

            $dataClientes = [];

            if(isset($request['idcliente'])){

                // Este foreach re estrucutra la información del $request NO ELIMINAR ya que el frontend envia al mismo servicio en formas diferentes para consultar la información
                foreach($request['idcliente'] as $key => $idRemitente){
                    // Verifica
                    if( is_string($key) ){
                        $request['idcliente'][0][$key] = $idRemitente;
                        unset($request['idcliente'][$key]);
                        break;
                    }
                }

                $configNivelGeograficoPais = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoPais'])->value;
                $configNivelGeograficoPaisExplode = explode('|', $configNivelGeograficoPais);
                $configNivelGeograficoDepartamento = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoDepartamento'])->value;
                $configNivelGeograficoDepartamentoExplode = explode('|', $configNivelGeograficoDepartamento);
                $configNivelGeograficoMunicipio = ngConfigs::findOne(['name' => 'ConfigNivelGeograficoMunicipio'])->value;
                $configNivelGeograficoMunicipioExplode = explode('|', $configNivelGeograficoMunicipio);

                // Realisa la busqueda de los remitentes
                $i = 0;
                foreach($request['idcliente'] as $key => $idRemitente){

                    // Se valida si el remitente es cliente o el usuario ya segun como corresponda se va a una tabla o a otra
                    if ( isset($idRemitente['cliente']) ) {

                        $modelClientes = Clientes::find()->where(['idCliente' => $idRemitente['cliente']])->one();

                        $dataClientes[$i] = [
                            "isCiudadano" => false,

                            "nombreCliente" => $modelClientes['nombreCliente'],
                            "segundoNombreCliente" => $modelClientes['segundoNombreCliente'],
                            "primerApellidoCliente" => $modelClientes['primerApellidoCliente'],
                            "segundoApellidoCliente" => $modelClientes['segundoApellidoCliente'],
                            "numeroDocumentoCliente" => $modelClientes['numeroDocumentoCliente'],
                            "direccionCliente" => $modelClientes['direccionCliente'],
                            "idNivelGeografico1" => $modelClientes['idNivelGeografico1'],
                            "idNivelGeografico2" => $modelClientes['idNivelGeografico2'],
                            "idNivelGeografico3" => $modelClientes['idNivelGeografico3'],
                            "correoElectronicoCliente" => ($modelClientes['correoElectronicoCliente'] != 'sin informacion') ? $modelClientes['correoElectronicoCliente'] : "",
                            "telefonoCliente" => $modelClientes['telefonoCliente'],
                            "idTipoPersona" => $modelClientes['idTipoPersona'],
                            "codigoSap" => $modelClientes['codigoSap'],
                            "idCliente" => array( 'cliente' => $modelClientes['idCliente'] ),
                        ];

                        /** Validar si es un ciudadano */
                        $modelClienteCiudadano = ClientesCiudadanosDetalles::find()->where(['idCliente' => $idRemitente['cliente']])->one();
                        if ($modelClienteCiudadano != null) {
                            $dataClientes[$i]['isCiudadano'] = true;

                            $dataClientes[$i]['generoClienteCiudadanoDetalle'] = $modelClienteCiudadano['generoClienteCiudadanoDetalle'];
                            $dataClientes[$i]['rangoEdadClienteCiudadanoDetalle'] = $modelClienteCiudadano['rangoEdadClienteCiudadanoDetalle'];
                            $dataClientes[$i]['vulnerabilidadClienteCiudadanoDetalle'] = $modelClienteCiudadano['vulnerabilidadClienteCiudadanoDetalle'];
                            $dataClientes[$i]['etniaClienteCiudadanoDetalle'] = $modelClienteCiudadano['etniaClienteCiudadanoDetalle'];
                        }
                        $i++;

                    } else if(isset($idRemitente['user'])) {

                        $modelUser = UserDetalles::find()->where(['idUser' => $idRemitente['user']])->one();

                        # Se obtiene los ids de cada Tabla
                        $tipoPersona = TiposPersonas::findOne(['tipoPersona' => 'Funcionario']);
                        $geografico1 = NivelGeografico1::findOne(['nomNivelGeografico1' => $configNivelGeograficoPaisExplode[1]]);
                        $geografico2 = NivelGeografico2::findOne(['nomNivelGeografico2' => $configNivelGeograficoDepartamentoExplode[1]]);
                        $geografico3 = NivelGeografico3::findOne(['nomNivelGeografico3' => $configNivelGeograficoMunicipioExplode[1]]);

                        $explodeNombre = explode(' ', $modelUser->nombreUserDetalles);
                        $explodeApellido = explode(' ', $modelUser->apellidoUserDetalles);

                        if(count($explodeNombre) > 0){
                            if(isset($explodeNombre[1])){
                                $primernombre = $explodeNombre[0];
                                $nombreSegundo = $explodeNombre[1];
                            }else{
                                $primernombre = $explodeNombre[0];
                                $nombreSegundo = '';
                            }
                        }else{
                            $primernombre = $modelUser->nombreUserDetalles;
                            $nombreSegundo = '';
                        }

                        if(count($explodeApellido) > 0){
                            if(isset($explodeApellido[1])){
                                $primerapellido = $explodeApellido[0];
                                $segundoapellido = $explodeApellido[1];
                            }else{
                                $primerapellido = $explodeApellido[0];
                                $segundoapellido = '';
                            }
                        }else{
                            $primerapellido = $modelUser->apellidoUserDetalles;
                            $segundoapellido = '';
                        }

                        $dataClientes[$i] = [
                            "isCiudadano" => false,

                            "nombreCliente" => $primernombre,
                            "segundoNombreCliente" => $nombreSegundo,
                            "primerApellidoCliente" => $primerapellido,
                            "segundoApellidoCliente" =>  $segundoapellido,

                            "numeroDocumentoCliente" => $modelUser->documento,
                            "direccionCliente" => $modelUser->user->gdTrdDependencia->nombreGdTrdDependencia,
                            "idNivelGeografico1" => $geografico1->nivelGeografico1, //Colombia
                            "idNivelGeografico2" => $geografico2->nivelGeografico2, //'Cundinamarca'
                            "idNivelGeografico3" => $geografico3->nivelGeografico3, //'Bogota D.C'
                            "correoElectronicoCliente" => $modelUser->user->email,
                            "telefonoCliente" => '',
                            "codigoSap" => '',
                            "idTipoPersona" => $tipoPersona->idTipoPersona, //funcionario
                            "idCliente" => array( 'user' => $modelUser['idUser'] ),
                        ];
                        $i++;

                    }
                }

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    "modelClientes" => $dataClientes,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            else{

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion') . ', ' . Yii::t('app', 'usuarioNoExiste'),
                    'data' => [],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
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

    /** Funcion para obtener las transacciones a ignorar por radicado */
    public static function getIgnoreTransactions($ignoreTransacions, $permissionVoBo, $isUserJefe, $infoRadicado, $escenario = 'unknown')
    {
        $ignoreTransacions[] = 'correspondenceMatch';       # combinar correspondencia
        $ignoreTransacions[] = 'signDocument';              # firmar documento
        $ignoreTransacions[] = 'archiveFiling';             # archivar radicado
        $ignoreTransacions[] = 'publishDocument';           # publicar documento
        $ignoreTransacions[] = 'deleteDocument';            # eliminar documento 

        if($escenario == 'update'){
            $ignoreTransacions[] = 'edit';                  # editar
        }

        /* No mostrar el boton de excluir expediente en el index */ 
        if($escenario != 'view'){
            $ignoreTransacions[] = 'excludeTheFile';        # excluir radicado del expediente
            $ignoreTransacions[] = 'includeInFile';         # incluir radicado en expediente
        }

        /** Transacciones a ignorar cuando el radicado es temporal */
        if ($infoRadicado['isRadicado'] == false || $infoRadicado['isRadicado'] == 0) {

            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'printStickers';          # impriir etiqueta
            $ignoreTransacions[] = 'sendMail';               # respuesta por correo
            $ignoreTransacions[] = 'annulationRequest';      # solicitar anulación
            $ignoreTransacions[] = 'annulationApproval';     # aceptar anulación
            $ignoreTransacions[] = 'refusalAnnulation';      # rechazar anulación
            $ignoreTransacions[] = 'delivered';              # devolver radicado
            $ignoreTransacions[] = 'shipping';               # envio de radicado
            $ignoreTransacions[] = 'returnDelivery';         # devolver envio
            $ignoreTransacions[] = 'finalizeFiling';         # finalizar radicado
            $ignoreTransacions[] = 'correspondenceTemplate'; # plantilla correspondencia
            $ignoreTransacions[] = 'shippingReady';          # listo para enviar
            $ignoreTransacions[] = 'archiveFiling';          # archivar radicado
            $ignoreTransacions[] = 'publishDocument';        # publicar documento
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta
            $ignoreTransacions[] = 'deleteDocument';            # eliminar documento 
            $ignoreTransacions[] = 'trasladoCompetencia';   # traslado por competencia
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial            
        }

        /** Transacciones a ignorar cuando el radicado es inactivo */
        if ($infoRadicado['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) {

            $ignoreTransacions[] = 'discardConsecutive';     # descartar radicado
            $ignoreTransacions[] = 'edit';                   # editar
            $ignoreTransacions[] = 'printStickers';          # impriir etiqueta
            $ignoreTransacions[] = 'sendMail';               # respuesta por correo
            $ignoreTransacions[] = 'schedule';               # agendar radicado
            $ignoreTransacions[] = 'send';                   # reasignar radicado
            $ignoreTransacions[] = 'annulationRequest';      # solicitar anulación
            $ignoreTransacions[] = 'attachment';             # carga anexos
            $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
            $ignoreTransacions[] = 'copyInformaded';         # copiar a informados
            $ignoreTransacions[] = 'voboRequest';            # solicitud de visto bueno
            $ignoreTransacions[] = 'vobo';                   # aprobar visto bueno
            $ignoreTransacions[] = 'returnFiling';           # devolver radicado
            $ignoreTransacions[] = 'finalizeFiling';         # finalizar radicado
            $ignoreTransacions[] = 'correspondenceTemplate'; # plantilla correspondencia
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'loadFormat';             # cargar plantilla
            $ignoreTransacions[] = 'downloadDocumentPackage';# descargar paquete de documentos
            $ignoreTransacions[] = 'shippingReady';          # listo para enviar
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
            $ignoreTransacions[] = 'withdrawal';
            $ignoreTransacions[] = 'excludeTheFile';         # excluir radicado del expediente
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta
            $ignoreTransacions[] = 'loadDocumentRadicado';   # skinascan
            $ignoreTransacions[] = 'trasladoCompetencia';   # traslado por competencia
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial 

            /** Nuevas transacciones a validar y a restringir */
            $ignoreTransacions[] = 'proyeccionDocumento';   # Proyección del documento     
            $ignoreTransacions[] = 'quickResponse';       # Respuesta rapida
        }

        /** Si el radicado ya esta finalizado */
        if ($infoRadicado['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'finalizado')) {

            $ignoreTransacions[] = 'edit';                   # editar
            $ignoreTransacions[] = 'printStickers';          # impriir etiqueta
            $ignoreTransacions[] = 'sendMail';               # respuesta por correo
            $ignoreTransacions[] = 'schedule';               # agendar radicado
            $ignoreTransacions[] = 'send';                   # reasignar radicado
            $ignoreTransacions[] = 'annulationRequest';      # solicitar anulación
            $ignoreTransacions[] = 'attachment';             # carga anexos
            $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
            $ignoreTransacions[] = 'copyInformaded';         # copiar a informados
            $ignoreTransacions[] = 'voboRequest';            # solicitud de visto bueno
            $ignoreTransacions[] = 'vobo';                   # aprobar visto bueno
            $ignoreTransacions[] = 'returnFiling';           # devolver radicado
            $ignoreTransacions[] = 'finalizeFiling';         # finalizar radicado
            $ignoreTransacions[] = 'correspondenceTemplate'; # plantilla correspondencia
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'loadFormat';             # cargar plantilla
            $ignoreTransacions[] = 'downloadDocumentPackage';# descargar paquete de documentos
            $ignoreTransacions[] = 'shippingReady';          # listo para enviar
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
            $ignoreTransacions[] = 'withdrawal';
            $ignoreTransacions[] = 'excludeTheFile';         # excluir radicado del expediente
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta
            $ignoreTransacions[] = 'loadDocumentRadicado';   # skinascan
            $ignoreTransacions[] = 'trasladoCompetencia';   # traslado por competencia
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial   

            /** Nuevas transacciones a validar y a restringir */
            $ignoreTransacions[] = 'proyeccionDocumento';   # Proyección del documento
            $ignoreTransacions[] = 'quickResponse';       # Respuesta rapida
        }

        /**
         * Si el radicado NO tiene tipo documental
         * Solo podrá editar, ver y crear.
         * Solo el raicado de tipo
         */
        if ($infoRadicado['idTrdTipoDocumental'] == '0'){

            $ignoreTransacions[] = 'printStickers';          # impriir etiqueta
            $ignoreTransacions[] = 'sendMail';               # respuesta por correo
            $ignoreTransacions[] = 'schedule';               # agendar radicado
            $ignoreTransacions[] = 'send';                   # reasignar radicado
            $ignoreTransacions[] = 'annulationRequest';      # solicitar anulación
            $ignoreTransacions[] = 'attachment';             # carga anexos
            $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
            $ignoreTransacions[] = 'copyInformaded';         # copiar a informados
            $ignoreTransacions[] = 'voboRequest';            # solicitud de visto bueno
            $ignoreTransacions[] = 'vobo';                   # aprobar visto bueno
            $ignoreTransacions[] = 'returnFiling';           # devolver radicado
            $ignoreTransacions[] = 'finalizeFiling';         # finalizar radicado
            $ignoreTransacions[] = 'correspondenceTemplate'; # plantilla correspondencia
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'loadFormat';             # cargar plantilla
            $ignoreTransacions[] = 'downloadDocumentPackage';# descargar paquete de documentos
            $ignoreTransacions[] = 'shippingReady';          # listo para enviar
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
            $ignoreTransacions[] = 'withdrawal';
            $ignoreTransacions[] = 'excludeTheFile';         # excluir radicado del expediente
            $ignoreTransacions[] = 'loadDocumentRadicado';   # skinascan
            $ignoreTransacions[] = 'trasladoCompetencia';   # traslado por competencia
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial    
            
            /** Nuevas transacciones a validar y a restringir */
            $ignoreTransacions[] = 'proyeccionDocumento';   # Proyección del documento
            $ignoreTransacions[] = 'quickResponse';       # Respuesta rapida
        }

        /**
        * Validar si la transacción esta en estado de devuelto al ciudadano
        */
        if ($infoRadicado['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'DevueltoAlCiudadano')) {
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
        }

        /**
        * Validar si el radicado esta en estado Respuesta Parcial ó si ya dio respuesta y esta en estado Activo con documento 
        * principal firmado el radicado para excluir transacción
        */
        if ($infoRadicado['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'RespuestaParcial')){
            $ignoreTransacions[] = 'respuestaParcial'; 
        } 
        elseif($infoRadicado['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'Activo')){
            $mainDocumentSign = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal', 'idRadiRadicado'])
                ->where(['IN', 'idRadiRadicado', $infoRadicado['idRadiRadicado']])
                ->andWhere(['or',
                    ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['Firmado']],
                    ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['FirmadoFisicamente']],
                    ['estadoRadiDocumentoPrincipal' => Yii::$app->params['statusDocsPrincipales']['firmadoDigitalmente']]
                ])
                ->andWhere(['=', 'extensionRadiDocumentoPrincipal', 'pdf'])
            ->one(); 

            // Valida si encuentra documento principal firmado y estado es activo
            if(!empty($mainDocumentSign)){
                $ignoreTransacions[] = 'respuestaParcial';
            }
        }

        /**
        * Validar si la transacción esta en estado de devuelto al ciudadano
        */
        if($infoRadicado['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs']){
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
            $ignoreTransacions[] = 'withdrawal';
            $ignoreTransacions[] = 'reactivarRadicado';            # eliminar documento 
        }

        /**
         * Validar transacciones a excluir si el usuario Logueado NO es el dueño del radicado
        */

        # Consulta la información del usuario logueado
        $modelUser = User::findOne(['id' => Yii::$app->user->identity->id]);

        $userres = RadiResponsables::findOne(['idRadiRadicado'=> $infoRadicado['idRadiRadicado'], 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);

        if (empty($userres)) {
            $ignoreTransacions[] = 'edit';                   # editar
            $ignoreTransacions[] = 'returnPqrToCitizen';     # devolver radicado pqrs
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'returnFiling';           # devolver radicado
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta
            $ignoreTransacions[] = 'trasladoCompetencia';   # traslado por competencia
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial   

            /** Nuevas transacciones a validar y a restringir */
            $ignoreTransacions[] = 'proyeccionDocumento';   # Proyección del documento
            $ignoreTransacions[] = 'quickResponse';       # Respuesta rapida

            if ($escenario == 'update') {
                if ($infoRadicado['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiEntrada']
                    && $infoRadicado['idCgTipoRadicado'] != Yii::$app->params['idCgTipoRadicado']['radiPqrs'])
                {
                    $ignoreTransacions[] = 'attachment';
                    $ignoreTransacions[] = 'attachmentMain';
                    $ignoreTransacions[] = 'loadFormat';
                    $ignoreTransacions[] = 'printStickers';
                }

            } else {

                /** Validar si el usuario logueado es tramitador o informado */
                $radiInformados = RadiInformados::find()
                    ->select(['idRadiInformado']) // Para que la consulta pese menos
                    ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])
                    ->andWhere(['idUser' => Yii::$app->user->identity->id])
                    ->limit(1) // Para que la consulta pese menos
                ->one();

                if ($radiInformados == null) {

                    $ignoreTransacions[] = 'downloadDocumentPackage';

                    /** Validación para tipo usuario "Ventanilla" sea el dueño del radicado o no lo sea,
                    * va aparecer el boton de imprimir sticker, en radicado 'ENTRADA Y PQRS'.
                    **/
                    if( $modelUser->idUserTipo != Yii::$app->params['tipoUsuario']['Ventanilla de Radicación'])
                    {
                        $ignoreTransacions[] = 'printStickers';
                        $ignoreTransacions[] = 'attachment';
                        $ignoreTransacions[] = 'attachmentMain';
                        $ignoreTransacions[] = 'loadFormat';
                    }

                    //$ignoreTransacions[] = 'printStickers';
                }
                /** Validar si el usuario logueado es tramitador o informado */
            }

            $ignoreTransacions[] = 'schedule';               # agendar radicado
            $ignoreTransacions[] = 'send';                   # reasignar radicado
            $ignoreTransacions[] = 'annulationRequest';      # solicitar anulación
            $ignoreTransacions[] = 'discardConsecutive';     # descartar radicado
            $ignoreTransacions[] = 'voboRequest';            # solicitud de visto bueno
            $ignoreTransacions[] = 'vobo';                   # aprobar visto bueno
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'finalizeFiling';         # finalizar radicado
            $ignoreTransacions[] = 'sendMail';               # respuesta por correo
            $ignoreTransacions[] = 'shippingReady';          # listo para enviar
            $ignoreTransacions[] = 'excludeTheFile';         # excluir radicado del expediente
            $ignoreTransacions[] = 'correspondenceTemplate'; # plantilla correspondencia
            $ignoreTransacions[] = 'loadFormat';             # cargar plantilla
            $ignoreTransacions[] = 'downloadDocumentPackage';# descargar paquete de documentos
            $ignoreTransacions[] = 'withdrawal';

            if($modelUser->idUserTipo != Yii::$app->params['tipoUsuario']['Ventanilla de Radicación']){
                $ignoreTransacions[] = 'copyInformaded';         # copiar a informados
                $ignoreTransacions[] = 'printStickers';          # impriir etiqueta
                $ignoreTransacions[] = 'attachment';             # carga anexos
                $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
                $ignoreTransacions[] = 'loadDocumentRadicado';   # skinascan
            }
        }
        
        /** Validar si un radicado ya fue incluido en un expediente */
        $modelInclusionExpediente = GdExpedientesInclusion::find()
            ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])
        ->one();

        if(!empty($modelInclusionExpediente)){

            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta

            # Si el expediente no esta activo no aparece la acción de excluir expediente
            $modelExpedient = GdExpedientes::findOne(['estadoGdExpediente' => CgEstados::getCodigoEstado('statusTodoText', 'activo'), 'idGdExpediente' => $modelInclusionExpediente->idGdExpediente]);

            if(is_null($modelExpedient)){
                $ignoreTransacions[] = 'excludeTheFile';
                $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta
            }

        } else {
            $ignoreTransacions[] = 'excludeTheFile';
        }
        /**
         * funcionalidad para mostrar el botón respuesta parcial si el radicado tiene
         * una plantilla previa y se encuentra en la vista de radicado en el front
         */
        $plantilla = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
            ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])
            ->limit(1)
        ->one();
        
        if(!empty($plantilla)){
            $ignoreTransacions[] = 'respuestaParcial';      # respuesta parcial
        }

        /**
         * Validar si el radicado posee una plantilla cargada con combinacion de correspondencia
         */
        # Plantillas con combinación de correspondencia
        $plantillaCorrespondencia = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
            ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado'], 'imagenPrincipalRadiDocumento' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->limit(1)
        ->one();

        # Plantillas SIN combinación de correspondencia
        $plantillaSinCorrespondencia = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
            ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado'], 'imagenPrincipalRadiDocumento' => CgEstados::getCodigoEstado('statusTodoText', 'inactivo')])
            ->limit(1)
        ->one();

        # Plantillas Firmadas
        // Valida que se tenga documento firmado en estado diferente de respuesta parcial
        $plantillaFirmada = null;;
        if ($infoRadicado['estadoRadiRadicado']  !== CgEstados::getCodigoEstado('statusTodoText','RespuestaParcial')){
            $plantillaFirmada = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
                ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])
                ->andWhere(['or',
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')],
                ])
                ->limit(1)
            ->one();
        }
            
        # Plantillas Firmadas
        $plantillaFirmaEnProceso = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
            ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado'], 'estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesandoFirma')])
            ->limit(1)
        ->one();

        # Anexos cargados
        $anexo = (int) RadiDocumentos::find()->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])->count();

        if ($anexo > 0) {
            $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
        } elseif ($anexo == 0) {
            $ignoreTransacions[] = 'attachment';             # carga anexos
        }

        if ($plantillaCorrespondencia == null && $plantillaSinCorrespondencia == null) {
            //$ignoreTransacions[] = 'annulationRequest';
            //$ignoreTransacions[] = 'copyInformaded';
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'excludeTheFile';         # excluir radicado del expediente
        }

        /** Si el radicado es nuevo */
        if ($plantillaCorrespondencia == null && $plantillaSinCorrespondencia == null && $anexo == 0) {
            $ignoreTransacions[] = 'voboRequest';            # solicitud de visto bueno
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
        }

        if ($plantillaFirmada == null && $anexo == 0) {
            $ignoreTransacions[] = 'downloadDocumentPackage'; // Radicado sin documentos a descargar
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
        }

        if ($plantillaFirmada != null || $plantillaFirmaEnProceso != null) {

            $ignoreTransacions[] = 'loadFormat';             # cargar plantilla
            $ignoreTransacions[] = 'includeInFile';          # incluir radicado en expediente
            $ignoreTransacions[] = 'noResponseRequired';     # no requiere respuesta

            if (in_array($infoRadicado['idCgTipoRadicado'], [Yii::$app->params['idCgTipoRadicado']['radiEntrada'], Yii::$app->params['idCgTipoRadicado']['radiSalida']])) {
                $ignoreTransacions[] = 'attachment';             # carga anexos
                $ignoreTransacions[] = 'attachmentMain';         # carga primer anexo
            }
        }

        if( in_array($infoRadicado['idCgTipoRadicado'], [Yii::$app->params['idCgTipoRadicado']['radiEntrada'], Yii::$app->params['idCgTipoRadicado']['radiPqrs']]) ) {
            if ($plantillaFirmada != null || ($plantillaFirmaEnProceso == null && $plantillaCorrespondencia == null)) {
                $ignoreTransacions[] = 'discardConsecutive';
            }
        } else {
            if ((boolean) $infoRadicado['isRadicado'] == true) {
                $ignoreTransacions[] = 'discardConsecutive';
            }
        }

        /**
         * Validar si el radicado puede enviar respuesta por correo
         ** Aplica cuando el radicado tenga anexos o plantillas Firmadas.... Si tiene plantillas, debe tener por lo menos una plantilla firmada
         ** opcion1 Solo cuando tenga anexos y no plantillas
         ** opcion2 Cuando tenga plantillas firmadas. (al menos una). y no tenga anexos
         ** opcion3 Cuando tenga plantillas firmadas. (al menos una). y tenga anexos
         */
        if (
            ($anexo == 0 && $plantillaCorrespondencia == null && $plantillaSinCorrespondencia == null) ||
            ( ($plantillaCorrespondencia != null || $plantillaSinCorrespondencia != null) &&  $plantillaFirmada == null )
        )
        {
            $ignoreTransacions[] = 'sendMail';
        }

        if (!in_array('shippingReady', $ignoreTransacions)) {
            /** Validar si el radicado tiene un documento firmado */
            if ($plantillaFirmada == null) {
                $ignoreTransacions[] = 'shippingReady';
            }
        }

        /** Validar si al radicado se le puede realizar una solicitud de anulacion */
        if (!in_array('annulationRequest', $ignoreTransacions)) {
            $radiRadicadoAnulado = RadiRadicadoAnulado::find()->select(['idRadiRadicadoAnulado'])
                ->where(['idRadicado' => $infoRadicado['idRadiRadicado']])
                ->andWhere(['or',
                    ['idEstado' => CgEstados::getCodigoEstado('statusAnnulationText', 'SolicitudAnulacion')],
                    ['idEstado' => CgEstados::getCodigoEstado('statusAnnulationText', 'AceptacionAnulacion')]
                ])->limit(1)
            ->one();
            if ($radiRadicadoAnulado != null) {
                $ignoreTransacions[] = 'annulationRequest';
            }
        }
        /** Fin Consultar si al radicado se le puede realizar una solicitud de anulacion */

        /**
         * Validar que el radicado Puede realizar aprobación de visto bueno
         */
        if (!in_array('vobo', $ignoreTransacions)) {
            $modelTransacionVoBo = CgTransaccionesRadicados::find()->select(['idCgTransaccionRadicado'])->where(['actionCgTransaccionRadicado' =>'voboRequest'])->one();

            # Consultando en el log  del radicado si tiene una solicitud de VoBo
            $modelRadiLogVoBo = RadiLogRadicados::find()
                ->select(['idRadiLogRadicado']) // Para que la consulta pese menos
                ->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])
                ->andWhere(['idTransaccion' => $modelTransacionVoBo['idCgTransaccionRadicado']])
                ->limit(1) // Para que la consulta pese menos
            ->one();

            if ($modelRadiLogVoBo == null || $permissionVoBo == false || $isUserJefe == false || ($plantillaCorrespondencia == null && $plantillaSinCorrespondencia == null && $anexo == 0)) {
                $ignoreTransacions[] = 'vobo';                   # aprobar visto bueno
            }
        }

        /**
         * Validar si el radicado puede finalizar el trámite
         */
        if (!in_array('finalizeFiling', $ignoreTransacions)) {
            $gdExpedientesInclusion = GdExpedientesInclusion::find()->select(['idGdExpedienteInclusion'])->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])->one();
            $infoRadicado = RadiRadicados::find()->select('idRadiRadicadoPadre, user_idTramitadorOld, user_idCreador')->where(['idRadiRadicado' => $infoRadicado['idRadiRadicado']])->one();

            if ($gdExpedientesInclusion == null || ($anexo == 0 && $plantillaCorrespondencia == null && $infoRadicado == null)) {
                $ignoreTransacions[] = 'finalizeFiling';
            }
        }

        /*
        * Se valida si el usuario tiene registro de usuario anterior
        */
        if ($infoRadicado['user_idTramitadorOld'] == null) {
            $ignoreTransacions[] = 'returnFiling';
        }

        return $ignoreTransacions;
    }

    public function actionRadiMultiAcciones()
    {

        $jsonSend = Yii::$app->request->post('jsonSend');

        if (true) {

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

            # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
            $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);
            # Se valida si el usuario logueado es de tipo JEFE
            $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

            $dataSelected = $request['event'];
            $arrayCgTiposRadicados = [];
            $count = 1;
            $module = 'unknown';  //Variable que determina mostrar u ocultar la transaccion en un determinado modulo

            $ignoreTransacions = []; // Array de transacciones a ignorar
            if (isset($request['module'])) {
                if ($request['module'] == 'view') {
                    $ignoreTransacions[] = 'view';
                    $module = 'view';
                }
            }

            // Información del radicado seleccionado
            $dataRadicadosSelected = [];

            foreach($dataSelected as $key  => $rowDataSelected){

                $idRadiRadicado = RadiRadicados::find()->select(['idRadiRadicado', 'user_idCreador', 'user_idTramitadorOld', 'idCgTipoRadicado', 'estadoRadiRadicado', 'idTrdTipoDocumental', 'numeroRadiRadicado', 'isRadicado', 'esMasivoRadiRadicado'])->where(['idRadiRadicado' => $rowDataSelected['id']])->one();
                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $idRadiRadicado->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                $dataRadicadosSelected[] = $idRadiRadicado;

                // se valida que el radicado no sea creado por radiación masiva
                if($idRadiRadicado->esMasivoRadiRadicado == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')){
                    $notificacionGet = HelperWorkflow::getSiguienteTransaccion($idRadiRadicado);
                    if(!empty($notificacionGet)) {
                        $notificacion[] = $notificacionGet;
                    }
                }

                /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
                /* Si $module != 'view' oculta la transacción */
                $ignoreTransacions = self::getIgnoreTransactions($ignoreTransacions, $permissionVoBo, $isUserJefe, $idRadiRadicado, $module);

                $CgTiposRadicados = CgTiposRadicados::find()->where(['idCgTipoRadicado' => $idRadiRadicado['idCgTipoRadicado']])->one();

                // armar array de tipos de radicados
                $arrayRadiRadicado[] = ['idCgTipoRadicado' =>  $CgTiposRadicados['idCgTipoRadicado']];

                $arrayTipoRadi[$CgTiposRadicados['idCgTipoRadicado']] = ['idCgTipoRadicado' => $CgTiposRadicados['idCgTipoRadicado'],'codigoCgTipoRadicado' =>  $CgTiposRadicados['codigoCgTipoRadicado']];

                # Se agrega mensaje alerta cuando el radicado ENTRADA y PQRSD tiene 'Sin tipo documental'
                if (!empty($userresponsable)
                    && $idRadiRadicado->idTrdTipoDocumental  == '0'
                    && ($idRadiRadicado->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada']
                    || $idRadiRadicado->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs'])) {

                    $notificacion[] =  [
                        'message' => Yii::t('app', 'messageSinTipoDoc',[
                            'numFile' => $idRadiRadicado->numeroRadiRadicado,
                        ]),
                        'type' => 'danger'
                    ];
                }
            }

            // tipo de radicado y cuantas veces se repite
            foreach($arrayTipoRadi as $keyTipo => $valueTipo){
                for($i=0; $i<count($arrayRadiRadicado)-1; $i++){

                    if($arrayTipoRadi[$keyTipo]['idCgTipoRadicado'] == $arrayRadiRadicado[$i+1]['idCgTipoRadicado']){
                        $count++;
                    }
                }

                $arrayCgTiposRadicados[$keyTipo] = [
                    'idCgTipoRadicado' => $valueTipo['idCgTipoRadicado'],
                    'codigoCgTipoRadicado' => $valueTipo['codigoCgTipoRadicado'],
                    'count' => $count
                ];
                $count = 0;
            }

            $radicadoTransacciones = self::radicadoTransacciones($arrayCgTiposRadicados,true, $ignoreTransacions);
            // return $radicadoTransacciones;
            $radicadoTransaccionesEnd = $radicadoTransacciones;

            // Si es un radicado se valida que tenga documentos en proceso de firma física
            // para retornar el botón de descarga de etiqueta externa
            $procesoActivoFirmaFisica = false;
            $firmadoFisicamente = false;
            $modelRadicadoHijo = null;

            if(count($dataSelected) === 1) {
                foreach($dataSelected as $key => $rowDataSelected) {
                    // Consulta de los documentos por el id del radicado
                    $radiDocumentos = RadiDocumentosPrincipales::find()->where(['idRadiRadicado' => $rowDataSelected['id']])->all();
                    foreach($radiDocumentos as $keyDoc => $radiDocumento) {
                        // Si existe un documento en proceso de firma física
                        // Se retorna true y se detienen los ciclos de foreach
                        if($radiDocumento->estadoRadiDocumentoPrincipal === CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesoFirmaFisica')) {
                            $procesoActivoFirmaFisica = true;
                            break;
                        }

                        if($radiDocumento->estadoRadiDocumentoPrincipal === CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')) {
                            $firmadoFisicamente = true;
                            break;
                        }
                    }

                    if($procesoActivoFirmaFisica || $firmadoFisicamente) {
                        break;
                    }
                }
            }

            // Si hay un documento en procesod de firma física
            if($procesoActivoFirmaFisica || $firmadoFisicamente) {
                // Consulta de operaciones por el id del rol
                $operacionesRoles = RolesOperaciones::find();
                $operacionesRoles = HelperQueryDb::getQuery('innerJoin', $operacionesRoles, 'rolesTiposOperaciones', ['rolesOperaciones' => 'idRolOperacion', 'rolesTiposOperaciones' => 'idRolOperacion']);
                $operacionesRoles = $operacionesRoles->where(['rolesTiposOperaciones.idRol' => Yii::$app->user->identity->idRol])->all();

                foreach($operacionesRoles as $operacionRol) {
                    foreach(Yii::$app->params['transaccionMostrarConfigManual'] as $key => $transaccion) {
                        if($operacionRol->nombreRolOperacion == $transaccion['route']) {
                            array_push($radicadoTransacciones, Yii::$app->params['transaccionMostrarConfigManual'][$key]);
                        }
                    }
                }

                $radicadoTransaccionesNew = [];
                foreach(Yii::$app->params['deleteTransacciones']['procesoFirmaFisica'] as $deleteTransacciones) {
                    foreach($radicadoTransacciones as $key => $radiTransaccion) {
                        if($deleteTransacciones['route'] !== $radiTransaccion['route']) {
                            $radicadoTransaccionesNew[] = $radiTransaccion;
                        }
                    }
                }

                $radicadoTransaccionesEnd = $radicadoTransaccionesNew;
            }

            if($firmadoFisicamente) {
                $radicadoTransaccionesNew = [];
                foreach(Yii::$app->params['deleteTransacciones']['procesoFirmaFisica'] as $deleteTransacciones) {
                    foreach($radicadoTransacciones as $key => $radiTransaccion) {
                        if($deleteTransacciones['route'] !== $radiTransaccion['route']) {
                            $radicadoTransaccionesNew[] = $radiTransaccion;
                        }
                    }
                }

                $radicadoTransaccionesEnd = $radicadoTransaccionesNew;
            }

            // Valida el botón de incluir en expediente
            $responseValidateButtonIncluirExpediente = $this->validateButtonIncluirExpedienteAndAttach($dataRadicadosSelected, $radicadoTransaccionesEnd);
            $responseValidandoBotonDetalleResoluciones = $this->validandoBotonDetalleResoluciones($arrayRadiRadicado, $responseValidateButtonIncluirExpediente);
            
            
            //trae la opcion de carga de anexos masivos
            $rolOperacionAnexoMasivo = RolesOperaciones::find()->where(['aliasRolOperacion' => 'Carga de anexos masivo'])->one();
           
            $transaccionCargaAnexosMasivos = RolesTiposOperaciones::find()->where([
                'idRolOperacion' => $rolOperacionAnexoMasivo->idRolOperacion,
                'idRol' => Yii::$app->user->identity->rol->idRol
                ])->one();
            
            if(!empty($transaccionCargaAnexosMasivos)){
                $cargaMasivaAnexos = CgTransaccionesRadicados::find()->where(['actionCgTransaccionRadicado' => 'cargaMasivaAnexos'])->one();
                $responseValidandoBotonDetalleResoluciones[] = [
                    'route' => $cargaMasivaAnexos->rutaAccionCgTransaccionRadicado,
                    'action' => $cargaMasivaAnexos->actionCgTransaccionRadicado,
                    'title' => $cargaMasivaAnexos->titleCgTransaccionRadicado,
                    'icon' => $cargaMasivaAnexos->iconCgTransaccionRadicado,
                    'data' => ''
                ];
            }

            $responseValidaActosAdministrativosTransacciones = $this->validaActosAdministrativosTransacciones($dataRadicadosSelected, $responseValidandoBotonDetalleResoluciones);
            
            //return $responseValidandoBotonDetalleResoluciones;
            //die(error_log(json_encode($responseValidandoBotonDetalleResoluciones)));

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'OK',
                'dataTransacciones' => $responseValidaActosAdministrativosTransacciones,
                'status' => 200,
                'messageButton' => $notificacion ?? [],  //Notificación cuando el radicado tiene 'Sin tipo documental'
                'firmaFisica' => ($procesoActivoFirmaFisica || $firmadoFisicamente) ? true : false
            ];
            return HelperEncryptAes::encrypt($response, true);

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

    public function actionRadiMultiAccionesNull()
    {
        $jsonSend = Yii::$app->request->post('jsonSend');
        //return $jsonSend;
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
                //return HelperEncryptAes::encrypt($response, true);
            }

            $transacciones = [];
            $transacciones[] = [ 'icon' => 'add', 'title' => 'Agregar', 'action' => 'add', 'data' => ''];
            $transacciones[] = [ 'icon' => 'qr_code', 'title' => 'Firmar documento', 'action' => 'signDocument', 'data' => ''];
            
            $rolOperacionAnexoMasivo = RolesOperaciones::find()->where(['aliasRolOperacion' => 'Carga de anexos masivo'])->one();
           
            $transaccionCargaAnexosMasivos = RolesTiposOperaciones::find()->where([
                'idRolOperacion' => $rolOperacionAnexoMasivo->idRolOperacion,
                'idRol' => Yii::$app->user->identity->rol->idRol
                ])->one();
            
            if(!empty($transaccionCargaAnexosMasivos)){
                $cargaMasivaAnexos = CgTransaccionesRadicados::find()->where(['actionCgTransaccionRadicado' => 'cargaMasivaAnexos'])->one();
                $transacciones[] = [
                    'action' => $cargaMasivaAnexos->actionCgTransaccionRadicado,
                    'title' => $cargaMasivaAnexos->titleCgTransaccionRadicado,
                    'icon' => $cargaMasivaAnexos->iconCgTransaccionRadicado,
                    'data' => ''
                ];
            }
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'OK',
                'dataTransacciones' => $transacciones,
                'status' => 200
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

    public function validandoBotonDetalleResoluciones($tipoRadicado, $transaccionesActivas)
    {
        if (count($tipoRadicado) === 1) {
            $modelCgGeneral = CgGeneral::find()
                ->where(['estadoCgGeneral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->one();

            if ($tipoRadicado[0]['idCgTipoRadicado'] === $modelCgGeneral->resolucionesIdCgGeneral) {
                array_push($transaccionesActivas, Yii::$app->params['transaccionMostrarConfigManual']['detalleResolucion']);
            }
            array_push($transaccionesActivas, Yii::$app->params['transaccionMostrarConfigManual']['workflow']);
        }

        return $transaccionesActivas;
    }

    public function validateButtonIncluirExpedienteAndAttach($dataRadicados, $transaccionesActivas)
    {
        $retornarBoton = true;
        $actionAttachment = false;
        $transaccionesActivasEnd = [];
        foreach($dataRadicados as $dataRadicado) {
            if($dataRadicado['isRadicado'] == false || $dataRadicado['isRadicado'] == 0) {
                $retornarBoton = false;
            } else {
                $modelRadicadoHijo = RadiRadicados::find()->where(['idRadiRadicadoPadre' => $dataRadicado['idRadiRadicado']])->all();
                if($modelRadicadoHijo) {
                    $retornarBoton = false;
                    foreach($modelRadicadoHijo as $modelHijo) {
                        if($modelHijo->isRadicado == true || $modelHijo->isRadicado == 1) {
                            $retornarBoton = true;
                        }
                    }
                }
            }
        }

        foreach($transaccionesActivas as $key => $transaccionActiva) {
            if($transaccionActiva['action'] !== 'includeInFile') {
                $transaccionesActivasEnd[] = $transaccionActiva;
            }

            if($transaccionActiva['action'] === 'attachmentMain' || $transaccionActiva['action'] === 'attachment') {
                $actionAttachment = true;
            }
        }

        $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $dataRadicado->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
        if($retornarBoton) {
            if(!empty($userresponsable)){
                array_push($transaccionesActivasEnd, Yii::$app->params['validateTransacciones']['incluirExpediente']);
            }
        }

        if(!$actionAttachment) {
            if(!empty($userresponsable)){
                $transaccionesActivasEnd[] = Yii::$app->params['validateTransacciones']['cargarAnexos'];

            }
        }
        //$transaccionesActivasEnd[] = Yii::$app->params['validateTransacciones']['cargaMasivaAnexos'];
        return $transaccionesActivasEnd;
    }

    // Esta función muestra la información de las transacciones que se pueden hacer por tipo de radicado
    // segun el tipo de radicado se consulta las transacciones y con las transacciones se valida en operaciones
    // si existe el regitro si es asi lo envia de lo contrario no.
    // $ignoreTransacions = Array de transacciones a ignorar (actionCgTransaccionRadicado)
    public static function radicadoTransacciones($arrayRadiRadicado,$multiple = false, $ignoreTransacions = [])
    {

        $idCgTipoRadicado =  $arrayRadiRadicado;
        if($multiple){

            $arrayMenor = [];
            $arrayCgTiposRadicados = [];

            foreach($arrayRadiRadicado as $key => $value){

                $cgTiposRadiTrans = CgTiposRadicadosTransacciones::find()
                ->where(['idCgTipoRadicado' => $arrayRadiRadicado[$key]['idCgTipoRadicado']])->all();

                array_push($arrayCgTiposRadicados,$arrayRadiRadicado[$key]['idCgTipoRadicado']);
                array_push($arrayMenor,count($cgTiposRadiTrans));

            }

            $minimo = min($arrayMenor);

                for($i=0;$i<count($arrayMenor);$i++){

                    if($arrayMenor[$i] == $minimo){
                        $idCgTipoRadicado =  $arrayCgTiposRadicados[$i];
                    }
                }
        }

        $transaccionMostrar = [];
        $posicion = 0;

        $operacionesRoles = RolesOperaciones::find();
            //->innerJoin('rolesTiposOperaciones', 'rolesTiposOperaciones.idRolOperacion = rolesOperaciones.idRolOperacion')
        $operacionesRoles = HelperQueryDb::getQuery('innerJoin', $operacionesRoles, 'rolesTiposOperaciones', ['rolesOperaciones' => 'idRolOperacion', 'rolesTiposOperaciones' => 'idRolOperacion']);
        $operacionesRoles = $operacionesRoles->where(['rolesTiposOperaciones.idRol' => Yii::$app->user->identity->idRol]);
        $operacionesRoles = $operacionesRoles->all();

            $transaccionesTipo = CgTransaccionesRadicados::find();
                //->innerJoin('cgTiposRadicadosTransacciones', 'cgTiposRadicadosTransacciones.idCgTransaccionRadicado = cgTransaccionesRadicados.idCgTransaccionRadicado');
            $transaccionesTipo = HelperQueryDb::getQuery('innerJoin', $transaccionesTipo, 'cgTiposRadicadosTransacciones', ['cgTransaccionesRadicados' => 'idCgTransaccionRadicado', 'cgTiposRadicadosTransacciones' => 'idCgTransaccionRadicado']);

            // if($multiple){
            //     $transaccionesTipo = $transaccionesTipo->where(['in','cgTiposRadicadosTransacciones.idCgTipoRadicado', $arrayCgTiposRadicados]);
            // }else{
                $transaccionesTipo = $transaccionesTipo->where(['cgTiposRadicadosTransacciones.idCgTipoRadicado' => $idCgTipoRadicado]);
            //}

            $transaccionesTipo = $transaccionesTipo->andWhere(['cgTransaccionesRadicados.mostrarBotonCgTransaccionRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

            $transaccionesTipo = $transaccionesTipo->orderBy(['cgTiposRadicadosTransacciones.orderCgTipoRadicado' =>'SORT_ASC']);
        //error_log($transaccionesTipo->createCommand()->getRawSql());
        $transaccionesTipo = $transaccionesTipo->all();
        $transaccionTemporal = [];
        //print_r($transaccionesTipo);die();

        if($multiple){
            foreach($transaccionesTipo as $key => $transaccionRadicado){

                    if(count($arrayRadiRadicado) >= 2){
                        // Vienen varios tipos de radicado
                        $actionMultiTipoRadicado = Yii::$app->params['actionMultiTipoRadicado'];

                        /** Recorre todas las transacciones que se pueden realizar para un radicado*/
                        foreach($actionMultiTipoRadicado as $valueAction){

                            if(strcmp($transaccionRadicado->actionCgTransaccionRadicado, $valueAction) == 0){

                                //unset($transaccionTemporal[$key]);
                                //$transaccionTemporal = array_values($transaccionTemporal);

                                $transaccionTemporal[] = $transaccionesTipo[$key];

                            }
                        }

                    }else{

                        // Solo viene un tipo de radicado
                        foreach($arrayRadiRadicado as $keyRadi => $valueRadi){
                            // Si solo viene un tipo Verificar cuantas veces se repite
                            if($arrayRadiRadicado[$keyRadi]['count'] >= 2){

                                if($arrayRadiRadicado[$keyRadi]['codigoCgTipoRadicado'] == Yii::$app->params['CgTipoRadicado']['radiEntrada']){

                                    $actionMultiEntrada = Yii::$app->params['actionMultiTipoRadicadoEntrada'];

                                    foreach($actionMultiEntrada as $valueAction){
                                        if(strcmp($transaccionRadicado->actionCgTransaccionRadicado, $valueAction) == 0){

                                            // unset($transaccionesTipo[$key]);
                                            // $transaccionesTipo = array_values($transaccionesTipo);

                                            $transaccionTemporal[] = $transaccionesTipo[$key];
                                        }
                                    }

                                }else{

                                    // Acciones para salida
                                    $actionMultiTipoRadicado = Yii::$app->params['actionMultiTipoRadicado'];

                                    foreach($actionMultiTipoRadicado as $valueAction){

                                        if(strcmp($transaccionRadicado->actionCgTransaccionRadicado, $valueAction) == 0){

                                            //unset($transaccionTemporal[$key]);
                                            //$transaccionTemporal = array_values($transaccionTemporal);

                                            $transaccionTemporal[] = $transaccionesTipo[$key];
                                        }
                                    }

                                }


                            }

                        }

                    }

            }
            //print_r($transaccionTemporal);die();
        }

        if(count($transaccionTemporal) == 0){ $transaccionTemporal = $transaccionesTipo; }

        foreach($operacionesRoles as $operacionRol){
            foreach($transaccionTemporal as $transaccionRadicado){

                //error_log($transaccionRadicado->actionCgTransaccionRadicado);

                /** Verificar si la transaccion no se encuentra en el array de transacciones a ignorar */
                if (!in_array($transaccionRadicado->actionCgTransaccionRadicado, $ignoreTransacions)) {
                    
                    if($operacionRol->nombreRolOperacion == $transaccionRadicado->rutaAccionCgTransaccionRadicado){
                        $transaccionMostrar[$posicion]['route']  = $transaccionRadicado->rutaAccionCgTransaccionRadicado;
                        $transaccionMostrar[$posicion]['action'] = $transaccionRadicado->actionCgTransaccionRadicado;
                        $transaccionMostrar[$posicion]['title']  = $transaccionRadicado->titleCgTransaccionRadicado;
                        $transaccionMostrar[$posicion]['icon']   = $transaccionRadicado->iconCgTransaccionRadicado;
                        $transaccionMostrar[$posicion]['data']   = '';
                        $posicion++;
                    }

                }
            }
        }

        return $transaccionMostrar;
    }

    public function actionGetRemitenteByEmail($request)
    {
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        $isMailRecordExists = false;
        $idMailRemitente = null;

        $email = $request['email'];
        // verificacion de facturas y extraccion de variables
        $supplier = [];
        if (isset($request['mailBox']) && isset($request['dataEmail']) && isset($request['dataUserEmail'])) {
            $mailBox = $request['mailBox'];
            $dataEmail = $request['dataEmail'];
            $dataUserEmail = $request['dataUserEmail'];

            if(isset($dataUserEmail['data'])){
                $dataEmailDecrypted = HelperEncryptAes::decrypt($dataUserEmail['data'], false);

                if ($dataEmailDecrypted['status'] == false) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app', 'errorValidacion'),
                        'errors' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                    ];
                }

                $authUser = [
                    'username' => $dataEmailDecrypted['request']['username'],
                    'password' => $dataEmailDecrypted['request']['password'],
                ];
            } else {
                return [
                    'status' => false,
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'errors' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                ];
            }

            if(!Yii::$app->params['imapOptions']['oauth']){
                /** Coneccion IMAP con el servicio de correo (Webklex) */
                ['client' => $mbox] = $this->makeImapClient($authUser['username'], $authUser['password']);

                try {
                    $mbox->connect();
                } catch (\Throwable $th) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => 'No se pudo realizar la conexión IMAP. Vuelva a iniciar sesión ' . $th->getMessage(),
                        'data' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                        'status' => 401,
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                $mailBoxParts = explode('}', $mailBox);
                $mailBoxFolderName = end($mailBoxParts);
                $folder = $mbox->getFolderByPath($mailBox)
                    ?? $mbox->getFolderByName($mailBoxFolderName)
                    ?? $mbox->getFolderByName(strtoupper($mailBoxFolderName))
                    ?? $mbox->getFolderByPath($mailBoxFolderName);

                $attachmentsDir = Yii::getAlias('@webroot') . "/tmp_mail";

                $countCorreosProcesados = 0;
                foreach ( $dataEmail as $rowDataMail) {

                    $countCorreosProcesados++;
                    $message = $folder->query()->getMessage($rowDataMail['id']);
                    $message->parseBody();
                    $emailBody = strtolower(strip_tags($message->hasHTMLBody() ? $message->getHTMLBody() : ''));

                    foreach ($message->getAttachments() as $attachment) {
                        $extension = strtoupper((string) pathinfo($attachment->getName(), PATHINFO_EXTENSION));
                        if ($extension === 'ZIP' && strpos($emailBody, 'factura') !== false) {
                            $attachment->save($attachmentsDir);
                            $attachmentDato = (object) [
                                'id' => $rowDataMail['id'] . '_' . $attachment->getName(),
                                'filePath' => $attachmentsDir . DIRECTORY_SEPARATOR . $attachment->getName(),
                            ];
                            $feModel = new FacturacionElectronica();
                            $supplier = $feModel->extractSupplierInfo($attachmentDato);
                        }
                    }
                }

                $mbox->disconnect();
            }
        }
        $isMailRecordExists = false;

        if (!empty($supplier) && isset($supplier)){
            $correoCliente = ''; $modelUser = '';
            $modelClientes = Clientes::find()->select(['idCliente'])->where(['numeroDocumentoCliente' => $supplier['nit']])->one();
            if (array_key_exists('email', $supplier)) {
                $correoCliente = Clientes::find()->select(['idCliente'])->where(['correoElectronicoCliente' => $supplier['email']])->one();
                $modelUser = User::find()->select(['id'])->where(['email' => $supplier['email']])->one();
            }
            if ($modelClientes != null) {
                $isMailRecordExists = true;
                $idMailRemitente = array( 'cliente' => (int) $modelClientes->idCliente );
            }elseif ($correoCliente != null){
                $isMailRecordExists = true;
                $idMailRemitente = array( 'cliente' => (int) $correoCliente->idCliente );
            }else {
                if ($modelUser != null) {
                    $isMailRecordExists = true;
                    $idMailRemitente = array( 'user' => (int) $modelUser->id );
                }
            }
            if (array_key_exists('email', $supplier)) {
                $emailR = $supplier['email'];
            } else { $emailR = $email;}
            if (array_key_exists('contacto', $supplier) && is_numeric($supplier['contacto'])) {
                $contactoR = $supplier['contacto'];
            }else { $contactoR = ''; }

            if ($isMailRecordExists == false){
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data'    => [
                        'isMailRecordExists' => $isMailRecordExists,
                        'facturacion' => true,
                        'nombreCliente' => $supplier['razon_social'],
                        'numeroDocumentoCliente' => $supplier['nit'],
                        'direccionCliente' => $supplier['direccion'],
                        'correoElectronicoCliente' => $emailR,
                        'telefonoCliente' => $contactoR
                    ],
                    'status'  => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            $modelClientes = Clientes::find()->select(['idCliente'])->where(['correoElectronicoCliente' => $email])->one();
            if ($modelClientes != null) {
                $isMailRecordExists = true;
                $idMailRemitente = array( 'cliente' => (int) $modelClientes->idCliente );
            } else {
                $modelUser = User::find()->select(['id'])->where(['email' => $email])->one();
                if ($modelUser != null) {
                    $isMailRecordExists = true;
                    $idMailRemitente = array( 'user' => (int) $modelUser->id );
                }
            }

        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data'    => [
                'isMailRecordExists' => $isMailRecordExists,
                'idMailRemitente' => $idMailRemitente,
                'facturacion' => false,
            ],
            'status'  => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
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
        $encryptionParts = array_map('trim', explode('/', strtolower($encryptionRaw)));
        if (in_array('ssl', $encryptionParts, true)) {
            $encryption = 'ssl';
        } elseif (in_array('tls', $encryptionParts, true)) {
            $encryption = 'tls';
        } elseif (in_array('starttls', $encryptionParts, true)) {
            $encryption = 'starttls';
        } else {
            $encryption = $encryptionParts[0] ?? false;
        }
        // Deshabilitar validación de certificado: servidores de hosting corporativo
        // frecuentemente usan certificados autofirmados o con CN distinto al hostname.
        $validateCert    = in_array('novalidate-cert', $encryptionParts)
                           ? false
                           : Yii::$app->params['imapOptions']['provider']['validate_cert'];

        if ($encryption === 'false' || $encryption === 'none' || $encryption === '') {
            $encryption = false;
        }

        $authParam = Yii::$app->params['imapOptions']['provider']['authentication'];
        $authentication = ($authParam !== '' && $authParam !== null) ? $authParam : null;

        $debug = [
            'host'          => $host,
            'port'          => $port,
            'encryption_raw'=> $encryptionRaw,
            'encryption'    => $encryption,
            'validate_cert' => $validateCert,
            'authentication'=> $authentication,
        ];

        $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
        $client = $cm->make([
            'host'          => $host,
            'port'          => $port,
            'encryption'    => $encryption,
            'validate_cert' => $validateCert,
            'username'      => $username,
            'password'      => $password,
            'protocol'      => Yii::$app->params['imapOptions']['provider']['protocol'],
            'authentication'=> $authentication,
        ]);

        return ['client' => $client, 'debug' => $debug];
    }

    public function actionGetDocumentVersingMassive()
    {
        $permissionSigned = (array) Yii::$app->params['permissionSigned'];
        $buttonSigned = [];

        foreach($permissionSigned as $tipo => $operacion){

            $userIdentity = Yii::$app->user->identity->rol->rolesTiposOperaciones;
            $validacion = false;
            foreach($userIdentity as $key => $rolOperacionVal)
            {

                if($rolOperacionVal->rolOperacion->nombreRolOperacion == $operacion)
                {
                    $validacion = true;
                    break;
                }
            }

            if($validacion){
                $buttonSigned[] = $tipo;
            }
        }


        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'buttonSigned' => $buttonSigned,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionGetDocumentVersing()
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
                //*** Fin desencriptación POST ***//

                //Recibe los pararmetros desde front
                $nombreDocumento = $request['nameFile'] ?? $request['nombreArchivo'] ?? null;
                $idRadicado = $request['id'] ?? $request['idRadiRadicado'] ?? null;
              

                $modelDocumentos = RadiDocumentosPrincipales::find()
                ->where(['idRadiRadicado' => $idRadicado])
                // ->andWhere(['nombreRadiDocumentoPrincipal' => $nombreDocumento])
                //->andWhere(['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->all();

              

                if (empty($modelDocumentos)) {
                    $modelRadiAsociado = RadiRadicadosAsociados::find()
                       ->where(['idRadiCreado' => $idRadicado])
                    ->all();
                    $arrayRadicadosAsociados = []; //Agrupa los radicados asociados, según el radicado seleccionado
                    foreach($modelRadiAsociado as $radiAsociado){
                        $modelRadicado = RadiRadicados::find()->select(['numeroRadiRadicado', 'idRadiRadicado'])->where(['idRadiRadicado' => $radiAsociado->idRadiAsociado])->one();
        
                        if(!is_null($modelRadicado)) {
                            $arrayRadicadosAsociados[] = $modelRadicado->idRadiRadicado;
                            
                        }
                    }

                    $modelDocumentos = RadiDocumentosPrincipales::find()
                    ->where(['idRadiRadicado' => $arrayRadicadosAsociados])
                    ->all();
                }


                


                // variable que se define como true para los documentos que aun no estan formados o con combinación
                $estadoDocuGenerado = false;

                $hasCorrespondence = false;

                $isRadiSigned = false; // ¿Radicado con documento Firmado?
                $isRadiSignedOrInProcess = false; // ¿Radicado con documento Firmado o en proceso?

                $dataList = [];
                foreach($modelDocumentos as $documento){

                    if ($documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')) {
                        $isRadiSigned = true;
                        $isRadiSignedOrInProcess = true;
                    } elseif (
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesandoFirma') ||
                        $documento->estadoRadiDocumentoPrincipal === CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesoFirmaFisica') ||
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')
                    ) {
                        $isRadiSignedOrInProcess = true;
                    }

                    // Valida si isRadiSignedOrInProcess es true  pero adicionalmente que el radicado este en estado respuesta parcial para dejar firmar otro documento
                    if ($isRadiSignedOrInProcess){
                        $radiRespuestaParcial = RadiRadicados::find()
                            ->where(['idRadiRadicado' => $documento->idRadiRadicado])
                            ->andWhere(['=', 'estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'RespuestaParcial')])
                        ->one();
                        if (!empty($radiRespuestaParcial)){
                            $isRadiSignedOrInProcess = false;
                            $isRadiSigned = false;
                        }
                    }
                
                    // valida que los documentos que aun no esten formados o con combinación
                    if(
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado') ||
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'Combinado') ||
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesandoFirma') ||
                        $documento->estadoRadiDocumentoPrincipal == CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')
                    ) {
                        // El radicado ya tiene un documento con numero de radicado
                        $estadoDocuGenerado = true;
                    }

                    // valida que solo permita agregar los que son documentos con el mismo nombre
                    if( $documento['nombreRadiDocumentoPrincipal'] == $nombreDocumento ){

                        $dataBase64Params = "";
                        $dataBase64Params = array(
                            str_replace(array('/', '+'), array('_', '-'), base64_encode($documento->idradiDocumentoPrincipal))
                        );

                        $idUser = $documento->idUser;

                        $modelUserDetalle = UserDetalles::find()
                            ->where(['idUser' => $idUser])
                            ->one()
                        ;

                        $countFirmas = GdFirmasMultiples::find()
                            ->where(['idradiDocPrincipal' => $documento->idradiDocumentoPrincipal])
                            ->count();
                        
                        $firmasMultiples = GdFirmasMultiples::find()
                            ->where(['idradiDocPrincipal' => $documento->idradiDocumentoPrincipal])
                            ->andWhere([Yii::$app->params['like'], 'firmaGdFirmaMultiple', "firma#1"])
                            ->andWhere(['estadoGdFirmaMultiple' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')])
                            ->one();
                        
                        if ($firmasMultiples) {
                            $firmado1 = false;
                        }else{
                            $firmado1 = true;
                        }

                        //funcion para saber que tipo de Documento, si es proyeccion, respuesta rapida, o de responder radicado
                        $docDato = RadiDocumentosPrincipalesDatos::find()
                            ->where(['idRadiDocumentoPrincipal' => $documento->idradiDocumentoPrincipal])
                            ->one();

                        $tipoDocumento = $docDato ? $docDato->tipoDocumento : null;

                        $dataList[] = [
                            'data' => $dataBase64Params,
                            'id' => $documento->idradiDocumentoPrincipal,
                            'nombreRadiDocumentoPrincipal' => $documento->nombreRadiDocumentoPrincipal,
                            'creacionRadiDocumentoPrincipal' =>  $documento->creacionRadiDocumentoPrincipal,
                            'user' => $modelUserDetalle->nombreUserDetalles . ' ' . $modelUserDetalle->apellidoUserDetalles,
                            'extensionRadiDocumentoPrincipal' => $documento->extensionRadiDocumentoPrincipal,
                            'imagenPrincipalRadiDocumento' => $documento->imagenPrincipalRadiDocumento,
                            'statusDocsPrincipales' => $documento->estadoRadiDocumentoPrincipal,
                            'statusIdPublic' => $documento->publicoPagina,
                            'statusTextPublic' => Yii::t('app', 'valuePageNumber')[$documento->publicoPagina],
                            'statusText' => Yii::$app->params['statusDocsPrincipalesNumber'][$documento->estadoRadiDocumentoPrincipal],
                            'rutaRadiDocumentoPrincipal'=> $documento->rutaRadiDocumentoPrincipal,
                            'firmado1' => $firmado1,
                            'tipoDocumento' => $tipoDocumento
                        ];

                        /** Evaluar si existe un documento de la version consultada, que ya posea combinacion de correspondencia */
                        if ($documento->extensionRadiDocumentoPrincipal == 'pdf') {
                            $hasCorrespondence = true;
                        }

                    }

                }

                foreach ($dataList as &$value) {
                    $value['hasCorrespondence'] = $hasCorrespondence;
                }

                $radicadoModel = RadiRadicados::findOne($idRadicado);

                if(!empty($radicadoModel)){

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['viewVersing'].'de documento principal del Radicado: '.$radicadoModel->numeroRadiRadicado, //texto para almacenar en el evento
                        [], //DataOld
                        [], //Data
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/
                }

                /**** Validar si el usuario logueado es tramitador o informado ****/
                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $radicadoModel->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                $isUserInformado = false;

                if (empty($userresponsable)) {
                    $isUserTramitador = false;
                    $radiInformados = RadiInformados::find()
                        ->select(['idRadiInformado']) // Para que la consulta pese menos
                        ->where(['idRadiRadicado' => $idRadicado])
                        ->andWhere(['idUser' => Yii::$app->user->identity->id])
                        ->limit(1) // Para que la consulta pese menos
                    ->one();
                    if ($radiInformados != null) {
                        $isUserInformado = true;
                    }
                } else {
                    $isUserTramitador = true;
                }

                /** Validar si el radicado ya posee una plantilla con combinación de correspondencia, o imagen principal */
                $radiHasImgPrincipal = RadiDocumentosPrincipales::find()->select(['idradiDocumentoPrincipal'])
                    ->where(['idRadiRadicado' => $idRadicado, 'imagenPrincipalRadiDocumento' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                    ->limit(1)
                ->one();

                $radiHasImgPrincipal = ($radiHasImgPrincipal == null) ? false : true; // Indíca si el radicado tiene imagen principal

                /** Validar si el radicado está finalizado */
                $isRadiFinalizado = ($radicadoModel['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'finalizado'));

                // obtener permisos
                $permissionSigned = (array) Yii::$app->params['permissionSigned'];
                $buttonSigned = [];

                foreach($permissionSigned as $tipo => $operacion){

                    $userIdentity = Yii::$app->user->identity->rol->rolesTiposOperaciones;

                    $validacion = false;
                    foreach($userIdentity as $key => $rolOperacionVal)
                    {

                        if($rolOperacionVal->rolOperacion->nombreRolOperacion == $operacion)
                        {
                            $validacion = true;
                            break;
                        }
                    }

                    if($validacion){
                        $buttonSigned[] = $tipo;
                    }

                }

                $onlyDownloadStatus = ($radicadoModel->estadoRadiRadicado == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) ? true : false;

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => $dataList,
                    'isUserTramitador' => $isUserTramitador,
                    'isUserInformado' => $isUserInformado,
                    'isRadiFinalizado' => $isRadiFinalizado,
                    'isRadiSigned' => $isRadiSigned,
                    'isRadiSignedOrInProcess' => $isRadiSignedOrInProcess,
                    'onlyDownloadStatus' => $onlyDownloadStatus,
                    'radiHasImgPrincipal' => $radiHasImgPrincipal,
                    'estadoDocuGenerado' => $estadoDocuGenerado,
                    'tipoRadicado' => $radicadoModel->idCgTipoRadicado,
                    'buttonSigned' => $buttonSigned,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);

            }else{
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        }else{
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

    public function actionGetAttachmentDocumentVersing()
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
                //*** Fin desencriptación POST ***//

                //Recibe los pararmetros desde front
                $nombreDocumento = $request['nameFile'];
                $idRadicado = $request['id'];
                $idRadiDocumento = $request['idRadiDocumento'];


                $modelDocumentos = RadiDocumentos::find()
                ->where(['idRadiDocumento' => $idRadiDocumento])->all();

                // variable que se define como true para los documentos que aun no estan formados o con combinación
                $estadoDocuGenerado = false;

                $hasCorrespondence = false;

                $isRadiSigned = false; // ¿Radicado con documento Firmado?
                $isRadiSignedOrInProcess = false; // ¿Radicado con documento Firmado o en proceso?

                $dataList = [];
                foreach($modelDocumentos as $documento){

                    if ($documento->estadoRadiDocumento == CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')) {
                        $isRadiSigned = true;
                        $isRadiSignedOrInProcess = true;
                    } elseif (
                        $documento->estadoRadiDocumento == CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesandoFirma') ||
                        $documento->estadoRadiDocumento === CgEstados::getCodigoEstado('statusDocsPrincipales', 'procesoFirmaFisica') ||
                        $documento->estadoRadiDocumento == CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')
                    ) {
                        $isRadiSignedOrInProcess = true;
                    }

                    // Valida si isRadiSignedOrInProcess es true  pero adicionalmente que el radicado este en estado respuesta parcial para dejar firmar otro documento
                    if ($isRadiSignedOrInProcess){
                        $radiRespuestaParcial = RadiRadicados::find()
                            ->where(['idRadiRadicado' => $documento->idRadiRadicado])
                            ->andWhere(['=', 'estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'RespuestaParcial')])
                        ->one();
                        if (!empty($radiRespuestaParcial)){
                            $isRadiSignedOrInProcess = false;
                            $isRadiSigned = false;
                        }
                    }
                
                    // valida que solo permita agregar los que son documentos con el mismo nombre
                    if( $documento['descripcionRadiDocumento'] == $nombreDocumento ){

                        $dataBase64Params = "";
                        $dataBase64Params = array(
                            str_replace(array('/', '+'), array('_', '-'), base64_encode($documento->idRadiDocumento))
                        );

                        $idUser = $documento->idUser;

                        $modelUserDetalle = UserDetalles::find()
                            ->where(['idUser' => $idUser])
                            ->one()
                        ;

                        $user = $modelUserDetalle->nombreUserDetalles . ' ' . $modelUserDetalle->apellidoUserDetalles;

                        $dataList[] = [
                            'data' => $dataBase64Params,
                            'id' => $documento->idRadiDocumento,
                            'nombreRadiDocumentoPrincipal' => $documento->nombreRadiDocumento,
                            'creacionRadiDocumentoPrincipal' => $documento->creacionRadiDocumento,
                            'user' => $user,
                            'extensionRadiDocumentoPrincipal' => $documento->extencionRadiDocumento,
                            'imagenPrincipalRadiDocumento' => 10,
                            'statusDocsPrincipales' => $documento->estadoRadiDocumento,
                            'statusIdPublic' => $documento->publicoPagina,
                            'statusTextPublic' => Yii::t('app', 'valuePageNumber')[$documento->publicoPagina],
                            'statusText' => Yii::$app->params['statusDocsPrincipalesNumber'][$documento->estadoRadiDocumento],
                            'isAttachment' => true
                        ];

                        /** Evaluar si existe un documento de la version consultada, que ya posea combinacion de correspondencia */
                        if ($documento->extencionRadiDocumento == 'pdf') {
                            $hasCorrespondence = true;
                        }

                    }

                }

                foreach ($dataList as &$value) {
                    $value['hasCorrespondence'] = $hasCorrespondence;
                }

                $radicadoModel = RadiRadicados::findOne($idRadicado);

                if(!empty($radicadoModel)){

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['viewVersing'].'de documento principal anexo PQRS del Radicado: '.$radicadoModel->numeroRadiRadicado, //texto para almacenar en el evento
                        [], //DataOld
                        [], //Data
                        array() //No validar estos campos
                    );
                    /***    Fin log Auditoria   ***/
                }

                /**** Validar si el usuario logueado es tramitador o informado ****/
                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $radicadoModel->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                $isUserInformado = false;

                if (empty($userresponsable)) {
                    $isUserTramitador = false;
                    $radiInformados = RadiInformados::find()
                        ->select(['idRadiInformado']) // Para que la consulta pese menos
                        ->where(['idRadiRadicado' => $idRadicado])
                        ->andWhere(['idUser' => Yii::$app->user->identity->id])
                        ->limit(1) // Para que la consulta pese menos
                    ->one();
                    if ($radiInformados != null) {
                        $isUserInformado = true;
                    }
                } else {
                    $isUserTramitador = true;
                }

                $radiHasImgPrincipal = true; // Indíca si el radicado tiene imagen principal

                /** Validar si el radicado está finalizado */
                $isRadiFinalizado = ($radicadoModel['estadoRadiRadicado'] == CgEstados::getCodigoEstado('statusTodoText', 'finalizado'));

                // obtener permisos
                $permissionSigned = (array) Yii::$app->params['permissionSigned'];
                $buttonSigned = [];

                foreach($permissionSigned as $tipo => $operacion){

                    $userIdentity = Yii::$app->user->identity->rol->rolesTiposOperaciones;

                    $validacion = false;
                    foreach($userIdentity as $key => $rolOperacionVal)
                    {

                        if($rolOperacionVal->rolOperacion->nombreRolOperacion == $operacion)
                        {
                            $validacion = true;
                            break;
                        }
                    }

                    if($validacion){
                        $buttonSigned[] = $tipo;
                    }

                }

                $onlyDownloadStatus = ($radicadoModel->estadoRadiRadicado == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) ? true : false;

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => $dataList,
                    'isUserTramitador' => $isUserTramitador,
                    'isUserInformado' => $isUserInformado,
                    'isRadiFinalizado' => $isRadiFinalizado,
                    'isRadiSigned' => $isRadiSigned,
                    'isRadiSignedOrInProcess' => $isRadiSignedOrInProcess,
                    'onlyDownloadStatus' => $onlyDownloadStatus,
                    'radiHasImgPrincipal' => $radiHasImgPrincipal,
                    'estadoDocuGenerado' => $estadoDocuGenerado,
                    'tipoRadicado' => $radicadoModel->idCgTipoRadicado,
                    'buttonSigned' => $buttonSigned,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);

            }else{
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        }else{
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

    public function actionDownloadDocumentPackage()
    {

        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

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
                //*** Fin desencriptación POST ***//

                $idRadicado = $request['id'];

                $radiRadicados = RadiRadicados::find()
                ->select(['numeroRadiRadicado', 'idRadiRadicado','isRadicado'])
                    ->where(['idRadiRadicado' => $idRadicado])
                ->one();

                if ($radiRadicados == null) {
                    throw new NotFoundHttpException('The requested page does not exist.');
                }

                /**** Validar si el usuario logueado es tramitador o informado ****/
                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $radiRadicados->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
                $isUserInformado = false;

                if (empty($userresponsable)) {
                    $isUserTramitador = false;
                    $radiInformados = RadiInformados::find()
                        ->select(['idRadiInformado']) // Para que la consulta pese menos
                        ->where(['idRadiRadicado' => $idRadicado])
                        ->andWhere(['idUser' => Yii::$app->user->identity->id])
                        ->limit(1) // Para que la consulta pese menos
                    ->one();
                    if ($radiInformados != null) {
                        $isUserInformado = true;
                    }
                } else {
                    $isUserTramitador = true;
                }

                if ($isUserTramitador == false && $isUserInformado == false) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'accessDenied')[1],
                        'data' => [],
                        'status' => Yii::$app->params['statusErrorAccessDenied'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                /** Validar si el usuario logueado es tramitador o informado */

                /*** Validar creación de la carpeta ***/
                $rutaOk = true;
                $pathUploadFile = Yii::getAlias('@webroot') . "/" . Yii::$app->params['routeDownloads'] . '/';
                $filePath = $pathUploadFile . $radiRadicados['numeroRadiRadicado'] . '.zip';

                /** Eliminar archivo anterior si existe para que no den conflictos los archivos que se agregan al Zip */
                if (file_exists($filePath)) {
                    unlink($filePath);
                }

                // Verificar ruta de la carpeta y crearla en caso de que no exista
                if (!file_exists($pathUploadFile)) {
                    if (!FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true)) {

                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app','errorValidacion'),
                            'data' => ['error' => [Yii::t('app', 'filecanNotBeDownloaded')]],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);

                    }
                }

                $modelDocumento = RadiDocumentos::find()->select(['rutaRadiDocumento', 'nombreRadiDocumento'])
                    ->where(['idRadiRadicado' => $idRadicado, 'estadoRadiDocumento' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                // Regla nueva: puedo descargar los dogumentos confidenciales si soy usuario informado
                // if ($isUserTramitador == false) {
                //     $modelDocumento->andWhere(['isPublicoRadiDocumento' => Yii::$app->params['SiNoText']['Si']]);
                // }
                $modelDocumento = $modelDocumento->all();

                $modelDocumentosPrincipales = RadiDocumentosPrincipales::find()->select(['rutaRadiDocumentoPrincipal', 'nombreRadiDocumentoPrincipal', 'extensionRadiDocumentoPrincipal'])
                    ->where(['idRadiRadicado' => $idRadicado, 'estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')])
                    ->all();

                $arrayDocumentos = [];
                foreach ($modelDocumento as $documento) {
                    $arrayDocumentos[] = [
                        'fileDirPath' => $documento['rutaRadiDocumento'],
                        'fileName' => $documento['nombreRadiDocumento'],
                    ];
                }

                foreach ($modelDocumentosPrincipales as $documento) {
                    $arrayDocumentos[] = [
                        'fileDirPath' => dirname($documento['rutaRadiDocumentoPrincipal']),
                        'fileName' => basename($documento['rutaRadiDocumentoPrincipal']),
                    ];
                }

                /** Validar El radicado no tiene documentos a procesar */
                if (count($arrayDocumentos) == 0) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'fileWithoutDocuments')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                /** Copiar archivo ZIP base en la ruta establecida para el nuevo archivo */
                if (!copy(Yii::getAlias('@webroot') . "/" . Yii::$app->params['routeFileZipBase'], $filePath)) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'filecanNotBeDownloaded')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                        'info' => '',
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                /** Fin Copiar archivo ZIP base en la ruta establecida para el nuevo archivo */

                // Añadir documentos al zip
                $zip = new \ZipArchive();

                if (!$zip->open($filePath, \ZipArchive::CREATE)) {

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app','errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'filecanNotBeDownloaded')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);

                }

                foreach($arrayDocumentos as $documento){
                    $downloadResult = HelperBodega::download($documento['fileDirPath'], $documento['fileName']);
                    if ($downloadResult !== false) {
                        $zip->addFromString($documento['fileName'], $downloadResult);
                    }
                }

                $zip->close();

                $dataFile = base64_encode(file_get_contents($filePath));

                /** Eliminando archivo temporal generado */
                unlink($filePath);

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => [],
                    'fileName' => $radiRadicados['numeroRadiRadicado'] . '.zip',
                    'status' => 200,
                ];

                /***    Log de Auditoria  ***/

                if ((boolean) $radiRadicados['isRadicado'] == true) {
                    $msgRadiOrTmp = ' del radicado: ';
                } else {
                    $msgRadiOrTmp = ' del consecutivo temporal: ';
                }

                HelperLog::logAdd(
                    false,
                    Yii::$app->user->identity->id, //Id user
                    Yii::$app->user->identity->username, //username
                    Yii::$app->controller->route, //Modulo
                    Yii::$app->params['eventosLogText']['DownloadFile'].' zip de los documentos' . $msgRadiOrTmp . $radiRadicados['numeroRadiRadicado'], //texto para almacenar en el evento
                    [], //DataOld
                    [], //Data
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria   ***/

                $return = HelperEncryptAes::encrypt($response, true);
                // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
                $return['datafile'] = $dataFile;

                return $return;

            }else{

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);

            }

        }else {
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

    /**
     * Función que retorna la cantidad de días "hábiles" restantes de un radicado desde la fecha actual hasta la fecha de vencimiento
     * Si la fecha actual es mayor a la fecha de vencimiento, esta retorna un número negativo
     */
    public static function calcularDiasVencimiento($idRadicado)
    {
        $fechaActual = date("Y-m-d");

        $infoRadicado = new RadiRadicados();
        $modelRadicado = $infoRadicado->findOne(['idRadiRadicado' => $idRadicado]);
        $fechaDesde = date("Y-m-d H:i:s");
        $fechaHasta = date("Y-m-d",strtotime($modelRadicado->fechaVencimientoRadiRadicados));

        if ($modelRadicado->fechaVencimientoRadiRadicados > $fechaActual) {
            $fechaHasta = $fechaHasta . ' 23:59:59';
        } else {
            $fechaHasta = $fechaHasta . ' 00:00:00';
        }

        return HelperRadicacion::calcularDiasEntreFechas($fechaDesde, $fechaHasta);
    }

    public static function calcularfechaVencimiento($idGdTrdTipoDocumental,$diasRestantes, $fechaCreacionRadi=null)
    {


        $modelDocumentales = GdTrdTiposDocumentales::find()->where(['idGdTrdTipoDocumental' => $idGdTrdTipoDocumental])->one();

        if (isset($modelDocumentales)) {

            /*
             * Se valida si desde el formulario llega los días de termino en blanco, si es
             * asi se debe tomar los dias de termino definidos por el tipo documental
             * en caso tal que llegen díasd de termino diferentes a los configurados en el
             * tipo documental, se tiene en cuenta lo que llega por el formulario.
             */
            if($diasRestantes != ''){
                $fechaCreacionRadi = null;
                if($diasRestantes != $modelDocumentales['diasTramiteTipoDocumental']){
                    $modelDocumentales['diasTramiteTipoDocumental'] = $diasRestantes;
                }
            }

            if($fechaCreacionRadi==null){
                $fechaCreacion = date("Y-m-d");
            }else {
                $fechaCreacion = $fechaCreacionRadi;
            }

            $fecha = self::formatoFechaVencimiento($fechaCreacion, $modelDocumentales['diasTramiteTipoDocumental']);

            if($fecha['restantes'] != 0){
                $modelDocumentales['diasTramiteTipoDocumental'] = $fecha['restantes'];
            }

            return [
                'fechaVencimientoRadiRadicados' => $fecha['formatoFrontend'] ?? Yii::t('app', 'specifyingDate'),
                'fechaFormatoDB' => $fecha['formatoBaseDatos'],
                'diasRestantes' => $modelDocumentales['diasTramiteTipoDocumental'],
                'status' => 200,
            ];

        }
    }

    public static function formatoFechaVencimiento($fecha,$add = 0)
    {
        //Variable para almacenar los dias No validos o NO laborados segun horario laboral activo en BD
        $arrayDiasNoValidos = [];

        //Consulta de los días no laborables
        $modelDiasNoLaborados = CgDiasNoLaborados::find()
            ->where(['estadoCgDiaNoLaborado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all()
        ;

        //Arreglo de los días no laborables
        $noLaboradosArray = [];
        foreach($modelDiasNoLaborados as $diaNoLaboral){
            $noLaboradosArray[] = date("d-m-Y", strtotime($diaNoLaboral->fechaCgDiaNoLaborado));
        }

        $fechaPros =  date("d-m-Y", strtotime($fecha));
        $fechaFormatoDB =  $fechaPros;
        $contDias = 1;

        $numDia = date('w', strtotime($fechaFormatoDB));

        $HorarioValido = CgHorarioLaboral::find()->where(['estadoCgHorarioLaboral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->one();
        if(isset($HorarioValido)){
            $diaInicio = $HorarioValido['diaInicioCgHorarioLaboral'];
            $diaFin = $HorarioValido['diaFinCgHorarioLaboral'];

            $arrayDiasNoValidos = HelperRadicacion::getArrayDiasNoValidos($diaInicio, $diaFin);

            /** Validar dia inicío habil en base a la (hora actual) y la hora configurada en en horario laboral */
            $horaActual = date('H:i:s');
            $horaFin = $HorarioValido['horaFinCgHorarioLaboral'];
            if($horaActual > $horaFin || in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
                // $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . ""));
                $numDia = date('w', strtotime($fechaFormatoDB));
            }
            /** Fin Validar día inicio habil en base a la (hora actual) y la hora configurada en en horario laboral */
        }

        /**Contador de días restantes con respecto a la fecha actual */
        $diasRestantesFechaActual = 0;
        $fechaActual = date("d-m-Y");

        /** Validar dia inicio habil antes de entrar al bucle que calcula el dia final */
        $variable = 0;
        if(in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
            while ($variable <= 500){

                if(in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
                    $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                    $numDia = date('w', strtotime($fechaFormatoDB));
                }else{
                    break;
                }
                $variable++;
            }
        }
        /** Fin Validar dia inicio habil antes de entrar al bucle que calcula el dia final */

        /** Calcular dia final */
        if($add != 0){

            $variable=0;
            while ($variable <= 500){

                $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                $numDia = date('w', strtotime($fechaFormatoDB));

                if(strtotime($fechaFormatoDB) > strtotime($fechaActual)){
                    $diasRestantesFechaActual++;
                }

                //si el dia iterado es un dia no laboral
                if( in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray) ){
                    $contDias = $contDias - 1;

                    if(strtotime($fechaFormatoDB) > strtotime($fechaActual)){
                        $diasRestantesFechaActual--;
                    }
                }

                if($add == $contDias){
                    $variable == 500;
                    break;
                }

                $contDias = $contDias + 1;
                $variable++;
            }

        }
        /** Fin Calcular dia final */

        /* Formato Fecha Frontend */
        $arrayDias = Yii::t('app', 'days');
        $dia = $arrayDias[date('w', strtotime($fechaFormatoDB))];
        $arrayMeses = Yii::t('app', 'months');
        $mes = $arrayMeses[date('n', strtotime($fechaFormatoDB))];
        $explode = explode("-", $fechaFormatoDB);

        return [
            'formatoFrontend' => $dia . ' ' . $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2],
            'formatoBaseDatos' => $fechaFormatoDB,
            'restantes' => $diasRestantesFechaActual
        ];

    }

    public static function formatoFechaVencimientoAgendas($fecha)
    {
        //Variable para almacenar los dias No validos o NO laborados segun horario laboral activo en BD
        $arrayDiasNoValidos = [];

        //Consulta de los días no laborables
        $modelDiasNoLaborados = CgDiasNoLaborados::find()
            ->where(['estadoCgDiaNoLaborado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all()
        ;

        //Arreglo de los días no laborables
        $noLaboradosArray = [];
        foreach($modelDiasNoLaborados as $diaNoLaboral){
            $noLaboradosArray[] = date("d-m-Y", strtotime($diaNoLaboral->fechaCgDiaNoLaborado));
        }

        $fechaPros =  date("d-m-Y", strtotime($fecha));
        $fechaFormatoDB =  $fechaPros;
        $contDias = 1;

        $numDia = date('w', strtotime($fechaFormatoDB));

        $HorarioValido = CgHorarioLaboral::find()->where(['estadoCgHorarioLaboral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->one();
        if(isset($HorarioValido)){
            $diaInicio = $HorarioValido['diaInicioCgHorarioLaboral'];
            $diaFin = $HorarioValido['diaFinCgHorarioLaboral'];

            $arrayDiasNoValidos = HelperRadicacion::getArrayDiasNoValidos($diaInicio, $diaFin);

            /** Validar dia inicío habil en base a la (hora actual) y la hora configurada en en horario laboral */
            $horaActual = date('H:i:s');
            $horaFin = $HorarioValido['horaFinCgHorarioLaboral'];

            if($fecha == date("Y-m-d")) {

                if($horaActual > $horaFin || in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
                    $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                    $numDia = date('w', strtotime($fechaFormatoDB));
                }

            } else {

                if(in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
                    $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                    $numDia = date('w', strtotime($fechaFormatoDB));
                }

            }
            /** Fin Validar día inicio habil en base a la (hora actual) y la hora configurada en en horario laboral */
        }

        /** Validar dia inicio habil antes de entrar al bucle que calcula el dia final */
        $variable = 0;
        if(in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
            while ($variable <= 500){

                if(in_array($numDia, $arrayDiasNoValidos) || in_array($fechaFormatoDB, $noLaboradosArray)) {
                    $fechaFormatoDB = date("d-m-Y", strtotime($fechaFormatoDB . "+1 days"));
                    $numDia = date('w', strtotime($fechaFormatoDB));
                }else{
                    break;
                }
                $variable++;
            }
        }
        /** Fin Validar dia inicio habil antes de entrar al bucle que calcula el dia final */


        /* Formato Fecha Frontend */
        $arrayDias = Yii::t('app', 'days');
        $dia = $arrayDias[date('w', strtotime($fechaFormatoDB))];
        $arrayMeses = Yii::t('app', 'months');
        $mes = $arrayMeses[date('n', strtotime($fechaFormatoDB))];
        $explode = explode("-", $fechaFormatoDB);

        return [
            'formatoFrontend' => $dia . ' ' . $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2],
            'formatoBaseDatos' => $fechaFormatoDB,
            'formatoBaseDatosFin' => date("Y-m-d", strtotime($fechaFormatoDB))
        ];

    }

    /**
     * Función que genera un radicado de tipo salida para la combinacion de correspondencia
     * si el radicado es de tipo PQRS o ENTRADA
     * de lo contrario segun el RadiRadicado['idCgTipoRadicado'] que llegue a la funcion
     * @param $modelRadicado [array] [modelo del radicado]
     */
    public static function generarRadicado($RadiRadicado, $infoUserLogued, $idCgTipoRadicado = false)
    {
        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);

        $model = new RadiRadicados;
        $UsuariosResponsables = RadiResponsables::findAll(['idRadiRadicado'=> $RadiRadicado['idRadiRadicado']]);

        # Se consulta la información de la configuración realizada para el cliente al que se le esta implementando ORFEO NG
        $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $infoUserLogued['idGdTrdDependencia']]);

        # Se agrega el tipo de radicado que trae el modelo de Radicados del padre.
        if($idCgTipoRadicado == false){
            $idCgTipoRadicado = $RadiRadicado['idCgTipoRadicado'];
        }

        // Se envia a la función de generar número de radicado la información de los modelos que se consultan
        $estructura = self::generateNumberFiling($idCgTipoRadicado, $modelCgNumeroRadicado, $modelDependencia);

        # valores al modelo
        $model->attributes = $RadiRadicado->attributes;
        $model->numeroRadiRadicado = $estructura['numeroRadiRadicado'];
        $model->creacionRadiRadicado = date("Y-m-d H:i:s");
        $model->estadoRadiRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');

        # asignar el valor de idCgTipoRadicado si es pqrs-entrada o lo que viene en el modelo
        $model->idCgTipoRadicado = $idCgTipoRadicado == false ? $RadiRadicado['idCgTipoRadicado'] :  $idCgTipoRadicado;

        # Definir variable en 0: false por defecto, ya que en el módelo de radicado se modifica esta variable con la función beforeSave()
        $model->isRadicado = 0;

        $model->user_idCreador = $infoUserLogued['id']; //Id usuario logueado
        $model->idTrdDepeUserCreador = $infoUserLogued['idGdTrdDependencia']; // Id dependencia de usuario logueado
        $model->user_idTramitadorOld = null;
        $model->user_idTramitador = ''; //Id usuario logueado
        $model->idTrdDepeUserTramitador = ''; // Id dependencia de usuario logueado

        //$model->descripcionAnexoRadiRadicado = null;
        $model->foliosRadiRadicado = '0';
        $model->cantidadCorreosRadicado = 0;

        $model->idRadiRadicadoPadre = $RadiRadicado['idRadiRadicado'];

        /** Guardar radicado */
        if (!$model->save()) {
            return [
                'status' => false,
                'message' => Yii::t('app','errorValidacion'),
                'errors' => $model->getErrors(),
                'data' => null,
            ];
        }
        foreach ($UsuariosResponsables as $UsuarioResponsable) {
            $modelResponsable = new RadiResponsables;
            $modelResponsable->idRadiRadicado = $model->idRadiRadicado;
            $modelResponsable->idUsersRadiResponsables = $UsuarioResponsable->idUsersRadiResponsables;
            $modelResponsable->idDepeRadiResponsables = $UsuarioResponsable->idDepeRadiResponsables;
            if (!$modelResponsable->save()) {
                return [
                    'status' => false,
                    'message' => Yii::t('app','errorValidacion'),
                    'errors' => $modelResponsable->getErrors(),
                    'data' => null,
                ];
            }
        }
        /** Fin Guardar radicado */

        # Guarda la actualización del consecutivo del numero de radicado
        $estructura['modelCgTiposRadicados']->save();

        /** Asignar el remitente del radicado seleccionado al radicado que se está creando */
        $radiRemitentes = RadiRemitentes::findAll(['idRadiRadicado' => $RadiRadicado['idRadiRadicado']]);

        if(count($radiRemitentes) == 0) {
            return [
                'status' => false,
                'message' => Yii::t('app','errorValidacion'),
                'errors' => ['error' => [Yii::t('app', 'radiWithoutRemitente',['numRadi' => $RadiRadicado['numeroRadiRadicado']])]],
                'data' => null,
            ];
        } else {

            # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado NUEVO
            $nombreRemitente = [];
            foreach($radiRemitentes as $dataRemitente){

                $modelRadiRemitentes = new RadiRemitentes();
                $modelRadiRemitentes->idRadiRadicado = $model->idRadiRadicado;
                $modelRadiRemitentes->idRadiPersona = $dataRemitente->idRadiPersona;
                $modelRadiRemitentes->idTipoPersona = $dataRemitente->idTipoPersona;

                if (!$modelRadiRemitentes->save()) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app','errorValidacion'),
                        'errors' => $modelRadiRemitentes->getErrors(),
                        'data' => null,
                    ];
                }

                /*** Logs de radicado y auditoría ***/
                if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                    # Se obtiene la información del cliente
                    $modelRemitente = Clientes::find()->select(['nombreCliente'])->where(['idCliente' => $dataRemitente->idRadiPersona])->one();
                    $nombreRemitente[] = $modelRemitente['nombreCliente'] .' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';

                } else {
                    # Se obtiene la información del usuario o funcionario
                    $modelRemitente = UserDetalles::find()->select(['nombreUserDetalles', 'apellidoUserDetalles'])->where(['idUser' => $dataRemitente->idRadiPersona])->one();
                    $nombreRemitente[] = $modelRemitente['nombreUserDetalles'].' '.$modelRemitente['apellidoUserDetalles'].' ('.Yii::$app->params['tipoPersonaNumber'][$dataRemitente->idTipoPersona].')';
                }
            }

            $nombresRemitentes = implode(", ", $nombreRemitente);
        }
        /** Fin Asignar el remitente del radicado seleccionado al radicado que se está creando*/

        # Se valida si el(los) id(s) del radicado son correctos, para agregarlo a la relacion con el id radicado creado.
        $idRadiAsociado = self::verificarRadicado($model->idRadiRadicado);

        if (isset($idRadiAsociado)) {

            #Asociar radicado padre a radicado hijo(nuevo)
            $modelRadiAsociado = new RadiRadicadosAsociados();
            $modelRadiAsociado->idRadiAsociado = $RadiRadicado['idRadiRadicado'];       // Radicado seleccionado para la combinacion
            $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;                  // Radicado que se genero

            if (!$modelRadiAsociado->save()) {
                return [
                    'status' => false,
                    'message' => Yii::t('app','errorValidacion'),
                    'errors' => $modelRadiAsociado->getErrors(),
                    'data' => null,
                ];
            }

            #Asociar radicado hijo(nuevo) a radicado padre
            $modelRadiAsociado = new RadiRadicadosAsociados();
            $modelRadiAsociado->idRadiAsociado = $model->idRadiRadicado;        // Radicado que se genero
            $modelRadiAsociado->idRadiCreado = $RadiRadicado['idRadiRadicado']; // Radicado seleccionado para la combinacion

            if (!$modelRadiAsociado->save()) {
                return [
                    'status' => false,
                    'message' => Yii::t('app','errorValidacion'),
                    'errors' => $modelRadiAsociado->getErrors(),
                    'data' => null,
                ];
            }
        }


        # Prioridad del radicado
        if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

        $dataRadicados = 'Id Radicado: '.$model->idRadiRadicado;
        $dataRadicados .= ', Número Radicado: '.$model->numeroRadiRadicado;
        $dataRadicados .= ', Asunto Radicado: '.$model->asuntoRadiRadicado;
        $dataRadicados .= ', Tipo Radicación: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
        $dataRadicados .= ', Tipo Documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
        $dataRadicados .= ', Prioridad: '.$prioridad;
        $dataRadicados .= ', Remitente/Destinatario: '.$nombresRemitentes;
        $dataRadicados .= ', Usuario Tramitador: '.$infoUserLogued['nombreUserDetalles'].' '.$infoUserLogued['apellidoUserDetalles'];
        $dataRadicados .= ', Usuario Creador: '.$infoUserLogued['nombreUserDetalles'].' '.$infoUserLogued['apellidoUserDetalles'];
        $dataRadicados .= ', Cantidad envíos correos electrónicos del radicado: '.$model->cantidadCorreosRadicado;
        $dataRadicados .= ', Fecha creación: '.$model->creacionRadiRadicado;
        $dataRadicados .= ', Estado: '.Yii::$app->params['statusTodoNumber'][$model->estadoRadiRadicado];

        #Radicado asociado
        $dataRadicados .= ', Id Radicado Asociado: ' . $RadiRadicado['idRadiRadicado'];
        $dataRadicados .= ', Radicado Asociado: ' . $RadiRadicado['numeroRadiRadicado'];

        $observation = 'Se creó un nuevo radicado: ' . $model->numeroRadiRadicado . ' asociado al radicado creador ' . $RadiRadicado['numeroRadiRadicado'];

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            true,
            $infoUserLogued['id'], //Id user
            $infoUserLogued['username'], //username
            Yii::$app->controller->route, //Modulo
            $observation, //texto para almacenar en el evento
            '',
            $dataRadicados, //Data
            array() //No validar estos campos
        );

        $observationFiling = Yii::$app->params['eventosLogTextRadicado']['New'] . ' asociado al radicado padre '. $RadiRadicado['numeroRadiRadicado'];

        $modelFlujos = WfWorkflowRadicado::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
        if($modelFlujos){
            /***    Log de Radicados  ***/
            $workflowResponse = HelperLog::logAddFiling(
                $infoUserLogued['id'], //Id user
                $infoUserLogued['idGdTrdDependencia'], // Id dependencia
                $model->idRadiRadicado, //Id radicado
                $idTransacion->idCgTransaccionRadicado,
                $observationFiling, //observación
                $model,
                array() //No validar estos campos
            );
            if(is_array($workflowResponse['workflow']) && $workflowResponse['workflow']['status'] == false){
                
                /*
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $workflowResponse['workflow']['message'],
                    'data' => ['error' => [$workflowResponse['workflow']['message']]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
                */
                return [
                    'status' => false,
                    'message' => $workflowResponse['workflow']['message'],
                    'errors' => [$workflowResponse['workflow']['message']],
                    'data' => $model,
                ];
            }
            /*** Logs de radicado y auditoría ***/
        }

        
        
        return [
            'status' => true,
            'message' => 'Ok',
            'errors' => [],
            'data' => $model,
        ];
    }

    /**
     * Función que valida si existe los ids de los radicados hijos en la D.B
     * @param $idRadicado [array] [Ids de los radicados hijos]
    */
    public static function verificarRadicado($idRadicado)
    {
        $modelRadicado = RadiRadicados::findOne(['idRadiRadicado' => $idRadicado]);

        if(!is_null($modelRadicado)){
            return $modelRadicado->idRadiRadicado;

        } /* else{
            return 'false';
        }  */
    }

    public function actionSignatureQr()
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
                //*** Fin desencriptación POST ***//

                $dataList = [];
                $model = GdFirmasQr::find()->where(['idGdFirmasQr' => $request['idGdFirmasQr']])->one();

                    $fechaRadicacion = HelperRadicacion::getFormatosFecha(date("d-m-Y",strtotime($model->radiRadicado->creacionRadiRadicado)))['formatoFrontend'];
                    $fechaCreacion   = HelperRadicacion::getFormatosFecha(date("d-m-Y",strtotime($model['creacionGdFirmasQr'])))['formatoFrontend'];
                    $userDetalles = $model->user->userDetalles;

                $dataList = [

                    'fechaFirma' => $fechaCreacion.' '.date("H:i a",strtotime($model['creacionGdFirmasQr'])),
                    'nombreUsuario' => $userDetalles['nombreUserDetalles'].' '. $userDetalles['apellidoUserDetalles'],
                    'dependencia' =>  $model->user->gdTrdDependencia['codigoGdTrdDependencia'].'-'.$model->user->gdTrdDependencia['nombreGdTrdDependencia'],
                    'permisoActual' => Yii::$app->params['statusTodoNumber'][$model->estadoGdFirmasQr],

                    'numeroRadicado' => $model->radiRadicado['numeroRadiRadicado'],
                    'fechaRadicado' => $fechaCreacion.' '.date("H:i a",strtotime($model->radiRadicado['creacionRadiRadicado'])),
                    'asuntoRadicado' => $model->radiRadicado['asuntoRadiRadicado'],
                ];

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => 'Ok',
                    'data' => $dataList,
                    'status' => 200,
                ];
                return HelperEncryptAes::encrypt($response, true);

            }else{
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        }else{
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

    /**
     * Función que actualiza los remitentes en crear radicado
     * @param $request que llega desde frontend
    */
    public static function updateRemitentes($request)
    {

        if (is_array($request['remitentes']) && $request['remitentes'] != '') {

            $dataSave = []; //Array de id del remitente y tipo persona

            foreach ($request['remitentes'] as $dataSender) {

                // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                // siempre y cuando este no exista.
                if($dataSender['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']){

                    // Se valida el correo y el documento que llegan por el formulario de radicación y si no existen se procede
                    // a validar si llega el campo id, para que asi se pueda buscar el cliente y poder actualizarlo, solo aplica
                    // para los clientes.
                    $verificarCliente = ClientesController::verificarCliente($dataSender['numeroDocumentoCliente'], $dataSender['correoElectronicoCliente']);

                    if($verificarCliente['status'] == 'false'){

                        if($verificarCliente['idCliente'] != ''){

                            $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                            $modelcliente->attributes = $dataSender;

                            if($dataSender['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['personaNatural']){

                                $explodeDatosCli = explode(' ', trim($modelcliente->nombreCliente));
                                if(count($explodeDatosCli) == 2){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[1];
                                }
                                elseif(count($explodeDatosCli) == 3){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[2];
                                    $modelcliente->segundoNombreCliente = $explodeDatosCli[1];
                                }
                                elseif(count($explodeDatosCli) == 4){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[2];
                                    $modelcliente->segundoNombreCliente = $explodeDatosCli[1];
                                    $modelcliente->segundoApellidoCliente = $explodeDatosCli[3];
                                }

                            }else{
                                $modelClienteNombre = $modelcliente->nombreCliente;
                            }

                            $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                            $modelClienteDireccion = $modelcliente->direccionCliente;


                        } else {
                            // Al modelo del cliente se le asigna el valor de lo que llega por POST
                            $modelcliente = new Clientes;
                            $modelcliente->attributes = $dataSender;

                            if($dataSender['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['personaNatural']){

                                $explodeDatosCli = explode(' ', trim($modelcliente->nombreCliente));
                                if(count($explodeDatosCli) == 2){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[1];
                                }
                                elseif(count($explodeDatosCli) == 3){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[2];
                                    $modelcliente->segundoNombreCliente = $explodeDatosCli[1];
                                }
                                elseif(count($explodeDatosCli) == 4){
                                    $modelcliente->nombreCliente = $explodeDatosCli[0];
                                    $modelcliente->primerApellidoCliente = $explodeDatosCli[2];
                                    $modelcliente->segundoNombreCliente = $explodeDatosCli[1];
                                    $modelcliente->segundoApellidoCliente = $explodeDatosCli[3];
                                }

                            }
                        }

                        /**
                         * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                         * no permitir guardar dicha información y debera arrojar error.
                        */
                        $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                        if($modelClienteDetalle){

                            if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username &&
                                ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or
                                 $dataSender['nombreCliente'] != $modelClienteNombre or
                                 $dataSender['direccionCliente'] != $modelClienteDireccion
                                )
                            ){

                                $validUpdate = false;  //Se guardo correctamente
                                return [
                                    'validUpdate' => $validUpdate,
                                    'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                ];
                            }
                        }

                        if($modelcliente->save()){
                            $dataSave[] = [
                                'idRemitente' => $modelcliente->idCliente,
                                'idTipoPersona' => $dataSender['idTipoPersona']
                            ];

                        } else {
                            // $transaction->rollBack();
                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => Yii::t('app', 'errorValidacion'),
                                'data' => $modelcliente->getErrors(),
                                'status' => Yii::$app->params['statusErrorValidacion'],
                                'adasdasd' => '1asd'
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }

                    } else {

                        if(isset($dataSender['idCliente']['cliente'])){
                            if($dataSender['idCliente']['cliente'] != ''){
                                $modelcliente = Clientes::findOne(['idCliente' => $dataSender['idCliente']['cliente']]);
                                $modelClienteNombre = $modelcliente->nombreCliente;
                                $modelClienteEmail = $modelcliente->correoElectronicoCliente;
                                $modelClienteDireccion = $modelcliente->direccionCliente;
                                
                                $modelcliente->attributes = $dataSender;
    
                                if($dataSender['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['personaNatural']){
    
                                    $explodeDatosCli = explode(' ', trim($modelcliente->nombreCliente));
                                    if(count($explodeDatosCli) == 2){
                                        $modelcliente->nombreCliente = $explodeDatosCli[0];
                                        $modelcliente->primerApellidoCliente = $explodeDatosCli[1];
                                    }
                                    elseif(count($explodeDatosCli) == 3){
                                        $modelcliente->nombreCliente = $explodeDatosCli[0];
                                        $modelcliente->primerApellidoCliente = $explodeDatosCli[1];
                                        $modelcliente->segundoNombreCliente = $explodeDatosCli[2];
                                    }
                                    elseif(count($explodeDatosCli) == 4){
                                        $modelcliente->nombreCliente = $explodeDatosCli[0];
                                        $modelcliente->primerApellidoCliente = $explodeDatosCli[1];
                                        $modelcliente->segundoNombreCliente = $explodeDatosCli[2];
                                        $modelcliente->segundoApellidoCliente = $explodeDatosCli[3];
                                    }
    
                                }
    
                                /** 
                                 * Si el cliente que llega hace referenca al anonimo y si los campos llegan diferentes a los existente
                                 * no permitir guardar dicha información y debera arrojar error.
                                */
                                $modelClienteDetalle = ClientesCiudadanosDetalles::findOne(['idCliente' => $modelcliente->idCliente]);
                                if($modelClienteDetalle){
    
                                    if(Yii::$app->params['userPublicPage'] == $modelClienteDetalle->user->username && 
                                        ($dataSender['correoElectronicoCliente'] != $modelClienteEmail or 
                                        $dataSender['nombreCliente'] != $modelClienteNombre or
                                        $dataSender['direccionCliente'] != $modelClienteDireccion
                                        )
                                    ){
                                        $validUpdate = false;  //Se guardo correctamente
                                        return [
                                            'validUpdate' => $validUpdate,
                                            'model' => ['error' => [Yii::t('app', 'noUpdateUserPqrs')]]
                                        ];
                                    }
                                }
    
                                if(!$modelcliente->save()) {
    
                                    // $transaction->rollBack();
                                    Yii::$app->response->statusCode = 200;
                                    $response = [
                                        'message' => Yii::t('app', 'errorValidacion'),
                                        'data' => $modelcliente->getErrors(),
                                        'status' => Yii::$app->params['statusErrorValidacion']
                                    ];
                                    return HelperEncryptAes::encrypt($response, true);
                                }
                            }
                            
                           
                            $dataSave[] = [
                                'idRemitente' => $dataSender['idCliente']['cliente'],
                                'idTipoPersona' => $dataSender['idTipoPersona']
                            ];  
                        }
                                           
                    }            

                } else {
                    if(isset($dataSender['idCliente']['user'])){
                        $dataSave[] = [
                            'idRemitente' => $dataSender['idCliente']['user'],
                            'idTipoPersona' => $dataSender['idTipoPersona']
                        ];
                    }
                }
            }
        }

    }

    public static function saveAnexUpload($modelRadicado, $fileUpload)
    {
        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'attachment']);
        $userLogin = UserDetalles::find()->select(['nombreUserDetalles','apellidoUserDetalles'])->where(['idUser' => Yii::$app->user->identity->id])->one();

        $anio = date('Y');
        $idRadicado = $modelRadicado->idRadiRadicado;

        $modelDependencia = GdTrdDependencias::findOne($modelRadicado->idTrdDepeUserCreador);

        $codigoDependencia = $modelDependencia->codigoGdTrdDependencia;
        $numeroRadicado = $modelRadicado->numeroRadiRadicado;
        //$idRadicado = $modelRadicado->idRadiRadicado;

        # Se va a asignar el tipo documental del radicado, ya no es del formulario.
        $tipoDocu = $modelRadicado->idTrdTipoDocumental;

        $pathUploadFile = $anio. "/" . $codigoDependencia;

        $modelDocumento = RadiDocumentos::find()
            ->where(['idRadiRadicado' => $idRadicado ])
            ->orderBy(['numeroRadiDocumento' => SORT_DESC])
            ->one();

        $numeroDocumento = 1;
        if(!empty($modelDocumento)){
            $numeroDocumento = (int) $modelDocumento->numeroRadiDocumento + 1;
        }

        $descripcion = 'Anexo cargado al radicar';

        $modelDocumento = new RadiDocumentos();
        $modelDocumento->nombreRadiDocumento = $fileUpload->name;
        $modelDocumento->rutaRadiDocumento = $pathUploadFile;
        $modelDocumento->extencionRadiDocumento =  $fileUpload->extension;
        $modelDocumento->idRadiRadicado = $idRadicado;
        $modelDocumento->idGdTrdTipoDocumental = $tipoDocu;
        $modelDocumento->descripcionRadiDocumento = $descripcion;
        $modelDocumento->idUser = Yii::$app->user->identity->id;
        $modelDocumento->numeroRadiDocumento = $numeroDocumento;

        $modelDocumento->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        $modelDocumento->creacionRadiDocumento = date('Y-m-d H:i:s');

        $modelDocumento->isPublicoRadiDocumento = 0;

        $tamano = $fileUpload->size / 1000;
        $modelDocumento->tamanoRadiDocumento = '' . $tamano . ' KB';

        if(!$modelDocumento->save()){
            return [
                'status' => false,
                'data' => [],
                'errors' => $modelDocumento->getErrors(),
            ];
        }

        //Se actualiza el nombre de documento ya que se necesita el id que genera a insertar la tabal
        $nomArchivo = "$numeroRadicado-" . $numeroDocumento . ".$fileUpload->extension";

        $modelDocumento->nombreRadiDocumento = $nomArchivo;

        if(!$modelDocumento->save()) {
            return [
                'status' => false,
                'data' => [],
                'errors' => $modelDocumento->getErrors(),
            ];
        }

        #Si el radicado esta incluido en un expediente, se agrega el documento recién subido al índice

        /***    Log de Radicados  ***/
        $workflowResponse = HelperLog::logAddFiling(
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
            $modelDocumento->idRadiRadicado, //Id radicado
            $idTransacion->idCgTransaccionRadicado,
            Yii::$app->params['eventosLogTextRadicado']['FileUpload'] . $modelDocumento->nombreRadiDocumento . ', con el nombre de: ' .$fileUpload->name. ', y su descripción: '. $descripcion,
            $modelDocumento,
            array() //No validar estos campos
        );
        if($workflowResponse !== true){
            return [
                'status' => false,
                'data' => [],
                'errors' => ['error' => [$workflowResponse]],
            ];
        }
        /***  Fin  Log de Radicados  ***/

        // Verificar que la carpeta exista y crearla en caso de que no exista
        $createDirectoryResponse = HelperBodega::createDirectory($pathUploadFile);
        if (!$createDirectoryResponse['status']) {
            return $createDirectoryResponse;
        }
        
        $uploadExecute = HelperBodega::saveUploadedFile($pathUploadFile, $nomArchivo, $fileUpload);

        if ($uploadExecute) {

            ///////////////////////// EXTRAER TEXTO  ////////////////////////
            $helperExtraerTexto = new HelperExtraerTexto($pathUploadFile . $nomArchivo);

            $helperOcrDatos = $helperExtraerTexto->helperOcrDatos(
                $modelDocumento->idRadiDocumento,
                Yii::$app->params['tablaOcrDatos']['radiDocumentos']
            );

            if($helperOcrDatos['status'] != true){
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => $helperOcrDatos['message'],
                    'data'    => $helperOcrDatos['data'],
                    'status'  => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            ///////////////////////// EXTRAER TEXTO  ////////////////////////

            $gdTrdTiposDocumentales = GdTrdTiposDocumentales::find()->select(['nombreTipoDocumental'])->where(['idGdTrdTipoDocumental' => $modelDocumento->idGdTrdTipoDocumental])->one();

            $RadiDocumentos = new RadiDocumentos();
            $attributeLabels = $RadiDocumentos->attributeLabels();

            $dataOld = '';
            $dataNew = $attributeLabels['idRadiDocumento'] . ': ' . $modelDocumento->idRadiDocumento
                . ', ' . $attributeLabels['nombreRadiDocumento'] . ': ' . $modelDocumento->nombreRadiDocumento
                . ', ' . $attributeLabels['descripcionRadiDocumento'] . ': ' . $modelDocumento->descripcionRadiDocumento
                . ', Tipo Documental: ' . $gdTrdTiposDocumentales['nombreTipoDocumental']
            ;

            if ($modelRadicado->isRadicado == true || $modelRadicado->isRadicado == 1) {
                $typeRadiOrConsecutivo = ', al radicado: ';
                $arrayTypeRadiOrConsecutive[] = 'radicado';
            } else {
                $typeRadiOrConsecutivo = ', al consecutivo: ';
                $arrayTypeRadiOrConsecutive[] = 'consecutivo';
            }

            /*** log Auditoria ***/
            HelperLog::logAdd(
                true,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                Yii::$app->params['eventosLogText']['FileUpload'] . ' con el nombre: '.$fileUpload->name. $typeRadiOrConsecutivo .  $modelRadicado->numeroRadiRadicado . ' por el usuario: ' . $userLogin['nombreUserDetalles'] . ' ' . $userLogin['apellidoUserDetalles'], // texto para almacenar en el evento
                $dataOld,
                $dataNew, //Data
                array() //No validar estos campos
            );
            /***  Fin log Auditoria   ***/

                                                    
        
                // $mail = Yii::$app->user->identity->email;
                // $mailSubject = Yii::t('app', 'sendCitizenUserSubject');
                // $textHead = Yii::t('app', 'sendCitizenUserHead');                               
                // $textBody = Yii::t('app', 'messagesUploadFile', [
                //     'numRadicado' => $numeroRadicado
                // ]);
                // $bodyMail = 'radicacion-html';

                // $envioCorreo = CorreoController::cargaAnexo($email, $textHead, $textBody);

            return [
                'status' => true,
                'data' => [],
                'errors' => [],
            ];

        } else {
            return [
                'status' => false,
                'data' => [],
                'errors' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
            ];
        }

        $radicadosProcesados[] = $modelRadicado->numeroRadiRadicado;
    }

    /** Función que se ejecuta cuando se utiliza el proceso de radicación, para saber la cantidad especifica de registros */
    public function actionComercial()
    {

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

            $request = $request['data'];
            $modelRadicados = RadiRadicados::find()
                ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
                ->andWhere([Yii::$app->params['like'], 'creacionRadiRadicado', date('Y-m')])
            ->all();

            if(count($modelRadicados) >= $request){
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [Yii::t('app', 'No se pueden crear mas registros en el sistema, comuniquese con el area comercial de SkinaTech.')],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }else{
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', ''),
                    'data' => [Yii::t('app', '')],
                    'status' => Yii::$app->response->statusCode,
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

    public function actionDownloadFormat()
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        $fileName = 'formato-destinatarios-masivas.xlsx';
        $pathFile = Yii::getAlias('@webroot') . '/user_formats';
        
        /* Enviar archivo en base 64 como respuesta de la petición **/
        if(file_exists($pathFile . '/' . $fileName)){

            $dataFile = base64_encode(file_get_contents($pathFile . '/' . $fileName));
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $fileName,
                'status' => 200,
                'ruta' => $pathFile . '/' . $fileName,
            ];
            $return = HelperEncryptAes::encrypt($response, true);
            $return['datafile'] = $dataFile;
            return $return;

        } else {
            Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'filecanNotBeDownloaded')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function numberByLetter($letter)
    {

        $letterArray = array(
            'A' => 0,
            'B' => 1,
            'C' => 2,
            'D' => 3,
            'E' => 4,
            'F' => 5,
            'G' => 6,
            'H' => 7,
            'I' => 8,
            'J' => 9,
            'K' => 10,
        );

        return $letterArray[$letter];
    }

    public function actionLoadMassiveFile($request)
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);

        $fileUploadTemplateMassive = UploadedFile::getInstanceByName('fileUploadTemplateMassive');
        $fileUpload = UploadedFile::getInstanceByName('fileUploadMassive');
        if(isset($fileUpload->error) && $fileUpload->error === 1) {
            $uploadMaxFilesize = ini_get('upload_max_filesize');
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'uploadMaxFilesize', [
                    'uploadMaxFilesize' => $uploadMaxFilesize
                ])]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        if ($fileUpload) {
            $resultado = HelperFiles::validateCgTamanoArchivo($fileUpload);
            if(!$resultado['ok']) {
                $orfeoMaxFileSize = $resultado['data']['orfeoMaxFileSize'];

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'orfeoMaxFileSize', [
                        'orfeoMaxFileSize' => $orfeoMaxFileSize
                        ])]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            if (!in_array($fileUpload->extension, ['xlsx','xls'])) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'mailIncorrectFormat')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $rutaOk = true;
            $pathUploadFile = Yii::getAlias('@webroot') . "/" . Yii::$app->params['routeMassive'] . "/" . Yii::$app->params['nomCarpetaRadicacion'] . '/';
            if (!file_exists($pathUploadFile)) {
                if (!FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true)) {
                    $rutaOk = false;
                }
            }

            if ($rutaOk == false) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            $id = Yii::$app->user->identity->id;
            # Nombre del archivo que se esta cargando al cual se le establece un nombre estandar
            $nomArchivo = "tmp_carga_masiva_radicacion_" . $id . "." . $fileUpload->extension;
            $uploadExecute = $fileUpload->saveAs($pathUploadFile . $nomArchivo);

            if ($uploadExecute) {
                if(!Yii::$app->user->isGuest) {
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        Yii::$app->params['eventosLogText']['FileUpload'], // texto para almacenar en el evento
                        [],
                        [], //Data
                        array() //No validar estos campos
                    );
                }

                return SELF::fileValidate($nomArchivo, $request, $fileUploadTemplateMassive);

            } else {

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'noPermissionsToAccessDirectory')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'canNotUpFile')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    public function fileValidate($nomArchivo, $request, $fileUploadTemplateMassive)
    {
        $dataListErr = [];

        $pathUploadFile = Yii::getAlias('@webroot') . "/" . Yii::$app->params['routeMassive'] . "/" . Yii::$app->params['nomCarpetaRadicacion'] . '/' . $nomArchivo;

        if (file_exists($pathUploadFile)) {
            $documento = IOFactory::load($pathUploadFile);
            $indiceHoja = 0;

            $hojaActual = $documento->getSheet($indiceHoja);
            $maxCell = $hojaActual->getHighestRowAndColumn();
            $hojaActualArray = $hojaActual->rangeToArray("A1:K" . $maxCell['row']);

            $titleText = array(
                'Nombre o razón social',
                'Segundo nombre',
                'Primer apellido o representante legal',
                'Segundo apellido',
                'Tipo de persona',
                'Documento de identidad',
                'Correo electrónico',
                'Municipio',
                'Dirección',
            );

            $idTiposPersonas = [];
            $idsTiposPersonas = [];
            $tiposPersonas = TiposPersonas::find()->where(['estadoPersona' => Yii::$app->params['statusTodoText']['Activo']])->all();
            foreach ($tiposPersonas as $tipoPersona) {
                $idsTiposPersonas[] = $tipoPersona['tipoPersona'];
                $idTiposPersonas[$tipoPersona['tipoPersona']] = $tipoPersona['idTipoPersona'];
            }

            $idNivelGeografico3 = [];
            $idsNivelGeografico3 = [];
            $nivelGeografico3 = NivelGeografico3::find()->all();
            foreach ($nivelGeografico3 as $nivelGeografico) {
                $idsNivelGeografico3[] = $nivelGeografico['nomNivelGeografico3'];
                $idNivelGeografico3[$nivelGeografico['nomNivelGeografico3']] = array($nivelGeografico['nivelGeografico3'], $nivelGeografico['idNivelGeografico2']);
            }

            $idNivelGeografico2 = [];
            $nivelGeografico2 = NivelGeografico2::find()->all();
            foreach ($nivelGeografico2 as $nivelGeografico) {
                $idNivelGeografico2[$nivelGeografico['nivelGeografico2']] = $nivelGeografico['idNivelGeografico1'];
            }

            $fila = 1;

            $procesarFilasArray = [];

            foreach ($hojaActualArray as $i => $row) {
                $procesarFilas = [];
                if ($i == 0) {
                    foreach ($row as $celda) {
                        if ($celda != '') {
                            if (!in_array($celda, $titleText)) {
                                $dataListErr['Fila ' . $fila][] = Yii::t('app', 'dataListErrTitle') . " -- " . $celda;
                            }
                        }
                    }

                } elseif ($i > 0) {
                    $nombreORazonSocial = trim($row[$this->numberByLetter('A')]);
                    $segundoNombre = trim($row[$this->numberByLetter('B')]);
                    $primerApellido = trim($row[$this->numberByLetter('C')]);
                    $segundoApellido = trim($row[$this->numberByLetter('D')]);
                    $tipoPersona = $row[$this->numberByLetter('E')];
                    $documentoIdentidad = trim($row[$this->numberByLetter('F')]);
                    $correoElectronico = trim($row[$this->numberByLetter('G')]);
                    $municipio = $row[$this->numberByLetter('H')];
                    $direccion = trim($row[$this->numberByLetter('I')]);

                    $procesarFilas['telefonoCliente'] = '0';

                    if (
                        $nombreORazonSocial == '' &&
                        $segundoNombre == '' &&
                        $primerApellido == '' &&
                        $segundoApellido == '' &&
                        $tipoPersona == '' &&
                        $documentoIdentidad == '' &&
                        $correoElectronico == '' &&
                        $municipio == '' &&
                        $direccion == ''
                    ) {

                        $ignorarFilas[] = $i;

                    } else {
                        if (is_null($nombreORazonSocial) || $nombreORazonSocial == '') {
                            $nomColumna = 'Nombre o razón social';
                            $dataListErr['Fila ' . $fila][] = Yii::t('app', 'dataNull', [
                                'fila' => $fila,
                                'nomColumna' => $nomColumna
                            ]);

                        } elseif (strlen($nombreORazonSocial) > 80) {
                            $nomColumna = 'Nombre o razón social';
                            $dataListErr['Fila ' . $fila][] = Yii::t('app', 'maxLimitName', [
                                'fila' => $fila,
                                'nomColumna' => $nomColumna
                            ]);

                        } else {
                            $procesarFilas['nombreCliente'] = $nombreORazonSocial;
                        }

                        $procesarFilas['segundoNombreCliente'] = $segundoNombre;

                        if (is_null($primerApellido) || $primerApellido == '') {
                            $nomColumna = 'Primer apellido o representante legal';
                            $dataListErr['Fila ' . $fila][] = Yii::t('app', 'dataNull', [
                                'fila' => $fila,
                                'nomColumna' => $nomColumna
                            ]);
                        } else {
                            $procesarFilas['primerApellidoCliente'] = $primerApellido;
                        }

                        $procesarFilas['segundoApellidoCliente'] = $segundoApellido;

                        if (is_null($tipoPersona) || $tipoPersona == '') {
                            $nomColumna = 'Tipo de persona';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } elseif (!in_array($tipoPersona, $idsTiposPersonas)) {
                            $nomColumna = 'Tipo de persona';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } else {
                            $procesarFilas['idTipoPersona'] = $idTiposPersonas[$tipoPersona];
                        }

                        if (is_null($documentoIdentidad) || $documentoIdentidad == '') {
                            $nomColumna = 'Documento de identidad';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } else {
                            $procesarFilas['numeroDocumentoCliente'] = $documentoIdentidad;
                        }

                        if (is_null($correoElectronico) || $correoElectronico == '') {

                            $nomColumna = 'Correo Electrónico';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } elseif (!filter_var($correoElectronico, FILTER_VALIDATE_EMAIL)) {
                            $nomColumna = 'Correo Electrónico';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataListErrCorreo' , [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna,
                                'valorCell' => $correoElectronico
                            ]);
                        } elseif (strlen($correoElectronico) > 80) {
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'maxLimitEmail', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } else {
                            $procesarFilas['correoElectronicoCliente'] = $correoElectronico;
                        }


                        if (is_null($municipio) || $municipio == '') {
                            $nomColumna = 'Municipio';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } elseif (!in_array($municipio, $idsNivelGeografico3)) {
                            $nomColumna = 'Municipio';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } else {
                            $procesarFilas['idNivelGeografico3'] = $idNivelGeografico3[$municipio][0];
                            $procesarFilas['idNivelGeografico2'] = $idNivelGeografico3[$municipio][1];
                            $procesarFilas['idNivelGeografico1'] = $idNivelGeografico2[$idNivelGeografico3[$municipio][1]];
                        }

                        if (is_null($direccion) || $direccion == '') {
                            $nomColumna = 'Direccion';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'dataNull', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);

                        } elseif (strlen($direccion) > 80){
                            $nomColumna = 'Direccion';
                            $dataListErr['Fila ' . $fila][] =  Yii::t('app', 'maxLimitName', [
                                'fila'      => $fila,
                                'nomColumna'=> $nomColumna
                            ]);
                        } else {
                            $procesarFilas['direccionCliente'] = $direccion;
                        }

                        $procesarFilasArray[] = $procesarFilas;
                    }
                }

                $fila++;
            }

            if (count($dataListErr) == 0) {
                $decrypted = HelperEncryptAes::decryptGET($request, true);
                $request = $decrypted['request'];
                $request['data']['remitentes'] = $procesarFilasArray;
                return $this->actionCreate(true, $request, $fileUploadTemplateMassive);
            } else {

                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app','errorValidacion'),
                    'data' => $dataListErr,
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app','errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'fileCanNotBeProcessed')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    protected static function FunctionLogUsers()
    {
        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::t('app', 'accessDenied')[1],
            [],
            [], //Data
            array() //No validar estos campos
        );
        /***    Log de Auditoria  ***/
    }

    public function actionCreateExpress( $request, $fileUploadTemplateMassive = null)
    {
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
        $isMassive = false;
        $requestData = $request;        
        $file = UploadedFile::getInstanceByName('fileUploadTemplateExpress');

        $roles = Yii::$app->user->identity->rol->rolesTiposOperaciones;
        $controller = Yii::$app->controller->route;
        if ( HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            if (!empty($requestData)) {

                ini_set('memory_limit', '3073741824');
                ini_set('max_execution_time', 90000);

                # Declaración de variables

                $request = $requestData['data'];
                $errores = [];
                $emailUsuario = [];
                $radicados = [];        // Guarda el modelo completo del radicado, esto es por cada remitente seleccionado
                $numerosRadicados = ''; // Guarda los numeros de radicados concatenados para el mensaje final del frontend
                $dataRadicados = '';    //Data para el log
                $isRadicado = false;
                $statusFileUpload = false;
                $fileUpload = null;
                $isRadicacionMail = false;
                // $requestEmail = $requestData['dataEmail'];
                $observacionAdicional = '';  //Observacion adicional del log radicados
                $infoMailProcess = '';

                //Cambia el valor true - false de autorización a 0 - 10
                if(isset($request['autorizacionRadiRadicados'])){
                    if($request['autorizacionRadiRadicados']){
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['correo'];
                    }else {
                        $request['autorizacionRadiRadicados'] = Yii::$app->params['autorizacionRadiRadicado']['text']['fisico'];
                    }
                }else {
                    $request['autorizacionRadiRadicados'] = null;
                }

                # Transacción de crear radicado
                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'add']);

                # Se aplica el calculo de la fecha de vencimiento
                $calcularfechaVencimiento = self::calcularfechaVencimiento($request['idTrdTipoDocumental'], $request['diasRestantes']);
                $request['fechaVencimientoRadiRadicados'] = date("Y-m-d H:i:s", strtotime($calcularfechaVencimiento['fechaFormatoDB']));

                # Se consulta el id del user para obtener su nombre
                $dependencias = $request['idTrdDepeUserTramitador'];
                $funcionarios = $request['user_idTramitador'];

                $request['idTrdDepeUserTramitador'] = '';
                $request['user_idTramitador'] = '';
                foreach($funcionarios as $func){
                    $emailUsuario = array_merge($emailUsuario, User::find()->where(['id' => $func])->all());
                }
                $modelUserDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);

                # Se consulta la información de la configuración realizada para el cliente al que se le esta implementando ORFEO NG
                $modelCgNumeroRadicado = CgNumeroRadicado::findOne(['estadoCgNumeroRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                $modelDependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia]);

                #Consulta el usuario y tipoDocumento para los clientes que no tienen usuario en la aplicación
                $idUserCiudadano = Yii::$app->params['clientesciudadanosdetalles']['idUser'];
                $idTipoIdentificacionCiudadano = Yii::$app->params['clientesciudadanosdetalles']['idTipoIdentificacion'];

                /** Comprueba si el remitente es nuevo */
                if(!empty($request['remitentes'][0]) && $request['remitentes'][0]['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']
                        && empty($request['remitentes'][0]['idCliente'])){
                    $request['field-validate'] = false;
                }

                /** Comprueba si el radicado esta repetido */
                if(isset($request['field-validate']) && $request['field-validate'] === true){

                    # llama función que actualiza los remitenes
                    $reply = self::updateRemitentes($request);
                    if(isset($reply['validUpdate']) && $reply['validUpdate'] == false){

                        //$transaction->rollBack();
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => Yii::t('app', 'errorValidacion'),
                            'data' => $reply['model'],
                            'status' => Yii::$app->params['statusErrorValidacion'],
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }

                    if($request['field-validate'] === true) {
                        $modelRadicados = RadiRadicados::find()->select(['radiRemitentes.idRadiRadicado']);

                        if(isset($request['remitentes'])){

                            $remitente = $request['remitentes'][0];
                            $modelRadicados =  HelperQueryDb::getQuery('innerJoin', $modelRadicados, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
                            $modelRadicados->andWhere(['radiRemitentes.idTipoPersona' => $remitente['idTipoPersona']]);

                            if($remitente['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']){
                                $modelRadicados->andWhere(['radiRemitentes.idRadiPersona' => $remitente['idCliente']['cliente']]);
                            } else {
                                $modelRadicados->andWhere(['radiRemitentes.idRadiPersona' => $remitente['idCliente']['user']]);
                            }

                        }

                        if(isset($request['idCgTipoRadicado'])){
                            $modelRadicados->andWhere(['radiRadicados.idCgTipoRadicado' => $request['idCgTipoRadicado']]);
                        }

                        if(isset($request['idTrdTipoDocumental'])){
                            $modelRadicados->andWhere(['radiRadicados.idTrdTipoDocumental' => $request['idTrdTipoDocumental']]);
                        }

                        $fechaCreacion = date("Y-m-d");
                        $fechaCreacionInicial = $fechaCreacion .Yii::$app->params['timeStart'];
                        $fechaCreacionFinal = $fechaCreacion .Yii::$app->params['timeEnd'];
                        $modelRadicados->andWhere(['between', 'creacionRadiRadicado',  $fechaCreacionInicial,  $fechaCreacionFinal]);                       
                        $modelRadicado = $modelRadicados->all();    
                        
                        if(!empty($modelRadicado)){

                            if ($request['idCgTipoRadicado']== Yii::$app->params['idCgTipoRadicado']['radiEntrada'] || $request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']) {
                                $msg = Yii::t('app', 'posibleDuplicateFiling');
                            } else {
                                $msg = Yii::t('app', 'posibleDuplicateFilingTmp');
                            }
                            /** Crear un nuevo acuse de recibo*/
                            foreach($funcionarios as $func){
                                foreach($modelRadicado as  $rad){
                                    $radiAcuseRecibo = new RadiAcuseRecibo();
                                    $radiAcuseRecibo->idRadiRadicado = $rad->idRadiRadicado;
                                    $radiAcuseRecibo->idUserEnvio = Yii::$app->user->identity->id;
                                    $radiAcuseRecibo->fechaEnvioRadiAcuseRecibo = date('Y-m-d H:i:s');
                                    $radiAcuseRecibo->idUserAbrio = $func;
                                    $radiAcuseRecibo->save();
                                }
                                
                            }

                            Yii::$app->response->statusCode = 200;
                            $response = [
                                'message' => $msg,
                                'data' => 'duplicate',
                                'status' => 200,
                            ];
                            return HelperEncryptAes::encrypt($response, true);
                        }
                    }
                }
                    // PROCESO DE RADICACIÓN EXPRESS
                    if (is_array($request['remitentes']) && $request['remitentes'] != '') {

                        foreach ($request['remitentes'] as $key => $remitente) {

                            //Inicio de la transacción
                            $transaction = Yii::$app->db->beginTransaction();

                            # Fecha documento
                            $request['fechaDocumentoRadiRadicado'] = explode('T', $request['fechaDocumentoRadiRadicado'])[0];

                            $model = new RadiRadicados;
                            $model->esMasivoRadiRadicado =  0;

                            if ($request['asuntoRadiRadicado']) {
                                $patron = '/[\x{1F600}-\x{1F64F}]|[\x{1F300}-\x{1F5FF}]|[\x{1F680}-\x{1F6FF}]|[\x{2600}-\x{26FF}]|[\x{2700}-\x{27BF}]/u';

                                // Reemplazar emojis por espacios en blanco
                                $newValue = preg_replace($patron, ' ', $request['asuntoRadiRadicado']);
                                $request['asuntoRadiRadicado'] = trim($newValue);
                            }

                            if (!isset($request['numeroRadiRadicado'])) {
                                // Se envia a la función de generar número de radicado la información de los modelos que se consultan
                                $estructura = self::generateNumberFiling($request['idCgTipoRadicado'], $modelCgNumeroRadicado, $modelDependencia);
                            }
                            $model->attributes = $request;
                            $model->numeroRadiRadicado = $estructura['numeroRadiRadicado'];

                            if (isset($request['tipoPermisoRadiRadicado'])) {
                                if ($request['tipoPermisoRadiRadicado']) {
                                    $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
                                } else {
                                    $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                                }
                            } else {
                                $model->tipoPermisoRadiRadicado = CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoPublico');
                            }              

                            # Prioridad del radicado
                            if ($request['PrioridadRadiRadicados'] == true) {$prioridad = 1;} else { $prioridad = 0;}
                            $model->PrioridadRadiRadicados = $prioridad;

                            # Información del creador del radicado
                            $model->user_idCreador = Yii::$app->user->identity->id;
                            $model->idTrdDepeUserCreador = Yii::$app->user->identity->idGdTrdDependencia;

                            // Si el tipo de persona es diferente a funcionario se realiza el proceso de creación del cliente
                            // siempre y cuando este no exista.
                            if ($remitente['idTipoPersona'] != Yii::$app->params['tipoPersonaText']['funcionario']) {

                                $verificarCliente = ClientesController::verificarCliente($remitente['numeroDocumentoCliente'], $remitente['correoElectronicoCliente'], false);

                                if ($verificarCliente['status'] == 'false') {

                                    # Se valida que si llega "0000" se debe asignar un consecutivo al documento de identidad
                                    if($remitente['numeroDocumentoCliente'] == '0000'){

                                        # Configuración general para obtener el consecutivo a asignar
                                        $configGeneral = ConfiguracionGeneralController::generalConfiguration();
                                        $numeroDocConsecutivo = (int) $configGeneral['data']['iniConsClienteCgGeneral'] + 1;
                                        $numeroDocConsecutivo = str_pad($numeroDocConsecutivo,11,'0', STR_PAD_LEFT);
                                        $remitente['numeroDocumentoCliente'] = (string) $numeroDocConsecutivo;

                                        # Una vez asignado el numero se actualiza el valor de la tabla
                                        $modelCgGeneral = CgGeneral::findOne(['estadoCgGeneral' =>  CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
                                        $modelCgGeneral->iniConsClienteCgGeneral = $remitente['numeroDocumentoCliente'];
                                        $modelCgGeneral->save();
                                    }

                                    // Al modelo del cliente se le asigna el valor de lo que llega por POST
                                    $modelcliente = new Clientes;
                                    $modelcliente->attributes = $remitente;

                                    $modelcliente->primerApellidoCliente = $remitente['primerApellidoCliente'];

                                    if ($modelcliente->save()) {
                                        $idRemitente = $modelcliente->idCliente;
                                    } else {
                                        Yii::$app->response->statusCode = 200;
                                        $response = [
                                            'message' => Yii::t('app','errorValidacion'),
                                            'data' => $modelcliente->getErrors(),
                                            'status' => Yii::$app->params['statusErrorValidacion'],
                                        ];
                                        return HelperEncryptAes::encrypt($response, true);
                                    }

                                } else {
                                    $idRemitente = $verificarCliente['idCliente'];
                                }
                            } else {
                                if (isset($remitente['idCliente']['user'])) {
                                    $idRemitente = $remitente['idCliente']['user'];
                                }
                            }
                            // Si se guarda correctamente el radicado
                            if ($model->save()) {
                                $idsParaLoadFormat[] = array('id' => $model->idRadiRadicado);
                                if(!$isMassive){

                                     //busar el Workflowpara obtener el id
                                    $relacionWorkflowRadicado =  new WfWorkflowRadicado();
                                    $relacionWorkflowRadicado->idRadiRadicado = $model->idRadiRadicado;
                                    if ($request['estadoWfWorkflowRadicado'] == true) {
                                        $relacionWorkflowRadicado->idWfWorkflow = $request['idCgWorkflow'];
                                        $relacionWorkflowRadicado->estadoWfWorkflowRadicado = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                    } else {
                                        $relacionWorkflowRadicado->estadoWfWorkflowRadicado = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                        $relacionWorkflowRadicado->idWfWorkflow = CgEstados::getCodigoEstado('statusTodoText', 'inactivo');
                                    }
                                    $relacionWorkflowRadicado->save();
                                }

                                HelperRadicacion::createResponsables($model, $funcionarios, $dependencias);

                                # Se procede a guardar en la tabla de remitentes la relación del remitente con el radicado
                                $modelRemitentes = new RadiRemitentes();
                                $modelRemitentes->idRadiRadicado = $model->idRadiRadicado;
                                $modelRemitentes->idRadiPersona = $idRemitente;
                                $modelRemitentes->idTipoPersona = $remitente['idTipoPersona'];

                                if (!$modelRemitentes->save()) {
                                    $errores[] = $modelRemitentes->getErrors();
                                }

                                #valida si es un PQRSD
                                if($request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiPqrs']){

                                    # Observación para el log de radicados
                                    $autorizacion = Yii::$app->params['SiNoNumber'][$model->autorizacionRadiRadicados];

                                    $observacionAdicional .= ', Autorización de envío de correo: '. $autorizacion;

                                    if($request['isNuevoRemitente'] == 1){

                                        $roles = Roles::find()->where([Yii::$app->params['like'],'nombreRol', Yii::$app->params['RolUserPqrs']])->one();

                                        //Generar una password aleatoria
                                        $password = substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 8);

                                        # Configuración general del id dependencia pqrs
                                        $configGeneral = ConfiguracionGeneralController::generalConfiguration();

                                        # Si la configuración esta activa devuelve el campo solicitado, sino emite un error
                                        if($configGeneral['status']){
                                            $idDependenciaUserPqrs = $configGeneral['data']['idDependenciaPqrsCgGeneral'];

                                        } else {

                                            Yii::$app->response->statusCode = 200;
                                            $response = [
                                                'message' => Yii::t('app','errorValidacion'),
                                                'data' => ['error' => [$configGeneral['message']]],
                                                'status' => Yii::$app->params['statusErrorValidacion'],
                                            ];
                                            return HelperEncryptAes::encrypt($response, true);
                                        }

                                        $model_user = new User;
                                        $model_user->username = $remitente['numeroDocumentoCliente'];
                                        $model_user->email = $remitente['correoElectronicoCliente'];
                                        $model_user->idRol = $roles['idRol'];
                                        $model_user->idGdTrdDependencia = $idDependenciaUserPqrs;
                                        $model_user->idUserTipo = Yii::$app->params['tipoUsuario']['Externo'];
                                        $model_user->setPassword($password);
                                        $model_user->generateAuthKey();
                                        $model_user->accessToken = $model_user->generateAccessToken();
                                        $model_user->intentos = ngConfigs::findOne(['name' => 'ConfigPasswordFailedAttempts'])->value;
                                        $model_user->fechaVenceToken = date("Y-m-d", strtotime(date("Y-m-d") . "+ " . Yii::$app->params['TimeExpireToken'] . " days"));
                                        $model_user->ldap = false;
                                        $model_user->status = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                        $model_user->generatePasswordResetToken();

                                        $token = $model_user->password_reset_token;

                                        if($model_user->save()){

                                            $modelDetalleCiudadano = new ClientesCiudadanosDetalles();
                                            $modelDetalleCiudadano->idCliente = $idRemitente;
                                            $modelDetalleCiudadano->idUser =  $model_user->id;
                                            $modelDetalleCiudadano->idTipoIdentificacion = $idTipoIdentificacionCiudadano;
                                            $modelDetalleCiudadano->generoClienteCiudadanoDetalle = Yii::$app->params['generoClienteCiudadanoDetalle'][0]['text']['N/A'];
                                            $modelDetalleCiudadano->rangoEdadClienteCiudadanoDetalle = $request['rangoEdadClienteCiudadanoDetalle'] ?? Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['text']['No'];
                                            $modelDetalleCiudadano->vulnerabilidadClienteCiudadanoDetalle =$request['vulnerabilidadClienteCiudadanoDetalle'] ?? Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['text']['Ninguno'];
                                            $modelDetalleCiudadano->etniaClienteCiudadanoDetalle = Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['text']['No'];
                                            $modelDetalleCiudadano->actEcomicaClienteCiudadanoDetalle = Yii::$app->params['actEcomicaClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->condDiscapacidadClienteCiudadanoDetalle = Yii::$app->params['condDiscapacidadClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->estratoClienteCiudadanoDetalle = Yii::$app->params['estratoClienteCiudadanoDetalle']['text']['0'];
                                            $modelDetalleCiudadano->grupoInteresClienteCiudadanoDetalle = Yii::$app->params['grupoInteresClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->grupoSisbenClienteCiudadanoDetalle = Yii::$app->params['grupoSisbenClienteCiudadanoDetalle']['text']['No tiene'];
                                            $modelDetalleCiudadano->escolaridadClienteCiudadanoDetalle = Yii::$app->params['escolaridadClienteCiudadanoDetalle']['text']['No'];
                                            $modelDetalleCiudadano->estadoClienteCiudadanoDetalle = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                                            $modelDetalleCiudadano->creacionClienteCiudadanoDetalle = date('Y-m-d H:i:s');

                                            if ($remitente['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['personaJuridica']) {
                                                $modelDetalleCiudadano->generoClienteCiudadanoDetalle =  Yii::$app->params['generoClienteCiudadanoDetalle'][0]['text']['N/A'];
                                                $modelDetalleCiudadano->rangoEdadClienteCiudadanoDetalle = Yii::$app->params['rangoEdadClienteCiudadanoDetalle'][0]['text']['No'];
                                                $modelDetalleCiudadano->vulnerabilidadClienteCiudadanoDetalle = Yii::$app->params['vulnerabilidadClienteCiudadanoDetalle']['text']['Ninguno'];
                                                $modelDetalleCiudadano->etniaClienteCiudadanoDetalle =  Yii::$app->params['etniaClienteCiudadanoDetalle'][0]['text']['No'];
                                                $modelDetalleCiudadano->actEcomicaClienteCiudadanoDetalle = Yii::$app->params['actEcomicaClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->condDiscapacidadClienteCiudadanoDetalle = Yii::$app->params['condDiscapacidadClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->estratoClienteCiudadanoDetalle = Yii::$app->params['estratoClienteCiudadanoDetalle']['text']['0'];
                                                $modelDetalleCiudadano->grupoInteresClienteCiudadanoDetalle = Yii::$app->params['grupoInteresClienteCiudadanoDetalle']['text']['No'];
                                                $modelDetalleCiudadano->grupoSisbenClienteCiudadanoDetalle = Yii::$app->params['grupoSisbenClienteCiudadanoDetalle']['text']['No tiene'];
                                                $modelDetalleCiudadano->escolaridadClienteCiudadanoDetalle = Yii::$app->params['escolaridadClienteCiudadanoDetalle']['text']['No'];
                                            }

                                            if($modelDetalleCiudadano->save()){

                                                $mail = $remitente['correoElectronicoCliente'];
                                                $mailSubject = Yii::t('app', 'sendCitizenUserSubject');
                                                $textHead = Yii::t('app', 'sendCitizenUserHead');
                                                $textBody = Yii::t('app', 'sendCitizenUserBody', [
                                                    'documentoIdentidad' => $remitente['numeroDocumentoCliente']
                                                ]);
                                                $bodyMail = 'radicacion-html';
                                                $buttonLink = Yii::$app->params['urlBaseApiPublic'] . '/site/reset-password?token=' . $token . '&type=confirm';
                                                $nameButton = Yii::t('app', 'sendCitizenButtonLink');

                                                HelperCorreoAsync::sendEmail($mail, $textHead, $textBody, $bodyMail, [], $buttonLink, $mailSubject, $nameButton);
                                            } else {
                                                $errores[] = $modelDetalleCiudadano->getErrors();
                                            }

                                        }else{
                                            $errores[] = $model_user->getErrors();
                                        }

                                    }
                                }

                                //Envio de notificación de al cliente
                                if($model->autorizacionRadiRadicados == Yii::$app->params['autorizacionRadiRadicado']['text']['correo']){

                                    # Envio de correo al usuario registrador
                                    $headMailText  = Yii::t('app', 'headMailPqrsRequest',[
                                        'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado)
                                    ]);

                                    $textBody  = Yii::t('app', 'textBodyPqrsRequest', [
                                        'numRadicado'  => HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado),
                                        'asunto'       => $model->asuntoRadiRadicado
                                    ]);

                                    // $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelFile->idRadiRadicado));
                                    $bodyMail = 'radicacion-html';
                                    $subject = 'subjectPqrsRequest';

                                    $file = [];

                                    $link =  Yii::$app->params['urlBaseApiPublic'] . 'site/login';
                                    $nameButtonLink = Yii::t('app', 'sendCitizenEnter');

                                    // Variable donde se obtiene del número de radicado si es de tipo TMP.
                                    $varTPM = substr($model->numeroRadiRadicado, 0, 3);
                                    if( $varTPM != 'TMP'  ){
                                        // Envio de correo al destinatario.
                                        HelperCorreoAsync::sendEmail($request['correoElectronicoCliente'], $headMailText, $textBody, $bodyMail, [], $link, $subject, $nameButtonLink);
                                    }
                                }

                                # Se valida si el(los) id(s) del radicado son correctos, para agregarlo a la relacion con el id radicado creado.
                                if (is_array($request['RadiRadicadoHijos']) && $request['RadiRadicadoHijos'] != '' && count($request['RadiRadicadoHijos']) > 0 ) {
                                    $IdRadicadoAsociados = [];
                                    foreach ($request['RadiRadicadoHijos'] as $radiAsociado) {

                                        $idRadiAsociado = $this->verificarRadicado($radiAsociado);

                                        if (isset($idRadiAsociado)) {
                                            $modelRadiAsociado = new RadiRadicadosAsociados();
                                            $modelRadiAsociado->idRadiAsociado = $idRadiAsociado;
                                            $modelRadiAsociado->idRadiCreado = $model->idRadiRadicado;
                                            $modelRadiAsociado->save();
                                            // Para la busqueda de los número de radicados en una sola consulta
                                            $IdRadicadoAsociados[] = $modelRadiAsociado->idRadiAsociado;
                                        }
                                    }

                                    /** Información para extraer o relacionar los numeros de radicados asociados al radicado principal **/
                                    $findOneAsociado = RadiRadicados::find()->where(['IN', 'idRadiRadicado', $IdRadicadoAsociados])->all();

                                    $idAsociadosAlRadicado = [];
                                    $numerosAsociadosAlRadicado = [];

                                    foreach ($findOneAsociado as $datoAsociados) {
                                        $idAsociadosAlRadicado[] = $datoAsociados->idRadiRadicado;
                                        $numerosAsociadosAlRadicado[] =  HelperConsecutivo::numeroRadicadoXTipoRadicado($datoAsociados->numeroRadiRadicado, $datoAsociados->idCgTipoRadicado, $datoAsociados->isRadicado);
                                    }
                                }

                                // Guarda la actualización del consecutivo del numero de radicado
                                $estructura['modelCgTiposRadicados']->save();

                                /**
                                 * Guardar y asociar el anexo subido
                                 */
                                if ($statusFileUpload == true) {
                                    $saveAnexUpload = self::saveAnexUpload($model, $fileUpload);
                                    if ($saveAnexUpload['status'] == false) {
                                        $transaction->rollBack();
                                        Yii::$app->response->statusCode = 200;
                                        $response = [
                                            'message' => Yii::t('app', 'errorValidacion'),
                                            'data' => $saveAnexUpload['errors'],
                                            'status' => Yii::$app->params['statusErrorValidacion'],
                                        ];
                                        return HelperEncryptAes::encrypt($response, true);
                                    }
                                }

                                $modelRadiRadicadosDetalle = new RadiRadicadosDetalle;
                                $modelRadiRadicadosDetalle->idRadiRadicado = $model->idRadiRadicado;
                                // $modelRadiRadicadosDetalle->tipoRadiRadicado = $model->idCgTipoRadicado;
                                if (!$modelRadiRadicadosDetalle->save()) {
                                    $errores[] = $modelRadiRadicadosDetalle->getErrors();
                                }

                            } else {
                                $errores[] = $model->getErrors();
                            }

                            // Si no se genera ningún error en el proceso de radicación se procede a hacer commit del
                            // generación en el número de radicación e inserción de cada uno de los radicados creados por el cliente
                            if (count($errores) == 0) {
                                $usuarioslog = ''; $dependenciaslog = '';
                                $infoRadicados = RadiRadicados::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                $remitentes = RadiRemitentes::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                $usuarioresponsables = RadiResponsables::find()->where(['idRadiRadicado'=> $infoRadicados->idRadiRadicado])->all();
                                $usuarioInfoCreador = UserDetalles::findOne(['idUser'=> $infoRadicados->user_idCreador]);
                                foreach ($usuarioresponsables as $usuarioresponsable) {
                                    $usuarioslog .= ' - '.$usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                                    $dependenciaslog .= ' - '. $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
                                }

                                if($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){

                                    # Se obtiene la información del cliente
                                    $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);
                                    $nombreRemitente = $modelRemitente->nombreCliente .' ('.Yii::$app->params['tipoPersonaNumber'][$remitentes->idTipoPersona].')';

                                } else {

                                    # Se obtiene la información del usuario o funcionario
                                    $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
                                    $nombreRemitente = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles.' ('.Yii::$app->params['tipoPersonaNumber'][$remitentes->idTipoPersona].')';
                                }

                                # Prioridad del radicado
                                if($model->PrioridadRadiRadicados == 0){ $prioridad = 'Baja'; } else { $prioridad = 'Alta'; }

                                $dataRadicados = 'Id radicado: '.$model->idRadiRadicado;
                                if ($model->isRadicado == true || $model->isRadicado == 1) {
                                    $dataRadicados .= ', Número radicado: '.HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado);
                                    $dataRadicados .= ', ¿Está radicado?: Si';
                                } else {
                                    $dataRadicados .= ', Número consecutivo: '.HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado);
                                    $dataRadicados .= ', ¿Está radicado?: No';
                                }
                                $dataRadicados .= ', Asunto radicado: '.$model->asuntoRadiRadicado;
                                $dataRadicados .= ', Tipo radicado: '.$model->cgTipoRadicado->nombreCgTipoRadicado;
                                $dataRadicados .= ', Tipo documental: '.$model->trdTipoDocumental->nombreTipoDocumental;
                                $dataRadicados .= ', Prioridad: '.$prioridad;
                                $dataRadicados .= ', Remitente/Destinatario: '.$nombreRemitente;
                                $dataRadicados .= ', Radicado origen: '.$model->radicadoOrigen;
                                $dataRadicados .= ', Usuarios tramitadores: '. $usuarioslog;
                                $dataRadicados .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;
                                $dataRadicados .= ', Conteo de correos del radicado: '.$infoRadicados->cantidadCorreosRadicado;
                                $dataRadicados .= ', Fecha creación: '.$infoRadicados->creacionRadiRadicado;
                                $dataRadicados .= ', Estado: '.Yii::$app->params['statusTodoNumber'][$infoRadicados->estadoRadiRadicado];
                                $dataRadicados .= ', Fecha documento: '.$model->fechaDocumentoRadiRadicado;
                                $dataRadicados .= ', Descripción del anexo: '.$model->descripcionAnexoRadiRadicado;
                                $dataRadicados .= ', Observación: '.$model->observacionRadiRadicado;

                                if(isset($idAsociadosAlRadicado)){
                                    if(count($idAsociadosAlRadicado) > 0 && count($numerosAsociadosAlRadicado) > 0){
                                        $dataRadicados .= ', Ids radicados asociados: '.implode(', ', $idAsociadosAlRadicado);
                                        $dataRadicados .= ', Radicados asociados: '.implode(', ', $numerosAsociadosAlRadicado);

                                        # Observación de los asociados para el log de radicados
                                        $observacionAdicional .= ', Radicado(s) asociado(s): '. implode(", ",$numerosAsociadosAlRadicado).', ';
                                    }
                                }

                                # Información de correos procesados
                                if ($isRadicacionMail == true) {
                                    $dataRadicados .= ', ' . $infoMailProcess;
                                }

                                $transaction->commit();

                                $radicados[] = $model;
                                $numerosRadicados .= HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado) . ', ';

                                $observation = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogText']['NewRadiMail'] : Yii::$app->params['eventosLogText']['crear'] . ', en la tabla radicados';

                                /***    Log de Auditoria  ***/
                                HelperLog::logAdd(
                                    true,
                                    Yii::$app->user->identity->id, //Id user
                                    Yii::$app->user->identity->username, //username
                                    Yii::$app->controller->route, //Modulo
                                    $observation, //texto para almacenar en el evento
                                    '',
                                    $dataRadicados, //Data
                                    array() //No validar estos campos
                                );
                                /***    Fin log Auditoria   ***/

                                # Observación para el radiLog
                                if ($model->isRadicado == true || $model->isRadicado == 1) {
                                    $isRadicado = true;
                                    $observationFiling = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMail'] : Yii::$app->params['eventosLogTextRadicado']['New'].$observacionAdicional;
                                    $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFile'];
                                } else {
                                    $isRadicado = false;
                                    $observationFiling = ($isRadicacionMail == true) ? Yii::$app->params['eventosLogTextRadicado']['NewRadiMailTmp'] : Yii::$app->params['eventosLogTextRadicado']['NewTmp'].$observacionAdicional;
                                    $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFileTmp'];
                                }
                                $observationFiling .= ' con los siguientes datos: Usuarios tramitadores: '.$usuarioslog;
                                $observationFiling .= ', Dependencia/s tramitadora/s: '.$dependenciaslog;
                                $observationFiling .= ', Usuario creador: '.$usuarioInfoCreador->nombreUserDetalles.' '.$usuarioInfoCreador->apellidoUserDetalles;

                                $wfWorkflowRadicado = WfWorkflowRadicado::findOne(['idRadiRadicado' => $model->idRadiRadicado]);
                                if($wfWorkflowRadicado){

                                    /***    Log de Radicados  ***/
                                    $worklowResponse = HelperLog::logAddFiling(
                                        Yii::$app->user->identity->id, //Id user
                                        Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                                        $model->idRadiRadicado, //Id radicado
                                        $idTransacion->idCgTransaccionRadicado,
                                        $observationFiling, //observación
                                        $model,
                                        array() //No validar estos campos
                                    );

                                    if(is_array($worklowResponse) && isset($worklowResponse['status']) && $worklowResponse['status'] !== true){
                                        return [
                                            'status' => false,
                                            'data' => [],
                                            'errors' => ['error' => [$worklowResponse['message']]],
                                        ];
                                    }
                                }
                                else{
                                    /***    Log de Radicados  ***/
                                    HelperLog::logAddFiling(
                                        Yii::$app->user->identity->id, //Id user
                                        Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                                        $model->idRadiRadicado, //Id radicado
                                        $idTransacion->idCgTransaccionRadicado,
                                        $observationFiling, //observación
                                        $model,
                                        array() //No validar estos campos
                                    );
                                }

                                foreach ($usuarioresponsables as $usuarioresponsable) {
                                    /***  Notificacion  ***/
                                    HelperNotification::addNotification(
                                        Yii::$app->user->identity->id, //Id user creador
                                        $usuarioresponsable->idUsersRadiResponsables, // Id user notificado
                                        $msgCreateOrReassingFile . HelperConsecutivo::numeroRadicadoXTipoRadicado($model->numeroRadiRadicado, $model->idCgTipoRadicado, $model->isRadicado), //Notificacion
                                        Yii::$app->params['routesFront']['viewRadicado'], // url
                                        $model->idRadiRadicado // id radicado
                                    );
                                    /***  Fin Notificacion  ***/
                                }
                            } else {
                                $transaction->rollBack();
                            }
                        }

                    }

                    $transacciones = [];

                    /**
                     * Si se identifica que solo se genero un radicado, se clasifica como radicación estandar, porque solo se
                     * selecciono un remitente lo que quiere decir que se debe direccinar por el frontend al formulario de actualización.
                     * SOLO SI, EL ARREGLO DE RADICADOS GUARDADOS ES IGUAL 1, SE RECORRE EL ID PARA DEVOLVERLO AL INDEX-ONE (frontend)
                     */
                    if (count($radicados) == 1) {

                        /** Se hace el foreach por si el tipo de radicado es entrada, ya que solo en ese caso se debe notificar
                         * por correo electrónico al usuario tramitador sobre el radicado que se le asigno
                         */

                        foreach ($radicados as $keyradi => $infoRadicado) {

                            /**
                             * Si el radicado que se esta creando es de entrada se envia notificación al usuario responsable
                             * si el radicado es diferente quiere decir que el usuario logueado es el responsable y no se debe
                             * enviar la notificación de correo electrónico.
                             */
                            if ($request['idCgTipoRadicado'] == Yii::$app->params['idCgTipoRadicado']['radiEntrada']) {

                                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRadicado->idRadiRadicado));

                                // Envia la notificación de correo electronico al usuario de tramitar
                                $headMailText = Yii::t('app', 'headMailTextRadicado', [
                                    'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($infoRadicado->numeroRadiRadicado, $infoRadicado->idCgTipoRadicado, $infoRadicado->isRadicado),
                                ]);

                                $textBody = Yii::t('app', 'textBodyAsignacionRadicado', [
                                    'numRadicado' => HelperConsecutivo::numeroRadicadoXTipoRadicado($infoRadicado->numeroRadiRadicado, $infoRadicado->idCgTipoRadicado, $infoRadicado->isRadicado),
                                    'asunto' => $infoRadicado->asuntoRadiRadicado,
                                    'user' => $modelUserDetalles->nombreUserDetalles . ' ' . $modelUserDetalles->apellidoUserDetalles,
                                    'nameDependencia' => $modelDependencia->nombreGdTrdDependencia,
                                    'dias' => $calcularfechaVencimiento['diasRestantes'],
                                ]);

                                $bodyMail = 'radicacion-html';

                                foreach ($emailUsuario as $emailUs) {
                                    HelperCorreoAsync::radicacion($emailUs->email, $headMailText, $textBody, $bodyMail, $dataBase64Params);
                                }
                            }

                            $idRadiRadicado = str_replace(array('/', '+'), array('_', '-'), base64_encode($infoRadicado['idRadiRadicado']));

                            $data = $infoRadicado;

                            $formaRadicacion = Yii::$app->params['formFilingNumber']['Estandar'];


                        }

                        /* Transacciones que se pueden realizar al radicado */
                        # Se valida si el usuario logueado tiene permisos para dar VoBo 'version1%radicacion%transacciones%vobo'
                        $permissionVoBo = HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsVoBo'], Yii::$app->user->identity->rol->rolesTiposOperaciones);

                        # Se valida si el usuario logueado es de tipo JEFE
                        $isUserJefe = (Yii::$app->user->identity->idUserTipo == Yii::$app->params['tipoUsuario']['Usuario Jefe']);

                        /** Llamado a funcion para obtener las transacciones a ignorar por radicado */
                        $ignoreTransacions = self::getIgnoreTransactions([], $permissionVoBo, $isUserJefe, $data, 'update');

                        // El botón flotante solo debe ver:  crear,  ver, cargar doc's y stickers **el botón de guardar no aplica para cuando yo no soy el dueño del radicado**
                        //$transaccionesUpdate = Yii::$app->params['transaccionesUpdateRadicado']; // ['view', 'add', 'attachment', 'printStickers'];
                        $radicadoTransacciones = $this::radicadoTransacciones($data['idCgTipoRadicado'], false, $ignoreTransacions, 'update');

                        foreach ($radicadoTransacciones as $value) {
                            $transacciones[] = $value;

                        }
                        /* Transacciones que se pueden realizar al radicado */

                    }
                    /**
                    * Si llega más de una posición en el modelo de los radicados guardados, quiere decir que es radicación masiva
                    * porque llegó más de un remitente, lo que quiere decir que se debe direccinar por el frontend al Index
                    * SI, EL ARREGLO DE RADICADOS GUARDADOS ES MAYOR A 1, SE DEVUELVE AL INDEX (frontend)
                    */
                    elseif(count($radicados) > 1) {
                        $idRadiRadicado = '';
                        $data = [];
                        $formaRadicacion = Yii::$app->params['formFilingNumber']['Masiva'];;
                    }
                

                # Envio de data y errores
                if(count($errores) == 0){

                    if ($isRadicado == true) {
                        $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'NoRadi') . $numerosRadicados;
                    } else {
                        $message = Yii::t('app', 'successSave') . ' ' . Yii::t('app', 'NoRadiTmp') . $numerosRadicados;
                    }

               
                    $requestTransaccionesPlantilla = [
                        'ButtonSelectedData' => $idsParaLoadFormat,
                        'dataForm' => [
                            'observacion' => '',
                            'idTipoDocumental' => '',
                            'nameFile' => $requestData['dataForm']['nameFile'],
                            'fileUpload' => [],
                            'listTipoDocumentalFilter' => ''
                        ]
                    ];

                    $responseLoadFormat = TransaccionesController::execLoadFormat($requestTransaccionesPlantilla, true, $file, $requestData['dataForm']['nameFile']);

                    $requestCorrespondenceMatch['ButtonSelectedData'] = $responseLoadFormat['dataResponse'];
                    $requestCorrespondenceMatch['data']['id'] = $model->idRadiRadicado;
                    $requestCorrespondenceMatch['isNewFiling'] = true;
                    TransaccionesController::execCorrespondenceMatch($requestCorrespondenceMatch, false, true);
                    

                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => $message,
                        'idRadiRadicado' => $idRadiRadicado,
                        'data' => $data,
                        'dataTransacciones' => $transacciones,
                        'formaRadicacion' => $formaRadicacion,
                        'status' => 200,
                    ];
                    return HelperEncryptAes::encrypt($response, true);

                } else {

                    // $new_error Variable que contien el array de los errores
                    $new_error = [];
                    // Se recorren los $errores para que los muestre correctamente en el formulario ya que estan enviando arrays dentro de arrays
                    foreach ($errores as $key => $arr) {
                        // Verifica si es un array
                        if( is_array($arr) ){
                            // Recorre el array
                            foreach ($arr as $key => $value) {
                                // Asigna el valor dentro de un array pero en uno solo
                                $new_error[] = $value;
                            }
                        }else{
                            $new_error[] = $arr;
                        }
                    }

                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $new_error,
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

    /**
     * Metodo para realizar validaciones de las transacciones activas
     * de los radicados de tipo "Actos Administrativos"
     * @param mixed $radicadosSelected Puede ser un radicado o un array de radicados
     */
    public function validaActosAdministrativosTransacciones($radicadosSelected,$transacciones)
    {
        $mostrarSolicitudVoBo = true;
        $mostrarDevolucionRadicado = true;

        // si se recibe un solo radicado
        if($radicadosSelected instanceof RadiRadicados){
            // el array contendra solo ese radicado
            $radicadosSelected = array($radicadosSelected);
        }

        foreach($radicadosSelected as $radicadoSelected){
            // obtener el modelo del radicado
            $radicadoModel = RadiRadicados::findOne($radicadoSelected['idRadiRadicado']);
            // si es de tipo "Actos Administrativos"
            if($radicadoModel->isTipoActosAdministrativos()){
                // si ya se vencio el plazo para hacer la devolucion
                if($radicadoModel->getActosAdministrativosVencido()){
                    $mostrarSolicitudVoBo = false;
                    $mostrarDevolucionRadicado = false;
                }
            }
        }

        $transacciones = array_filter($transacciones,function($transaccion)
        use($mostrarSolicitudVoBo,$mostrarDevolucionRadicado){
            if($transaccion['action'] == 'voboRequest'){
                return $mostrarSolicitudVoBo;
            };

            if($transaccion['action'] == 'returnFiling'){
                return $mostrarDevolucionRadicado;
            };
            return true;
        });

        // para reordenar los indices, y rellenar los indices eliminados
        $transacciones = array_values($transacciones);

        return $transacciones;
    }

    /**
     * Action que permite enviar la información del radicado, incluyendo los documentos
     * al remitente que se este relacionado en el radicado
     */
    public function actionQuickResponse($request)
    {
        ini_set('memory_limit', '3073741824'); 
        ini_set('max_execution_time', 900); 

        if (!HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRespuestaRapida'], Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            return self::responseAccessDeniedQuickRes();
        }

        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        
        // Radicado padre desde request
        $idRadicadoPadre = $request['dataSend'][0]['id'] ?? null;
        $modelRadicadoPadre = RadiRadicados::findOne($idRadicadoPadre);
        if ($modelRadicadoPadre === null || !$this->canViewFoundRadicado($modelRadicadoPadre)) {
            return self::responseAccessDeniedQuickRes();
        }

        /** Consultar información del usuario logueado */
        $tablaUser = User::tableName() . ' AS U';
        $tablaUserDetalles = UserDetalles::tableName() . ' AS UD';
        $infoUserLogued = (new \yii\db\Query())
                ->select(['U.id', 'U.username', 'U.idGdTrdDependencia', 'UD.nombreUserDetalles', 'UD.apellidoUserDetalles',])
                ->from($tablaUser);

        $infoUserLogued = HelperQueryDb::getQuery('innerJoinAlias', $infoUserLogued, $tablaUserDetalles, ['U' => 'id', 'UD' => 'idUser']);
        $infoUserLogued = $infoUserLogued->where(['U.id' => Yii::$app->user->identity->id])
            ->one();

        // Crear radicado de salida
        $createFilingResDec = $this->generarRadicado($modelRadicadoPadre, $infoUserLogued, Yii::$app->params['idCgTipoRadicado']['radiSalida']);
        $data = $createFilingResDec['data'];

        $modelRadicado = $data;
        $docsAnex = [];
      
        //trazabilidad para radicado padre
        $addRadiLogSendEmailRes = self::addRadiLogSendEmailQuickRes($idRadicadoPadre);
        
        // --- Procesar selectedRows clonando documentos con helper ---
        if ($idRadicadoPadre && isset($request['selectedRows']) && count($request['selectedRows']) > 0) {

            $archivosTemporales = [];
            foreach ($request['selectedRows'] as $rowDocuSelected) {

                if (isset($rowDocuSelected['id'])) {

                    $docOriginal = RadiDocumentos::findOne([
                        'idRadiDocumento' => $rowDocuSelected['id'],
                        'idRadiRadicado' => $idRadicadoPadre
                    ]);

                    if ($docOriginal) {

                        $findme = 'api/web/';
                        $rutaOrigen = $docOriginal->rutaRadiDocumento . $docOriginal->nombreRadiDocumento;

                        $pos = strpos( $rutaOrigen, $findme);
                        if ($pos === false) {
                            $rutaOrigen = Yii::getAlias('@webroot') . '/bodega/'.$docOriginal->rutaRadiDocumento .'/'. $docOriginal->nombreRadiDocumento;
                        }

                        if (file_exists($rutaOrigen)) {
                            // Copiar a carpeta temporal tmp_docs
                            $tmpDir = Yii::getAlias('@webroot') . '/tmp_docs/';
                            FileHelper::createDirectory($tmpDir, 0775, true);

                            $nuevoTmp = $tmpDir . $docOriginal->nombreRadiDocumento;
                            copy($rutaOrigen, $nuevoTmp);

                            // Crear objeto UploadedFile simulado
                            $uploadedFile = new UploadedFile([
                                'name' => $docOriginal->nombreRadiDocumento,
                                'tempName' => $nuevoTmp,
                                'type' => FileHelper::getMimeType($nuevoTmp),
                                'size' => filesize($nuevoTmp),
                                'error' => UPLOAD_ERR_OK,
                            ]);

                            $archivosTemporales[] = $uploadedFile;
                        }
                    }
                }
            }

            // Pasar todos los archivos clonados al helper
            Yii::info("Archivos temporales: " . print_r($archivosTemporales, true), __METHOD__);

            if (!empty($archivosTemporales)) {
                $saveUploadFilesRes = self::saveUploadFilesQuickRes($archivosTemporales, $modelRadicado);
                if($saveUploadFilesRes['success']) {
                    $docsAnexClonados = $saveUploadFilesRes['data']['docs'];
                    $docsAnex = array_merge($docsAnex, $docsAnexClonados);
                } else {
                    $errors = $saveUploadFilesRes['data']['errors'] ?? [];
                    return self::responseValidationErrorQuickRes($saveUploadFilesRes['message'], $errors);
                }

                // Limpiar archivos temporales
                foreach ($archivosTemporales as $file) {
                    @unlink($file->tempName);
                }
            }
        }

        // --- Procesar fileUploads normales ---
        $fileUploads = UploadedFile::getInstancesByName('fileUploads'); 

        Yii::info("FileUploads normales: " . print_r($fileUploads, true), __METHOD__);

        if (!empty($fileUploads)) {
            $validateFileSizeRes = self::validateFileSizeQuickRes($fileUploads);
            Yii::error($validateFileSizeRes, 'validateFileSizeRes');
            if (!$validateFileSizeRes['success']) {
                Yii::$app->response->statusCode = 200;
                $response = $validateFileSizeRes['data']['response'];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Clonar una sola vez a tmp_docs
            $cloneUploadsRes = self::clonarFileUploadsATmp($fileUploads);
            if (!$cloneUploadsRes['success']) {
                $errors = $cloneUploadsRes['data']['errors'] ?? [];
                return self::responseValidationErrorQuickRes($cloneUploadsRes['message'], $errors);
            }

            $fileUploadsClonados = $cloneUploadsRes['data']['files'];

            $saveUploadFilesRes = self::saveUploadFilesQuickRes($fileUploadsClonados, $modelRadicado);
            if ($saveUploadFilesRes['success']) {
                $docsAnexUploaded = $saveUploadFilesRes['data']['docs'];
                $docsAnex = array_merge($docsAnex, $docsAnexUploaded);
            } else {
                $errors = $saveUploadFilesRes['data']['errors'] ?? [];
                return self::responseValidationErrorQuickRes($saveUploadFilesRes['message'], $errors);
            }

            // radicado padre
            $saveUploadFilesResPadre = self::saveUploadFilesQuickRes($fileUploadsClonados, $modelRadicadoPadre);
            if (!$saveUploadFilesResPadre['success']) {
                $errors = $saveUploadFilesResPadre['data']['errors'] ?? [];
                return self::responseValidationErrorQuickRes($saveUploadFilesResPadre['message'], $errors);
            }

            // Limpiar tmp
            foreach ($fileUploadsClonados as $file) {
                @unlink($file->tempName);
            }
        }
        // Correos
        $emails = $request['emails'] ?? [];
        $emailsCc = $request['emailsCc'] ?? [];;
        $emailsBcc = $request['emailsBcc'] ?? [];


        $mailConfig = self::prepareMailConfigEvidenciaCorreo($request, $modelRadicado);

        $configNombreCliente = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;

        $dependencia = '';
        if (!empty(Yii::$app->user->identity->idGdTrdDependencia)) {
            $modelDependencia = GdTrdDependencias::findOne(Yii::$app->user->identity->idGdTrdDependencia);
            $dependencia = $modelDependencia->nombreGdTrdDependencia ?? '';
        }

        $htmlContent = $request['sendMail']['htmlContent'] ?? '';
        $mensajePlano = html_entity_decode(
            strip_tags(
                str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlContent)
            ),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $dataPdf = [
            'estadoEnvio' => 'EXITOSO',
            'numeroRadicado' => $modelRadicadoPadre->numeroRadiRadicado ?? '',
            'fechaEnvio' => date('Y-m-d H:i:s'),
            'usuarioEnvia' => Yii::$app->user->identity->username ?? Yii::$app->user->identity->nombreUser ?? '',
            'dependencia' => $dependencia,
            'remitente' => Yii::$app->params['defaultMailFrom'] ?? '',
            'destinatarios' => !empty($emails) && is_array($emails) ? implode(', ', array_filter($emails)) : '',
            'cc' => !empty($emailsCc) && is_array($emailsCc) ? implode(', ', array_filter($emailsCc)) : '',
            'cco' => !empty($emailsBcc) && is_array($emailsBcc) ? implode(', ', array_filter($emailsBcc)) : '',
            'asunto' => $mailConfig['subject'] ?? '',
            'mensajeHtml' => $request['sendMail']['htmlContent'] ?? '',
            'documentos' => array_map(function ($ruta) {
                return basename($ruta);
            }, $docsAnex),
            'configNombreCliente' => $configNombreCliente,
        ];

        $filename = 'RESPUESTA_RAPIDA_OFICIO-' . $modelRadicado->numeroRadiRadicado . '_' . date('YmdHis');
        $pathUploadFile = Yii::getAlias('@webroot') . '/tmp_docs';
        

        PdfController::generar_pdf(
            'Reporte de Envío de Correo',
            'radiEvidenciaCorreoReportView',
            $filename,
            $pathUploadFile,
            $dataPdf,
            []
        );
        $rutaPdf = $pathUploadFile . '/' . $filename . '.pdf';
        

        // Registrar PDF en RadiDocumentos
        $numeroDocumento = self::generarNumDoc($modelRadicado->idRadiRadicado);

        $nuevoDoc = new RadiDocumentos();
        $nuevoDoc->nombreRadiDocumento = basename($rutaPdf);
        $nuevoDoc->rutaRadiDocumento = dirname($rutaPdf) . '/';
        $nuevoDoc->extencionRadiDocumento = 'pdf';
        $nuevoDoc->idRadiRadicado = $modelRadicado->idRadiRadicado;
        $nuevoDoc->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
        $nuevoDoc->descripcionRadiDocumento = 'Respuesta rápida generada automáticamente';
        $nuevoDoc->idUser = Yii::$app->user->identity->id;
        $nuevoDoc->creacionRadiDocumento = date('Y-m-d H:i:s');
        $nuevoDoc->estadoRadiDocumento = Yii::$app->params['statusTodoText']['Activo'];
        $nuevoDoc->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];
        $nuevoDoc->numeroRadiDocumento = $numeroDocumento;

        if (file_exists($rutaPdf)) {
            $sizeKB = ceil(filesize($rutaPdf) / 1024);
            $nuevoDoc->tamanoRadiDocumento = $sizeKB . ' KB';
        } else {
            $nuevoDoc->tamanoRadiDocumento = '0 KB';
        }

        if (!$nuevoDoc->save()) {
            Yii::error([
                'error' => 'Error al guardar documento generado',
                'errors' => $nuevoDoc->getErrors(),
                'rutaPdf' => $rutaPdf
            ], 'application');
            return $nuevoDoc->getErrors();
        }else {
            //Se agrega documento al radicadoPadre
            $numeroDocumento = self::generarNumDoc($modelRadicadoPadre->idRadiRadicado);

            $nuevoDoc = new RadiDocumentos();
            $nuevoDoc->nombreRadiDocumento = basename($rutaPdf);
            $nuevoDoc->rutaRadiDocumento = dirname($rutaPdf) . '/';
            $nuevoDoc->extencionRadiDocumento = 'pdf';
            $nuevoDoc->idRadiRadicado = $modelRadicadoPadre->idRadiRadicado;
            $nuevoDoc->idGdTrdTipoDocumental = $modelRadicadoPadre->idTrdTipoDocumental;
            $nuevoDoc->descripcionRadiDocumento = 'Respuesta rápida generada automáticamente';
            $nuevoDoc->idUser = Yii::$app->user->identity->id;
            $nuevoDoc->creacionRadiDocumento = date('Y-m-d H:i:s');
            $nuevoDoc->estadoRadiDocumento = Yii::$app->params['statusTodoText']['Activo'];
            $nuevoDoc->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];
            $nuevoDoc->numeroRadiDocumento = $numeroDocumento;

            if (file_exists($rutaPdf)) {
                $sizeKB = ceil(filesize($rutaPdf) / 1024);
                $nuevoDoc->tamanoRadiDocumento = $sizeKB . ' KB';
            } else {
                $nuevoDoc->tamanoRadiDocumento = '0 KB';
            }

            if (!$nuevoDoc->save()) {
                Yii::error([
                    'error' => 'Error al guardar documento generado',
                    'errors' => $nuevoDoc->getErrors(),
                    'rutaPdf' => $rutaPdf
                ], 'application');
                return $nuevoDoc->getErrors();
            }
        }
        
        // }

        // Unificar destinatarios para reportes
        $destinatariosReporte = array_values(array_unique(array_merge($emails, $emailsCc, $emailsBcc)));
        $responseSendEmail = self::sendEmailsQuickRes(
            $emails,
            $mailConfig,
            $docsAnex,
            $emailsCc,
            $emailsBcc,
            $modelRadicado->idRadiRadicado
        );

        $destinatariosExitosos = $responseSendEmail['successRecipients'] ?? [];
        $destinatariosFallidos = $responseSendEmail['failedRecipients'] ?? [];
        $erroresEnvio = $responseSendEmail['data']['errorDetails'] ?? [];

        $erroresReporte = [];
        foreach ($erroresEnvio as $error) {
            $error = is_array($error) ? json_encode($error) : (string)$error;
            $error = trim($error);

            // Limitar longitud por cada error
            if (mb_strlen($error) > 300) {
                $error = mb_substr($error, 0, 300) . '...';
            }

            $erroresReporte[] = $error;
        }

        $erroresEnvioTexto = implode(' | ', $erroresReporte);

        // Generar reporte de envío exitoso si hubo correos aceptados
        if (!empty($destinatariosExitosos)) {
            self::generarRepEnvEmail(
                $modelRadicado,
                $docsAnex,
                $destinatariosExitosos,
                $mailConfig['textBody'],
                $mailConfig['subject'],
                $modelRadicadoPadre
            );
        }

        // Generar reporte de envío fallido si hubo correos rechazados
        if (!empty($destinatariosFallidos)) {
            self::generarRepEnvFallEmail(
                $modelRadicado,
                $docsAnex,
                $destinatariosFallidos,
                $mailConfig['textBody'],
                $mailConfig['subject'],
                $erroresEnvioTexto,
                $modelRadicadoPadre
            );
        }

        // Todos fallaron
        if (empty($destinatariosExitosos) && !empty($destinatariosFallidos)) {
            return self::responseValidationErrorQuickRes(
                'Ningún correo pudo ser enviado',
                $erroresEnvio
            );
        }

        // Envío parcial
        if (!empty($destinatariosExitosos) && !empty($destinatariosFallidos)) {
            
            return self::responsePartialSuccessQuickRes(
                'Envío parcial: algunos correos fueron enviados y otros no',
                [
                    'successRecipients' => $destinatariosExitosos,
                    'failedRecipients' => $destinatariosFallidos,
                    'errorDetails' => $erroresEnvio,
                ]
            );
        }

        // Todos exitosos
        return self::responseSuccessQuickRes();
    }

    /**
     * funcion para formatear el asunto de un correo enviado
     * elimina las siglas que indican que es un correo reenviado
     * por ejemplo las siglas: "Fwd", "RV"
     * @param string $subject Asunto original del correo
     * @return string Asunto formateado sin siglas de reenvío
     */
    public static function formatEmailSubForw($subject)
    {
        // Expresión regular para eliminar siglas de reenvío al inicio del asunto
        $forwardPrefixes = [
            '/^(Fwd\s*:?\s*)/i',     // Inglés: Forwarded
            '/^(RV\s*:?\s*)/i',      // Español: Reenviado
            '/^(Fw\s*:?\s*)/i',      // Variación de Fwd
            '/^(FWD\s*:?\s*)/i',      // Variación de Fwd
        ];

        // Eliminar los prefijos de reenvío
        $formattedSubject = preg_replace($forwardPrefixes, '', $subject);

        // Eliminar espacios en blanco adicionales al inicio
        $formattedSubject = trim($formattedSubject);

        return $formattedSubject;
    }

    // Retorna congifuración para el modal de envio respuesta por correo.
    public function actionConfigBodyMail($request)
    {
        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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

        //Lista de usuarios
        $id = $request[0]['id'];
        $id = intval($id); 

        $row = $request[0];
        
        $filingLabel = "Respuesta electrónica a radicado No. ";
        $city = 'Bogotá D.C';

        //formato de fecha y hora actual
        $formato = 'Y-m-d';

        $configNombreCliente = '';
        $configNombreCliente  = $configs['ConfigNombreCliente']->value  ?? null;
        $address              = $configs['address']->value              ?? null;
        $webSite              = $configs['webSite']->value              ?? null;
        $email                = $configs['email']->value                ?? null;
        $phoneNumber          = $configs['phoneNumber']->value          ?? null;
        $xSocialMedia         = $configs['xSocialMedia']->value         ?? null;
        $facebookSocialMedia  = $configs['facebookSocialMedia']->value  ?? null;
        $instagramSocialMedia = $configs['instagramSocialMedia']->value ?? null;

        $subjectEmail = Yii::t('app', 'subjectReplyMail');

        //Lista de usuarios
        $dataList = [];

        # Relacionamiento de los radicados
        $relacionRadicados = RadiRadicados::find();
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'gdTrdTiposDocumentales', ['radiRadicados' => 'idTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
        $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);

        # Orden descendente para ver los últimos registros creados
        $relacionRadicados->Where(['radiRadicados.idRadiRadicado' => $id]);

        $modelRelation = $relacionRadicados->one();

        # Transformación de formato de la fecha de vencimiento
        $expiredDate = '';
        if (!empty($modelRelation)){
            # Validación que evidencie que se ha cargado un anexo o documento al radicado.
            $modelDocument = RadiDocumentos::findOne(['idRadiRadicado' => $modelRelation->idRadiRadicado]);
    
            if(!is_null($modelDocument)){
                $document = true;
            } else {
                $document = false;
            }

            # valida si se hizo combinación de correspondencia con un remitente distinto al inicialmente registrado
            $modelRadiDestinatarios = RadiDestinatarios::findOne(['idRadiRadicado' => $modelRelation->idRadiRadicado]);
            
            if (empty($modelRadiDestinatarios)){
                # Información del remitente
                $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $modelRelation->idRadiRadicado]);

                # Si hay más de un registro mostrará el texto de múltiple sino muestra la información del remitente
                if(count($remitentes) > 1) {

                    $senderName = 'Múltiples Remitentes/Destinatarios';

                    $sendersAddress = [];
                    $sendersDocument = [];

                    foreach($remitentes as $dataRemitente){

                        if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                            $sendersAddress[] = $modelRemitente->direccionCliente;
                            $sendersDocument[] = $modelRemitente->numeroDocumentoCliente;

                        } else {
                            $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                            $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);
                            $sendersAddress[] = $getDependency->nombreGdTrdDependencia;
                            $sendersDocument[] = $modelRemitente->userDetalles->documento;
                        }
                    }

                    $senderAddress = implode(", ",$sendersAddress);
                    $senderDocument = implode(", ",$sendersDocument);

                } else {
                    foreach($remitentes as $dataRemitente){

                        if($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']){
                            $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                            if($modelRemitente){
                                $nombreCliente = $modelRemitente->nombreCliente .' '. $modelRemitente->segundoNombreCliente .' '. $modelRemitente->primerApellidoCliente .' '. $modelRemitente->segundoApellidoCliente;
                                $direccionCliente = $modelRemitente->direccionCliente;
                                $numeroDocumentoCliente	= $modelRemitente->numeroDocumentoCliente;
                            }else{
                                $nombreCliente = '';
                                $direccionCliente = '';
                                $numeroDocumentoCliente	= '';
                            }

                            $senderName = $nombreCliente;
                            $senderAddress = $direccionCliente;
                            $senderDocument = $numeroDocumentoCliente;

                        } else {
                            $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                            $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);

                            $senderName = $modelRemitente->userDetalles->nombreUserDetalles.' '.$modelRemitente->userDetalles->apellidoUserDetalles;
                            $senderAddress = $getDependency->nombreGdTrdDependencia;
                            $senderDocument = $modelRemitente->userDetalles->documento;
                        }
                    }
                }
            }else {
                $senderName = $modelRadiDestinatarios->destinatario;
                $senderAddress = $modelRadiDestinatarios->direccionDestinatario;
                $senderDocument = '';
            }

            //Se obtiene la traza del estado actual del radicado
            $modelLogRadicados = RadiLogRadicados::find()
                ->where(['idRadiRadicado' => $modelRelation->idRadiRadicado])
                ->orderBy(['idRadiLogRadicado' => SORT_DESC])
                ->one();

            $transaccion = '';
            if(!empty($modelLogRadicados)){
                $transaccion = $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
            }

            # Se valida permisos de los radicados seleccionados, según el usuario logueado
            $usuarioresponsable = RadiResponsables::find()
                ->where(['idUsersRadiResponsables' => Yii::$app->user->identity->id])
                ->andWhere(['idRadiRadicado' => $modelRelation->idRadiRadicado]);
            $usuarioresponsable = $usuarioresponsable->one();
            if($usuarioresponsable){
                $nombreUserDetalles = $usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles;
                $nombreGdTrdDependencia = $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia;
            }else{
                $nombreUserDetalles = '';
                $nombreGdTrdDependencia = '';
            }
            $checkFile = RadiRadicados::findOne(['numeroRadiRadicado' => $modelRelation->numeroRadiRadicado]);

            # Si es true, puede realizar cualquier acción al radicado, sino, solo puede visualizarlo en el dataTable
            if(!is_null($checkFile)){
                $modifyFile = true;
            } else {
                $modifyFile = false;
            }

            # Fecha de vencimiento
            $expiredDate = date('Y-m-d', strtotime($modelRelation->fechaVencimientoRadiRadicados));

            $fechaVence = new DateTime($expiredDate);
            $dateToday = new DateTime();


            $HelperConsecutivo = new HelperConsecutivo();
            $estadoRadiRadicado = $modelRelation->estadoRadiRadicado;

            $dataList[] = array(
                
            );

            $numeroRadiRadicado = $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelRelation->numeroRadiRadicado, $modelRelation->idCgTipoRadicado,$modelRelation->isRadicado);

            // Construcción condicional de la información de contacto
            $contactInfo = '';
            if (!empty($address)) {
                $contactInfo .= "<p>Dirección: {$address}</p>";
            }
            if (!empty($phoneNumber)) {
                $contactInfo .= "<p>Teléfono: {$phoneNumber}</p>";
            }
            if (!empty($email)) {
                $contactInfo .= "<p>Email: {$email}</p>";
            }

            // Construcción condicional de enlaces de redes sociales
            $socialLinks = '';
            if (!empty($webSite)) {
                $socialLinks .= "<p><a href='{$webSite}' target='_blank'>{$webSite}</a></p>";
            }
            if (!empty($xSocialMedia)) {
                $socialLinks .= "<p><a href='{$xSocialMedia}' target='_blank'>{$xSocialMedia}</a></p>";
            }
            if (!empty($facebookSocialMedia)) {
                $socialLinks .= "<p><a href='{$facebookSocialMedia}' target='_blank'>{$facebookSocialMedia}</a></p>";
            }
            if (!empty($instagramSocialMedia)) {
                $socialLinks .= "<p><a href='{$instagramSocialMedia}' target='_blank'>{$instagramSocialMedia}</a></p>";
            }

            # formato fecha saludo
            $dateFormated = date("d-m-Y");
            $dia = Yii::t('app', 'days')[date('w', strtotime($dateFormated))];
            $mes = Yii::t('app', 'months')[date('n', strtotime($dateFormated))];
            $explode = explode("-", $dateFormated);
            $explodedia = explode(' ', $explode[2]);
            $date = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];

            # formato fecha radicado
            $dateFillingFormated = date("d-m-Y", strtotime($modelRelation->creacionRadiRadicado));
            $dia = Yii::t('app', 'days')[date('w', strtotime($dateFillingFormated))];
            $mes = Yii::t('app', 'months')[date('n', strtotime($dateFillingFormated))];
            $explode = explode("-", $dateFillingFormated);
            $explodedia = explode(' ', $explode[2]);
            $fillingDate = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];

            $dynamicAtachment = '';
          
            // Construcción del cuerpo del mensaje con variables dinámicas
            $bodyContent = "
                <p>{$city}, {$date}</p>
                <p>Señor(a)<br>{$senderName}</p>
                <br></br>
                <p>{$configNombreCliente} le saluda y le hace llegar el comunicado para su radicación y fines pertinentes, adjunto encontrará:</p>
                <p>Radicado No: {$numeroRadiRadicado} {$fillingDate}.</p>
                <br></br>
                <p><strong>Anexos: </strong> <span id='dynamicAtachment'></span></p>
                <br></br>
                <p>Agradecemos la confirmación de acuse de recibido de este correo.</p>
                <p>Cordialmente,</p>
                <br></br>
                <p>Usuario Administrador</p>
                <p>{$configNombreCliente}</p>
                {$contactInfo}
                {$socialLinks}
            ";

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => [
                    'id'                            => $modelRelation->idRadiRadicado,
                    'TipoRadicado'                  => $modelRelation->cgTipoRadicado->nombreCgTipoRadicado,
                    'numeroRadiRadicado'            => $numeroRadiRadicado,
                    'creacionRadiRadicado'          => $modelRelation->creacionRadiRadicado,
                    'asuntoRadiRadicado'            => (strlen($modelRelation->asuntoRadiRadicado) > 150) ? mb_substr($modelRelation->asuntoRadiRadicado, 0, 150) . '...' :  $modelRelation->asuntoRadiRadicado,
                    'nombreCliente'                 => $senderName,
                    'city'                          => $city,
                    'date'                          => $date,
                    'configNombreCliente'           => $configNombreCliente,
                    'subjectEmail'                  => $subjectEmail,
                    'bodyContent'                   => $bodyContent,
                    'dynamicAtachment'              => '',
                    'filingLabel'                   => $filingLabel . $modelRelation->numeroRadiRadicado,
                    'address'                       => $address ?? '',
                    'webSite'                       => $webSite ?? '',
                    'email'                         => $email ?? '',
                    'phoneNumber'                   => $phoneNumber ?? '',
                    'xSocialMedia'                  => $xSocialMedia ?? '',
                    'facebookSocialMedia'           => $facebookSocialMedia ?? '',
                    'instagramSocialMedia'          => $instagramSocialMedia ?? '',
                    'direccionCliente'              => $senderAddress,
                    'identificacionCliente'         => $senderDocument,
                    'nombreTipoDocumental'          => $modelRelation->trdTipoDocumental->nombreTipoDocumental,
                    'fechaVencimientoRadiRadicados' => $expiredDate,
                    'usuarioTramitador'             => $nombreUserDetalles,
                    'dependenciaTramitador'         => $nombreGdTrdDependencia,
                    'tipoPermisoRadiRadicado'       => CgEstados::getTextoEstado('tipoPermisoRadicado', $modelRelation->tipoPermisoRadiRadicado),
                    'statusText'                    => Yii::t('app', $transaccion) . ' - ' .CgEstados::getTextoEstado('statusTodoText', $modelRelation->estadoRadiRadicado),
                    'status'                        => $modelRelation->estadoRadiRadicado,
                    'rowSelect'                     => false,
                    'idInitialList'                 => 0,
                ],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

    /**
     * Construye respuesta de error
     */
    private static function buildErrorResConfBodyMail()
    {
        Yii::$app->response->statusCode = Yii::$app->params['statusErrorEncrypt'];
        $response = [
            'message' => Yii::t('app', 'errorDesencriptacion'),
            'data' => Yii::t('app', 'errorDesencriptacion'),
            'status' => Yii::$app->params['statusErrorEncrypt'],
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Obtiene el radicado con sus relaciones
     */
    private static function getRadicadoRelation($id)
    {
        $relacionRadicados = RadiRadicados::find();
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'gdTrdTiposDocumentales', ['radiRadicados' => 'idTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $relacionRadicados = HelperQueryDb::getQuery('innerJoin', $relacionRadicados, 'radiRemitentes', ['radiRadicados' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
        $relacionRadicados = HelperQueryDb::getQuery('leftJoin', $relacionRadicados, 'radiInformados', ['radiRadicados' => 'idRadiRadicado', 'radiInformados' => 'idRadiRadicado']);
        $relacionRadicados->where(['radiRadicados.idRadiRadicado' => $id]);

        return $relacionRadicados->one();
    }

    /**
     * Obtiene la configuración del sistema
     */
    private static function getSystemConfigBodyMail()
    {
        return [
            'configNombreCliente' => ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value,
            'address' => ngConfigs::findOne(['name' => 'address'])->value,
            'webSite' => ngConfigs::findOne(['name' => 'webSite'])->value,
            'email' => ngConfigs::findOne(['name' => 'email'])->value,
            'phoneNumber' => ngConfigs::findOne(['name' => 'phoneNumber'])->value,
            'xSocialMedia' => ngConfigs::findOne(['name' => 'xSocialMedia'])->value,
            'facebookSocialMedia' => ngConfigs::findOne(['name' => 'facebookSocialMedia'])->value,
            'instagramSocialMedia' => ngConfigs::findOne(['name' => 'instagramSocialMedia'])->value,
        ];
    }

    /**
     * Obtiene los datos del remitente o destinatario
     */
    private static function getSenderData($modelRelation)
    {
        $modelRadiDestinatarios = RadiDestinatarios::findOne(['idRadiRadicado' => $modelRelation->idRadiRadicado]);
        
        if (!empty($modelRadiDestinatarios)) {
            return [
                'name' => $modelRadiDestinatarios->destinatario,
                'address' => $modelRadiDestinatarios->direccionDestinatario,
                'document' => '',
            ];
        }

        $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $modelRelation->idRadiRadicado]);

        if (count($remitentes) > 1) {
            return self::getMultipleSendersData($remitentes);
        }

        return self::getSingleSenderData($remitentes);
    }

    /**
     * Obtiene datos de múltiples remitentes
     */
    private static function getMultipleSendersData($remitentes)
    {
        $sendersAddress = [];
        $sendersDocument = [];

        foreach ($remitentes as $dataRemitente) {
            if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);
                $sendersAddress[] = $modelRemitente->direccionCliente;
                $sendersDocument[] = $modelRemitente->numeroDocumentoCliente;
            } else {
                $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);
                $sendersAddress[] = $getDependency->nombreGdTrdDependencia;
                $sendersDocument[] = $modelRemitente->userDetalles->documento;
            }
        }

        return [
            'name' => 'Múltiples Remitentes/Destinatarios',
            'address' => implode(", ", $sendersAddress),
            'document' => implode(", ", $sendersDocument),
        ];
    }

    /**
     * Obtiene datos de un solo remitente
     */
    private static function getSingleSenderData($remitentes)
    {
        foreach ($remitentes as $dataRemitente) {
            if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                if ($modelRemitente) {
                    return [
                        'name' => $modelRemitente->nombreCliente . ' ' . $modelRemitente->segundoNombreCliente . ' ' . $modelRemitente->primerApellidoCliente . ' ' . $modelRemitente->segundoApellidoCliente,
                        'address' => $modelRemitente->direccionCliente,
                        'document' => $modelRemitente->numeroDocumentoCliente,
                    ];
                }

                return ['name' => '', 'address' => '', 'document' => ''];
            } else {
                $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                $getDependency = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRemitente->idGdTrdDependencia]);

                return [
                    'name' => $modelRemitente->userDetalles->nombreUserDetalles . ' ' . $modelRemitente->userDetalles->apellidoUserDetalles,
                    'address' => $getDependency->nombreGdTrdDependencia,
                    'document' => $modelRemitente->userDetalles->documento,
                ];
            }
        }

        return ['name' => '', 'address' => '', 'document' => ''];
    }

    /**
     * Obtiene datos del usuario responsable
     */
    private static function getUserResponsableData($modelRelation)
    {
        $usuarioresponsable = RadiResponsables::find()
            ->where(['idUsersRadiResponsables' => Yii::$app->user->identity->id])
            ->andWhere(['idRadiRadicado' => $modelRelation->idRadiRadicado])
            ->one();

        if ($usuarioresponsable) {
            return [
                'nombreUserDetalles' => $usuarioresponsable->userIdTramitador->userDetalles->nombreUserDetalles . ' ' . $usuarioresponsable->userIdTramitador->userDetalles->apellidoUserDetalles,
                'nombreGdTrdDependencia' => $usuarioresponsable->idTrdDepeUserTramitador0->nombreGdTrdDependencia,
            ];
        }

        return ['nombreUserDetalles' => '', 'nombreGdTrdDependencia' => ''];
    }

    /**
     * Obtiene las fechas formateadas
     */
    private static function getFormattedDates($modelRelation)
    {
        $dateFormated = date("d-m-Y");
        $mes = Yii::t('app', 'months')[date('n', strtotime($dateFormated))];
        $explode = explode("-", $dateFormated);
        $date = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];

        $dateFillingFormated = date("d-m-Y", strtotime($modelRelation->creacionRadiRadicado));
        $mes = Yii::t('app', 'months')[date('n', strtotime($dateFillingFormated))];
        $explode = explode("-", $dateFillingFormated);
        $fillingDate = $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2];

        $expiredDate = date('Y-m-d', strtotime($modelRelation->fechaVencimientoRadiRadicados));

        return [
            'date' => $date,
            'fillingDate' => $fillingDate,
            'expiredDate' => $expiredDate,
        ];
    }

    /**
     * Construye la información de contacto en HTML
     */
    private static function buildContactInfo($configData)
    {
        $contactInfo = '';
        if (!empty($configData['address'])) {
            $contactInfo .= "<p>Dirección: {$configData['address']}</p>";
        }
        if (!empty($configData['phoneNumber'])) {
            $contactInfo .= "<p>Teléfono: {$configData['phoneNumber']}</p>";
        }
        if (!empty($configData['email'])) {
            $contactInfo .= "<p>Email: {$configData['email']}</p>";
        }

        return $contactInfo;
    }

    /**
     * Construye los enlaces de redes sociales en HTML
     */
    private static function buildSocialLinks($configData)
    {
        $socialLinks = '';
        if (!empty($configData['webSite'])) {
            $socialLinks .= "<p><a href='{$configData['webSite']}' target='_blank'>{$configData['webSite']}</a></p>";
        }
        if (!empty($configData['xSocialMedia'])) {
            $socialLinks .= "<p><a href='{$configData['xSocialMedia']}' target='_blank'>{$configData['xSocialMedia']}</a></p>";
        }
        if (!empty($configData['facebookSocialMedia'])) {
            $socialLinks .= "<p><a href='{$configData['facebookSocialMedia']}' target='_blank'>{$configData['facebookSocialMedia']}</a></p>";
        }
        if (!empty($configData['instagramSocialMedia'])) {
            $socialLinks .= "<p><a href='{$configData['instagramSocialMedia']}' target='_blank'>{$configData['instagramSocialMedia']}</a></p>";
        }

        return $socialLinks;
    }

    /**
     * Construye el cuerpo del email, con datos del radicado
     */
    private static function buildEmailBody($configData, $senderData, $dateFormats, $modelRelation)
    {
        $city = 'Bogotá D.C';
        $HelperConsecutivo = new HelperConsecutivo();
        $numeroRadiRadicado = $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelRelation->numeroRadiRadicado, $modelRelation->idCgTipoRadicado, $modelRelation->isRadicado);

        $contactInfo = self::buildContactInfo($configData);
        $socialLinks = self::buildSocialLinks($configData);

        return "
            <p>{$city}, {$dateFormats['date']}</p>
            <p>Señor(a)<br>{$senderData['name']}</p>
            <br></br>
            <p>{$configData['configNombreCliente']} le saluda y le hace llegar el comunicado para su radicación y fines pertinentes, adjunto encontrará:</p>
            <p>Radicado No: {$numeroRadiRadicado} {$dateFormats['fillingDate']}.</p>
            <br></br>
            <p><strong>Anexos: </strong> <span id='dynamicAtachment'></span></p>
            <br></br>
            <p>Agradecemos la confirmación de acuse de recibido de este correo.</p>
            <p>Cordialmente,</p>
            <br></br>
            <p>Usuario Administrador</p>
            <p>{$configData['configNombreCliente']}</p>
            {$contactInfo}
            {$socialLinks}
        ";
    }
    
    /**
     * Construye el cuerpo del email, sin datos de un radicado
     */
    private static function buildGenericEmailBody($configData)
    {
        $city = 'Bogotá D.C';

        $contactInfo = self::buildContactInfo($configData);
        $socialLinks = self::buildSocialLinks($configData);

        return "
            <p>{$city}</p>
            <p>Señor(a)<br></p>
            <br></br>
            <p>{$configData['configNombreCliente']} le saluda y le hace llegar el comunicado para su radicación y fines pertinentes, adjunto encontrará:</p>
            <br></br>
            <p><strong>Anexos: </strong> <span id='dynamicAtachment'></span></p>
            <br></br>
            <p>Agradecemos la confirmación de acuse de recibido de este correo.</p>
            <p>Cordialmente,</p>
            <br></br>
            <p>Usuario Administrador</p>
            <p>{$configData['configNombreCliente']}</p>
            {$contactInfo}
            {$socialLinks}
        ";
    }

    /**
     * Obtiene el texto de la transacción
     */
    private static function getTransactionText($modelRelation)
    {
        $modelLogRadicados = RadiLogRadicados::find()
            ->where(['idRadiRadicado' => $modelRelation->idRadiRadicado])
            ->orderBy(['idRadiLogRadicado' => SORT_DESC])
            ->one();

        if (!empty($modelLogRadicados)) {
            return $modelLogRadicados->transaccion->titleCgTransaccionRadicado;
        }

        return '';
    }

    /**
     * Construye la respuesta exitosa
     * algunos parametros son opcionales para construir la respuesta cuando no hay datos de un radicado
     */
    private static function buildSuccessResConfBodyMail(
        $modelRelation = null,
        $configData,
        $senderData = null,
        $userResponsableData = null,
        $dateFormats = null,
        $bodyContent
    ) {
        $HelperConsecutivo = new HelperConsecutivo();
        $numeroRadiRadicado = $modelRelation ? $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelRelation->numeroRadiRadicado, $modelRelation->idCgTipoRadicado, $modelRelation->isRadicado) : '';
        $transaccion = $modelRelation ? self::getTransactionText($modelRelation) : '';
        $filingLabel = "Respuesta electrónica a radicado No. ";
        $subjectEmail = Yii::t('app', 'subjectReplyMail');
        $city = 'Bogotá D.C';

        Yii::$app->response->statusCode = 200;
        
        $responseData = [
            'message' => 'Ok',
            'data' => [
                'city' => $city,
                'configNombreCliente' => $configData['configNombreCliente'],
                'subjectEmail' => $subjectEmail,
                'bodyContent' => $bodyContent,
                'dynamicAtachment' => '',
                'address' => $configData['address'] ?? '',
                'webSite' => $configData['webSite'] ?? '',
                'email' => $configData['email'] ?? '',
                'phoneNumber' => $configData['phoneNumber'] ?? '',
                'xSocialMedia' => $configData['xSocialMedia'] ?? '',
                'facebookSocialMedia' => $configData['facebookSocialMedia'] ?? '',
                'instagramSocialMedia' => $configData['instagramSocialMedia'] ?? '',
                'rowSelect' => false,
                'idInitialList' => 0,
            ],
            'status' => 200,
        ];

        // Agregar campos condicionales de $dateFormats
        if ($dateFormats) {
            $responseData['data'] = array_merge($responseData['data'], [
                'date' => $dateFormats['date'] ?? '',
                'fechaVencimientoRadiRadicados' => $dateFormats['expiredDate'] ?? '',
            ]);
        }

        // Agregar campos condicionales de $userResponsableData
        if ($userResponsableData) {
            $responseData['data'] = array_merge($responseData['data'], [
                'usuarioTramitador' => $userResponsableData['nombreUserDetalles'] ?? '',
                'dependenciaTramitador' => $userResponsableData['nombreGdTrdDependencia'] ?? '',
            ]);
        }

        // Agregar campos condicionales solo si $modelRelation no es null
        if ($modelRelation) {
            $responseData['data'] = array_merge($responseData['data'], [
                'id' => $modelRelation->idRadiRadicado,
                'TipoRadicado' => $modelRelation->cgTipoRadicado->nombreCgTipoRadicado,
                'numeroRadiRadicado' => $numeroRadiRadicado,
                'creacionRadiRadicado' => $modelRelation->creacionRadiRadicado,
                'asuntoRadiRadicado' => (strlen($modelRelation->asuntoRadiRadicado) > 150) ? mb_substr($modelRelation->asuntoRadiRadicado, 0, 150) . '...' : $modelRelation->asuntoRadiRadicado,
                'filingLabel' => $filingLabel . $modelRelation->numeroRadiRadicado,
                'nombreTipoDocumental' => $modelRelation->trdTipoDocumental->nombreTipoDocumental,
                'tipoPermisoRadiRadicado' => CgEstados::getTextoEstado('tipoPermisoRadicado', $modelRelation->tipoPermisoRadiRadicado),
                'statusText' => Yii::t('app', $transaccion) . ' - ' . CgEstados::getTextoEstado('statusTodoText', $modelRelation->estadoRadiRadicado),
                'status' => $modelRelation->estadoRadiRadicado,
            ]);
        }

        // Agregar campos condicionales solo si $senderData no es null
        if ($senderData) {
            $responseData['data'] = array_merge($responseData['data'], [
                'nombreCliente' => $senderData['name'] ?? '',
                'direccionCliente' => $senderData['address'] ?? '',
                'identificacionCliente' => $senderData['document'] ?? '',
            ]);
        }

        return $responseData;
    }
    #endregion: generar cuerpo del correo

    /**
     * Extrae los emails del request
     * @param array $request Datos de la petición
     * @return array Lista de emails
     */
    private static function extractEmailsQuickRes($request)
    {
        $emails = [];
        
        // extraer el primer email, para enviar el correo normal
        if(!empty($request['emails'])){
            $emails[] = array_shift($request['emails']);
        }

        return $emails;
    }
    
    /**
     * Extrae los emails del request para envio de copia del correo
     * @param array $request Datos de la petición
     * @return array Lista de emails
     */
    private static function extractEmailsCCQuickRes($request)
    {
        // Se obtienen los emails ingresados por el usuario
        $emails = $request['emails'];

        if(!empty($emails)){
            // se elimina el primer correo
            array_shift($emails);
        }
        
        return $emails;
    }

    /**
     * Prepara la configuración del correo
     * @param array $request Datos de la petición
     * @return array Configuración del correo
     */
    private static function prepareMailConfigQuickRes($request)
    {
        $configNombreCliente = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;
        
        $headMailText = Yii::t('app', 'headMailTextReplyMail');
        
        // si se envio htmlContent se usa como text body
        $textBody = !empty($request['sendMail']['htmlContent'])
            ? $request['sendMail']['htmlContent']
            : Yii::t('app', 'textBodyRespuestaRadicado') . 
            Yii::t('app', 'textBodyRespuestaRadicado1') . 
            $configNombreCliente . 
            Yii::t('app', 'textBodyRespuestaRadicado2');
        
        $subject = !empty($request['sendMail']['subjectEmail'])
            ? $request['sendMail']['subjectEmail']
            : 'subjectReplyMail';
        
        return [
            'headMailText' => $headMailText,
            'textBody' => $textBody,
            'subject' => $subject,
            'bodyMail' => 'radicacion-html'
        ];
    }

    /**
     * Valida los correos destinatarios en 2 niveles pre-envío:
     *   1. Formato RFC  (FILTER_VALIDATE_EMAIL)
     *   2. Existencia del dominio vía DNS  (dns_get_record — robusto en Windows)
     *
     * La detección de buzón inexistente (nivel 3) se realiza en tiempo real
     * durante el envío mediante Swift_Plugins_LoggerPlugin en CorreoController::envioAdjuntos(),
     * que captura la respuesta 5xx del servidor SMTP al comando RCPT TO.
     *
     * @param array $emails Lista de correos a validar
     * @return array ['success' => bool, 'message' => string, 'data' => array]
     */
    private static function validateEmailsQuickRes(array $emails): array
    {
        $invalidEmails = [];

        foreach ($emails as $email) {
            if (empty($email)) {
                continue;
            }

            // ── Nivel 1: Formato RFC ─────────────────────────────────────────
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalidEmails[] = Yii::t('app', 'emailFormatoInvalido') . ": {$email}";
                Yii::warning("[validateEmailsQuickRes] Formato inválido: {$email}", __METHOD__);
                continue;
            }

            // ── Nivel 2: Existencia del dominio vía DNS ──────────────────────
            // dns_get_record() es más fiable que getmxrr()/checkdnsrr() en Windows.
            $domain       = substr(strrchr($email, '@'), 1);
            $mxDnsRecords = @dns_get_record($domain, DNS_MX);
            $aDnsRecords  = @dns_get_record($domain, DNS_A);

            if (empty($mxDnsRecords) && empty($aDnsRecords)) {
                $invalidEmails[] = Yii::t('app', 'emailDominioNoExiste') . ": {$email}";
                Yii::warning("[validateEmailsQuickRes] Dominio sin registros DNS: {$domain} ({$email})", __METHOD__);
            }
        }

        if (!empty($invalidEmails)) {
            return [
                'success' => false,
                'message' => Yii::t('app', 'emailDestinatarioInvalido'),
                'data'    => ['errors' => $invalidEmails],
            ];
        }

        return ['success' => true, 'message' => '', 'data' => []];
    }

    private static function sendEmailsQuickRes($emails, $mailConfig, $docsAnex, $emailsCc, $emailsBcc, $idRadicado)
    {
        $errors = [];
        $envioCorreo = null;

        if (Yii::$app->params['radiSendReplyEMail'] != '') {
            $emails[] = Yii::$app->params['radiSendReplyEMail'];
        }

        $emails = array_values(array_unique(array_filter($emails)));
        $emailsCc = array_values(array_unique(array_filter($emailsCc ?? [])));
        $emailsBcc = array_values(array_unique(array_filter($emailsBcc ?? [])));

        $allRecipients = array_values(array_unique(array_merge($emails, $emailsCc, $emailsBcc)));

        self::addRadiLogSendEmailQuickRes($idRadicado);
        $modelRadicado = RadiRadicados::findOne($idRadicado);
        self::addSysLogSendEmailQuickRes($emails,$emailsCc, $emailsBcc);

        $envioCorreoResponse = CorreoController::envioAdjuntos(
            $emails,
            $mailConfig['headMailText'].' '.$modelRadicado->numeroRadiRadicado,
            $mailConfig['textBody'],
            $mailConfig['bodyMail'],
            $docsAnex,
            null,
            $mailConfig['subject'].' '.$modelRadicado->numeroRadiRadicado,
            'buttonLinkRadicado',
            false,
            $emailsCc,
            $emailsBcc
        );

        $failedRecipients = $envioCorreoResponse['failedRecipients'] ?? [];
        $successRecipients = $envioCorreoResponse['successRecipients'] ?? [];

        if ($envioCorreoResponse['status'] === true) {
            $envioCorreo = $envioCorreoResponse['response'] ?? null;

            if (!empty($failedRecipients)) {
                $errors[] = Yii::t('app', 'emailBuzonNoExiste') . ': ' . implode(', ', $failedRecipients);
                Yii::warning(
                    '[sendEmailsQuickRes] Entrega parcial — rechazados: ' . implode(', ', $failedRecipients),
                    __METHOD__
                );
            }
        } else {
            if (isset($envioCorreoResponse['motivo'])) {
                $errors[] = $envioCorreoResponse['motivo'];
            }
            if (isset($envioCorreoResponse['response'])) {
                $errors[] = is_array($envioCorreoResponse['response'])
                    ? implode(', ', $envioCorreoResponse['response'])
                    : $envioCorreoResponse['response'];
            }

            // Si el envío falló completamente, todos se consideran fallidos
            if (empty($failedRecipients)) {
                $failedRecipients = $allRecipients;
                $successRecipients = [];
            }
        }

        return [
            'success' => !empty($successRecipients),
            'message' => empty($failedRecipients)
                ? 'Correos enviados exitosamente'
                : 'Envío parcial de correos',
            'data'              => [
                'envioCorreo'        => $envioCorreo,
                'errorDetails'       => $errors,
                'successRecipients'  => $successRecipients,
                'failedRecipients'   => $failedRecipients,
            ],
            'successRecipients' => $successRecipients,
            'failedRecipients'  => $failedRecipients,
        ];
    }

    /**
     * Respuesta de error por acceso denegado
     * @return string Respuesta encriptada
     */
    private static function responseAccessDeniedQuickRes()
    {
        self::FunctionLogUsers();
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'accessDenied')[1],
            'data' => [],
            'status' => Yii::$app->params['statusErrorAccessDenied'],
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Respuesta de error de validación
     * @param array $msgError Errores encontrados
     * @return string Respuesta encriptada
     */
    private static function responseValidationErrorQuickRes($msgError,$errorDetails)
    {
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'errorValidacion'),
            'data' => [
                'error' => $msgError, 
                'errorDetails' => implode(', ', $errorDetails)],
            'status' => Yii::$app->params['statusErrorValidacion'],
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Respuesta de éxito
     * @return string Respuesta encriptada
    */
    private static function responseSuccessQuickRes()
    {
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'confimacionEnvio'),
            'data' => [],
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Asociar el radicado con los archivos anexados por el usuario
     * Copiar estos archivos a la bodega
     */
    public static function saveUploadFilesQuickRes($fileUploads, $modelRadicado)
    {
        /** @var array errores durante el proceso */
        $errors = [];

        /** @var array rutas de los archivos guardados en la bodega */
        $docs = [];

        $infoRadicado = self::obtenerInfoRadi($modelRadicado);

        /** @var string ruta de la bodega para los archivos */
        $rutaBodega = Yii::getAlias('@webroot')
            . "/" . Yii::$app->params['bodegaRadicados']
            . "/" . $infoRadicado['year']
            . "/" . $infoRadicado['codigoDependencia']
            . "/";

        $isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];

        foreach ($fileUploads as $fileUpload) {
            $crearModeloDocRes = self::crearModeloDoc(
                $infoRadicado,
                $fileUpload,
                $modelRadicado->idTrdTipoDocumental, // se usa el tipo documental del radicado
                $isPublicoRadiDocumento
            );

            if(!$crearModeloDocRes['success']){
                $errors[] = $crearModeloDocRes['message'];
                $errors = array_merge($errors,$crearModeloDocRes['data']['errors']);
                break;
            }

            $modelDocumento = $crearModeloDocRes['data']['modelDocumento'];

            $guardarDocBodRes = self::guardarDocBod(
                $modelDocumento,
                $fileUpload,
                $rutaBodega
            );

            if($guardarDocBodRes['success']){
                $docs[] = $guardarDocBodRes['data']['filePath'];
            } else {
                $errors = array_merge($errors,$guardarDocBodRes['data']['errors']);
            }
        }

        if(empty($errors)){
            $result = [
                'success' => true,
                'message' => 'Documento asociado al radicado',
                'data' => [
                    'docs' => $docs
                ],
            ];
        } else {
            $result = [
                'success' => false,
                'message' => 'Error al asociar documentos al radicado',
                'data' => [
                    'errors' => $errors
                ],
            ];
        }

        return $result;
    }

    /**
     * Valida el tamaño de los archivos que se quieren anexar
     */
    public static function validateFileSizeQuickRes($fileUploads)
    {
        /** @var int variable para contar la cantidad de errores de validacion */
        $errors = 0;

        foreach($fileUploads as $fileUpload){

            // si supera el limite de peso configurado en el servidor
            if (isset($fileUpload->error) && $fileUpload->error == 1) {
                $errors++;

                $uploadMaxFilesize = ini_get('upload_max_filesize');
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'uploadMaxFilesize', [
                        'uploadMaxFilesize' => $uploadMaxFilesize
                    ])]],
                    'status' => Yii::$app->params['uploadMaxFilesize'],
                ];
                break;
            }
            
        }

        if($errors == 0){
            $result = [
                'success' => true,
                'message' => '',
                'data' => [],
            ];
        } else {
            $result = [
                'success' => false,
                'message' => 'El archivo supera el limite de peso',
                'data' => [
                    'response' => $response
                ],
            ];
        }

        return $result;
    }

    /**
     * Funcion para obtener el limite de tamaño para la carga de anexos
     */
    public function actionQuickResponseConfig()
    {
        $modelCgGeneral = CgGeneral::findOne(['estadoCgGeneral' =>  CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $tamanoArchivoOrfeo = (int) $modelCgGeneral->tamanoArchivoCgGeneral;

        // obtener opciones para el campo radicado
        $modelNumRadicados = RadiRadicados::find()
            ->select(['numeroRadiRadicado', 'idRadiRadicado', 'asuntoRadiRadicado'])
            ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'finalizado')])
            ->orWhere(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Archivado')])
            ->orderBy(['idRadiRadicado' => SORT_DESC])
            ->limit(1000);

        foreach ($modelNumRadicados->asArray()->each(10) as $row) {
            $dataNumRadicados[] = array(
                "id" => (int) $row['idRadiRadicado'],
                "val" => $row['numeroRadiRadicado'] . ' - ' . $row['asuntoRadiRadicado'],
            );
        }

        $data = [
            'tamanoArchivoOrfeo' => $tamanoArchivoOrfeo,
            'listaRadicados' => $dataNumRadicados
        ];

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $data,
            'userLoggin' => Yii::$app->user->identity->userDetalles->nombreUserDetalles . " " . Yii::$app->user->identity->userDetalles->apellidoUserDetalles,
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
     * Metodo para crear el radicado en el modulo de "respuesta rapida"
     */
    public function createFilingQuickRes($request)
    {
        $filingData = self::getFilingDataQuickRes($request);

        // 🔹 Agregar el id del radicado original como RadiRadicadoHijos
        if (isset($request['dataSend'][0]['id'])) {
            $filingData['data']['RadiRadicadoHijos'] = [
                $request['dataSend'][0]['id']
            ];
        }

        Yii::$app->request->setBodyParams($filingData);

        $actionCreateResEnc = $this->actionCreate(false, $filingData);
        $actionCreateRes = $actionCreateResEnc;

        return $actionCreateRes;
    }


    /**
     * Metodo para obtener los datos del radicado
     */
    public function getFilingDataQuickRes($request)
    {
        /** @var array datos del nuevo radicado */
        $filingData = [];

        $emailData = $request['sendMail'];

        // tipo de radicado salida
        $idCgTipoRadicado = Yii::$app->params['idCgTipoRadicado']['radiSalida'];

        $userDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
        $tipoPersona = TiposPersonas::findOne(['tipoPersona' => 'Funcionario']);

        $dependenciaDestinatario = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $userDetalles->user->idGdTrdDependencia])->one();
        $regionalDestinatario = CgRegionales::find()->where(['idCgRegional' => $dependenciaDestinatario->idCgRegional])->one();
        $geografico3 = NivelGeografico3::find()->where(['nivelGeografico3' => $regionalDestinatario->idNivelGeografico3])->one();
        $geografico2 = NivelGeografico2::find()->where(['nivelGeografico2' => $geografico3->idNivelGeografico2])->one();
        $geografico1 = NivelGeografico1::find()->where(['nivelGeografico1' => $geografico2->idNivelGeografico1])->one();

        /** @var array nombres del usuario formateados */
        $nombresFormat = $userDetalles->getFormatNombRadi();

        $remitente = [
            'idCliente' => [
                'user' => $userDetalles->user->id
            ],
            'idTipoPersona' => $tipoPersona->idTipoPersona,
            'idNivelGeografico1' => $geografico1->nivelGeografico1,
            'idNivelGeografico2' => $geografico2->nivelGeografico2,
            'idNivelGeografico3' => $geografico3->nivelGeografico3,
            'correoElectronicoCliente' => $userDetalles->user->email,
            'direccionCliente' => $userDetalles->user->gdTrdDependencia->nombreGdTrdDependencia,
            'nombreCliente' => $nombresFormat['primernombre'] . ' ' . $nombresFormat['primerapellido'],
            'primerApellidoCliente' => $nombresFormat['primerapellido'],
            'numeroDocumentoCliente' => $userDetalles->documento,
            'telefonoCliente' => ' ',
        ];

        $currentDate = date('Y-m-d\TH:i:s.v\Z');

        $idGdTrdSerie = ngConfigs::findOne(['name' =>  'NrrSerieExpediente'])->value;
        $idGdTrdSubserie = ngConfigs::findOne(['name' =>  'NrrSubserieExpediente'])->value;
        $tipoDocumental = GdTrdTiposDocumentales::findOne(['nombreTipoDocumental' => 'circular  informativa']);
        $medioRecepcion = CgMediosRecepcion::findOne(['nombreCgMedioRecepcion' => 'Asignación por sistema']);

        $calcFechaVencRes = self::calcularfechaVencimiento($tipoDocumental->idGdTrdTipoDocumental,'');
        $diasRestantes = $calcFechaVencRes['diasRestantes'];

        /** @var string plantilla que se usa para crear el radicado */
        $plantRadiRespRap = Yii::$app->params['plantRadiRespRap'];
        $cgPlantilla = CgPlantillas::findOne(['nombreCgPlantilla' =>  $plantRadiRespRap]);

        $filingData['data'] = [
            'idCgTipoRadicado' => $idCgTipoRadicado,
            'idGdTrdSerie' => $idGdTrdSerie,
            'idGdTrdSubserie' => $idGdTrdSubserie,
            'idTrdTipoDocumental' => $tipoDocumental->idGdTrdTipoDocumental,
            'idCgMedioRecepcion' => $medioRecepcion->idCgMedioRecepcion,
            'idTrdDepeUserTramitador' => [
                $userDetalles->user->idGdTrdDependencia
            ],
            'user_idTramitador' => [
                $userDetalles->user->id
            ],
            'idCgPlantilla' => $cgPlantilla->idCgPlantilla,
            'fechaDocumentoRadiRadicado' => $currentDate,
            'fechaEventoDetPqrs' => $currentDate,
            'isNuevoRemitente' => false,
            'estadoWfWorkflowRadicado' => false,
            'unicoRadiCgTipoRadicado' => false,
            'remitentes' => [ $remitente ],
            'isCiudadano' => false,
            'PrioridadRadiRadicados' => false,
            'asuntoRadiRadicado' => $emailData['subjectEmail'],
            'foliosRadiRadicado' => '1',
            'diasRestantes' => $diasRestantes,
            'autorizacionRadiRadicados' => false,
            'cuerpoRadicado' => $emailData['htmlContent'],
            'aplicaTerminosRadiRadicado' => true,
            'clasificacionRadiRadicado' => '0',
            'isNuevoConsecutivo' => false,
            'similarEmailFilingIds' => [],
            'field-validate' => false,
        ];

        return $filingData;
    }

    /**
     * Obtiene la información del radicado y su dependencia
     * @param mixed $modelRadicado Objeto con información del radicado
     * @return array Información del radicado y dependencia
     */
    private static function obtenerInfoRadi($modelRadicado)
    {
        $modelDependencia = GdTrdDependencias::find()
            ->where(['idGdTrdDependencia' => $modelRadicado->idTrdDepeUserCreador])
            ->one();

        return [
            'year' => date('Y'),
            'codigoDependencia' => $modelDependencia->codigoGdTrdDependencia,
            'numeroRadicado' => $modelRadicado->numeroRadiRadicado,
            'idRadicado' => $modelRadicado->idRadiRadicado
        ];
    }

    /**
     * Genera el número de documento basado en documentos previos
     * @param int $idRadicado ID del radicado
     * @return int Número de documento
     */
    private static function generarNumDoc($idRadicado)
    {
        $modelDocumento = RadiDocumentos::find()
            ->where(['idRadiRadicado' => $idRadicado])
            ->orderBy(['numeroRadiDocumento' => SORT_DESC])
            ->one();

        return !empty($modelDocumento) ? (int) $modelDocumento->numeroRadiDocumento + 1 : 1;
    }

    /**
     * Crea un nuevo modelo de documento
     * @param array $infoRadicado Información del radicado
     * @param UploadedFile $fileUpload Archivo subido
     * @param int $tipoDocu Tipo documental
     * @param int $isPublicoRadiDocumento Indica si el documento es público
     */
    private static function crearModeloDoc(
        $infoRadicado, 
        $fileUpload, 
        $tipoDocu, 
        $isPublicoRadiDocumento
    )
    {
        $descripcion = $fileUpload->name;
        $pathUploadFile = $infoRadicado['year'] . "/" . $infoRadicado['codigoDependencia'];
        $numeroDocumento = self::generarNumDoc($infoRadicado['idRadicado']);
        $nomArchivo = $infoRadicado['numeroRadicado'] . "-" . $numeroDocumento . "." . $fileUpload->extension;

        $modelDocumento = new RadiDocumentos();
        $modelDocumento->nombreRadiDocumento = $nomArchivo;
        $modelDocumento->rutaRadiDocumento = $pathUploadFile;
        $modelDocumento->extencionRadiDocumento = $fileUpload->extension;
        $modelDocumento->idRadiRadicado = $infoRadicado['idRadicado'];
        $modelDocumento->idGdTrdTipoDocumental = $tipoDocu;
        $modelDocumento->descripcionRadiDocumento = $descripcion;
        $modelDocumento->idUser = Yii::$app->user->identity->id;
        $modelDocumento->numeroRadiDocumento = $numeroDocumento;
        $modelDocumento->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
        $modelDocumento->creacionRadiDocumento = date('Y-m-d H:i:s');
        $modelDocumento->isPublicoRadiDocumento = $isPublicoRadiDocumento;
        $modelDocumento->tamanoRadiDocumento = '' . ($fileUpload->size / 1000) . ' KB';

        if ($modelDocumento->save()) {
            $idTransacionAttachment = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'attachment']);

            // Registrar en la trazabilidad del radicado
            HelperLog::logAddFiling(
                Yii::$app->user->identity->id,
                Yii::$app->user->identity->idGdTrdDependencia,
                $infoRadicado['idRadicado'],
                $idTransacionAttachment->idCgTransaccionRadicado,
                Yii::$app->params['eventosLogTextRadicado']['FileUpload'] . $modelDocumento->nombreRadiDocumento . ', con el nombre de: ' . $fileUpload->name,
                $modelDocumento,
                array()
            );
            $result = [
                'success' => true,
                'message' => "Documento asociado al radicado",
                'data' => [
                    'modelDocumento' => $modelDocumento
                ]
            ];
        } else {
            $result = [
                'success' => false,
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => [
                    'errors' => $modelDocumento->getErrors()
                ]
            ];
        }

        return $result;
    }

    /**
     * Guarda un documento y maneja los archivos
     * @param RadiDocumentos $modelDocumento Modelo de documento
     * @param UploadedFile $fileUpload Archivo subido
     * @param Transaction $transaction Transacción de base de datos
     * @return array Respuesta de la operación
     */
    private static function guardarDocBod($modelDocumento, $fileUpload, $rutaBodega)
    {
        $filePath = rtrim($rutaBodega, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $modelDocumento->nombreRadiDocumento;
        $origen = $fileUpload->tempName ?? null;

        if (empty($origen) || !file_exists($origen)) {
            $error = "No se pudo guardar el archivo. El origen no existe: " . ($origen ?? 'NULL');

            return [
                'success' => false,
                'message' => $error,
                'data' => [
                    'errors' => [$error]
                ],
            ];
        }

        if (!is_dir($rutaBodega)) {
            FileHelper::createDirectory($rutaBodega, 0775, true);
        }

        // Si es un upload HTTP real, opcionalmente intenta saveAs
        if (is_uploaded_file($origen) && method_exists($fileUpload, 'saveAs')) {
            if ($fileUpload->saveAs($filePath)) {
                return [
                    'success' => true,
                    'message' => 'Archivo guardado',
                    'data' => [
                        'filePath' => $filePath
                    ],
                ];
            }
        }

        // Para archivos clonados o fallback
        if (copy($origen, $filePath)) {
            return [
                'success' => true,
                'message' => 'Archivo guardado (copiado)',
                'data' => [
                    'filePath' => $filePath
                ],
            ];
        }

        $error = "No se pudo guardar el archivo: {$fileUpload->name}";
        Yii::error([
            'error' => $error,
            'origen' => $origen,
            'destino' => $filePath
        ], __METHOD__);

        return [
            'success' => false,
            'message' => $error,
            'data' => [
                'errors' => [$error]
            ],
        ];
    }

    /**
     * Registrar log en la trazabilidad del radicado
     * en el modulo respuesta rapida
     */
    public static function addRadiLogSendEmailQuickRes($idRadicado)
    {
        $transaccion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'quickResponse']);
        $idTransaccion = $transaccion->idCgTransaccionRadicado;

        $fecha = date('d-m-Y');
        $hora = date('H:i:s');
        $userDetallesModel = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
        $userNombres = $userDetallesModel->nombreUserDetalles . ' ' . $userDetallesModel->apellidoUserDetalles;

        $observacionLog = Yii::$app->params['eventosLogTextRadicado']['sendEmailQuickResponse'];
        $observacionLog .= ' - ';
        $observacionLog .= 'Usuario: ' . $userNombres;
        $observacionLog .= ' - ';
        $observacionLog .= 'Fecha: ' . $fecha;
        $observacionLog .= ' - ';
        $observacionLog .= 'Hora: ' . $hora;


        /***    Log de Radicados  ***/
        $workflowResponse = HelperLog::logAddFiling(
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
            $idRadicado, //Id radicado
            $idTransaccion,
            $observacionLog, //observación
            [],
            array() //No validar estos campos
        );

        return;
    }

    /**
     * Registrar el evento en el log del sistema en el modulo respuesta rapida
     */
    public static function addSysLogSendEmailQuickRes($emails,$emailsCc, $emailsBcc)
    {
        $fecha = date('d-m-Y');
        $hora = date('H:i:s');
        $userDetallesModel = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
        $userNombres = $userDetallesModel->nombreUserDetalles . ' ' . $userDetallesModel->apellidoUserDetalles;

        $observacionLog = Yii::$app->params['eventosLogText']['sendEmailQuickResponse'];
        $observacionLog .= ' - ';
        $observacionLog .= 'Usuario: ' . $userNombres;
        $observacionLog .= ' - ';
        $observacionLog .= 'Destinatario principal: ' . implode(', ', $emails);
        $observacionLog .= ' - ';
        $observacionLog .= 'Copia (CC): ' . implode(', ', $emailsCc);
        $observacionLog .= ' - ';
        $observacionLog .= 'Copia oculta(BCC): ' . implode(', ', $emailsBcc);
        $observacionLog .= ' - ';
        $observacionLog .= 'Fecha: ' . $fecha;
        $observacionLog .= ' - ';
        $observacionLog .= 'Hora: ' . $hora;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            false,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            $observacionLog, //texto para almacenar en el evento
            [],
            [],
            []
        );

        return;
    }

    /**
     * Generar reporte de envio exitoso de correo
     * @param mixed $modelRadicado
     * @param array $docsAnex
     * @param array $emailDestinatarios
     * @param string $textBody
     * @param string $subject
     */
    public static function generarRepEnvEmail(
        $modelRadicado,
        $docsAnex,
        $emailDestinatarios,
        $textBody,
        $subject,
        $modelRadicadoPadre
    )
    {
        // Número de radicado a enviar en el correo
        $numeroRadicadoParaEnvio = "";
        // Se toma el del padre inicialmente
        $numeroRadicadoParaEnvio = HelperConsecutivo::numeroRadicadoXTipoRadicado($modelRadicado->numeroRadiRadicado, $modelRadicado->idCgTipoRadicado, $modelRadicado->isRadicado);
        // Valida si tiene radicados hijos para reemplazar el numero de radicado del padre
        // por el radicado hijo
        $modelRadicadoHijo = RadiRadicados::find()->where(['idRadiRadicadoPadre' => $modelRadicado->idRadiRadicado])->one();
        if ($modelRadicadoHijo) {
            if ($modelRadicadoHijo->isRadicado === 1) {
                $numeroRadicadoParaEnvio = HelperConsecutivo::numeroRadicadoXTipoRadicado($modelRadicadoHijo->numeroRadiRadicado, $modelRadicadoHijo->idCgTipoRadicado, $modelRadicadoHijo->isRadicado);
            }
        }

        $configNombreCliente = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;

        # Generar reporte PDF del correo enviado
        $pdfFilePath = null;
        try {
            $pathUploadFile = Yii::getAlias('@webroot') . '/bodega/' . Yii::$app->params['routeDocuments'] . '/' . $modelRadicado->idCgTipoRadicado;

            // Validar creación de la carpeta
            if (!file_exists($pathUploadFile)) {
                if (!FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true)) {
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
            }

            // Obtener información del usuario
            $userDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
            $nombreUsuario = $userDetalles ? $userDetalles->nombreUserDetalles . ' ' . $userDetalles->apellidoUserDetalles : Yii::$app->user->identity->username;

            // Obtener dependencia
            $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia]);
            $nombreDependencia = $dependencia ? $dependencia->nombreGdTrdDependencia : 'N/A';

            // Preparar lista de documentos adjuntos
            $listaDocumentos = [];
            foreach ($docsAnex as $rutaDocumento) {
                $listaDocumentos[] = basename($rutaDocumento);
            }

            // Preparar datos para el PDF
            $dataPdf = [
                'numeroRadicado' => $numeroRadicadoParaEnvio,
                'fechaEnvio' => date('Y-m-d H:i:s'),
                'usuarioEnvia' => $nombreUsuario,
                'dependencia' => $nombreDependencia,
                'destinatarios' => implode(', ', $emailDestinatarios),
                'asunto' => $subject,
                'mensaje' => $textBody,
                'documentos' => $listaDocumentos,
                'configNombreCliente' => $configNombreCliente,
                'estadoEnvio' => 'EXITOSO'
            ];

            // Generar nombre único para el archivo PDF
            $filename = 'reporte_envio_correo_' . $modelRadicado->numeroRadiRadicado . '_' . date('YmdHis');

            // Generar el PDF
            PdfController::generar_pdf(
                'Reporte de Envío de Correo',
                'radiReplyMailReportView',
                $filename,
                $pathUploadFile,
                $dataPdf,
                []
            );

            $pdfFilePath = $pathUploadFile . '/' . $filename . '.pdf';
        } catch (\Exception $e) {
            // Si falla la generación del PDF, continuar sin detener el proceso
            $pdfFilePath = 'Error al generar PDF: ' . $e->getMessage();
        }

        // Guardar el PDF como documento anexo en RadiDocumentos
        if ($pdfFilePath && file_exists($pdfFilePath)) {
            $modelDocumento = RadiDocumentos::findBySql("SELECT numeroRadiDocumento FROM " . RadiDocumentos::tableName()
                . " WHERE idRadiRadicado = :idRadicado ORDER BY numeroRadiDocumento DESC FOR UPDATE", [":idRadicado" => $modelRadicado->idRadiRadicado])
                ->one();

            $numeroDocumento = 1;
            if (!empty($modelDocumento)) {
                $numeroDocumento = (int) $modelDocumento->numeroRadiDocumento + 1;
            }

            $modelDocumentoReporte = new RadiDocumentos();
            $modelDocumentoReporte->nombreRadiDocumento = $filename . '.pdf';
            $modelDocumentoReporte->rutaRadiDocumento = $pathUploadFile . '/';
            $modelDocumentoReporte->extencionRadiDocumento = 'pdf';
            $modelDocumentoReporte->idRadiRadicado = $modelRadicado->idRadiRadicado;
            $modelDocumentoReporte->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
            $modelDocumentoReporte->descripcionRadiDocumento = 'Evidencia de envío de respuesta por correo electrónico a: ' . implode(', ', $emailDestinatarios);
            $modelDocumentoReporte->idUser = Yii::$app->user->identity->id;
            $modelDocumentoReporte->numeroRadiDocumento = $numeroDocumento;
            $modelDocumentoReporte->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $modelDocumentoReporte->creacionRadiDocumento = date('Y-m-d H:i:s');
            $modelDocumentoReporte->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];

            $fileSize = filesize($pdfFilePath);
            $tamano = $fileSize / 1000;
            $modelDocumentoReporte->tamanoRadiDocumento = '' . $tamano . ' KB';

            if ($modelDocumentoReporte->save()) {
                // Log de documento anexado - Evidencia de envío de correo
                $idTransacionAttachment = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'susses']);

                // Registrar en la trazabilidad del radicado
                HelperLog::logAddFiling(
                    Yii::$app->user->identity->id,
                    Yii::$app->user->identity->idGdTrdDependencia,
                    $modelDocumentoReporte->idRadiRadicado,
                    $idTransacionAttachment->idCgTransaccionRadicado,
                    'Se generó y anexó evidencia PDF del envío de correo electrónico: ' . $modelDocumentoReporte->nombreRadiDocumento . '. Destinatarios: ' . implode(', ', $emailDestinatarios),
                    $modelDocumentoReporte,
                    array()
                );

                // Log adicional en el sistema de auditoría para el soporte del envío
                HelperLog::logAdd(
                    false,
                    Yii::$app->user->identity->id,
                    Yii::$app->user->identity->username,
                    Yii::$app->controller->route,
                    'Se agregó soporte de envío de correo electrónico al radicado ' . $modelRadicado->numeroRadiRadicado . '. Documento: ' . $modelDocumentoReporte->nombreRadiDocumento. ' Destinatarios: ' . implode(', ', $emailDestinatarios),
                    [],
                    [$modelDocumentoReporte],
                    array()
                );


                //Proceso para radicado padre
                
                $modelDocumentoPadre = RadiDocumentos::findBySql("SELECT numeroRadiDocumento FROM " . RadiDocumentos::tableName()
                    . " WHERE idRadiRadicado = :idRadicado ORDER BY numeroRadiDocumento DESC FOR UPDATE", [":idRadicado" => $modelRadicadoPadre->idRadiRadicado])
                    ->one();

                $numeroDocumentoPadre = 1;
                if (!empty($modelDocumentoPadre)) {
                    $numeroDocumentoPadre = (int) $modelDocumentoPadre->numeroRadiDocumento + 1;
                }

                $modelDocumentoReportePadre = new RadiDocumentos();
                $modelDocumentoReportePadre->nombreRadiDocumento = $filename . '.pdf';
                $modelDocumentoReportePadre->rutaRadiDocumento = $pathUploadFile . '/';
                $modelDocumentoReportePadre->extencionRadiDocumento = 'pdf';
                $modelDocumentoReportePadre->idRadiRadicado = $modelRadicadoPadre->idRadiRadicado;
                $modelDocumentoReportePadre->idGdTrdTipoDocumental = $modelRadicadoPadre->idTrdTipoDocumental;
                $modelDocumentoReportePadre->descripcionRadiDocumento = 'Evidencia de envío de respuesta por correo electrónico a: ' . implode(', ', $emailDestinatarios);
                $modelDocumentoReportePadre->idUser = Yii::$app->user->identity->id;
                $modelDocumentoReportePadre->numeroRadiDocumento = $numeroDocumentoPadre;
                $modelDocumentoReportePadre->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                $modelDocumentoReportePadre->creacionRadiDocumento = date('Y-m-d H:i:s');
                $modelDocumentoReportePadre->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];

                $fileSize = filesize($pdfFilePath);
                $tamano = $fileSize / 1000;
                $modelDocumentoReportePadre->tamanoRadiDocumento = '' . $tamano . ' KB';

                if ($modelDocumentoReportePadre->save()) {
                    // Log de documento anexado - Evidencia de envío de correo
                    $idTransacionAttachment = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'susses']);

                    // Registrar en la trazabilidad del radicado
                    HelperLog::logAddFiling(
                        Yii::$app->user->identity->id,
                        Yii::$app->user->identity->idGdTrdDependencia,
                        $modelDocumentoReportePadre->idRadiRadicado,
                        $idTransacionAttachment->idCgTransaccionRadicado,
                        'Se generó y anexó evidencia PDF del envío de correo electrónico: ' . $modelDocumentoReportePadre->nombreRadiDocumento . '. Destinatarios: ' . implode(', ', $emailDestinatarios),
                        $modelDocumentoReportePadre,
                        array()
                    );

                }
            }
        }
    }

    /**
     * Generar reporte de envio de correo
     * @param mixed $modelRadicado
     * @param array $docsAnex
     * @param array $emailDestinatarios
     * @param string $textBody
     * @param string $subject
     * @param string $mensajeError
     */
    public static function generarRepEnvFallEmail(
        $modelRadicado,
        $docsAnex,
        $emailDestinatarios,
        $textBody,
        $subject,
        $mensajeError,
        $modelRadicadoPadre
    )
    {
        // Número de radicado a enviar en el correo
        $numeroRadicadoParaEnvio = "";
        // Se toma el del padre inicialmente
        $numeroRadicadoParaEnvio = HelperConsecutivo::numeroRadicadoXTipoRadicado($modelRadicado->numeroRadiRadicado, $modelRadicado->idCgTipoRadicado, $modelRadicado->isRadicado);
        // Valida si tiene radicados hijos para reemplazar el numero de radicado del padre
        // por el radicado hijo
        $modelRadicadoHijo = RadiRadicados::find()->where(['idRadiRadicadoPadre' => $modelRadicado->idRadiRadicado])->one();
        if ($modelRadicadoHijo) {
            if ($modelRadicadoHijo->isRadicado === 1) {
                $numeroRadicadoParaEnvio = HelperConsecutivo::numeroRadicadoXTipoRadicado($modelRadicadoHijo->numeroRadiRadicado, $modelRadicadoHijo->idCgTipoRadicado, $modelRadicadoHijo->isRadicado);
            }
        }

        $configNombreCliente = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;

        $pdfBounceFilePath = null;
        try {
            $pathUploadFile = Yii::getAlias('@webroot') . '/bodega/' . Yii::$app->params['routeDocuments'] . '/' . $modelRadicado->idCgTipoRadicado;

            // Validar creación de la carpeta
            if (!file_exists($pathUploadFile)) {
                FileHelper::createDirectory($pathUploadFile, $mode = 0775, $recursive = true);
            }

            // Obtener información del usuario
            $userDetalles = UserDetalles::findOne(['idUser' => Yii::$app->user->identity->id]);
            $nombreUsuario = $userDetalles ? $userDetalles->nombreUserDetalles . ' ' . $userDetalles->apellidoUserDetalles : Yii::$app->user->identity->username;

            // Obtener dependencia
            $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => Yii::$app->user->identity->idGdTrdDependencia]);
            $nombreDependencia = $dependencia ? $dependencia->nombreGdTrdDependencia : 'N/A';

            // Preparar lista de documentos que se intentaron enviar
            $listaDocumentosIntentados = [];
            foreach ($docsAnex as $rutaDocumento) {
                $listaDocumentosIntentados[] = basename($rutaDocumento);
            }

            // Preparar datos para el PDF de rebote
            $dataPdfBounce = [
                'numeroRadicado' => $numeroRadicadoParaEnvio,
                'fechaIntento' => date('Y-m-d H:i:s'),
                'usuarioEnvia' => $nombreUsuario,
                'dependencia' => $nombreDependencia,
                'destinatarios' => implode(', ', $emailDestinatarios),
                'asunto' => $subject,
                'tipoError' => 'Rebote/Fallo en entrega de correo electrónico',
                'mensajeError' => $mensajeError,
                'documentosIntentados' => $listaDocumentosIntentados,
                'configNombreCliente' => $configNombreCliente
            ];

            // Generar nombre único para el archivo PDF de rebote
            $filenameBounce = 'evidencia_rebote_correo_' . $modelRadicado->numeroRadiRadicado . '_' . date('YmdHis');

            // Generar el PDF de rebote
            PdfController::generar_pdf(
                'Evidencia de Rebote de Correo',
                'radiEmailBounceReportView',
                $filenameBounce,
                $pathUploadFile,
                $dataPdfBounce,
                []
            );

            $pdfBounceFilePath = $pathUploadFile . '/' . $filenameBounce . '.pdf';

            // Guardar el PDF de rebote como documento anexo en RadiDocumentos
            if ($pdfBounceFilePath && file_exists($pdfBounceFilePath)) {
                $modelDocumentoBounce = RadiDocumentos::findBySql("SELECT numeroRadiDocumento FROM " . RadiDocumentos::tableName()
                    . " WHERE idRadiRadicado = :idRadicado ORDER BY numeroRadiDocumento DESC FOR UPDATE", [":idRadicado" => $modelRadicado->idRadiRadicado])
                    ->one();

                $numeroDocumentoBounce = 1;
                if (!empty($modelDocumentoBounce)) {
                    $numeroDocumentoBounce = (int) $modelDocumentoBounce->numeroRadiDocumento + 1;
                }

                $modelDocumentoReporteBounce = new RadiDocumentos();
                $modelDocumentoReporteBounce->nombreRadiDocumento = $filenameBounce . '.pdf';
                $modelDocumentoReporteBounce->rutaRadiDocumento = $pathUploadFile . '/';
                $modelDocumentoReporteBounce->extencionRadiDocumento = 'pdf';
                $modelDocumentoReporteBounce->idRadiRadicado = $modelRadicado->idRadiRadicado;
                $modelDocumentoReporteBounce->idGdTrdTipoDocumental = $modelRadicado->idTrdTipoDocumental;
                $modelDocumentoReporteBounce->descripcionRadiDocumento = 'Evidencia de rebote/fallo en envío de correo electrónico a: ' . implode(', ', $emailDestinatarios);
                $modelDocumentoReporteBounce->idUser = Yii::$app->user->identity->id;
                $modelDocumentoReporteBounce->numeroRadiDocumento = $numeroDocumentoBounce;
                $modelDocumentoReporteBounce->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                $modelDocumentoReporteBounce->creacionRadiDocumento = date('Y-m-d H:i:s');
                $modelDocumentoReporteBounce->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];

                $fileSizeBounce = filesize($pdfBounceFilePath);
                $tamanoBounce = $fileSizeBounce / 1000;
                $modelDocumentoReporteBounce->tamanoRadiDocumento = '' . $tamanoBounce . ' KB';

                if ($modelDocumentoReporteBounce->save()) {
                    // Log de documento anexado - Evidencia de rebote de correo
                    $idTransacionAttachment = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'rebote']);

                    // Registrar en la trazabilidad del radicado
                    HelperLog::logAddFiling(
                        Yii::$app->user->identity->id,
                        Yii::$app->user->identity->idGdTrdDependencia,
                        $modelDocumentoReporteBounce->idRadiRadicado,
                        $idTransacionAttachment->idCgTransaccionRadicado,
                        'Se generó y anexó evidencia PDF de REBOTE/FALLO en envío de correo electrónico: ' . $modelDocumentoReporteBounce->nombreRadiDocumento . '. Destinatarios afectados: ' . implode(', ', $emailDestinatarios) . '. Error: ' . $mensajeError,
                        $modelDocumentoReporteBounce,
                        array()
                    );

                    // Log en el sistema de auditoría para el soporte del rebote
                    HelperLog::logAdd(
                        false,
                        Yii::$app->user->identity->id,
                        Yii::$app->user->identity->username,
                        Yii::$app->controller->route,
                        'Se agregó soporte de REBOTE/FALLO en envío de correo electrónico al radicado ' . $modelRadicado->numeroRadiRadicado . '. Documento: ' . $modelDocumentoReporteBounce->nombreRadiDocumento . '. Error: ' . $mensajeError,
                        [],
                        [$modelDocumentoReporteBounce],
                        array()
                    );
                    
                    //proceso para el radicado padre
                     $modelDocumentoBouncePadre = RadiDocumentos::findBySql("SELECT numeroRadiDocumento FROM " . RadiDocumentos::tableName()
                    . " WHERE idRadiRadicado = :idRadicado ORDER BY numeroRadiDocumento DESC FOR UPDATE", [":idRadicado" => $modelRadicadoPadre->idRadiRadicado])
                    ->one();

                    $numeroDocumentoBouncePadre = 1;
                    if (!empty($modelDocumentoBouncePadre)) {
                        $numeroDocumentoBouncePadre = (int) $modelDocumentoBouncePadre->numeroRadiDocumento + 1;
                    }
                    $modelDocumentoReporteBouncePadre = new RadiDocumentos();
                    $modelDocumentoReporteBouncePadre->nombreRadiDocumento = $filenameBounce . '.pdf';
                    $modelDocumentoReporteBouncePadre->rutaRadiDocumento = $pathUploadFile . '/';
                    $modelDocumentoReporteBouncePadre->extencionRadiDocumento = 'pdf';
                    $modelDocumentoReporteBouncePadre->idRadiRadicado = $modelRadicadoPadre->idRadiRadicado;
                    $modelDocumentoReporteBouncePadre->idGdTrdTipoDocumental = $modelRadicadoPadre->idTrdTipoDocumental;
                    $modelDocumentoReporteBouncePadre->descripcionRadiDocumento = 'Evidencia de rebote/fallo en envío de correo electrónico a: ' . implode(', ', $emailDestinatarios);
                    $modelDocumentoReporteBouncePadre->idUser = Yii::$app->user->identity->id;
                    $modelDocumentoReporteBouncePadre->numeroRadiDocumento = $numeroDocumentoBouncePadre;
                    $modelDocumentoReporteBouncePadre->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $modelDocumentoReporteBouncePadre->creacionRadiDocumento = date('Y-m-d H:i:s');
                    $modelDocumentoReporteBouncePadre->isPublicoRadiDocumento = Yii::$app->params['SiNoText']['Si'];

                    $fileSizeBounce = filesize($pdfBounceFilePath);
                    $tamanoBounce = $fileSizeBounce / 1000;
                    $modelDocumentoReporteBouncePadre->tamanoRadiDocumento = '' . $tamanoBounce . ' KB';

                    if ($modelDocumentoReporteBouncePadre->save()) {
                        // Log de documento anexado - Evidencia de rebote de correo
                        $idTransacionAttachment = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'rebote']);

                        // Registrar en la trazabilidad del radicado
                        HelperLog::logAddFiling(
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->idGdTrdDependencia,
                            $modelDocumentoReporteBouncePadre->idRadiRadicado,
                            $idTransacionAttachment->idCgTransaccionRadicado,
                            'Se generó y anexó evidencia PDF de REBOTE/FALLO en envío de correo electrónico: ' . $modelDocumentoReporteBouncePadre->nombreRadiDocumento . '. Destinatarios afectados: ' . implode(', ', $emailDestinatarios) . '. Error: ' . $mensajeError,
                            $modelDocumentoReporteBouncePadre,
                            array()
                        );

                         $transaccion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'rebote']);
                         $idTransaccion = $transaccion->idCgTransaccionRadicado;

                        HelperLog::logAddFiling(
                            Yii::$app->user->identity->id, //Id user
                            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                            $modelRadicadoPadre->idRadiRadicado, //Id radicado
                            $idTransaccion,
                            'CORREO REBOTADO - ' . Yii::t('app', 'errorSendingEmail') . ' ' . implode(', ', $emailDestinatarios) . (isset($envioCorreo['response']) ? ' - ' . $envioCorreo['response'] : ''), //observación
                            $modelRadicado,
                            array() //No validar estos campos
                        );

                    }
                }
            }
        } catch (\Exception $e) {
            // Si falla la generación del PDF de rebote, registrar en log pero continuar
            HelperLog::logAdd(
                false,
                Yii::$app->user->identity->id,
                Yii::$app->user->identity->username,
                Yii::$app->controller->route,
                'Error al generar PDF de evidencia de rebote para radicado ' . $modelRadicado->numeroRadiRadicado . ': ' . $e->getMessage(),
                [],
                [],
                array()
            );
        }

        $transaccion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'rebote']);
        $idTransaccion = $transaccion->idCgTransaccionRadicado;
        
        // Registrar en la trazabilidad que el correo rebotó
        HelperLog::logAddFiling(
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
            $modelRadicado->idRadiRadicado, //Id radicado
            $idTransaccion,
            'CORREO REBOTADO - ' . Yii::t('app', 'errorSendingEmail') . ' ' . implode(', ', $emailDestinatarios) . (isset($envioCorreo['response']) ? ' - ' . $envioCorreo['response'] : ''), //observación
            $modelRadicado,
            array() //No validar estos campos
        );

        $userResponsable = RadiResponsables::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado]);

        // Notificar al usuario responsable del radicado
        if ($userResponsable->idUsersRadiResponsables) {
            HelperNotification::addNotification(
                Yii::$app->user->identity->id, // Id user que genera la notificación
                $userResponsable->idUsersRadiResponsables, // Id user responsable del radicado
                Yii::t('app', 'Se ha producido un error al enviar el correo electrónico del radicado {numeroRadicado} a {destinatarios}. Error: {error}', [
                    'numeroRadicado' => $modelRadicado->numeroRadiRadicado,
                    'destinatarios' => implode(', ', $emailDestinatarios),
                    'error' => $mensajeError
                ]),
                Yii::$app->params['routesFront']['viewRadicado'],
                $modelRadicado->idRadiRadicado
            );
        }

        // Notificar al usuario de la dependencia
        if ($userResponsable && $userResponsable->idDepeRadiResponsables) {
            HelperNotification::addNotification(
                Yii::$app->user->identity->id, // Id user que genera la notificación
                $userResponsable->idDepeRadiResponsables, // Id user de la dependencia
                Yii::t('app', 'Se ha producido un error al enviar el correo electrónico del radicado {numeroRadicado} a {destinatarios}. Error: {error}', [
                    'numeroRadicado' => $modelRadicado->numeroRadiRadicado,
                    'destinatarios' => implode(', ', $emailDestinatarios),
                    'error' => $mensajeError
                ]),
                Yii::$app->params['routesFront']['viewRadicado'],
                $modelRadicado->idRadiRadicado
            );
        }
    }
    #endregion: respuesta rapida

    private static function prepareMailConfigEvidenciaCorreo($request, $modelRadicado = null)
    {
        $headMailText = Yii::t('app', 'headMailTextReplyMail');

        $sendMail = $request['sendMail'] ?? [];

        // Remitente
        $remitente = $sendMail['from'] ?? (Yii::$app->params['defaultMailFrom'] ?? '');

        // Destinatarios
        $emails = $request['emails'] ?? [];
        $destinatarios = !empty($emails) && is_array($emails)
            ? implode(', ', array_filter($emails))
            : '';

        // CC
        $emailsCc = $request['emailsCc'] ?? [];
        $cc = !empty($emailsCc) && is_array($emailsCc)
            ? implode(', ', array_filter($emailsCc))
            : '';

        // CCO
        $emailsBcc = $request['emailsBcc'] ?? [];
        $cco = !empty($emailsBcc) && is_array($emailsBcc)
            ? implode(', ', array_filter($emailsBcc))
            : '';

        $fechaEnvio = !empty($sendMail['sendDate'])
            ? date('Y/m/d H:i:s', strtotime($sendMail['sendDate']))
            : date('Y/m/d H:i:s');

        $asunto = !empty($sendMail['subjectEmail'])
            ? $sendMail['subjectEmail']
            : Yii::t('app', 'subjectReplyMail');

        $cuerpoCorreo = !empty($sendMail['htmlContent'])
            ? $sendMail['htmlContent']
            : '';

        // Anexos
        $anexos = 'Sin anexos';
        if (!empty($request['selectedRows']) && is_array($request['selectedRows'])) {
            $nombresAdjuntos = array_map(function ($adjunto) {
                if (is_array($adjunto)) {
                    return $adjunto['nombre'] ?? $adjunto['descripcion'] ?? '';
                }
                return '';
            }, $request['selectedRows']);

            $nombresAdjuntos = array_filter($nombresAdjuntos);
            if (!empty($nombresAdjuntos)) {
                $anexos = implode(', ', $nombresAdjuntos);
            }
        }

        $numeroRadicado = $modelRadicado->numeroRadiRadicado ?? '';

        return [
            'headMailText'   => $headMailText,
            'remitente'      => $remitente,
            'destinatarios'  => $destinatarios,
            'cc'             => $cc,
            'cco'            => $cco,
            'fechaEnvio'     => $fechaEnvio,
            'asunto'         => $asunto,
            'cuerpoCorreo'   => $cuerpoCorreo,
            'anexos'         => $anexos,
            'numeroRadicado' => $numeroRadicado,
            'bodyMail'       => 'radicacion-html',

            // compatibilidad con el flujo de correo actual
            'textBody'       => $cuerpoCorreo,
            'subject'        => $asunto,
        ];
    }

    private static function clonarFileUploadsATmp($fileUploads)
    {
        $tmpDir = Yii::getAlias('@webroot') . '/tmp_docs/';
        FileHelper::createDirectory($tmpDir, 0775, true);

        $archivosTemporales = [];

        foreach ($fileUploads as $fileUpload) {
            if (empty($fileUpload->tempName) || !file_exists($fileUpload->tempName)) {
                return [
                    'success' => false,
                    'message' => 'No existe el archivo temporal original: ' . ($fileUpload->name ?? 'SIN_NOMBRE'),
                    'data' => [
                        'errors' => ['No existe el archivo temporal original']
                    ],
                ];
            }

            $nuevoTmp = $tmpDir . uniqid('upload_') . '_' . $fileUpload->name;

            if (!copy($fileUpload->tempName, $nuevoTmp)) {
                return [
                    'success' => false,
                    'message' => 'No se pudo clonar el archivo temporal: ' . $fileUpload->name,
                    'data' => [
                        'errors' => ['No se pudo clonar el archivo temporal: ' . $fileUpload->name]
                    ],
                ];
            }

            $uploadedFile = new UploadedFile([
                'name' => $fileUpload->name,
                'tempName' => $nuevoTmp,
                'type' => $fileUpload->type,
                'size' => filesize($nuevoTmp),
                'error' => UPLOAD_ERR_OK,
            ]);

            $archivosTemporales[] = $uploadedFile;
        }

        return [
            'success' => true,
            'message' => 'Archivos clonados correctamente',
            'data' => [
                'files' => $archivosTemporales
            ],
        ];
    }

    public function actionGetDocumentDatosById()
    {
        if (!HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $jsonSend = Yii::$app->request->post('jsonSend');

        if (!empty($jsonSend)) {
            // Desencriptar request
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

            // Recibir parámetro: idRadiDocumentoPrincipal
            $idRadiDocumentoPrincipal = $request['idRadiDocumentoPrincipal'] ?? null;

            if (!$idRadiDocumentoPrincipal) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'errorIdDocumentoRequerido')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            // Buscar el registro en la tabla nueva
            $docDato = RadiDocumentosPrincipalesDatos::find()
                ->where(['idRadiDocumentoPrincipal' => $idRadiDocumentoPrincipal])
                ->one();

            if (!$docDato) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => ['No se encontró el documento']],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }

            /**** Validar si el usuario logueado es tramitador o informado del radicado ****/
            $userresponsable = RadiResponsables::findOne(['idRadiRadicado' => $docDato->idRadiRadicado, 'idUsersRadiResponsables' => Yii::$app->user->identity->id]);
            $isUserInformado = false;

            if (empty($userresponsable)) {
                $isUserTramitador = false;
                $radiInformados = RadiInformados::find()
                    ->select(['idRadiInformado'])
                    ->where(['idRadiRadicado' => $docDato->idRadiRadicado])
                    ->andWhere(['idUser' => Yii::$app->user->identity->id])
                    ->limit(1)
                ->one();
                if ($radiInformados != null) {
                    $isUserInformado = true;
                }
            } else {
                $isUserTramitador = true;
            }

            if ($isUserTramitador == false && $isUserInformado == false) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'accessDenied')[1],
                    'data' => [],
                    'status' => Yii::$app->params['statusErrorAccessDenied'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            /** Validar si el usuario logueado es tramitador o informado */

            // Armar respuesta
            $data = [
                'idRadiDocumentoPrincipalDato' => $docDato->idRadiDocumentoPrincipalDato,
                'idRadiDocumentoPrincipal' => $docDato->idRadiDocumentoPrincipal,
                'idRadiRadicado' => $docDato->idRadiRadicado,
                'tipoDocumento' => $docDato->tipoDocumento,
                'idCgPlantilla' => $docDato->idCgPlantilla,
                'encabezado' => $docDato->encabezado,
                'remitentes' => $docDato->remitentes,
                'asunto' => $docDato->asunto,
                'cuerpo' => $docDato->cuerpo,
                'proyectoRevisoAprobo' => $docDato->proyectoRevisoAprobo,
                'destinatario' => $docDato->destinatario,
                'direccionDestinatario' => $docDato->direccionDestinatario,
                'paisDestinatario' => $docDato->paisDestinatario,
                'departamentoDestinatario' => $docDato->departamentoDestinatario,
                'municipioDestinatario' => $docDato->municipioDestinatario,
                'emailDestinatario' => $docDato->emailDestinatario,
                'fechaRadicado' => $docDato->fechaRadicado,
                'rutaArchivo' => $docDato->rutaArchivo,
                'nombreArchivo' => $docDato->nombreArchivo,
                'tamanoArchivo' => $docDato->tamanoArchivo,
                'estadoDocumento' => $docDato->estadoDocumento,
                'fechaCreacion' => $docDato->fechaCreacion,
                'piePagina' => $docDato->piePagina,
            ];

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
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }

        /**
     * Verifica la existencia de radicados en la base de datos basándose en el asunto (subject)
     * proporcionado en la solicitud.
     *
     * La función realiza los siguientes pasos:
     * 1. **Desencripta** los parámetros GET de la solicitud. Si falla, retorna un error cifrado.
     * 2. Itera sobre la lista de asuntos ('subject') enviada en el array 'radicados'.
     * 3. Por cada asunto, busca en el modelo 'RadiRadicados' (uniéndose con 'radiCorreosRadicados')
     * un registro coincidente por el campo 'asuntoRadiRadicado'.
     * 4. Si encuentra un radicado, recopila sus datos principales y luego busca todos
     * los **documentos asociados** a ese radicado ('RadiDocumentos').
     * 5. Prepara una respuesta indicando si se encontraron radicados (`existe`) y los
     * detalles de los radicados y sus documentos asociados (`data`).
     * 6. Retorna la respuesta cifrada al cliente.
     *
     * @param \yii\web\Request $request El objeto de solicitud que contiene los datos cifrados.
     * Se espera que la data desencriptada contenga un array con la estructura:
     * `{'radicados': [[{'subject': string}]]}`.
     * @return string Una cadena JSON cifrada que contiene la respuesta, incluyendo la
     * clave 'existe' (booleana) y los datos de los radicados encontrados.
     * La estructura de la respuesta es:
     * `{'message': string, 'data': array, 'existe': bool, 'status': int}`.
     *
     * @throws \Exception Puede lanzar excepciones si la función HelperEncryptAes falla
     * o si hay problemas de acceso o consulta a la base de datos con los modelos.
     */
    public function actionVerificarExistenciaRadicado($request)
    {
        $roleOperations = Yii::$app->user->identity->rol->rolesTiposOperaciones;
        $canVerifyEmailDuplicates =
            HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmail'], $roleOperations)
            || HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsRadicacionEmailOauth'], $roleOperations);

        if (!$canVerifyEmailDuplicates) {
            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ], true);
        }

        //*** Inicio desencriptación GET ***//
        $decrypted = HelperEncryptAes::decryptGET($request, true);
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
        $dataRadicadosMap = [];

        //buscar radicados por el asunto
        foreach ($request['radicados'] as $rad) {
            $radicadoPayload = isset($rad[0]) && is_array($rad[0]) ? $rad[0] : $rad;
            if (!is_array($radicadoPayload)) {
                continue;
            }

            $asuntoCorreo = isset($radicadoPayload['subject']) ? $radicadoPayload['subject'] : '';
            $cuerpoCorreo = isset($radicadoPayload['body']) ? $radicadoPayload['body'] : '';
            $asuntoCorreo = self::formatEmailSubForw($asuntoCorreo);

            $radicadosPorAsunto = [];
            $radicadosPorCuerpo = [];
            $radicadosPorAdjunto = [];
            $nombresAdjuntos = [];

            if (!empty($asuntoCorreo)) {
                $radicadosPorAsunto = RadiRadicados::find()
                    ->where('LOWER(asuntoRadiRadicado) LIKE :asuntoLike', [
                        ':asuntoLike' => '%' . mb_strtolower($asuntoCorreo, 'UTF-8') . '%'
                    ])
                    ->join('INNER JOIN ', 'radiCorreosRadicados', 'radiCorreosRadicados.idRadiRadicado = radiRadicados.idRadiRadicado')
                    ->all();
            }

            $mailBodyCompact = mb_strtolower((string) $cuerpoCorreo, 'UTF-8');

            if ($mailBodyCompact !== '') {
                $compactSqlOcr = "LOWER(ocrDatos.textoExtraidoOcrDatos)";
                $idRadiDocumentosMatch = OcrDatos::find()
                    ->alias('ocrDatos')
                    ->select(['ocrDatos.idDocumentoOcrDatos'])
                    ->where(['ocrDatos.tablaAfectadaOcrDatos' => Yii::$app->params['tablaOcrDatos']['radiDocumentos']])
                    ->andWhere(new \yii\db\Expression(
                        "$compactSqlOcr LIKE :bodyLike",
                        [':bodyLike' => '%' . $mailBodyCompact . '%']
                    ))
                    ->column();

                if (!empty($idRadiDocumentosMatch)) {
                    $radicadosPorCuerpo = RadiRadicados::find()
                        ->alias('radiRadicados')
                        ->innerJoin('radiDocumentos', 'radiDocumentos.idRadiRadicado = radiRadicados.idRadiRadicado')
                        ->where(['radiDocumentos.idRadiDocumento' => $idRadiDocumentosMatch])
                        ->andWhere(['radiRadicados.idCgMedioRecepcion' => Yii::$app->params['CgMedioRecepcionNumber']['correosElectronicos']])
                        ->groupBy('radiRadicados.idRadiRadicado')
                        ->all();
                }
            }

            // NUEVO: validar por nombre de adjunto
            if (!empty($radicadoPayload['hasAttachment']) && is_array($radicadoPayload['hasAttachment'])) {
                foreach ($radicadoPayload['hasAttachment'] as $adjunto) {
                    $disposition = isset($adjunto['disposition']) ? mb_strtolower(trim($adjunto['disposition']), 'UTF-8') : '';
                    $filename = isset($adjunto['filename']) ? trim($adjunto['filename']) : '';

                    if ($filename !== '') {
                        $nombresAdjuntos[] = $this->normalizeFilename($filename);
                    }
                }
            }

            /*return $nombresAdjuntos;
            die();*/

            if (!empty($nombresAdjuntos)) {
                $queryAdjuntos = RadiRadicados::find()
                    ->alias('radiRadicados')
                    ->innerJoin('radiDocumentos', 'radiDocumentos.idRadiRadicado = radiRadicados.idRadiRadicado');
                    // ->andWhere(['radiRadicados.idCgMedioRecepcion' => Yii::$app->params['CgMedioRecepcionNumber']['correosElectronicos']]);

                $orConditions = ['or'];
                foreach ($nombresAdjuntos as $nombreAdjunto) {
                    $orConditions[] = ['like', 'LOWER(radiDocumentos.descripcionRadiDocumento)', $nombreAdjunto, false];
                }

                if (count($orConditions) > 1) {
                    $queryAdjuntos->andWhere($orConditions);
                    $radicadosPorAdjunto = $queryAdjuntos
                        ->groupBy('radiRadicados.idRadiRadicado')
                        ->all();
                }
            }

            if (!empty($radicadosPorAsunto)) {
                foreach ($radicadosPorAsunto as $radicado) {
                    $this->appendFoundRadicadoData($dataRadicadosMap, $radicado, true, false, false);
                }
            }

            if (!empty($radicadosPorCuerpo)) {
                foreach ($radicadosPorCuerpo as $radicado) {
                    $this->appendFoundRadicadoData($dataRadicadosMap, $radicado, false, true, false);
                }
            }

            if (!empty($radicadosPorAdjunto)) {
                foreach ($radicadosPorAdjunto as $radicado) {
                    $this->appendFoundRadicadoData(
                        $dataRadicadosMap,
                        $radicado,
                        false,
                        false,
                        true,
                        $nombresAdjuntos
                    );
                }
            }
        }

        $dataRadicados = array_values($dataRadicadosMap);
        $existe = false;
        if (!empty($dataRadicados)) {
            $existe = true;
        }
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $dataRadicados,
            'existe' => $existe,
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    private function normalizeFilename($filename) {
        // Pasar a minúsculas
        $filename = mb_strtolower($filename, 'UTF-8');
        // Eliminar letras con tilde (á, é, í, ó, ú)
        $filename = preg_replace('/[áéíóú]/u', '', $filename);
        // Mantener espacios y puntos, quitar solo caracteres raros
        $filename = preg_replace('/[^a-z0-9\s\.]/', '', $filename);
        return trim($filename);
    }

    private function canViewFoundRadicado($radicado)
    {
        $identity = Yii::$app->user->identity;
        $idRadicado = (int) $radicado->idRadiRadicado;
        $idUser = (int) $identity->id;
        $idDependency = (int) $identity->idGdTrdDependencia;

        $isDirectResponsible = RadiResponsables::find()
            ->where([
                'idRadiRadicado' => $idRadicado,
                'idUsersRadiResponsables' => $idUser,
            ])
            ->exists();

        $isDependencyResponsible = RadiResponsables::find()
            ->where([
                'idRadiRadicado' => $idRadicado,
                'idDepeRadiResponsables' => $idDependency,
            ])
            ->exists();

        $isInformed = RadiInformados::find()
            ->where([
                'idRadiRadicado' => $idRadicado,
                'idUser' => $idUser,
            ])
            ->exists();

        $isCreator = (int) $radicado->user_idCreador === $idUser
            || (int) $radicado->idTrdDepeUserCreador === $idDependency;
        $hasGlobalVisibility = in_array((int) $identity->idUserTipo, [
            (int) Yii::$app->params['tipoUsuario']['Administrador del Sistema'],
            (int) Yii::$app->params['tipoUsuario']['Ventanilla de Radicación'],
        ], true);

        if (!$isDirectResponsible && !$isDependencyResponsible && !$isInformed && !$isCreator && !$hasGlobalVisibility) {
            return false;
        }

        $isConfidential = (int) $radicado->tipoPermisoRadiRadicado
            === (int) CgEstados::getCodigoEstado('tipoPermisoRadicado', 'tipoPermisoRadicadoConfidencial');
        $canViewConfidential = HelperValidatePermits::validateUserPermits(
            'version1%radicacion%radicados%confidential-documents',
            $identity->rol->rolesTiposOperaciones
        );

        return !$isConfidential || $isDirectResponsible || $canViewConfidential;
    }

    private function appendFoundRadicadoData(
        &$dataRadicadosMap,
        $radicado,
        $duplicateBySubject = false,
        $duplicateByBody = false,
        $duplicateByAttachment = false,
        $attachmentNames = []
    ) {
        $idRadicado = (int) $radicado->idRadiRadicado;

        if (!$this->canViewFoundRadicado($radicado)) {
            return;
        }

        $attachmentNames = array_map(function ($name) {
            return mb_strtolower(trim((string)$name), 'UTF-8');
        }, $attachmentNames);

        if (!isset($dataRadicadosMap[$idRadicado])) {
            $dataRadicado = [
                'idRadiRadicado' => $radicado->idRadiRadicado,
                'numeroRadiRadicado' => $radicado->numeroRadiRadicado,
                'asuntoRadiRadicado' => $radicado->asuntoRadiRadicado,
                'possibleDuplicateBySubject' => 'No',
                'possibleDuplicateByBody' => 'No',
                'possibleDuplicateByAttachment' => 'No',
                'documentos' => [],
            ];

            $documentosAsociados = RadiDocumentos::find()
                ->where(['idRadiRadicado' => $radicado->idRadiRadicado])
                ->all();

            if (!empty($documentosAsociados)) {
                foreach ($documentosAsociados as $documento) {
                    $nombreDocumento = mb_strtolower(trim((string)$documento->nombreRadiDocumento), 'UTF-8');
                    $coincideNombre = in_array($nombreDocumento, $attachmentNames, true);

                    $dataRadicado['documentos'][] = [
                        'idRadiDocumento' => $documento->idRadiDocumento,
                        'nombreRadiDocumento' => $documento->nombreRadiDocumento,
                        'extencionRadiDocumento' => $documento->extencionRadiDocumento,
                        'descripcionRadiDocumento' => $documento->descripcionRadiDocumento,
                        'numeroRadiDocumento' => $documento->numeroRadiDocumento,
                        'creacionRadiDocumento' => $documento->creacionRadiDocumento,
                        'tamanoRadiDocumento' => $documento->tamanoRadiDocumento,
                        'idRadiRadicado' => $documento->idRadiRadicado,
                        'coincideNombre' => $coincideNombre,
                        'coincideMetadato' => false,
                    ];
                }
            }

            $dataRadicadosMap[$idRadicado] = $dataRadicado;
        }

        if ($duplicateBySubject) {
            $dataRadicadosMap[$idRadicado]['possibleDuplicateBySubject'] = 'Si';
        }

        if ($duplicateByBody) {
            $dataRadicadosMap[$idRadicado]['possibleDuplicateByBody'] = 'Si';
        }

        if ($duplicateByAttachment) {
            $dataRadicadosMap[$idRadicado]['possibleDuplicateByAttachment'] = 'Si';
        }
    }
}
