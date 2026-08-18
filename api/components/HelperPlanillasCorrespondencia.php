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


namespace api\components;
use api\models\CgConsecutivosPlanillas;
use api\models\CgEstados;
use api\models\CgTransaccionesRadicados;
use api\models\Clientes;
use api\models\PlanillaDocumentos;
use api\models\PlanillaLog;
use api\models\PlanillaRadiEnvios;
use api\models\PlanillasCorrespondencia;
use api\models\RadiEnvios;
use api\models\RadiRadicados;
use api\models\RadiRemitentes;
use api\models\UserDetalles;
use api\models\CgEnvioTarifa;
use api\models\RadiEnviosDevolucion;
use api\models\GdTrdDependencias;
use api\modules\version1\controllers\configuracionApp\CgEnvioTarifasController;
use Yii;

class HelperPlanillasCorrespondencia
{

    /**
     * Genera el siguiente consecutivo para una planilla
     * @param string $sistema siglas del sistema de origen
     */
    public static function generarConsecutivo(string $sistema)
    {
        $anioActual = date('Y');

        $modelCgConsecutivosPlanilla = CgConsecutivosPlanillas::findBySql(
            "SELECT * FROM " . CgConsecutivosPlanillas::tableName() . " WHERE sistema = :sistema AND anioCgConsecutivoPlanilla = :anio FOR UPDATE",
            [':sistema' => $sistema, ':anio' => $anioActual]
        )->one();

        if ($modelCgConsecutivosPlanilla == null) {
            $modelCgConsecutivosPlanilla = new CgConsecutivosPlanillas();
            $modelCgConsecutivosPlanilla->sistema = $sistema;
            $modelCgConsecutivosPlanilla->anioCgConsecutivoPlanilla = $anioActual;
            $modelCgConsecutivosPlanilla->cgConsecutivoPlanilla = 1;
        } else {
            $modelCgConsecutivosPlanilla->cgConsecutivoPlanilla++;
        }

        if (!$modelCgConsecutivosPlanilla->save()) {
            return ['status' => false, 'errors' => $modelCgConsecutivosPlanilla->errors];
        }

        return [
            'status' => true,
            'consecutivo' => sprintf('%s-%d-%05d', $sistema, $anioActual, $modelCgConsecutivosPlanilla->cgConsecutivoPlanilla)
        ];
    }

