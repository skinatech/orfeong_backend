<?php
/**
 * Controlador planilla de radicados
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
 * @copyright    2025 Skina Technologies SAS
 * 
 */
namespace api\modules\version1\controllers\radicacion;

use api\components\HelperEncryptAes;
use api\components\HelperLanguageSelector;
//use api\components\HelperQueryDb;
use Yii;
use yii\filters\auth\CompositeAuth;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\web\Controller;
//use api\models\RadiRadicados;
use yii\db\Query;
use api\components\HelperDynamicForms;
use api\models\Clientes;
use api\models\GdTrdDependencias;
use api\models\ngConfigs;
use api\models\RadiRadicados;
use api\models\RadiRemitentes;
use api\models\RadiResponsables;
use api\models\User;
use api\models\UserDetalles;
use DateTime;
use Mpdf\Mpdf;


class PlanillaRadicadosController extends Controller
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
                    'copy' => ['POST'],
                ],
            ],
        ];
    }
    
    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
    }
    
    public function actionIndex($request)
{
    if (!empty($request)) {
        // Desencriptación y decodificación del request
        $decrypted = HelperEncryptAes::decryptGET($request, true);
        if ($decrypted['status'] == true) {
            $request = $decrypted['request'];
        } else {
            $request = []; // Aseguramos que $request sea un array si falla
        }
    } else {
        $request = [];
    }

    // Inicializamos las variables de filtro
    $limitRecords = Yii::$app->params['limitRecords'] ?? 5000;
    $fechaInicial = null;
    $fechaFinal = null;
    $idCgTipoRadicado = null;
    $idTrdDepeUserTramitador = null;

    // Procesamos los filtros del primer (y único) elemento de 'filterOperation'
    if (isset($request['filterOperation'][0])) {
        $filterData = $request['filterOperation'][0];
        
        // Asignamos los valores a las variables si existen
        $limitRecords = $filterData['inputFilterLimit'] ?? $limitRecords;
        $fechaInicial = $filterData['fechaInicial'] ?? null;
        $fechaFinal = $filterData['fechaFinal'] ?? null;
        $idCgTipoRadicado = $filterData['idCgTipoRadicado'] ?? null;
        $idTrdDepeUserTramitador = $filterData['idTrdDepeUserTramitador'] ?? null;
    }
    
    $query = new Query();
    
    $relationRadicados = $query
        ->select([
            'rr.idRadiRadicado',
            'rr.numeroRadiRadicado',
            'rr.asuntoRadiRadicado',
            'rr.creacionRadiRadicado',
            'gtdt.idGdTrdTipoDocumental',
            'gtdt.nombreTipoDocumental',
            'gtdd.nombreGdTrdDependencia',
            'CONCAT(ud_responsable.nombreUserDetalles, \' \', ud_responsable.apellidoUserDetalles) AS nombreApellidoUserDetalles',
            'cgt.nombreCgTipoRadicado',
            'rr.estadoRadiRadicado AS status',
            'ce.texto AS statusText',
            'COALESCE(
                CONCAT(
                    c.nombreCliente,
                    COALESCE(CONCAT(\' \', c.segundoNombreCliente), \'\'),
                    COALESCE(CONCAT(\' \', c.primerApellidoCliente), \'\'),
                    COALESCE(CONCAT(\' \', c.segundoApellidoCLiente), \'\')
                ),
                CONCAT(ud_remitente.nombreUserDetalles, \' \', ud_remitente.apellidoUserDetalles)
            ) AS nombreApellidoRemitente',
        ])
        ->from('radiRadicados rr')
        ->join('LEFT JOIN', 'gdTrdTiposDocumentales gtdt', 'rr.idTrdTipoDocumental = gtdt.idGdTrdTipoDocumental')
        ->join('LEFT JOIN', 'cgTiposRadicados cgt', 'rr.idCgTipoRadicado = cgt.idCgTipoRadicado')
        ->join('LEFT JOIN', 'radiRemitentes rrem', 'rr.idRadiRadicado = rrem.idRadiRadicado')
        ->join('LEFT JOIN', 'radiResponsables rres', 'rr.idRadiRadicado = rres.idRadiRadicado')
        ->join('LEFT JOIN', 'user u', 'rres.idUsersRadiResponsables = u.id')
        ->join('LEFT JOIN', 'userDetalles ud_responsable', 'u.id = ud_responsable.idUser')
        ->join('LEFT JOIN', 'gdTrdDependencias gtdd', 'u.idGdTrdDependencia = gtdd.idGdTrdDependencia')
        ->join('LEFT JOIN', 'cgEstados ce', 'rr.estadoRadiRadicado = ce.estado')
        ->join('LEFT JOIN', 'clientes c', 'rrem.idTipoPersona <> 3 AND rrem.idRadiPersona = c.idCliente')
        ->join('LEFT JOIN', 'userDetalles ud_remitente', 'rrem.idTipoPersona = 3 AND rrem.idRadiPersona = ud_remitente.idUser')
        ->where([
            'ce.componente' => 'statusTodoText',
        ]);

        // Aplica los filtros condicionalmente
        if ($fechaInicial && $fechaFinal) {
            $relationRadicados->andWhere(['between', 'rr.creacionRadiRadicado', $fechaInicial . Yii::$app->params['timeStart'], $fechaFinal . Yii::$app->params['timeEnd']]);
        } elseif ($fechaInicial) {
            $relationRadicados->andWhere(['>=', 'rr.creacionRadiRadicado', $fechaInicial . Yii::$app->params['timeStart']]);
        } elseif ($fechaFinal) {
            $relationRadicados->andWhere(['<=', 'rr.creacionRadiRadicado', $fechaFinal . Yii::$app->params['timeEnd']]);
        }

        if ($idCgTipoRadicado) {
            $relationRadicados->andWhere(['rr.idCgTipoRadicado' => $idCgTipoRadicado]);
        }

        if ($idTrdDepeUserTramitador) {
            $relationRadicados->andWhere(['gtdd.idGdTrdDependencia' => $idTrdDepeUserTramitador]);
        }

        $relationRadicados->orderBy(['rr.idRadiRadicado' => SORT_DESC])
            ->limit($limitRecords);
        
        $dataList = $relationRadicados->all();
       
        $formType = HelperDynamicForms::setListadoBD('indexPlanillaRadicados');
        
        // Respuesta satisfactoria
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => [],
            'data' => $dataList,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'infoLimitRecords' => (count($dataList) >= $limitRecords) ? Yii::t('app', 'messageInputFilterLimit', ['cantRecords' => count($dataList), 'limitRecords' => $limitRecords]) : false,
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
    * 
    */
    public function actionPrintPdf($request)
    {
        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
        }
        $dataList = [];

        $nitCliente = ngConfigs::findOne(['module' => 'configuracion', 'name' => 'ConfigNitCliente'])->value;
        $nombreCliente = ngConfigs::findOne(['module' => 'configuracion', 'name' => 'ConfigNombreCliente'])->value;

        foreach ($request['ButtonSelectedData'] as $idRadiRadicado) {
            $row = [];
            $radicado = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();

            $fechaRaw = $radicado->creacionRadiRadicado;
            $fechaDatetime = new DateTime($fechaRaw);
            $fecha = $fechaDatetime->format('d-m-Y');

            $row['fecha_radicado'] = $fecha;
            $row['numero_radicado'] = $radicado->numeroRadiRadicado;
            $row['asunto'] = $radicado->asuntoRadiRadicado;

            if ($radicado->idCgTipoRadicado == 1) {
                $destinatario = RadiRemitentes::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();
                $remitente = RadiResponsables::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();
            } else {
                $remitente = RadiRemitentes::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();
                $destinatario = RadiResponsables::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();
            }

            // Función auxiliar para obtener los datos de la persona
            $personaDestino = $this->getPersonaData($destinatario);
            $personaRemitente = $this->getPersonaData($remitente);

            $row['remitente_persona'] = $personaRemitente['nombre'];
            $row['remitente_direccion'] = $personaRemitente['direccion'];
            $row['destinatario_persona'] = $personaDestino['nombre'];
            $row['destinatario_direccion'] = $personaDestino['direccion'];
            $dataList[] = $row;
        }

        $user_entrega = User::find()->where(['id' => Yii::$app->user->identity->id])->one();
        $dependencia_entrega = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $user_entrega->idGdTrdDependencia])->one();
        $fecha_entrega = date('d/m/Y');
        $info_entrega = [
            'fecha_entrega' => $fecha_entrega,
            'usuario_entrega' => Yii::$app->user->identity->username,
            'dependencia_entrega' => $dependencia_entrega->nombreGdTrdDependencia
        ];

        $data = [
            'dataList' => $dataList,
            'info_entrega' => $info_entrega,
            'dataCliente' => [
                'nitCliente' => $nitCliente,
                'nombreCliente' => $nombreCliente
            ]
        ];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'orientation' => 'L',
        ]);

        $html = Yii::$app->controller->renderFile(Yii::getAlias('@frontend/views/pdf/planilla_radicados.php'), $data);
        $mpdf->WriteHTML($html);
        //return $mpdf->Output('registro_comunicaciones.pdf', 'S'));
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => [],
            'data' => base64_encode($mpdf->Output('registro_comunicaciones.pdf', 'S')),
            'status' => 200
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    /**
    * Función auxiliar para obtener el nombre y dirección de una persona (cliente o usuario).
    * @param mixed $persona El modelo puede ser RadiRemitentes o RadiResponsables.
    * @return array
    */
    private function getPersonaData($persona)
    {
        $data = ['nombre' => '', 'direccion' => ''];
        if ($persona === null) {
            return $data;
        }

        // Identificamos el ID de la persona de forma genérica
        if ($persona instanceof \api\models\RadiRemitentes) {
            $idPersona = $persona->idRadiPersona;
        } elseif ($persona instanceof \api\models\RadiResponsables) {
            $idPersona = $persona->idUsersRadiResponsables;
        } else {
            return $data;
        }

        // Ahora, con el ID, verificamos si es un cliente o un usuario
        if (!empty($persona->idTipoPersona) && $persona->idTipoPersona != 3) {
            $clientes = Clientes::find()->where(['idCliente' => $idPersona])->one();
            if ($clientes) {
                $nombreCliente = $clientes->nombreCliente ?? '';
                $segundoNombreCliente = $clientes->segundoNombreCliente ?? '';
                $primerApellidoCliente = $clientes->primerApellidoCliente ?? '';
                $segundoApellidoCliente = $clientes->segundoApellidoCliente ?? '';
                $data['nombre'] = trim($nombreCliente . ' ' . $segundoNombreCliente . ' ' . $primerApellidoCliente . ' ' . $segundoApellidoCliente);
                $data['direccion'] = $clientes->direccionCliente ?? '';
            }
        } else {
            $userDetalles = UserDetalles::find()->where(['idUser' => $idPersona])->one();
            if ($userDetalles) {
                $nombreUserDetalles = $userDetalles->nombreUserDetalles ?? '';
                $apellidoUserDetalles = $userDetalles->apellidosUserDetalles ?? '';
                $data['nombre'] = trim($nombreUserDetalles . ' ' . $apellidoUserDetalles);
                
                $user = User::find()->where(['id' => $idPersona])->one();
                if ($user) {
                    $dependencia = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $user->idGdTrdDependencia])->one();
                    $data['direccion'] = $dependencia->nombreGdTrdDependencia ?? '';
                }
            }
        }
        return $data;
    }
}

