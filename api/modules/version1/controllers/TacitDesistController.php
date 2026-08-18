<?php
/**
 * TacitDesistController
 */

namespace api\modules\version1\controllers;

use api\models\CgTransaccionesRadicados;
use api\models\RadiRadicados;
use api\models\CgEstados;
use common\models\User;
use api\models\UserDetalles;
use Yii;
use api\modules\version1\controllers\configuracionApp\ConfiguracionGeneralController;
use api\models\RadiResponsables;
use api\models\RadiLogRadicados;
use api\components\HelperRadicacion;
use api\components\HelperEncryptAes;
use api\components\HelperLog;
use api\models\Clientes;
use api\components\correo\HelperCorreo;

class TacitDesistController
{
    public static function actionAutoCloseByTacitDesist()
    {
        //Transacción que identifica la devolución de un radicado al ciudadano en las tablas radiLogs
        $transaccionModel = CgTransaccionesRadicados::find()->select(['idCgTransaccionRadicado'])
            ->where(['actionCgTransaccionRadicado' => 'returnPqrToCitizen'])
            ->one()
        ;
        if (!$transaccionModel) {
            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['No se encontró la transacción returnPqrToCitizen']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ], true);
        }
        $transaccion = $transaccionModel->idCgTransaccionRadicado;

        //Consultas los radicados que esten en estado devuelto al ciudadano
        $modelRadicados = RadiRadicados::find()
            ->where(['estadoRadiRadicado' => CgEstados::getCodigoEstado('statusTodoText', 'DevueltoAlCiudadano')])
        ->all();

        //Obtener usuario que gestiona los radicados finalizado para asignarselo a los radicados sin respuesta del cliente vencidos
        $useDeSalida = User::findOne(['username' => Yii::$app->params['userNameDeSalida']]);

        if (!isset($useDeSalida)) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'userNoExistente'),
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        // Consulta de transaccion
        $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'finalizeFiling']);
        if (!$idTransacion) {
            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['No se encontró la transacción finalizeFiling']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ], true);
        }
        $isData = false;

        # Configuracion general de los días habiles para que el Ciudadano de su respuesta
        $configGeneral = ConfiguracionGeneralController::generalConfiguration();

        # Si la configuración esta activa devuelve el campo solicitado, sino emite un error
        if ($configGeneral['status']) {
            $diasRespuestaPqrs = $configGeneral['data']['diaRespuestaPqrsCgGeneral'];
        } else {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => [$configGeneral['message']]],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        $userPqrs = UserDetalles::findOne(['idUser' => Yii::$app->params['idUserTramitadorPqrs']]);
        if (!$userPqrs) {
            Yii::$app->response->statusCode = 200;
            return HelperEncryptAes::encrypt([
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => ['error' => ['No se encontró detalle del usuario tramitador PQRSD configurado']],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ], true);
        }

        $transaction = Yii::$app->db->beginTransaction();
        $radicadosOmitidos = [];

        foreach ($modelRadicados as $value) {
            $emailUserTramitadorPqrs = $configGeneral['data']['correoNotificadorPqrsCgGeneral'];
            $usuarioData = User::find()->where(['email' => $emailUserTramitadorPqrs])->one();
            if (!$usuarioData) {
                $radicadosOmitidos[] = [
                    'idRadiRadicado' => $value->idRadiRadicado,
                    'motivo' => 'No se encontró usuario por correo notificador PQRSD',
                ];
                continue;
            }
            $Urespon = RadiResponsables::findOne(['idRadiRadicado' => $value->idRadiRadicado, 'idUsersRadiResponsables' => $usuarioData->id]);
            if (!$Urespon) {
                $radicadosOmitidos[] = [
                    'idRadiRadicado' => $value->idRadiRadicado,
                    'motivo' => 'No se encontró responsable asociado al usuario notificador PQRSD',
                ];
                continue;
            }
            $modelRadiLog = RadiLogRadicados::find()
                ->where(['idRadiRadicado' => $value->idRadiRadicado])
                ->andWhere(['idTransaccion' => $transaccion])
                ->orderBy(['fechaRadiLogRadicado' => SORT_DESC])
            ->one();
            if (!$modelRadiLog) {
                $radicadosOmitidos[] = [
                    'idRadiRadicado' => $value->idRadiRadicado,
                    'motivo' => 'No se encontró log returnPqrToCitizen',
                ];
                continue;
            }

            $fechaDevolucion = $modelRadiLog->fechaRadiLogRadicado;
            $fechaDevolucion = date("Y-m-d H:i:s", strtotime($fechaDevolucion));

            $fechaDesde = $fechaDevolucion;
            $fechaHasta = date('Y-m-d H:i:s');

            $diasTranscurridos = HelperRadicacion::calcularDiasEntreFechas($fechaDesde, $fechaHasta);

            if ($diasTranscurridos > $diasRespuestaPqrs) {
                $usuarioInfoTramitador = UserDetalles::findOne(['idUser' => $Urespon->idUsersRadiResponsables]);
                $usuarioInfoOldTramitador = UserDetalles::findOne(['idUser' => $value->user_idTramitadorOld]);
                if (!$usuarioInfoTramitador) {
                    $radicadosOmitidos[] = [
                        'idRadiRadicado' => $value->idRadiRadicado,
                        'motivo' => 'No se encontró detalle del usuario responsable',
                    ];
                    continue;
                }

                $idCliente = $value->radiRemitentes->idRadiPersona ?? null;
                if (!$idCliente) {
                    $radicadosOmitidos[] = [
                        'idRadiRadicado' => $value->idRadiRadicado,
                        'motivo' => 'No se encontró remitente para notificar',
                    ];
                    continue;
                }

                $modelCliente = Clientes::find()
                    ->where(['idCliente' => $idCliente])
                ->one();
                if (!$modelCliente || empty($modelCliente->correoElectronicoCliente)) {
                    $radicadosOmitidos[] = [
                        'idRadiRadicado' => $value->idRadiRadicado,
                        'motivo' => 'No se encontró cliente o correo para notificar',
                    ];
                    continue;
                }

                $dataRadicadosOld = 'Id Radicado: ' . $value->idRadiRadicado;
                $dataRadicadosOld .= ', Número Radicado: ' . $value->numeroRadiRadicado;
                $dataRadicadosOld .= ', Tipo Radicación: ' . $value->cgTipoRadicado->nombreCgTipoRadicado;
                $dataRadicadosOld .= ', Usuario Tramitador: ' . $usuarioInfoTramitador->nombreUserDetalles . ' ' . $usuarioInfoTramitador->apellidoUserDetalles;

                if (!is_null($usuarioInfoOldTramitador)) {
                    $dataRadicadosOld .= ', Old Usuario Tramitador: ' . $usuarioInfoOldTramitador->nombreUserDetalles . ' ' . $usuarioInfoOldTramitador->apellidoUserDetalles;
                }

                $dataRadicadosOld .= ', Estado: ' . Yii::$app->params['statusTodoNumber'][$value->estadoRadiRadicado];

                $value->estadoRadiRadicado = CgEstados::getCodigoEstado('statusTodoText', 'finalizado');
                $value->user_idTramitadorOld = $Urespon->idUsersRadiResponsables;
                $Urespon->idUsersRadiResponsables = $useDeSalida['id'];
                $Urespon->idDepeRadiResponsables = $useDeSalida['idGdTrdDependencia'];
                if (!$Urespon->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $Urespon->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }

                if (!$value->save()) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $value->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                } else {
                    $isData = true;
                    $usuarioInfoTramitador = UserDetalles::findOne(['idUser' => $Urespon->idUsersRadiResponsables]);
                    $usuarioInfoOldTramitador = UserDetalles::findOne(['idUser' => $value->user_idTramitadorOld]);

                    $dataRadicados = 'Id Radicado: ' . $value->idRadiRadicado;
                    $dataRadicados .= ', Número Radicado: ' . $value->numeroRadiRadicado;
                    $dataRadicados .= ', Tipo Radicación: ' . $value->cgTipoRadicado->nombreCgTipoRadicado;
                    $dataRadicados .= ', Usuario Tramitador: ' . ($usuarioInfoTramitador ? $usuarioInfoTramitador->nombreUserDetalles . ' ' . $usuarioInfoTramitador->apellidoUserDetalles : '');
                    $dataRadicados .= ', Old Usuario Tramitador: ' . ($usuarioInfoOldTramitador ? $usuarioInfoOldTramitador->nombreUserDetalles . ' ' . $usuarioInfoOldTramitador->apellidoUserDetalles : '');
                    $dataRadicados .= ', Estado: ' . Yii::$app->params['statusTodoNumber'][$value->estadoRadiRadicado];
                }

                // Observación con el número de radicado real (placeholder {radiNum} reemplazado correctamente)
                $observacion = "Se cierra automáticamente el radicado de PQRSD No. {radiNum} por desistimiento tácito, dado que el peticionario no realizó gestión alguna en los " . $diasRespuestaPqrs . " días hábiles siguientes a la devolución. Se deja constancia: 'Se regresa la PQRS por no adjuntar documentos o no ser específica en la solicitud, se debe radicar como nueva'.";
                $observacion = str_replace('{radiNum}', $value['numeroRadiRadicado'], $observacion);

                /***    Log de Radicados  ***/
                $workflowResponse = HelperLog::logAddFiling(
                    Yii::$app->params['idUserTramitadorPqrs'],
                    Yii::$app->params['idGdTrdTipoDocumentalPqrs'],
                    $value->idRadiRadicado, //Id radicado
                    $idTransacion->idCgTransaccionRadicado,
                    $observacion,
                    $value,
                    array() //No validar estos campos
                );
                if (is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true) {
                    $transaction->rollBack();
                    Yii::$app->response->statusCode = 200;
                    $response = [
                        'message' => $workflowResponse['workflow']['message'],
                        'data' => ['error' => $workflowResponse['workflow']['message']],
                        'status' => Yii::$app->params['statusErrorValidacion']
                    ];
                    return HelperEncryptAes::encrypt($response, true);
                }
                /***    Fin log Radicados   ***/

                /***    Log de Auditoria  ***/
                HelperLog::logAdd(
                    true, //type
                    Yii::$app->params['idUserTramitadorPqrs'],
                    "$userPqrs->nombreUserDetalles $userPqrs->apellidoUserDetalles",
                    Yii::$app->controller->route, //Modulo
                    Yii::$app->params['eventosLogText']['FinalizeFile'] . " N°. " . $value->numeroRadiRadicado . " por el motivo de: " . $observacion . " Con el estado " . Yii::$app->params['statusTodoNumber'][$value->estadoRadiRadicado] . ", en la tabla radiRadicados", //texto para almacenar en el evento
                    $dataRadicados, //Data
                    $dataRadicadosOld,
                    array() //No validar estos campos
                );

                $email = $modelCliente->correoElectronicoCliente;
                $headMailText = Yii::t('app', 'tacitDesistHead', [
                    'numeroRadicado' => $value->numeroRadiRadicado
                ]);
                $textBody = Yii::t('app', 'tacitDesistBody', [
                    'diasRespuestas' => $diasRespuestaPqrs
                ]);
                $subject = Yii::t('app', 'tacitDesistSubject', [
                    'numeroRadicado' => $value->numeroRadiRadicado
                ]);

                $bodyMail = 'radicacion-html';

                $buttonLink = Yii::$app->params['urlBaseApiPublic'] . '/site/login';
                $nameButton = Yii::t('app', 'getIn');

                HelperCorreo::sendEmail($email, $headMailText, $textBody, $bodyMail, [], $buttonLink, $subject, $nameButton, null, __FUNCTION__);
            }
        }

        $transaction->commit();

        if ($isData) {
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'successExpiredCitizenResponse'),
                'data' => ['omitidos' => $radicadosOmitidos],
                'status' => 200,
            ];
            return HelperEncryptAes::encrypt($response, true);
        }

        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'empetyExpiredCitizenResponse'),
            'data' => ['omitidos' => $radicadosOmitidos],
            'status' => 200,
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
}