    public static function getDataPDFDevueltos($idPlanilla)
    {
        $planillaModel = PlanillasCorrespondencia::find()->with('depeUserCreador', 'userResponsable.userDetalles')->
            where(["idPlanillasCorrespondencia" => $idPlanilla])->one();

        $planillaRadiEnvios = PlanillaRadiEnvios::findOne(['idPlanillaExterna' => $idPlanilla]);
        if($planillaRadiEnvios){
            $depenenciaCreadora = $planillaRadiEnvios->planillaInterna->depeUserCreador->nombreGdTrdDependencia;
        }
        $planillaDocumentos = PlanillaDocumentos::findOne(['idPlanillaExterna' => $idPlanilla]);
        if($planillaDocumentos){
            $depenenciaCreadora = $planillaDocumentos->planillaInterna->depeUserCreador->nombreGdTrdDependencia;
        }

        $userResponsable = $planillaModel->userResponsable->userDetalles;
        $nameUserResponsable = $userResponsable->getFullName();
        $userFirma = $userResponsable->firma;

        $queryDevolucionesOne = RadiEnviosDevolucion::findOne(['idPlanillaExterna' => $idPlanilla]);

        $datapdf['NO_PLANILLA'] = 'DEV-' . $queryDevolucionesOne->numeroRadiEnviosDevolucion;
        $datapdf['DEPENDENCIA'] =  $depenenciaCreadora;
        $datapdf['REGIONAL'] = $planillaModel->depeUserCreador->cgRegional->nombreCgRegional;
        $datapdf['REGIONAL_MUNICIPIO'] = $planillaModel->depeUserCreador->cgRegional->nivelGeografico3->nomNivelGeografico3;
        $datapdf['FECHA_CREACION'] = $planillaModel->creacionPlanillasCorrespondencia;
        $datapdf['USUARIO_RESPONSABLE'] = $nameUserResponsable;
        $datapdf['USUARIO_RESPONSABLE_ID'] = $userResponsable->documento;
        $datapdf['USUARIO_RESPONSABLE_FIRMA'] = $userResponsable->firma;

        if (isset($userFirma) && file_exists($userFirma)) {
            $datapdf['FIRMA_PATH'] = $userFirma;
        }

        $idx = 0; // Número de item

        $servicio = null;
        $pesoTotal = null;
        $valorTotal = null;


        # Documentos adicionales
        $queryPlanillaDocumentos = PlanillaDocumentos::find()->with('idNivelGeografico30', 'idNivelGeografico20', 'cgEnvioServicio')
            ->where(['or', ['idPlanillaInterna' => $idPlanilla], ['idPlanillaExterna' => $idPlanilla]]);
        $planillaDocumentos = $queryPlanillaDocumentos->all();

        # Radicados
        $queryPlanillaRadiEnvios = PlanillaRadiEnvios::find()->with('radiEnvio.idRadiRadicado0', 'radiEnvio.idCgEnvioServicio0')
            ->where(['or', ['idPlanillaInterna' => $idPlanilla], ['idPlanillaExterna' => $idPlanilla]]);
        $planillaRadiEnvios = $queryPlanillaRadiEnvios->all();

        foreach ($planillaRadiEnvios as $planillaRadiEnvio) {


            //return $planillaRadiEnvio;

            $radiEnvio = $planillaRadiEnvio->radiEnvio;
            $radicado = $radiEnvio->idRadiRadicado0;

            $infoDestinatarios = static::getRadicadoDestinatarios($radicado->idRadiRadicado);

            #Devolución
            $queryDevoluciones = RadiEnviosDevolucion::findOne(['idRadiEnvio' => $planillaRadiEnvio->idRadiEnvio]);

            if ($queryDevoluciones) {

                $motivodevolucion = $queryDevoluciones->observacionDevolucion;

                $datapdf['items'][] = [
                    'NO' => ++$idx,
                    'RADICADO' => $radicado->numeroRadiRadicado,
                    'DESTINA_RESPO' => $infoDestinatarios['destinatario'],
                    'DIRECCION' => $radiEnvio->direccionCliente,
                    'MUNICIPIO' => $radiEnvio->idNivelGeografico30?->nomNivelGeografico3,
                    'DEPARTAMENTO' => $radiEnvio->idNivelGeografico20?->nomNivelGeografico2,
                    'DESCRIPCION' => $radicado->asuntoRadiRadicado,
                    'PESO' => $radiEnvio->pesoEnvio,
                    'VALOR_PORTE' => $radiEnvio->tarifaEnvio,
                    'VALOR_TOTAL' => $radiEnvio->tarifaEnvio,
                    'DESTINO' => $radiEnvio->destino,
                    'OBSERVACIONES' => $motivodevolucion
                ];

                if (isset($radiEnvio->idCgEnvioServicio)) {
                    if ($servicio === null) {
                        $servicio = $radiEnvio->idCgEnvioServicio0?->nombreCgEnvioServicio;
                    } elseif (!empty($servicio) && $servicio !== $radiEnvio->idCgEnvioServicio0->nombreCgEnvioServicio) {
                        $servicio = '';
                    }
                }

                if ($radiEnvio->pesoEnvio !== null) {
                    if ($pesoTotal === null) {
                        $pesoTotal = $radiEnvio->pesoEnvio;
                    } else {
                        $pesoTotal += $radiEnvio->pesoEnvio;
                    }
                }

                if ($radiEnvio->tarifaEnvio !== null) {
                    if ($valorTotal === null) {
                        $valorTotal = $radiEnvio->tarifaEnvio;
                    } else {
                        $valorTotal += $radiEnvio->tarifaEnvio;
                    }
                }

            }
        }

        # Iteración de Expediente Documentos
        foreach ($planillaDocumentos as $planillaDocumento) {

            $valor = CgEnvioTarifasController::getTarifaEnvio(
                null,
                null,
                $planillaDocumento->idCgEnvioServicio,
                $planillaDocumento->destino,
                $planillaDocumento->pesoEnvio
            )?->tarifaEnvio;

            #Devolución
            $queryDevolucionesDocumentos = RadiEnviosDevolucion::findOne(['idPlanillaDocumento' => $planillaDocumento->idPlanillaDocumento]);
            if ($queryDevolucionesDocumentos) {
                $motivodevolucion = $queryDevolucionesDocumentos->observacionDevolucion;

                $datapdf['items'][] = [
                    'NO' => ++$idx,
                    'RADICADO' => null,
                    'DESTINA_RESPO' => $planillaDocumento->nombreCliente,
                    'DIRECCION' => $planillaDocumento->direccionCliente,
                    'MUNICIPIO' => $planillaDocumento->idNivelGeografico30->nomNivelGeografico3,
                    'DEPARTAMENTO' => $planillaDocumento->idNivelGeografico20->nomNivelGeografico2,
                    'DESCRIPCION' => $planillaDocumento->descripcion,
                    'PESO' => $planillaDocumento->pesoEnvio,
                    'VALOR_PORTE' => $valor,
                    'VALOR_TOTAL' => $valor,
                    'DESTINO' => $planillaDocumento->destino,
                    'OBSERVACIONES' => $motivodevolucion
                ];

                if ($servicio === null) {
                    $servicio = $planillaDocumento->cgEnvioServicio->nombreCgEnvioServicio ?? '';
                } elseif (!empty($servicio) && $servicio !== $planillaDocumento->cgEnvioServicio->nombreCgEnvioServicio) {
                    $servicio = '';
                }

                if ($planillaDocumento->pesoEnvio !== null) {
                    if ($pesoTotal === null) {
                        $pesoTotal = $planillaDocumento->pesoEnvio;
                    } else {
                        $pesoTotal += $planillaDocumento->pesoEnvio;
                    }
                }

                if ($valor !== null) {
                    if ($valorTotal === null) {
                        $valorTotal = $valor;
                    } else {
                        $valorTotal += $valor;
                    }
                }

            }
        }

        $datapdf['SERVICIO'] = $servicio;
        $datapdf['PESO_TOTAL'] = $pesoTotal;
        $datapdf['VALOR_TOTAL'] = $valorTotal;

        return [
            'status' => true,
            'datapdf' => $datapdf,
            'numeroPlanilla' => $planillaModel->numeroPlanillasCorrespondencia
        ];
    }

