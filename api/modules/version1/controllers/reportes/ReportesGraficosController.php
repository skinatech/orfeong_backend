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

namespace api\modules\version1\controllers\reportes;

use Yii;
use DateTime;
use IntlDateFormatter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\auth\HttpBasicAuth;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\auth\QueryParamAuth;
use yii\filters\auth\CompositeAuth;
use api\components\HelperLanguageSelector;
use api\components\HelperValidatePermits;
use api\components\HelperEncryptAes;
use api\components\HelperQueryDb;
use api\components\HelperDynamicForms;

use api\models\CgReportesGraficos;
use api\models\CgEstados;
use api\models\GdTrdTiposDocumentales;
use api\models\RadiRadicados;
use api\models\CgClasificacionPqrs;
use api\models\RadiRadicadosDetallePqrs;
use api\models\CgRegionales;
use api\models\GdTrdDependencias;
use api\models\CgTiposRadicados;
use api\models\RadiResponsables;
use api\models\GdTrdSeries;
use api\models\GdTrdSubseries;

class ReportesGraficosController extends Controller{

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
                'class' => \yii\filters\Cors::className(),
                'cors' => [
                    'Origin' => ['*'],
                    'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['*'],
                ],
            ],
            'authenticator' => [
                'class' => CompositeAuth::className(),
                'authMethods' => [
                    HttpBasicAuth::className(),
                    HttpBearerAuth::className(),
                    QueryParamAuth::className(),
                ],
            ],
            'verbs' => [
                'class' => \yii\filters\VerbFilter::className(),
                'actions' => [
                    'index'  => ['GET'],
                    'save-report' => ['POST'],
                    'generate-report' => ['POST'],
                ],
            ],
        ];
    }

    public function init()
    {
        parent::init();
        HelperLanguageSelector::getPreferredLanguage();
        ini_set('memory_limit', '2048M');
        ini_set('max_execution_time', '300');
    }

    /**
     * Lists all tables in reports.
     * @return mixed
     */
    public function actionIndex(){

        if (HelperValidatePermits::validateUserPermits(Yii::$app->params['permissionsSearchReport'], Yii::$app->user->identity->rol->rolesTiposOperaciones))
        {
            $modelReporte = CgReportesGraficos::find()
                ->where(['estadoCgReporteGrafico' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();
            
            $dataReporte = [];
            foreach($modelReporte as $reporte){
                $dataReporte[] = [
                    'ruta' => $reporte->actionCgReporteGrafico,
                    'label' => $reporte->nombreCgReporteGrafico,
                    'description' => $reporte->descripcionCgReporteGrafico
                ];
            }

            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'Ok',
                'data' => $dataReporte,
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

    public function actionIndexPqrsd($request){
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

        $graficas = [];
        // Configurar el formateador de fecha para nombres de meses en español
        $formatter = new IntlDateFormatter('es_ES', IntlDateFormatter::FULL, IntlDateFormatter::FULL);
        $formatter->setPattern('MMMM yyyy');

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {

                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        $dataWhere[$key] = $info;
                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Relacionamiento de los radicados
        $tablaRadicado = RadiRadicados::tableName() . ' AS RD';
        $tablaResponsables = RadiResponsables::tableName() . ' AS TR';
        $tablaRadiDetalles = RadiRadicadosDetallePqrs::tableName() . ' AS TRDP';

        $gdTrdTiposDocumentales = GdTrdTiposDocumentales::find();
        $gdTrdTiposDocumentales = HelperQueryDb::getQuery('innerJoin', $gdTrdTiposDocumentales, 'cgTipoRadicadoDocumental', ['cgTipoRadicadoDocumental' => 'idGdTrdTipoDocumental', 'gdTrdTiposDocumentales' => 'idGdTrdTipoDocumental']);
        $gdTrdTiposDocumentales = $gdTrdTiposDocumentales->where(['cgTipoRadicadoDocumental.idCgTipoRadicado' => Yii::$app->params['CgTipoRadicado']['radiPqrs']])
        ->where(['estadoTipoDocumental' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->orderBy(['nombreTipoDocumental' => SORT_ASC])->all();
        
        $modelRegionales = CgRegionales::findAll(['estadoCgRegional' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);

        $relationFile = (new \yii\db\Query())
            ->from($tablaRadicado);
        $relationFile = HelperQueryDb::getQuery('innerJoinAlias', $relationFile, $tablaResponsables, ['RD' => 'idRadiRadicado', 'TR' => 'idRadiRadicado']);
        $relationFile = HelperQueryDb::getQuery('innerJoinAlias', $relationFile, $tablaRadiDetalles, ['RD' => 'idRadiRadicado', 'TRDP' => 'idRadiRadicado']);

        # Se reitera $dataWhere para solo obtener los campos con datos
        $fechaInicio = new \DateTime(); $fechaFin = new \DateTime();
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $fechaInicio = new DateTime(trim($value));
                    break;
                case 'fechaFinal':
                    $fechaFin = new DateTime(trim($value));
                    break;
                case 'idGdTrdDependencia';
                    if ($dataWhere['estadoGdTrdDependencia'] == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                        $relationFile->andWhere(['TR.idDepeRadiResponsables' =>  $value]);
                    } else if ($dataWhere['estadoGdTrdDependencia'] == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) {
                        $relationFile->andWhere(['RD.idTrdDepeUserCreador' =>  $value]);
                    }
                    break;
            }
        }
        $firstDayOfMonth = $fechaInicio->modify('first day of this month')->format('Y-m-01 00:00:00');
        $lastDayOfMonth = $fechaFin->modify('last day of this month')->format('Y-m-t 23:59:59');
        $relationFile->andWhere(['idCgTipoRadicado' => Yii::$app->params['CgTiposRadicadosText']['Pqrsd']]);
        $relationFile->andWhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth]);

        //CREACION DE LAS TABLAS
        $graficas[0]['title'] = Yii::t('app', 'Nombregrafica3');
        $graficas[0]['tipo'] = 'bar';
        $graficas[0]['series'][0]['name'] = 'Pendientes';
        $graficas[0]['series'][1]['name'] = 'Finalizados';
        $graficas[0]['series'][2]['name'] = 'Vencidos';

        foreach ($gdTrdTiposDocumentales as $documentales) {

            //asignacion de variables para filtros adicionales
            $File1 = clone $relationFile; $File2 = clone $relationFile; $File3 = clone $relationFile;

            $graficas[0]['categories'][] = $documentales->nombreTipoDocumental;
            $graficas[0]['series'][0]['data'][] = $File1
                ->andWhere(['>', 'RD.fechaVencimientoRadiRadicados', date("Y-m-d H:i:s")])
                ->andWhere(['<>', 'RD.estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                ->andWhere(['RD.idTrdTipoDocumental' => $documentales->idGdTrdTipoDocumental])
                ->count();

            $graficas[0]['series'][1]['data'][] = $File2
                ->andWhere(['RD.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                ->andWhere(['RD.idTrdTipoDocumental' => $documentales->idGdTrdTipoDocumental])
                ->count();

            $graficas[0]['series'][2]['data'][] = $File3
                ->andWhere(['<=', 'RD.fechaVencimientoRadiRadicados', date("Y-m-d H:i:s")])
                ->andWhere(['<>', 'RD.estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                ->andWhere(['RD.idTrdTipoDocumental' => $documentales->idGdTrdTipoDocumental])
                ->count();
        }

        $i=1;
        foreach ($gdTrdTiposDocumentales as $documentales) {

            $graficas[$i]['title'] = Yii::t('app', 'Nombregrafica4', ['nombre' => $documentales->nombreTipoDocumental]);
            $graficas[$i]['tipo'] = 'bar';
            $graficas[$i]['series'][0]['name'] = '';

            $Clasificaciones = CgClasificacionPqrs::find()
            ->where(['estadoCgClasificacionPqrs' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andwhere(['idGdTrdTipoDocumental' => $documentales->idGdTrdTipoDocumental])
            ->all();

            foreach ($Clasificaciones as $clasificacion) {
                $File1 = clone $relationFile;
                $graficas[$i]['categories'][] = $clasificacion->nombreCgClasificacionPqrs;
                $graficas[$i]['series'][0]['data'][] = $File1
                    ->andWhere(['TRDP.idCgClasificacionPqrs' => $clasificacion->idCgClasificacionPqrs])
                    ->count();
            }
            $i++;
        }
        $j = 0;
        $graficas[$i]['title'] = Yii::t('app', 'Nombregrafica5');
        $graficas[$i]['tipo'] = 'bar';
        foreach ($modelRegionales as $Regional) {
            $graficas[$i]['series'][$j]['name'] = $Regional->nombreCgRegional;
            $x=0;
            foreach ($gdTrdTiposDocumentales as $documentales) {
                $graficas[$i]['categories'][$x] = $documentales->nombreTipoDocumental;
                $File1 = clone $relationFile;
                $graficas[$i]['series'][$j]['data'][$x] = $File1
                    ->andWhere(['<>', 'RD.estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                    ->andWhere(['RD.idTrdTipoDocumental' => $documentales->idGdTrdTipoDocumental])
                    ->count();
                $x++;
            }
            $j++;
        }

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexReporGraficos');
        $limitRecords = Yii::$app->params['limitRecords'];

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $graficas,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionIndexGeneral($request){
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

        $graficas = [];
        // Configurar el formateador de fecha para nombres de meses en español
        $formatter = new IntlDateFormatter('es_ES', IntlDateFormatter::FULL, IntlDateFormatter::FULL);
        $formatter->setPattern('MMMM yyyy');

        # Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        if (is_array($request) && isset($request['filterOperation'])) {
            foreach($request['filterOperation'] as $field) {

                foreach($field as $key => $info){

                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }

                    //Se valida que los campos del filtro no esten vacios y se construye $dataWhere
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if( isset($info) && $info !== null && trim($info) !== ''){
                            $dataWhere[$key] =  $info;
                        }
                    } elseif ($key == 'isRadicado') {
                        $dataWhere[$key] = $info;
                    } else {
                        if( isset($info) && $info !== null){
                            # Validacion cuando es un array
                            if(is_array($info) && !empty($info)){
                                $dataWhere[$key] = $info;
                            } elseif($info != '') { 
                                $dataWhere[$key] = $info;
                            }                            
                        }
                    }
                }
            }
        }

        # Relacionamiento de los radicados
        $tablaRadicado = RadiRadicados::tableName() . ' AS RD';
        $tablaResponsables = RadiResponsables::tableName() . ' AS TR';

        $modelTipoRadicados = CgTiposRadicados::findAll(['estadoCgTipoRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $relationFile = (new \yii\db\Query())
            ->from($tablaRadicado);
            $relationFile = HelperQueryDb::getQuery('innerJoinAlias', $relationFile, $tablaResponsables, ['RD' => 'idRadiRadicado', 'TR' => 'idRadiRadicado']);

        # Se reitera $dataWhere para solo obtener los campos con datos
        $fechaInicio = new \DateTime(); $fechaFin = new \DateTime();
        foreach ($dataWhere as $field => $value) {

            switch ($field) {
                case 'fechaInicial':
                    $fechaInicio = new DateTime(trim($value));
                    break;
                case 'fechaFinal':
                    $fechaFin = new DateTime(trim($value));
                    break;
                case 'idGdTrdDependencia';
                    if ($dataWhere['estadoGdTrdDependencia'] == CgEstados::getCodigoEstado('statusTodoText', 'activo')) {
                        $relationFile->andWhere(['TR.idDepeRadiResponsables' =>  $value]);
                    } else if ($dataWhere['estadoGdTrdDependencia'] == CgEstados::getCodigoEstado('statusTodoText', 'inactivo')) {
                        $relationFile->andWhere(['RD.idTrdDepeUserCreador' =>  $value]);
                    }
                    break;
            }
        }
        // Obtener el primer y último día del mes
        $diferencia = $fechaInicio->diff($fechaFin);
        $mesesTotales = ($diferencia->y * 12) + $diferencia->m;
        $arrayDatos = [];
        
        $i = 0;
        foreach ($modelTipoRadicados as $tipoRadicados) {
            $graficas[$i]['title'] = "Radicado de ". $tipoRadicados->nombreCgTipoRadicado;
            $graficas[$i]['tipo'] = 'bar';
            $graficas[$i]['series'][0]['name'] = 'Pendientes';
            $graficas[$i]['series'][0]['color'] = Yii::$app->params['ColorCharts'][0];
            $graficas[$i]['series'][1]['name'] = 'Finalizados';
            $graficas[$i]['series'][1]['color'] = Yii::$app->params['ColorCharts'][1];
            $graficas[$i]['series'][2]['name'] = 'Vencidos';
            $graficas[$i]['series'][2]['color'] = Yii::$app->params['ColorCharts'][2];
            $count = []; $NameMounth = [];

            // Iterar sobre los últimos 6 meses
            for ($j = 0; $j <= $mesesTotales; $j++) {
                $clonedDate = (clone $fechaFin)->modify("-{$j} month");
                // Obtener el primer y último día del mes
                $firstDayOfMonth = $clonedDate->modify('first day of this month')->format('Y-m-01 00:00:00');
                $lastDayOfMonth = $clonedDate->modify('last day of this month')->format('Y-m-t 23:59:59');
                $NameMounth[] = $formatter->format($clonedDate);

                //asignacion de variables para filtros adicionales
                $File1 = clone $relationFile; $File2 = clone $relationFile; $File3 = clone $relationFile;
                $count[0][$j] = $File1
                    ->andWhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth])
                    ->andWhere(['>', 'RD.fechaVencimientoRadiRadicados', date("Y-m-d H:i:s")])
                    ->andWhere(['<>', 'RD.estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                    ->andWhere(['RD.idCgTipoRadicado' => $tipoRadicados->idCgTipoRadicado])
                    ->count();
                
                $count[1][$j] = $File2
                    ->andWhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth])
                    ->andWhere(['RD.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                    ->andWhere(['RD.idCgTipoRadicado' => $tipoRadicados->idCgTipoRadicado])
                    ->count();

                $count[2][$j] = $File3
                    ->andWhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth])
                    ->andWhere(['<=', 'RD.fechaVencimientoRadiRadicados', date("Y-m-d H:i:s")])
                    ->andWhere(['<>', 'RD.estadoRadiRadicado', CgEstados::getCodigoEstado('statusTodoText', 'Finalizado')])
                    ->andWhere(['RD.idCgTipoRadicado' => $tipoRadicados->idCgTipoRadicado])
                    ->count();

                if ($j == 0) {
                    $arrayDatos[] = $count[0][$j];
                }
            }
            $graficas[$i]['categories'] = array_reverse($NameMounth);
            $graficas[$i]['series'][0]['data'] = array_reverse($count[0]);
            $graficas[$i]['series'][1]['data'] = array_reverse($count[1]);
            $graficas[$i]['series'][2]['data'] = array_reverse($count[2]);

            $i++;
        }

        //graficas indicativas
        $graficas[$i]['title'] = Yii::t('app', 'Nombregrafica9');
        $graficas[$i]['tipo'] = 'radar';
        $graficas[$i]['categories'] = ['Activo', 'Respuesta Parcial', 'Entregado', 'Finalizado', 'Devuelto', 'Listo para enviar'];

        $graficas[$i+1]['title'] = Yii::t('app', 'Nombregrafica10');
        $graficas[$i+1]['tipo'] = 'pie';

        $graficas[$i+2]['title'] = Yii::t('app', 'Nombregrafica11');
        $graficas[$i+2]['tipo'] = 'bar';

        //configuracion rango de fechas
        $firstDayOfMonth = $fechaInicio->modify('first day of this month')->format('Y-m-01 00:00:00');
        $lastDayOfMonth = $fechaFin->modify('last day of this month')->format('Y-m-t 23:59:59');

        $j = 0;
        foreach ($modelTipoRadicados as $tipoRadicado) {
            $File = clone $relationFile; $Files = clone $relationFile;
            $graficas[$i+2]['categories'][$j] = $tipoRadicado->nombreCgTipoRadicado;
            $graficas[$i+2]['series'][0]['data'][$j] = $File->andwhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth])
                ->andWhere(['RD.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'Activo')])
                ->andWhere(['RD.idCgTipoRadicado' => $tipoRadicado->idCgTipoRadicado])
                ->andWhere(['RD.user_idTramitadorOld' => null])
                ->count();

            //grafico polar
            $graficas[$i]['series'][$j]['name'] = $tipoRadicado->nombreCgTipoRadicado;
            $graficas[$i]['series'][$j]['color'] = Yii::$app->params['ColorCharts'][$j];
            $Files->andwhere(['between', 'RD.creacionRadiRadicado', $firstDayOfMonth, $lastDayOfMonth])
                ->andWhere(['>', 'RD.fechaVencimientoRadiRadicados', date("Y-m-d H:i:s")])
                ->andWhere(['RD.idCgTipoRadicado' => $tipoRadicado->idCgTipoRadicado]);

            for ($x = 0; $x<count($graficas[$i]['categories']); $x++) {
                $relationFinal = clone $Files;
                if ($graficas[$i]['categories'][$x] == "Respuesta Parcial" || $graficas[$i]['categories'][$x] == "Listo para enviar"){
                    $estado = ($graficas[$i]['categories'][$x] == "Respuesta Parcial") ? 'RespuestaParcial': 'ListoEnvio';
                } else { $estado = $graficas[$i]['categories'][$x]; }
                
                $graficas[$i]['series'][$j]['data'][] = $relationFinal->andWhere(['RD.estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', $estado)])
                    ->count();
            }
            $j++;
        }

        // Calcular porcentajes
        $sumaTotal = array_sum($arrayDatos);
        $sumaTotal = ($sumaTotal > 0) ? $sumaTotal : 1;
        $nombresRadicados = $graficas[$i+2]['categories'];

        $porcentajes = array_map(function($num) use ($sumaTotal) {
            return ($num / $sumaTotal) * 100;
        }, $arrayDatos);

        $graficas[$i+1]['series'][0]['name'] = 'activos';
        $graficas[$i+2]['series'][0]['name'] = 'sin procesar';
        $graficas[$i+2]['series'][0]['color'] = Yii::$app->params['ColorCharts'][2];

        for ($y = 0; $y < $j; $y++) {
            $graficas[$i+1]['categories'][] =  $nombresRadicados[$y];
            $graficas[$i+1]['series'][0]['data'][] = round($porcentajes[$y]);
            $graficas[$i+1]['series'][0]['color'][] = Yii::$app->params['ColorCharts'][$y];
        }

        // Validar que el formulario exista
        $formType = HelperDynamicForms::setListadoBD('indexReporGraficosGeneral');
        $limitRecords = Yii::$app->params['limitRecords'];

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => 'Ok',
            'data' => $graficas,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }

    public function actionIndexDocumentaryVolume($request)
    {
        ini_set('memory_limit', '3073741824');
        ini_set('max_execution_time', 900);
        ini_set("pcre.backtrack_limit", "3000000");

        if (!empty($request)) {
            $decrypted = HelperEncryptAes::decryptGET($request, true);
            if ($decrypted['status'] == true) {
                $request = $decrypted['request'];
            } else {
                $request = '';
            }
        }

        $graficas   = [];
        $dataWhere  = [];
        $agrupacion = 'mes';

        if (is_array($request) && isset($request['filterOperation'])) {
            foreach ($request['filterOperation'] as $field) {
                foreach ($field as $key => $info) {
                    if ($key == 'inputFilterLimit') {
                        $limitRecords = $info;
                        continue;
                    }
                    if ($key == 'fechaInicial' || $key == 'fechaFinal') {
                        if (isset($info) && $info !== null && trim($info) !== '') {
                            $dataWhere[$key] = $info;
                        }
                    } else {
                        if (isset($info) && $info !== null) {
                            if (is_array($info) && !empty($info)) {
                                $dataWhere[$key] = $info;
                            } elseif (!is_array($info) && trim($info) != '') {
                                $dataWhere[$key] = trim($info);
                            }
                        }
                    }
                }
            }
        }

        if (isset($dataWhere['agrupacionGrafica'])) {
            $agrupacion = $dataWhere['agrupacionGrafica'];
            unset($dataWhere['agrupacionGrafica']);
        }

        switch ($agrupacion) {
            case 'dia':
                $dateExpr  = "DATE(RD.creacionRadiRadicado)";
                $dateLabel = "DATE_FORMAT(RD.creacionRadiRadicado, '%d/%m/%Y')";
                break;
            case 'anio':
                $dateExpr  = "YEAR(RD.creacionRadiRadicado)";
                $dateLabel = "YEAR(RD.creacionRadiRadicado)";
                break;
            default: // mes
                $dateExpr  = "DATE_FORMAT(RD.creacionRadiRadicado, '%Y-%m')";
                $dateLabel = "DATE_FORMAT(RD.creacionRadiRadicado, '%m/%Y')";
                break;
        }

        $tablaRadicados    = RadiRadicados::tableName()     . ' AS RD';
        $tablaSeries       = GdTrdSeries::tableName()       . ' AS S';
        $tablaSubseries    = GdTrdSubseries::tableName()    . ' AS SS';
        $tablaDependencias = GdTrdDependencias::tableName() . ' AS D';
        $tablaTiposDoc     = 'gdTrdTiposDocumentales TD';


        $relationFile = (new \yii\db\Query())->from($tablaRadicados);
        $relationFile->leftJoin($tablaSeries,       'S.idGdTrdSerie            = RD.idGdTrdSerie');
        $relationFile->leftJoin($tablaSubseries,    'SS.idGdTrdSubserie        = RD.idGdTrdSubserie');
        $relationFile->leftJoin($tablaDependencias, 'D.idGdTrdDependencia      = RD.idTrdDepeUserCreador');
        $relationFile->leftJoin($tablaTiposDoc,     'TD.idGdTrdTipoDocumental  = RD.idTrdTipoDocumental');




        foreach ($dataWhere as $field => $value) {
            switch ($field) {
                case 'idSerie':
                    $relationFile->andWhere(['IN', 'RD.idGdTrdSerie', $value]);
                    break;
                case 'idSubserie':
                    $relationFile->andWhere(['IN', 'RD.idGdTrdSubserie', $value]);
                    break;
                case 'idDependencia':
                    $relationFile->andWhere(['IN', 'RD.idTrdDepeUserCreador', $value]);
                    break;
                case 'idTipoDocumental':
                    $relationFile->andWhere(['IN', 'RD.idTrdTipoDocumental', $value]);
                    break;
            }
        }

        $limitRecords = isset($limitRecords) ? $limitRecords : Yii::$app->params['limitRecordsReports'];

        // GRÁFICO 0 — Crecimiento documental por fecha (bar)
        $graficas[0]['title'] = 'Crecimiento documental por fecha';
        $graficas[0]['tipo']  = 'bar';

        $File0 = clone $relationFile;
        $rows0 = $File0->select([
            "({$dateLabel})             AS dateRange",
            "({$dateExpr})              AS dateGroup",
            'D.nombreGdTrdDependencia   AS dependency',
            'COUNT(RD.idRadiRadicado)   AS totalRecords',
        ])
            ->groupBy([$dateExpr, 'RD.idTrdDepeUserCreador'])
            ->orderBy([$dateExpr => SORT_ASC])
            ->limit($limitRecords)
            ->all();

        $fechasUnicas       = [];
        $dependenciasUnicas = [];
        foreach ($rows0 as $row) {
            $dg  = (string)($row['dateGroup']  ?? '');
            $dr  = (string)($row['dateRange']  ?? '');
            $dep = (string)($row['dependency'] ?? 'Sin dependencia');
            $fechasUnicas[$dg]        = $dr;
            $dependenciasUnicas[$dep] = $dep;
        }
        ksort($fechasUnicas);

        $categorias0 = array_values($fechasUnicas);
        $fechasKeys  = array_keys($fechasUnicas);
        $deps        = array_values($dependenciasUnicas);

        $mapaG0 = [];
        foreach ($rows0 as $row) {
            $dep = (string)($row['dependency'] ?? 'Sin dependencia');
            $dg  = (string)($row['dateGroup']  ?? '');
            $mapaG0[$dep][$dg] = (int)($row['totalRecords'] ?? 0);
        }

        $graficas[0]['categories'] = $categorias0;
        foreach ($deps as $idx => $dep) {
            $data = [];
            foreach ($fechasKeys as $fk) {
                $data[] = $mapaG0[$dep][$fk] ?? 0;
            }
            $graficas[0]['series'][$idx]['name']  = $dep ?: 'Sin dependencia';
            $graficas[0]['series'][$idx]['color'] = Yii::$app->params['ColorCharts'][$idx % count(Yii::$app->params['ColorCharts'])];
            $graficas[0]['series'][$idx]['data']  = $data;
        }

        // GRÁFICO 1 — Volumen por serie / subserie (bar)

        $graficas[1]['title'] = 'Volumen por serie y subserie documental';
        $graficas[1]['tipo']  = 'bar';

        $File1 = clone $relationFile;
        $rows1 = $File1->select([
            "CONCAT(IFNULL(S.nombreGdTrdSerie, 'Sin serie'),
                IF(SS.nombreGdTrdSubserie IS NOT NULL,
                   CONCAT(' / ', SS.nombreGdTrdSubserie), '')) AS serieLabel",
            'COUNT(RD.idRadiRadicado) AS totalRecords',
        ])
            ->groupBy(['RD.idGdTrdSerie', 'RD.idGdTrdSubserie'])
            ->orderBy(['totalRecords' => SORT_DESC])
            ->limit($limitRecords)
            ->all();

        $graficas[1]['categories']         = [];
        $graficas[1]['series'][0]['name']  = 'Total radicados';
        $graficas[1]['series'][0]['data']  = [];
        $graficas[1]['series'][0]['color'] = [];

        foreach ($rows1 as $idx => $row) {
            $graficas[1]['categories'][]         = (string)($row['serieLabel']   ?? '');
            $graficas[1]['series'][0]['data'][]  = (int)($row['totalRecords']    ?? 0);
            $graficas[1]['series'][0]['color'][] = Yii::$app->params['ColorCharts'][$idx % count(Yii::$app->params['ColorCharts'])];
        }

        // GRÁFICO 2 — Distribución por tipo documental (pie)

        $graficas[2]['title'] = 'Distribución por tipo documental';
        $graficas[2]['tipo']  = 'pie';

        $File2 = clone $relationFile;
        $rows2 = $File2->select([
            "IFNULL(TD.nombreTipoDocumental, 'Sin tipo') AS tipoLabel",
            'COUNT(RD.idRadiRadicado) AS totalRecords',
        ])
            ->groupBy(['RD.idTrdTipoDocumental'])
            ->orderBy(['totalRecords' => SORT_DESC])
            ->limit($limitRecords)
            ->all();

        $graficas[2]['categories']         = [];
        $graficas[2]['series'][0]['name']  = 'Tipos documentales';
        $graficas[2]['series'][0]['data']  = [];
        $graficas[2]['series'][0]['color'] = [];

        foreach ($rows2 as $idx => $row) {
            $graficas[2]['categories'][]         = (string)($row['tipoLabel']   ?? '');
            $graficas[2]['series'][0]['data'][]  = (int)($row['totalRecords']   ?? 0);
            $graficas[2]['series'][0]['color'][] = Yii::$app->params['ColorCharts'][$idx % count(Yii::$app->params['ColorCharts'])];
        }


        // GRÁFICO 3 — Volumen total por dependencia (bar)

        $graficas[3]['title'] = 'Volumen documental por dependencia';
        $graficas[3]['tipo']  = 'bar';

        $File3 = clone $relationFile;
        $rows3 = $File3->select([
            "IFNULL(D.nombreGdTrdDependencia, 'Sin dependencia') AS depLabel",
            'COUNT(RD.idRadiRadicado) AS totalRecords',
        ])
            ->groupBy(['RD.idTrdDepeUserCreador'])
            ->orderBy(['totalRecords' => SORT_DESC])
            ->limit($limitRecords)
            ->all();

        $graficas[3]['categories']         = [];
        $graficas[3]['series'][0]['name']  = 'Total radicados';
        $graficas[3]['series'][0]['color'] = Yii::$app->params['ColorCharts'][0];
        $graficas[3]['series'][0]['data']  = [];

        foreach ($rows3 as $row) {
            $graficas[3]['categories'][]        = (string)($row['depLabel']    ?? '');
            $graficas[3]['series'][0]['data'][] = (int)($row['totalRecords']   ?? 0);
        }

        $formType = HelperDynamicForms::setListadoBD('indexReporteVolumenDocumental');

        Yii::$app->response->statusCode = 200;
        return HelperEncryptAes::encrypt([
            'message'     => 'Ok',
            'data'        => $graficas,
            'filtersData' => HelperDynamicForms::setInputLimit($formType, $limitRecords),
            'status'      => 200,
        ], true);
    }
}
