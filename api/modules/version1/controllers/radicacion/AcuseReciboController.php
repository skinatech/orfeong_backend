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

use api\components\HelperDynamicForms;
use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
use api\components\HelperValidatePermits;
use api\components\HelperConsecutivo;
use api\components\HelperLog;
use api\models\CgTransaccionesRadicados;
use api\models\Clientes;
use api\models\GdTrdDependencias;
use api\models\RadiRadicadoAnulado;
use api\models\RadiRadicados;
use api\models\User;
use api\models\RadiResponsables;
use api\models\UserDetalles;
use api\models\RadiAcuseRecibo;
use Yii;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use api\models\ngConfigs;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

use api\components\HelperQueryDb;

/**
 * AnulacionController implements the CRUD actions for RadiRadicadoAnulado model.
 */
class AcuseReciboController extends Controller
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
                    'dowload-base64' => ['GET'],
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
     * Lists all RadiAcuseRecibo models.
     * @return mixed
     */
    public function actionIndex($request)
    {   
        if (HelperValidatePermits::validateUserPermits(Yii::$app->controller->route, Yii::$app->user->identity->rol->rolesTiposOperaciones)) {
            
            //El request obtiene 'filterOperation' => [["idRadicado"=>[10,14], "idEstado"=> [2], "idCgTipoRadicado"=>[4],
            // "idResponsable" => [6], ]],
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
            
            //Lista de roles
            $dataList = [];
            $dataBase64Params = "";
            $limitRecords = Yii::$app->params['limitRecords'];

            //Se reitera el $request y obtener la informacion retornada
            $dataWhere = [];
            if (is_array($request)) {
                foreach ($request['filterOperation'] as $field) {
                    foreach ($field as $key => $info) {
                        switch ($key) {
                            case 'inputFilterLimit':
                                $limitRecords = $info;
                                break;
                            case 'fechaEnvioRadiAcuseReciboInicial':
                            case 'fechaEnvioRadiAcuseReciboFinal':
                            case 'fechaAbrioRadiAcuseReciboInicial':
                            case 'fechaAbrioRadiAcuseReciboFinal':
                                if (isset($info) && trim($info) !== '') {
                                    $dataWhere[$key] = $info;
                                }
                                break;
                            default:
                                if (isset($info) && (is_array($info) && !empty($info) || trim($info) !== '')) {
                                    $dataWhere[$key] = $info;
                                }
                                break;
                        }
                    }
                }
            }

            // Consulta para relacionar la informacion de los acuses de recibo y obtener 100 registros, a partir del filtro
            $radiAcuseRecibo = RadiAcuseRecibo::find();
            //->leftJoin('radiRadicados', '`radiRadicados`.`idRadiRadicado` = `radiRadicadoAnulado`.`idRadicado`')
            $radiAcuseRecibo = HelperQueryDb::getQuery('leftJoin', $radiAcuseRecibo, 'radiRadicados', ['radiAcuseRecibo' => 'idRadiRadicado', 'radiRadicados' => 'idRadiRadicado']);
            //->leftJoin('user', '`user`.`id` = `radiRadicadoAnulado`.`idResponsable`');
            $radiAcuseRecibo = HelperQueryDb::getQuery('leftJoin', $radiAcuseRecibo, 'radiResponsables', ['radiAcuseRecibo' => 'idRadiRadicado', 'radiResponsables' => 'idRadiRadicado']);

            //Se reitera $dataWhere para solo obtener los campos con datos
            foreach ($dataWhere as $field => $value) {

                switch ($field) {
                    case 'idRadiRadicado':
                    case 'idUserEnvio':
                    case 'idUserAbrio':
                        $radiAcuseRecibo->andWhere(['IN', $field, $value]);
                        break;
                    case 'fechaEnvioRadiAcuseReciboInicial':
                        $radiAcuseRecibo->andWhere(['>=', 'radiAcuseRecibo.fechaEnvioRadiAcuseRecibo', trim($value) . Yii::$app->params['timeStart']]);
                        break;
                    case 'fechaEnvioRadiAcuseReciboFinal':
                        $radiAcuseRecibo->andWhere(['<=', 'radiAcuseRecibo.fechaEnvioRadiAcuseRecibo', trim($value) . Yii::$app->params['timeEnd']]);
                        break;
                    case 'fechaAbrioRadiAcuseReciboInicial':
                        $radiAcuseRecibo->andWhere(['>=', 'radiAcuseRecibo.fechaAbrioRadiAcuseRecibo', trim($value) . Yii::$app->params['timeStart']]);
                        break;
                    case 'fechaAbrioRadiAcuseReciboFinal':
                        $radiAcuseRecibo->andWhere(['<=', 'radiAcuseRecibo.fechaAbrioRadiAcuseRecibo', trim($value) . Yii::$app->params['timeEnd']]);
                        break;
                    default:
                        $radiAcuseRecibo->andWhere([Yii::$app->params['like'], $field , $value]);
                    break;
                }
                
            }   
            //Limite de la consulta
            $radiAcuseRecibo->orderBy(['radiAcuseRecibo.idRadiAcuseRecibo' => SORT_DESC]); // Orden descendente para ver los últimos registros creados
            $radiAcuseRecibo->limit($limitRecords);
            //return $radiAcuseRecibo->createCommand()->getRawSql();
            $modelRadiAcuseRecibo = $radiAcuseRecibo->all();   

            /** Ordenando array de forma reversa para que el initial-list lo maneje con el mismo estandar actual */
            $modelRadiAcuseRecibo = array_reverse($modelRadiAcuseRecibo);
            
            foreach ($modelRadiAcuseRecibo as $modelAcuseRecibo) {

                $dataBase64Params = array(
                    str_replace(array('/', '+'), array('_', '-'), base64_encode($modelAcuseRecibo->idRadiAcuseRecibo))
                );

                $radiRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $modelAcuseRecibo->idRadiRadicado])->one();
                $radiResponsables = RadiResponsables::find()->where(['idRadiRadicado' => $modelAcuseRecibo->idRadiRadicado])->one();
                $userEnvio = User::find()->where(['id' => $modelAcuseRecibo->idUserEnvio])->one();
                $userEnvioDetalles = UserDetalles::find()->where(['idUser' => $modelAcuseRecibo->idUserEnvio])->one();
                $dependenciaOrigen = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $userEnvio->idGdTrdDependencia])->one();
                $userAbrio = User::find()->where(['id' => $modelAcuseRecibo->idUserAbrio])->one();
                $userAbrioDetalles = UserDetalles::findOne(['idUser' => $modelAcuseRecibo->idUserAbrio]);
                $dependenciaDestino = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $userAbrio->idGdTrdDependencia])->one();
                
                $dataList[] = array(
                    'data' => $dataBase64Params,
                    'numeroRadiRadicado' => $radiRadicado->numeroRadiRadicado,
                    'asuntoRadiRadicado' => $radiRadicado->asuntoRadiRadicado,
                    'depeOrigen' => $dependenciaOrigen->nombreGdTrdDependencia,
                    'usuarioOrigen' => $userEnvioDetalles->nombreUserDetalles . ' ' . $userEnvioDetalles->apellidoUserDetalles,
                    'fechaEnvioRadiAcuseRecibo' => $modelAcuseRecibo->fechaEnvioRadiAcuseRecibo,
                    'dependenciaDestino' => $dependenciaDestino->nombreGdTrdDependencia,
                    'usuarioDestino' => $userAbrioDetalles->nombreUserDetalles . ' ' . $userAbrioDetalles->apellidoUserDetalles,
                    'fechaAbrioRadiAcuseRecibo' => $modelAcuseRecibo->fechaAbrioRadiAcuseRecibo ?? '',
                    'ubicacionAperturaRadiAcuseRecibo' => $modelAcuseRecibo->ubicacionAperturaRadiAcuseRecibo ?? 'Sin apertura',
                    'rowSelect' => false,
                    'idInitialList' => 0
                );
            }

            // Valida que el formulario exista 
            $formType = HelperDynamicForms::setListadoBD('indexRadiAcuseRecibo');
            
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataList,
                'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
                'infoLimitRecords' => (count($dataList) === $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['limitRecords' => $limitRecords]) : false,
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);

        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'accessDenied')[0],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }


    /* Funcion que obtiene el modelo del log para la data actual y anterior */
    protected function dataLog($modelRadiAcuseRecibo){

        if(!is_null($modelRadiAcuseRecibo)){

            # Valores del modelo se utiliza para el log
            $labelModel = $modelRadiAcuseRecibo->attributeLabels();
            $dataLog = '';

            foreach ($modelRadiAcuseRecibo as $key => $value) {
                $radicado = RadiRadicados::find()->where(['idRadiRadicado'=> $modelRadiAcuseRecibo->idRadiRadciado])->one();
                $responsable = User::find()->where(['idRadiRadicado'=> $modelRadiAcuseRecibo->idRadiRadciado])->one();
                switch ($key) {
                    case 'idRadicado':
                        $dataLog .= 'Número radicado: '. $radicado->numeroRadiRadicado . ', ';
                    break;
                    case 'idResponsable':
                        $dataLog .= 'Nombre responsable: '.$modelRadiAcuseRecibo->idResponsable0->userDetalles->nombreUserDetalles.' '.$modelRadiAcuseRecibo->idResponsable0->userDetalles->apellidoUserDetalles.', ';
                    break;
                    case 'idEstado':
                        $dataLog .= 'Estado de anulación: '.$modelRadiAcuseRecibo->idEstado0->nombreRadiEstadoAnulacion.', ';
                    break;  
                    case 'estadoRadiRadicadoAnulado':
                        $dataLog .= 'Estado: '.yii::$app->params['statusTodoNumber'][$modelRadiAcuseRecibo->estadoRadiRadicadoAnulado].', ';
                    break; 
                    case 'rutaActaRadiRadicadoAnulado':
                        if(file_exists($value)) {
                            $dataLog .= $labelModel[$key].': '.$value.', ';
                        }
                    break;
                    case 'codigoActaRadiRadicadoAnulado':
                        if(!is_null($value)) {
                            $dataLog .= $labelModel[$key].': '.$value.', ';
                        }
                    break;  
                    case 'homologacionIdAnulado':
                        if(!is_null($value)) {
                            $dataLog .= $labelModel[$key].': '.$value.', ';
                        }
                    break;  
                    default:
                        $dataLog .= $labelModel[$key].': '.$value.', ';
                    break;
                }
            }

            return $dataLog;
        }
    } 

    /**
     * Funcion para retornar data original de los status en caso de error
     */
    public function returnDataStatus($data) {
        $dataEstatus = []; 
        foreach ($data as $key => $infoRadicadoAnulado) {

            # Id del radicado anulado
            $id = $infoRadicadoAnulado['id'];

            $modelRadicadoAnulado = $this->findModel($id);
            // Se retorna el estado de cada registro
            $dataEstatus[] = array(
                'id' => $id,
                'observacionAnulacion' => $modelRadicadoAnulado->observacionRadiRadicadoAnulado,
                'status' => $modelRadicadoAnulado->idEstado,
                'statusText' => $modelRadicadoAnulado->idEstado0->nombreRadiEstadoAnulacion,
                'idInitialList' => $infoRadicadoAnulado['idInitialList'] * 1
            );
        }
        return $dataEstatus;
    }


    /**
     * Funcion para descargar el archivo pdf luego de la aceptacion de anulacion
     **/ 
    public function actionDownloadBase64($request)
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
            $modelRadicadoAnulado = $this->findModel($id);

            $rutaFile = $modelRadicadoAnulado->rutaActaRadiRadicadoAnulado;
            $fileName = Yii::$app->params['baseNameFileActaAnulacion'] . $modelRadicadoAnulado->codigoActaRadiRadicadoAnulado . '.pdf';

            /* Enviar archivo en base 64 como respuesta de la petición **/
            if(file_exists($rutaFile)) {
                //Lee el archivo dentro de una cadena en base 64
                $dataFile = base64_encode(file_get_contents($rutaFile));
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'fileDownloaded') . ': ' . $fileName,
                    'data' => [], // data
                    'fileName' => $fileName, //filename
                    'status' => 200,
                ];                        
            
                $return = HelperEncryptAes::encrypt($response, true);
                
                // Anexando el archivo por fuera de la cadena encriptada para que no sea tan pesada la respuesta del servicio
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
                'message' => Yii::t('app','accessDenied')[1],
                'data' => [],
                'status' => Yii::$app->params['statusErrorAccessDenied'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
    }


    /**
     * Finds the RadiRadicadoAnulado model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return RadiRadicadoAnulado the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = RadiRadicadoAnulado::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }


    /**
     * Funcion que construye la estructura del Acta en pdf
     * @param $idRadicado [Array] [Id del radicado] arreglo
     * @param $numActa [int] [Número del acta]
     * @param $observacion [Array] [Justificación de la aprobación] pero de la solicitud
     * @param $currentPage [int] [Número de pagina de inicio]
     * @param $pages [int] [Número de pagina final]
     **/ 
    public function createPdf($idRadicado, $numActa, $observacion, $currentPage, $pages, $fechaConsulta = null)
    {

        //$cantidadRadicados = implode(', ', $idRadicado);
        $nombreCliente = ngConfigs::findOne(['name' => 'ConfigNombreCliente'])->value;
        $nitCliente = ngConfigs::findOne(['name' => 'ConfigNitCliente'])->value;

        # Fecha de la solicitud de anulación
        //$modelRadicadoAnulado = RadiRadicadoAnulado::findOne(['idRadicado' => $idRadicado]);
        //$modelRadicadoAnulado = RadiRadicadoAnulado::find()->where('idRadicado IN ('.$cantidadRadicados.')')->all(); //Consulta mal hecha
        $modelRadicadoAnulado = RadiRadicadoAnulado::find()->where(['IN', 'idRadicado', $idRadicado])->all(); // Se debe pasar un array, no el implode

        # Ruta de la imagen
        $imagePath = Yii::getAlias('@webroot') . "/" .'img/'.Yii::$app->params['rutaLogoPdf'];
       
        # Estilo de la tabla
        $stylesheet = '
            table {
                border-collapse: collapse;
            }
            
            table, th, td {
                border: 1px solid black;
            }';

            
        $html = 
            '<table>
                <tr>
                    <th rowspan="4">
                        <img src=":rutaLogo" style="width:150px;">
                    </th>
                    <th colspan="5">:nombre_cliente</th>
                </tr>  
                <tr>
                    <td colspan="5" style="text-align: center;">NIT: :nit</td>
                </tr>            
                <tr>
                    <td colspan="5" style="text-align: center;">:nombreEncabezado</td>
                </tr> 
                <tr>
                    <td colspan="5" style="text-align: center;">GESTIÓN DOCUMENTAL</td>
                </tr> 
                <tr>
                    <th colspan="6">ACTA No. :numActa</th>
                </tr> 
                <tr>  
                    <td colspan="4"></td>          
                    <th>PAGINA</th>
                    <td style="text-align: center;">:currentPage de :pages</td>
                </tr> 
                <tr>
                    <td colspan="6">
                        <p>&nbsp;</p>
                        <p style="text-align:justify;"> 
                            En cumplimiento a lo establecido en el Acuerdo No. 060 del 30 de octubre de 2001 expedido
                            por el Archivo General de la nación, en el cual se establecen pautas para la administración 
                            de las comunicaciones oficiales en las entidades públicas y privadas que cumplen funciones públicas. 
                        </p>
                        <p>&nbsp;</p>
                        <p style="text-align:justify;">
                            ARTICULO QUINTO: Procedimientos para la radicación de comunicaciones oficiales.
                            PARÁGRAFO: Cuando existan errores en la radicación y se anulen los números, se debe dejar
                            constancia por escrito, con la respectiva justificación y firma del Jefe de la unidad de
                            correspondencia.
                        </p>
                        <p>&nbsp;</p>
                        <p style="text-align:justify;">
                            Siendo así se deja constancia de anulación de el (los) siguiente(s) número(s) de radicación:
                        </p>
                        <p>&nbsp;</p>
                    </td>
                </tr>
                <tr>
                    <th>No. Radicado</th>
                    <th colspan="4">Justificación del Solicitante</th>
                    <th>Fecha solicitud de anulación</th>
                </tr>
            ';

            for($i = 0; $i < count($modelRadicadoAnulado); $i++) {
                $html .='
                    <tr>
                        <td>:numRadicado'.$i.'</td>
                        <td colspan="4" style="text-align: justify;">:observacion'.$i.'</td>
                        <td>:fechaSolicitud'.$i.'</td>
                    </tr>
                ';
            }            

            $html .='
                <tr></tr>
                <tr>
                    <td colspan="6">
                        <p>
                            Para constancia de la anulación, se firma el acta en '.Yii::$app->params['regionalDefaul'].', el día :fechaHoy
                        </p>
                    </td>
                </tr>
                <tr></tr>
                <tr>
                    <td colspan="6" style="text-align: center;">
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                        <p>
                            ______________________________________________
                        </p>
                        <p>
                            FIRMA ADMINISTRADOR DEL SISTEMA
                        </p>
                        <p>&nbsp;</p>
                        <p>&nbsp;</p>
                    </td>
                </tr>              
            </table>

            <p>&nbsp;</p>';        

        # Wildcard para el reemplazo en el html
        $token = array(
            ':rutaLogo',
            ':nombre_cliente',
            ':nit',
            ':numActa',
            ':currentPage',
            ':pages',
            ':nombreEncabezado',
            ':fechaHoy',
        );

        for($i = 0; $i < count($modelRadicadoAnulado); $i++) {
            array_push($token, ':numRadicado'.$i);
            array_push($token, ':observacion'.$i);
            array_push($token, ':fechaSolicitud'.$i);
        }

        # Valores para los wildcards
        $values = [
            $imagePath,
            $nombreCliente, 
            $nitCliente,
            $numActa,
            $currentPage,
            $pages,
            Yii::$app->params['encabezadoPdf'],
            (isset($fechaConsulta) && $fechaConsulta != null) ? date_format(date_create($fechaConsulta), 'd-m-Y') : date('d-m-Y'),         
        ];

        foreach ($modelRadicadoAnulado as $radicadoAnulado) {

            $modelRadicado = RadiRadicados::findOne(['idRadiRadicado' => $radicadoAnulado->idRadicado]);

            array_push($values, $modelRadicado->numeroRadiRadicado);
            array_push($values, $observacion[$radicadoAnulado->idRadicado]);
            array_push($values, $radicadoAnulado->fechaRadiRadicadoAnulado);
        }

        $pdf = str_replace($token, $values, $html);

        return [
            'html' => $pdf,
            'style' => $stylesheet,
            'status' => 'OK',
        ];

    }

}