    public static function getDataPDF($idPlanilla)
    {
        $planillaModel = PlanillasCorrespondencia::find()->with('depeUserCreador', 'userResponsable.userDetalles')->
            where(["idPlanillasCorrespondencia" => $idPlanilla])->one();

        $userResponsable = $planillaModel->userResponsable->userDetalles;
        $nameUserResponsable = $userResponsable->getFullName();
        $userFirma = $userResponsable->firma;

        $datapdf['NO_PLANILLA'] = $planillaModel->numeroPlanillasCorrespondencia;
        $datapdf['DEPENDENCIA'] = $planillaModel->depeUserCreador->nombreGdTrdDependencia;
        $datapdf['REGIONAL'] = $planillaModel->depeUserCreador->cgRegional->nombreCgRegional;
        $datapdf['REGIONAL_MUNICIPIO'] = $planillaModel->depeUserCreador->cgRegional->nivelGeografico3->nomNivelGeografico3;
        $datapdf['FECHA_CREACION'] = $planillaModel->creacionPlanillasCorrespondencia;
        $datapdf['USUARIO_RESPONSABLE'] = $nameUserResponsable;
        $datapdf['USUARIO_RESPONSABLE_ID'] = $userResponsable->documento;
        $datapdf['USUARIO_RESPONSABLE_FIRMA'] = $userResponsable->firma;

        if (isset($userFirma) && file_exists($userFirma)) {
            $datapdf['FIRMA_PATH'] = $userFirma;
        }

        $idx = 0; // Número de item

        $servicio = null;
        $pesoTotal = null;
        $valorTotal = null;

        # Documentos adicionales
        $queryPlanillaDocumentos = PlanillaDocumentos::find()->with('idNivelGeografico30', 'idNivelGeografico20', 'cgEnvioServicio')
            ->where(['or', ['idPlanillaInterna' => $idPlanilla], ['idPlanillaExterna' => $idPlanilla]]);
        $planillaDocumentos = $queryPlanillaDocumentos->all();

        # Radicados
        $queryPlanillaRadiEnvios = PlanillaRadiEnvios::find()->with('radiEnvio.idRadiRadicado0', 'radiEnvio.idCgEnvioServicio0')
            ->where(['or', ['idPlanillaInterna' => $idPlanilla], ['idPlanillaExterna' => $idPlanilla]]);
        $planillaRadiEnvios = $queryPlanillaRadiEnvios->all();

        foreach ($planillaRadiEnvios as $planillaRadiEnvio) {
            $radiEnvio = $planillaRadiEnvio->radiEnvio;
            $radicado = $radiEnvio->idRadiRadicado0;

            $infoDestinatarios = static::getRadicadoDestinatarios($radicado->idRadiRadicado);

            $datapdf['items'][] = [
                'NO' => ++$idx,
                'RADICADO' => $radicado->numeroRadiRadicado,
                'DESTINA_RESPO' => $infoDestinatarios['destinatario'],
                'DIRECCION' => $radiEnvio->direccionCliente,
                'MUNICIPIO' => $radiEnvio->idNivelGeografico30?->nomNivelGeografico3,
                'DEPARTAMENTO' => $radiEnvio->idNivelGeografico20?->nomNivelGeografico2,
                'DESCRIPCION' => $radicado->asuntoRadiRadicado,
                'PESO' => $radiEnvio->pesoEnvio,
                'VALOR_PORTE' => $radiEnvio->tarifaEnvio,
                'VALOR_TOTAL' => $radiEnvio->tarifaEnvio,
                'DESTINO' => $radiEnvio->destino
            ];

            if (isset($radiEnvio->idCgEnvioServicio) && $radiEnvio->idCgEnvioServicio !== null && $radiEnvio->idCgEnvioServicio !== 0) {
                $servicio = $radiEnvio->idCgEnvioServicio0?->nombreCgEnvioServicio;                
            } else {
                $servicio = '';
            }

            if ($radiEnvio->pesoEnvio !== null) {
                if ($pesoTotal === null) {
                    $pesoTotal = $radiEnvio->pesoEnvio;
                } else {
                    $pesoTotal += $radiEnvio->pesoEnvio;
                }
            }

            if ($radiEnvio->tarifaEnvio !== null) {
                if ($valorTotal === null) {
                    $valorTotal = $radiEnvio->tarifaEnvio;
                } else {
                    $valorTotal += $radiEnvio->tarifaEnvio;
                }
            }
        }

        # Iteración de Expediente Documentos
        foreach ($planillaDocumentos as $planillaDocumento) {

            $valor = CgEnvioTarifasController::getTarifaEnvio(
                null,
                null,
                $planillaDocumento->idCgEnvioServicio,
                $planillaDocumento->destino,
                $planillaDocumento->pesoEnvio
            )?->tarifaEnvio;

            $datapdf['items'][] = [
                'NO' => ++$idx,
                'RADICADO' => null,
                'DESTINA_RESPO' => $planillaDocumento->nombreCliente,
                'DIRECCION' => $planillaDocumento->direccionCliente,
                'MUNICIPIO' => $planillaDocumento->idNivelGeografico30->nomNivelGeografico3,
                'DEPARTAMENTO' => $planillaDocumento->idNivelGeografico20->nomNivelGeografico2,
                'DESCRIPCION' => $planillaDocumento->descripcion,
                'PESO' => $planillaDocumento->pesoEnvio,
                'VALOR_PORTE' => $valor,
                'VALOR_TOTAL' => $valor,
                'DESTINO' => $planillaDocumento->destino
            ];

            if (isset($planillaDocumento->idCgEnvioServicio) && $planillaDocumento->idCgEnvioServicio !== null && $planillaDocumento->idCgEnvioServicio !== 0) {
                $servicio = $planillaDocumento->cgEnvioServicio?->nombreCgEnvioServicio;                
            } else {
                $servicio = '';
            }

            if ($planillaDocumento->pesoEnvio !== null) {
                if ($pesoTotal === null) {
                    $pesoTotal = $planillaDocumento->pesoEnvio;
                } else {
                    $pesoTotal += $planillaDocumento->pesoEnvio;
                }
            }

            if ($valor !== null) {
                if ($valorTotal === null) {
                    $valorTotal = $valor;
                } else {
                    $valorTotal += $valor;
                }
            }
        }

        $datapdf['SERVICIO'] = $servicio;
        $datapdf['PESO_TOTAL'] = $pesoTotal;
        $datapdf['VALOR_TOTAL'] = $valorTotal;

        return [
            'status' => true,
            'datapdf' => $datapdf,
            'numeroPlanilla' => $planillaModel->numeroPlanillasCorrespondencia
        ];
    }

    /**
     * Summary of indexDocumentos
     * @param mixed $filterOperation
     * @param mixed $planillaId
     */
    public static function indexDocumentos($filterOperation = [], $planillaId = null)
    {
        //Lista de documentos
        $dataList = [];
        $limitRecords = Yii::$app->params['limitRecords'];

        //Se reitera el $request y obtener la informacion retornada
        $dataWhere = [];
        $dataSender = '';
        foreach ($filterOperation as $field) {
            foreach ($field as $key => $info) {
                switch ($key) {
                    case 'inputFilterLimit':
                        $limitRecords = $info;
                        break;
                    case 'fechaInicial':
                    case 'fechaFinal':
                    default:
                        if (isset($info) && !empty($info) && (!is_string($info) || trim($info) != '')) {
                            $dataWhere[$key] = $info;
                        }
                    /*elseif ($key == 'cliente') {
                        if (isset($info) && !empty($info)) {
                            $dataWhere[$key] = $info;
                            $dataSender = $info;
                        }
                    }*/
                }
            }
        }

        # Documentos adicionales
        $queryPlanillaDocumentos = PlanillaDocumentos::find()
            ->joinWith(['planillaInterna planillaInterna', 'planillaExterna planillaExterna'])
            ->with('idNivelGeografico10', 'idNivelGeografico20', 'idNivelGeografico30');

        # Radicados
        $queryPlanillaRadicados = PlanillaRadiEnvios::find()
            ->joinWith(['radiEnvio.idRadiRadicado0', 'planillaInterna planillaInterna', 'planillaExterna planillaExterna']);

        if ($planillaId != null) {
            $queryPlanillaDocumentos->where(['or', ['idPlanillaInterna' => $planillaId], ['idPlanillaExterna' => $planillaId]]);
            $queryPlanillaRadicados->where(['or', ['idPlanillaInterna' => $planillaId], ['idPlanillaExterna' => $planillaId]]);
        }

        // Mostrar según usuario
        if ($planillaId == null) {
            $queryPlanillaDocumentos->andWhere([
                'or',
                ['planillaInterna.userIdResponsable' => Yii::$app->user->identity->id],
                ['planillaExterna.userIdResponsable' => Yii::$app->user->identity->id],
                [
                    'planillaInterna.idDepeUserResponsable' => Yii::$app->user->identity->idGdTrdDependencia,
                    'estadoPlanillaDocumentos' => [
                        CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir')
                    ]
                ],
                [
                    'planillaInterna.userIdCreador' => Yii::$app->user->identity->id,
                    'estadoPlanillaDocumentos' => [
                        CgEstados::getCodigoEstado('statusTodoText', 'Espera'),
                        CgEstados::getCodigoEstado('statusTodoText', 'Devuelto')
                    ]
                ]
            ]);

            $queryPlanillaRadicados->andWhere([
                'or',
                ['planillaInterna.userIdResponsable' => Yii::$app->user->identity->id],
                ['planillaExterna.userIdResponsable' => Yii::$app->user->identity->id],
                [
                    'planillaInterna.idDepeUserResponsable' => Yii::$app->user->identity->idGdTrdDependencia,
                    'radiEnvios.estadoRadiEnvio' => [
                        CgEstados::getCodigoEstado('statusTodoText', 'PendienteRecibir')
                    ]
                ],
                [
                    'planillaInterna.userIdCreador' => Yii::$app->user->identity->id,
                    'radiEnvios.estadoRadiEnvio' => [
                        CgEstados::getCodigoEstado('statusTodoText', 'Espera'),
                        CgEstados::getCodigoEstado('statusTodoText', 'Devuelto')
                    ]
                ]
            ]);
        }

        # Se reitera $dataWhere para solo obtener los campos con datos
        foreach ($dataWhere as $field => $value) {
            switch ($field) {

                case 'fechaInicial':
                    $queryPlanillaRadicados->andWhere(['>=', 'creacionPlanillaRadiEnvios', trim($value) . Yii::$app->params['timeStart']]);
                    $queryPlanillaDocumentos->andWhere(['>=', 'creacionPlanillaDocumento', trim($value) . Yii::$app->params['timeStart']]);
                    break;

                case 'fechaFinal':
                    $queryPlanillaRadicados->andWhere(['<=', 'creacionPlanillaRadiEnvios', trim($value) . Yii::$app->params['timeEnd']]);
                    $queryPlanillaDocumentos->andWhere(['<=', 'creacionPlanillaDocumento', trim($value) . Yii::$app->params['timeEnd']]);
                    break;

                case 'descripcion':
                    $queryPlanillaRadicados->andWhere([Yii::$app->params['like'], "radiRadicados.numeroRadiRadicado", $value]);
                    $queryPlanillaDocumentos->andWhere([Yii::$app->params['like'], 'descripcion', $value]);
                    break;

                case 'numeroPlanilla':
                    $queryPlanillaRadicados->andWhere([
                        'or',
                        [Yii::$app->params['like'], "planillaInterna.numeroPlanillasCorrespondencia", $value],
                        [Yii::$app->params['like'], "planillaExterna.numeroPlanillasCorrespondencia", $value],
                    ]);
                    $queryPlanillaDocumentos->andWhere([
                        'or',
                        [Yii::$app->params['like'], "planillaInterna.numeroPlanillasCorrespondencia", $value],
                        [Yii::$app->params['like'], "planillaExterna.numeroPlanillasCorrespondencia", $value],
                    ]);
                    break;

                case 'cliente':
                    $queryPlanillaDocumentos->andWhere([Yii::$app->params['like'], "planillaDocumentos.nombreCliente", $value]);

                    /*$queryPlanillaRadicados = HelperQueryDb::getQuery('innerJoin', $queryPlanillaRadicados, 'radiRemitentes', ['radiEnvio' => 'idRadiRadicado', 'radiRemitentes' => 'idRadiRadicado']);
                    $queryPlanillaRadicados->andWhere(['IN', 'radiRemitentes.idRadiPersona', $idUser]);*/
                    break;

                case 'tipoServicio':

                    $queryPlanillaDocumentos->andWhere(['IN', 'planillaDocumentos.idCgEnvioServicio', $value]);
                    $queryPlanillaDocumentos->andWhere('planillaDocumentos.idCgEnvioServicio is not null');

                    $queryPlanillaRadicados->andWhere(['IN', 'radiEnvios.idCgEnvioServicio', $value]);
                    $queryPlanillaRadicados->andWhere('radiEnvios.idCgEnvioServicio is not null');

                    break;

                case 'idDepeUserCreador':
                    # Radicados
                    $queryPlanillaRadicados->andWhere([
                        'or',
                        [Yii::$app->params['like'], "planillaInterna.idDepeUserCreador", $value],
                        [Yii::$app->params['like'], "planillaExterna.idDepeUserCreador", $value],
                    ]);
                    $queryPlanillaDocumentos->andWhere([
                        'or',
                        [Yii::$app->params['like'], "planillaInterna.idDepeUserCreador", $value],
                        [Yii::$app->params['like'], "planillaExterna.idDepeUserCreador", $value],
                    ]);

                    break;

                case 'estado':
                    $queryPlanillaRadicados->andWhere(['estadoRadiEnvio' => $value]);
                    $queryPlanillaDocumentos->andWhere(['estadoPlanillaDocumentos' => $value]);
                    break;
                default:
                // Se ignoran otros campos que no se puedan aplicar en filtros
            }
        }

        $queryPlanillaRadicados->orderBy(['radiRadicados.idRadiRadicado' => SORT_DESC]);

        $queryPlanillaRadicados->limit($limitRecords);
        //error_log("Query Planilla Radicados: " . $queryPlanillaRadicados->createCommand()->getRawSql());
        $planillaRadiEnvios = $queryPlanillaRadicados->all();

        $queryPlanillaDocumentos->limit($limitRecords);
        //error_log("Query Planilla Documentos: " . $queryPlanillaDocumentos->createCommand()->getRawSql());
        $planillaDocumentos = $queryPlanillaDocumentos->all();

        # Iteración de radicados
        foreach ($planillaRadiEnvios as $planillaRadiEnvio) {

            $infoDestinatarios = static::getRadicadoDestinatarios($planillaRadiEnvio->radiEnvio->idRadiRadicado);

            $responsableDetalles = $planillaRadiEnvio->planillaInterna->userResponsable?->userDetalles;
            $nombreResponsable = $responsableDetalles?->getFullName();

            $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $planillaRadiEnvio->planillaInterna->idDepeUserCreador]);
            $nombreDependenciaSolicitante = $dependencia->nombreGdTrdDependencia;

            $dataList[] = [
                'dataInterna' => str_replace(['/', '+'], ['_', '-'], base64_encode($planillaRadiEnvio->idPlanillaInterna)),
                'dataExterna' => str_replace(['/', '+'], ['_', '-'], base64_encode($planillaRadiEnvio->idPlanillaExterna)),
                'id' => $planillaRadiEnvio->idPlanillaRadiEnvio,
                'idPlanillaInterna' => $planillaRadiEnvio->idPlanillaInterna,
                'idPlanillaExterna' => $planillaRadiEnvio->idPlanillaExterna,
                'numeroPlanillasCorrespondencia' => $planillaRadiEnvio->getNumeroPlanillasCorrespondencia(),
                'usuarioResponsable' => $nombreResponsable,
                'dependenciaSolicitante' => $nombreDependenciaSolicitante,
                'descripcion' => HelperConsecutivo::numeroRadicadoXTipoRadicadoConsultando($planillaRadiEnvio->radiEnvio->idRadiRadicado0->numeroRadiRadicado),
                'destinatario' => $infoDestinatarios['destinatario'],
                'direccion' => $planillaRadiEnvio->radiEnvio->direccionCliente,
                'municipio' => $planillaRadiEnvio->radiEnvio->idNivelGeografico30?->nomNivelGeografico3,
                'departamento' => $planillaRadiEnvio->radiEnvio->idNivelGeografico20?->nomNivelGeografico2,
                'pais' => $planillaRadiEnvio->radiEnvio->idNivelGeografico10?->nomNivelGeografico1,
                'creacionPlanillasCorrespondencia' => $planillaRadiEnvio->creacionPlanillaRadiEnvios,
                'status' => $planillaRadiEnvio->radiEnvio->estadoRadiEnvio,
                'statusText' => Yii::t('app', 'statusTodoNumber')[$planillaRadiEnvio->radiEnvio->estadoRadiEnvio],
                'rowSelect' => false,
                'idInitialList' => 0,
                'model' => 'PlanillaRadiEnvios'
            ];
        }

        # Iteración de Expediente Documentos
        foreach ($planillaDocumentos as $planillaDocumento) {
            $responsableDetalles = $planillaDocumento->planillaInterna->userResponsable?->userDetalles;
            $nombreResponsable = $responsableDetalles?->getFullName();

            $dependencia = GdTrdDependencias::findOne(['idGdTrdDependencia' => $planillaDocumento->planillaInterna->idDepeUserCreador]);
            $nombreDependenciaSolicitante = $dependencia?->nombreGdTrdDependencia;

            $dataList[] = [
                'dataInterna' => str_replace(['/', '+'], ['_', '-'], base64_encode($planillaDocumento->idPlanillaInterna)),
                'dataExterna' => str_replace(['/', '+'], ['_', '-'], base64_encode($planillaDocumento->idPlanillaExterna)),
                'id' => $planillaDocumento->idPlanillaDocumento,
                'idPlanillaInterna' => $planillaDocumento->idPlanillaInterna,
                'idPlanillaExterna' => $planillaDocumento->idPlanillaExterna,
                'numeroPlanillasCorrespondencia' => $planillaDocumento->getNumeroPlanillasCorrespondencia(),
                'usuarioResponsable' => $nombreResponsable,
                'dependenciaSolicitante' => $nombreDependenciaSolicitante,
                'descripcion' => $planillaDocumento->descripcion,
                'tipoEnvio' => $planillaDocumento->tipoEnvio,
                'destinatario' => $planillaDocumento->nombreCliente,
                'direccion' => $planillaDocumento->direccionCliente,
                'municipio' => $planillaDocumento->idNivelGeografico30->nomNivelGeografico3,
                'departamento' => $planillaDocumento->idNivelGeografico20->nomNivelGeografico2,
                'pais' => $planillaDocumento->idNivelGeografico10->nomNivelGeografico1,
                'creacionPlanillasCorrespondencia' => $planillaDocumento->creacionPlanillaDocumento,
                'status' => $planillaDocumento->estadoPlanillaDocumentos,
                'statusText' => Yii::t('app', 'statusTodoNumber')[$planillaDocumento->estadoPlanillaDocumentos],
                'rowSelect' => false,
                'idInitialList' => 0,
                'model' => 'PlanillaDocumentos'
            ];
        }

        // # Ordenamiento del index por fecha de creación del documento
        // usort($dataList, function ($a, $b) {
        //     return strcmp($a['creacionPlanillasCorrespondencia'], $b['creacionRadiDocumento']);
        // });

        return $dataList;
    }

    public static function indexOneDocumentos($documentoId)
    {
        $planillaDocumento = PlanillaDocumentos::find()->where(['idPlanillaDocumento' => $documentoId])->one();

        return [
            'descripcion' => $planillaDocumento->descripcion,
            'tipoEnvio' => $planillaDocumento->tipoEnvio,
            'numeroContrato' => $planillaDocumento->numeroContrato,
            'nombreCliente' => $planillaDocumento->nombreCliente,
            'direccionCliente' => $planillaDocumento->direccionCliente,
            'idNivelGeografico1' => $planillaDocumento->idNivelGeografico1,
            'idNivelGeografico2' => $planillaDocumento->idNivelGeografico2,
            'idNivelGeografico3' => $planillaDocumento->idNivelGeografico3
        ];
    }

    public static function indexOneRadicado($documentoId = null, $radicadoId = null)
    {
        if ($radicadoId != null) {
            $remitente = static::getRadicadoInfo($radicadoId);
            $numeroRadicado = $remitente['numeroRadicado'];
            $nombreCliente = $remitente['nombreCliente'];
            $direccionCliente = $remitente['direccionCliente'];
            $idNivelGeografico1 = $remitente['idNivelGeografico1'];
            $idNivelGeografico2 = $remitente['idNivelGeografico2'];
            $idNivelGeografico3 = $remitente['idNivelGeografico3'];
        }

        if ($documentoId !== null) {
            $planillaDocumento = PlanillaRadiEnvios::find()->with('radiEnvio')->where(['idPlanillaRadiEnvio' => $documentoId])->one();

            if ($radicadoId === null) {
                $remitente = static::getRadicadoInfo($planillaDocumento->radiEnvio->idRadiRadicado);
                $numeroRadicado = $remitente['numeroRadicado'];
                $nombreCliente = $remitente['nombreCliente'];
            }

            return [
                'numeroRadicado' => $numeroRadicado,
                'nombreCliente' => $nombreCliente,
                'direccionCliente' => $planillaDocumento->radiEnvio->direccionCliente,
                'idNivelGeografico1' => $planillaDocumento->radiEnvio->idNivelGeografico1,
                'idNivelGeografico2' => $planillaDocumento->radiEnvio->idNivelGeografico2,
                'idNivelGeografico3' => $planillaDocumento->radiEnvio->idNivelGeografico3
            ];
        } else {
            return [
                'numeroRadicado' => $numeroRadicado ?? null,
                'nombreCliente' => $nombreCliente ?? null,
                'direccionCliente' => $direccionCliente ?? null,
                'idNivelGeografico1' => $idNivelGeografico1 ?? null,
                'idNivelGeografico2' => $idNivelGeografico2 ?? null,
                'idNivelGeografico3' => $idNivelGeografico3 ?? null
            ];
        }
    }

    /**
     * Obtiene la información del remitente de un radicado
     * 
     * @param int $radicadoId id del radicado
     * @return array{
     *     numeroRadicado: string,
     *     nombreCliente: string,
     *     direccionCliente: string|null,
     *     idNivelGeografico1: int|null,
     *     idNivelGeografico2: int|null,
     *     idNivelGeografico3: int|null
     * }
     */
    private static function getRadicadoInfo($radicadoId)
    {
        $modelRemitente = RadiRemitentes::find()->with('idRadiRadicado0')->where(['idRadiRadicado' => $radicadoId])->one();

        if ($modelRemitente['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['funcionario']) {
            $userDetalles = UserDetalles::find()->where(['idUser' => $modelRemitente['idRadiPersona']])->one();
            return [
                'numeroRadicado' => $modelRemitente->idRadiRadicado0->numeroRadiRadicado,
                'nombreCliente' => $userDetalles->getFullName(),
                'direccionCliente' => null,
                'idNivelGeografico1' => null,
                'idNivelGeografico2' => null,
                'idNivelGeografico3' => null
            ];
        } else {
            $cliente = Clientes::find()->where(['idCliente' => $modelRemitente['idRadiPersona']])->one();
            return [
                'numeroRadicado' => $modelRemitente->idRadiRadicado0->numeroRadiRadicado,
                'nombreCliente' => $cliente->nombreCliente,
                'direccionCliente' => $cliente->direccionCliente,
                'idNivelGeografico1' => $cliente->idNivelGeografico1,
                'idNivelGeografico2' => $cliente->idNivelGeografico2,
                'idNivelGeografico3' => $cliente->idNivelGeografico3
            ];
        }
    }

    /**
     * Obtiene la información de destinatarios de un radicado
     * @param int $idRadiRadicado id del radicado
     * @return array{departamento: string, destinatario: string, direccion: string, municipio: string}
     */
    private static function getRadicadoDestinatarios(int $idRadiRadicado)
    {
        // Informacion segun el tipo de destinatario/remitente (Funcionario-Cliente)
        $modelRemitente = RadiRemitentes::findAll(['idRadiRadicado' => $idRadiRadicado]);

        $destinatarios = [];
        $direcciones = [];
        $municipios = [];
        $departamentos = [];
        $paises = [];
        foreach ($modelRemitente as $dataDestinatario) {

            if ($dataDestinatario['idTipoPersona'] == Yii::$app->params['tipoPersonaText']['funcionario']) {

                $userDetalles = UserDetalles::find()->where(['idUser' => $dataDestinatario['idRadiPersona']])->one();
                $destinatarios[] = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
                $direcciones[] = Yii::t('app', 'addressNotSpecified');

            } else {

                $clientes = Clientes::find()->where(['idCliente' => $dataDestinatario['idRadiPersona']])->one();
                $municipios[] = $clientes->idNivelGeografico30->nomNivelGeografico3;
                $departamentos[] = $clientes->idNivelGeografico20->nomNivelGeografico2;
                $paises[] = $clientes->idNivelGeografico10->nomNivelGeografico1;
                $destinatarios[] = $clientes['nombreCliente'];
                $direcciones[] = $clientes['direccionCliente'];
            }
        }

        return [
            'destinatario' => implode(", ", $destinatarios),
            'direccion' => implode(", ", $direcciones),
            'municipio' => implode(", ", $municipios),
            'departamento' => implode(", ", $departamentos),
            'pais' => implode(", ", $paises),
        ];
    }

    public static function log(string $operation, $modelPlanilla, $observacion = null)
    {
        $modelLog = new PlanillaLog();
        $modelLog->idPlanillasCorrespondencia = $modelPlanilla->idPlanillasCorrespondencia;
        $modelLog->operacion = $operation;
        $modelLog->idUser = Yii::$app->user->identity->id;
        $modelLog->idDependencia = Yii::$app->user->identity->idGdTrdDependencia;
        $modelLog->observacion = $observacion;

        $modelLog->save();
    }

    /**
     * Agrega un radicado a una planilla
     *
     * @param PlanillasCorrespondencia $modelPlanilla
     * @param int $idRadiRadicado id del radicado a agregar
     * @param int $estado estado inicial del RadiEnvio
     * @param array $data campos adicionales para el modelo RadiEnvios
     * @return array{errors: array, message: string, status: false}|array{radicado: RadiRadicados, status: true}
     */
    public static function agregarRadicado(PlanillasCorrespondencia $modelPlanilla, int $idRadiRadicado, int $estado, array $data)
    {
        $radicado = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->one();

        /*** Guardar en base de datos la info del documento ***/
        $modelRadiEnvio = new RadiEnvios;

        $modelRadiEnvio->idRadiRadicado = $idRadiRadicado;
        $modelRadiEnvio->idUser = Yii::$app->user->identity->id;
        $modelRadiEnvio->idCgRegional = Yii::$app->user->identity->gdTrdDependencia->idCgRegional;
        $modelRadiEnvio->estadoRadiEnvio = $estado;
        $modelRadiEnvio->attributes = $data;

        // Temporales
        $modelRadiEnvio->observacionRadiEnvio = "";
        $modelRadiEnvio->idCgEnvioServicio = 0;
        $modelRadiEnvio->idCgProveedores = 0;

        /** Procesar el errores de la fila */
        if (!$modelRadiEnvio->save()) {
            return [
                'status' => false,
                'message' => Yii::t('app', 'errorValidacion'),
                'errors' => $modelRadiEnvio->getErrors()
            ];
        }

        $modelPlanillaRadiEnvio = new PlanillaRadiEnvios;
        $modelPlanillaRadiEnvio->idRadiEnvio = $modelRadiEnvio->idRadiEnvio;
        $modelPlanillaRadiEnvio->idPlanillaInterna = $modelPlanilla->idPlanillasCorrespondencia;

        /** Procesar el errores de la fila */
        if (!$modelPlanillaRadiEnvio->save()) {
            return [
                'status' => false,
                'message' => Yii::t('app', 'errorValidacion'),
                'errors' => $modelPlanillaRadiEnvio->getErrors()
            ];
        }

        $observacionAdd = $modelPlanilla->numeroPlanillasCorrespondencia;

        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'generateShippingForm'])->idCgTransaccionRadicado;

        /***    Log de Radicados  ***/
        $workflowResponse = HelperLog::logAddFiling(
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
            $modelRadiEnvio->idRadiRadicado, //Id radicado
            $idTransacion,
            Yii::$app->params['eventosLogTextRadicado']['generateShippingForm'] . ': ' . $observacionAdd, //observación
            [],
            array() //No validar estos campos
        );

        if (is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true) {
            Yii::$app->response->statusCode = 200;
            return [
                'message' => $workflowResponse['workflow']['message'],
                'errors' => ['error' => $workflowResponse['workflow']['message']],
                'status' => false
            ];
        }
        /***  Fin  Log de Radicados  ***/


        //  Inicio Log de auditoria
        $modelLog = $modelRadiEnvio;

        $dataLog = '';
        $labelModel = $modelLog->attributeLabels();
        foreach ($modelLog as $key => $value) {

            switch ($key) {
                case 'idUser':
                    $dataLog .= 'Usuario: ' . $modelLog->idUser0->userDetalles->getFullName() . ', ';
                    break;
                case 'idCgRegional':
                    $dataLog .= 'Regional: ' . $modelLog->idCgRegional0->nombreCgRegional . ', ';
                    break;
                case 'idRadiRadicado':
                    $dataLog .= 'Radicado: ' . $modelLog->idRadiRadicado0->numeroRadiRadicado . ', ';
                    break;
                case 'estadoRadiEnvio':
                    $dataLog .= $labelModel[$key] . ': ' . Yii::$app->params['statusTodoNumber'][$value] . ', ';
                    break;

                default:
                    $dataLog .= $labelModel[$key] . ': ' . $value . ', ';
                    break;
            }
        }

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            true,
            Yii::$app->user->identity->id, //Id user
            Yii::$app->user->identity->username, //username
            Yii::$app->controller->route, //Modulo
            Yii::$app->params['eventosLogText']['crear'] . " en la tabla RadiEnvios", //texto para almacenar en el evento
            '', //DataOld
            $dataLog, //Data
            array() //No validar estos campos
        );
        /***    Fin log Auditoria   ***/

        return [
            'status' => true,
            'radicado' => $radicado
        ];
    }

}
