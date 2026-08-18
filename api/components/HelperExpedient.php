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
use Yii;

use api\components\HelperIndiceElectronico;
use api\components\HelperLog;
use api\components\HelperConsecutivo;

use api\models\CgTransaccionesRadicados;
use api\models\GdExpedientesInclusion;
use api\models\RadiRadicados;
use api\models\GaArchivo;
use api\models\User;
use api\models\RadiDocumentos;
use api\models\RadiDocumentosPrincipales;
use api\models\GdExpedientes;
use api\models\GdSubExpedientes;
use api\models\CgEstados;

use yii\helpers\FileHelper;
use api\components\HelperWorkflow;
use api\models\workflow\WfWorkflowRadicado;

/**
 * Clase que contiene funciones utilizadas para expedientes
 */
class HelperExpedient
{
    /*
     * Función que incluye radicados a un expediente
     * @input [string] $dataRadicados "Array de radicados a incluir en el expediente"
     * @input [model] $modelExpediente "Modelo del expediente donde se van a inluir los radicados"
     * @output [
     *      'message' => Mensaje de salida,
     *      'data' => [array], Datos de respuesta
     *      'errors' => [array] Array de errores 
     *      'status' => [boolean] Estatus de respuesta de la función
     * ]
     */
    public static function includeInExpedient($dataRadicados, $modelExpediente, $requiereRespuesta = false, $dataUser = [])
    {
        //$transaction = Yii::$app->db->beginTransaction();
        $numerosRadicados = ''; $simbolico = true;
        $arrayIncluidos = []; $rutaOk = true;
        $idsRadiLog  = []; // Ids de los radicados incluidos

        if($requiereRespuesta){
            # Consulta la transacción para el log de radicado
            $modelTransacionIncludeInFile = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'noResponseRequired']);
            $modelTransacionIArchive = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'archiveFiling']);
        }
        else{
            # Consulta la transacción para el log de radicado
            $modelTransacionIncludeInFile = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'includeInFile']);
            $modelTransacionIArchive = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'archiveFiling']);
        }

        

        // Consulta de transaccion
        $modelTransacionFinalize = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' =>'finalizeFiling']);
        $idTransacion2 = $modelTransacionFinalize->idCgTransaccionRadicado;

        $idTransacion = $modelTransacionIArchive->idCgTransaccionRadicado; 
        $idTransacionIncludeInFile = $modelTransacionIncludeInFile->idCgTransaccionRadicado; // Transacción para indicar que se finaliza como no requiere respuesta
        
        $HelperConsecutivo = new HelperConsecutivo();

        foreach($dataRadicados as $radicado){

            $idRadicado = $radicado['id'];
                
            $modelRadicado = RadiRadicados::find()->where(['idRadiRadicado' => $idRadicado])->one();

            if ($modelRadicado->isRadicado == false || $modelRadicado->isRadicado == 0) {
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [],
                    'errors' => [ 'Error' => [ Yii::t('app', 'messageRadiTmpExpedient', ['numFile' => $modelRadicado->numeroRadiRadicado]) ]],
                    'status' => false,
                ];
            }

            $workflowPermitido = HelperWorkflow::validarPasoNodoByIdTransaccion($idRadicado, $idTransacionIncludeInFile);
            if(is_array($workflowPermitido) && $workflowPermitido['workflow']['status'] == false){
                return $workflowPermitido;
            }
            /**Validación si es de no tipo documental y entrada o PQRS */
            if ($modelRadicado->idTrdTipoDocumental == '0' && 
                (
                    $modelRadicado->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiEntrada']  || 
                    $modelRadicado->idCgTipoRadicado == Yii::$app->params['idCgTipoRadicado']['radiPqrs']
                ))
            {
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [],
                    'errors' => [ 'Error' => [ Yii::t('app', 'messageSinTipoDoc', ['numFile' => $modelRadicado->numeroRadiRadicado]) ]],
                    'status' => false,
                ];    
            } 
            /**Fin validación */

            /** sguarin Continuar solo si existe usuario dsalida configurado en el sistema */
            $useDeSalida = User::find()
                ->select(['id','idGdTrdDependencia'])
                ->where(['username' => Yii::$app->params['userNameDeSalida']])
                ->one();

            if(is_null($useDeSalida)){     
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [],
                    'errors' => ['error' => [Yii::t('app', 'notUserDeSalida')]],
                    'status' => false,
                ];
            }
 
            $idExpediente = $modelExpediente->idGdExpediente;

            //consultar si en la tabla gaarchivo hay registros con el id del expediente procesado
            $gaArchivo = GaArchivo::find()->where(['idGdExpediente' => $idExpediente])->one();

            //Si trae registros entonces archivar el radicado iterado
            if(!is_null($gaArchivo)){

                //cambiar el estado del radicado a archivado
                $modelRadicado->estadoRadiRadicado =  CgEstados::getCodigoEstado('statusTodoText','Archivado');

                //Adicionalmente se debe cambiar el usuario tramitador del radicado
                // tramitador OLD
                $modelRadicado->user_idTramitadorOld = $modelRadicado->user_idTramitador;
    
                // Nuevo tramitador: usuario dsalida
                $modelRadicado->user_idTramitador = $useDeSalida->id;
                $modelRadicado->idTrdDepeUserTramitador = $useDeSalida->idGdTrdDependencia;

                if(!$modelRadicado->save()){
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => [],
                        'errors' => $modelRadicado->getErrors(),
                        'status' => false,
                    ];
                }

            }

            $modelExpedienteInclusion = new GdExpedientesInclusion();

            $modelExpedienteInclusion->idRadiRadicado = $idRadicado;
            $modelExpedienteInclusion->idGdExpediente = $modelExpediente->idGdExpediente;
                
            if($modelExpedienteInclusion->save()){

                $resultado = HelperIndiceElectronico::addFilingDocumentsToIndex($idRadicado, $modelExpedienteInclusion);                  
                    
                if(!$resultado['ok']){
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => [],
                        'errors' => $resultado['data']['response']['data'],
                        'status' => false,
                    ];
                }

                // Asigna los id radicados para el log
                $idsRadiLog[] = $idRadicado;
                $numerosRadicados .= $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelRadicado->numeroRadiRadicado, $modelRadicado->idCgTipoRadicado, $modelRadicado->isRadicado) . ', ';

                // realiza los enlaces simbolicos a la carpeta del expediente de los documentos que contenga el radicado que se esta ejecutando
                $link = static::getExpedienteFolder($modelExpediente);
                $radiDocumentos = [];
                $radiDprincipales = [];

                $createDirectoryResponse = HelperBodega::createDirectory($link);
                if (!$createDirectoryResponse['status']) {
                    return $createDirectoryResponse;
                }

                $radiDocumentos = RadiDocumentos::find()->select(['nombreRadiDocumento', 'rutaRadiDocumento'])->where(['idRadiRadicado' => $idRadicado])->all();
                $radiDprincipales = RadiDocumentosPrincipales::find()->select(['rutaRadiDocumentoPrincipal', 'extensionRadiDocumentoPrincipal'])
                    ->where(['idRadiRadicado' => $idRadicado])
                    ->andWhere([
                        'estadoRadiDocumentoPrincipal' => [
                            CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado'),
                            CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente'),
                            CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')
                        ]
                    ])
                    ->all();

                // Recorre cada uno de los documentos que estan asociados al radicado tanto como anexos como imagenes principales
                foreach ($radiDocumentos as $radiDocumento) {
                    if (!HelperBodega::addLink($radiDocumento['rutaRadiDocumento'], $link, $radiDocumento['nombreRadiDocumento'])) {
                        $simbolico = false;
                    }
                }

                foreach ($radiDprincipales as $radiDprincipal) {
                    $fullPath = $radiDprincipal['rutaRadiDocumentoPrincipal'];
                    $originalPath = dirname($fullPath);
                    $filename = basename($fullPath);

                    if (!HelperBodega::addLink($originalPath, $link, $filename)) {
                        $simbolico = false;
                    }
                }

                if ($simbolico = false) {
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => [],
                        'errors' => ['error' => [Yii::t('app', 'errorSymbolico')]],
                        'status' => false,
                    ];
                }
            }else{
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => [],
                    'errors' => $modelExpedienteInclusion->getErrors(),
                    'status' => false,
                ];
            }
        }

        $arrayMensajes = [];

        foreach($arrayIncluidos as $incluido){
            $arrayMensajes[] = Yii::t('app', 'alreadyIncludedExpedient', [
                'numeroRadicado' => $incluido['numeroRadicado'],
                'nombreExpediente' =>  $incluido['nombreExpediente'],
                'numeroExpediente' =>  $incluido['numeroExpediente']
            ]);
        }   

        if($numerosRadicados != '')
        {
            $arrayMensajes[] =  Yii::t('app','includeExpedienteSuccess', [
                'listadoRadicados' => $numerosRadicados,
                'nombreExpediente' => $modelExpediente->nombreGdExpediente
            ]);

            if (count($dataUser)) {
                $idUser = $dataUser['idUser'];
                $idGdTrdDependenciaUser = $dataUser['idGdTrdDependenciaUser'];
            } else {
                $idUser = Yii::$app->user->identity->id;
                $idGdTrdDependenciaUser = Yii::$app->user->identity->idGdTrdDependencia;
            }

            /***    Log de Expediente  ***/
            $observacion = 'Se incluyó los siguientes radicados al expediente: ' . substr($numerosRadicados,0, -2);
            HelperLog::logAddExpedient(
                $idUser, //Id user
                $idGdTrdDependenciaUser, // Id dependencia
                $modelExpediente->idGdExpediente, //Id expediente
                Yii::$app->params['operacionExpedienteText']['IncluirExpediente'], //Operación
                $observacion //observación
            );
            /***  Fin  Log de Expediente  ***/                   
        }
        // Recorre los ids que fueron guardados para luego consultar el estado y agregar lo al log de auditoria
        if(count($idsRadiLog) > 0){
            
            $labelModel = $modelExpedienteInclusion->attributeLabels();
            foreach ($idsRadiLog as $key => $idRadicadoLog ) {
                $dataLog = '';
                $modelExpedienteInclusion = GdExpedientesInclusion::find()->where(['idRadiRadicado' => $idRadicadoLog ])->one();
                $nombreGdExpediente = $modelExpedienteInclusion->gdExpediente->nombreGdExpediente;
                $numeroRadiRadicado = $HelperConsecutivo->numeroRadicadoXTipoRadicadoConsultando($modelExpedienteInclusion->radiRadicado->numeroRadiRadicado);

                foreach ($modelExpedienteInclusion as $key => $value) {
                
                    switch ($key) {
                        case 'idRadiRadicado':
                            $dataLog .= 'Número radicado: '. $numeroRadiRadicado . ', ';
                        break;
                        case 'idGdExpediente':
                            $dataLog .= 'Expediente: '. $nombreGdExpediente . ', ';
                        break;
                        case 'estadoGdExpedienteInclusion':
                            $dataLog .= $labelModel[$key].': '.Yii::$app->params['statusTodoNumber'][$modelExpedienteInclusion->estadoGdExpedienteInclusion].', ';
                        break;

                        default:
                            $dataLog .= $labelModel[$key].': '.$value.', ';
                        break;
                    }
                }

                /***    Log de Auditoria expediente  ***/
                HelperLog::logAdd(
                    true,
                    $idUser, //Id user
                    $idGdTrdDependenciaUser, // Id dependencia
                    Yii::$app->controller->route, //Modulo
                    Yii::$app->params['eventosLogText']['includeInFile'] . $numeroRadiRadicado . ' al expediente ' . $nombreGdExpediente, //texto para almacenar en el evento
                    '',
                    $dataLog, //Data
                    array() //No validar estos campos
                );
                /***    Fin log Auditoria  expediente ***/

                /*** Log de Radicados expediente ***/    
                $workflowResponse = HelperLog::logAddFiling(
                    $idUser, //Id user
                    $idGdTrdDependenciaUser, // Id dependencia
                    $idRadicadoLog, //Id radicado
                    $idTransacionIncludeInFile,
                    Yii::$app->params['eventosLogTextRadicado']['includeInFile'] . $modelExpediente->nombreGdExpediente, //observación 
                    [],
                    array() //No validar estos campos
                );

                $workflowResponse = WfWorkflowRadicado::findOne(['idRadiRadicado' => $idRadicadoLog]);
                if($workflowResponse){
                    if(is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true){
                        Yii::$app->response->statusCode = 200;
                        $response = [
                            'message' => $workflowResponse['workflow']['message'],
                            'data'    => ['error' => $workflowResponse['workflow']['message']],
                            'status'  => Yii::$app->params['statusErrorValidacion']
                        ];
                        return HelperEncryptAes::encrypt($response, true);
                    }
                    /*** Fin log Radicados expediente ***/
                }

                if(!is_null($gaArchivo)){

                    $modelArchivado = RadiRadicados::find()->where(['idRadiRadicado' => $idRadicadoLog ])->one();
                    if ($modelArchivado->estadoRadiRadicado==CgEstados::getCodigoEstado('statusTodoText','Archivado')){
    
                        /*** Log de Radicados finalizados  ***/
                        $observacion2 = "Se finalizó el radicado porque se incluyó a un expediente archivado";
                        $workflowResponse = HelperLog::logAddFiling(
                            $idUser, //Id user
                            $idGdTrdDependenciaUser, // Id dependencia
                            $modelArchivado->idRadiRadicado, //Id radicado
                            $idTransacion2  ,
                            $observacion2, //observación 
                            $modelArchivado,
                            array() //No validar estos campos
                        );

                        $wfWorkflowRadicado = WfWorkflowRadicado::findOne(['idRadiRadicado' => $modelArchivado->idRadiRadicado]);
                        if($wfWorkflowRadicado){
                            if(is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true){
                                if(!empty($transaction)){
                                    $transaction->rollBack();
                                }
                                Yii::$app->response->statusCode = 200;
                                $response = [
                                    'message' => $workflowResponse['workflow']['message'],
                                    'data'    => ['error' => $workflowResponse['workflow']['message']],
                                    'status'  => Yii::$app->params['statusErrorValidacion']
                                ];
                                return HelperEncryptAes::encrypt($response, true);
                            }
                            /***    Fin log Radicados finalizados   ***/  
                        }

                        /***    Log de Auditoria radicados finalizados ***/
                        HelperLog::logAdd(
                            false, //type
                            $idUser, //Id user
                            $idGdTrdDependenciaUser, // Id dependencia
                            Yii::$app->controller->route, //Modulo
                            Yii::$app->params['eventosLogText']['FinalizeFile'] . " N°. ". $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelArchivado->numeroRadiRadicado, $modelArchivado->idCgTipoRadicado, $modelArchivado->isRadicado)." por el motivo de: ".$observacion2.", con el estado ". Yii::$app->params['statusTodoNumber'][$modelArchivado->estadoRadiRadicado].", en la tabla radiRadicados", //texto para almacenar en el evento
                            [],
                            [], //Data
                            array() //No validar estos campos
                        );      
                        /***    Fin log Auditoria radicados finalizados  ***/
            

                        /***    Log de Radicados archivados  ***/
                        $observacion1 = Yii::$app->params['eventosLogTextExpedientes']['archivado'].$modelExpediente->numeroGdExpediente;
                        $workflowResponse = HelperLog::logAddFiling(
                            $idUser, //Id user
                            $idGdTrdDependenciaUser, // Id dependencia
                            $modelArchivado->idRadiRadicado, //Id radicado
                            $idTransacion,
                            $observacion1,
                            [$gaArchivo], // model
                            array()  // No validar estos campos
                        );

                        $wfWorkflowRadicado = WfWorkflowRadicado::findOne(['idRadiRadicado' => $modelArchivado->idRadiRadicado]);
                        if($wfWorkflowRadicado){
                            if(is_array($workflowResponse) && $workflowResponse['workflow']['status'] !== true){
                                if(!empty($transaction)){
                                    $transaction->rollBack();
                                }
                                Yii::$app->response->statusCode = 200;
                                $response = [
                                    'message' => $workflowResponse['workflow']['message'],
                                    'data'    => ['error' => $workflowResponse['workflow']['message']],
                                    'status'  => Yii::$app->params['statusErrorValidacion']
                                ];
                                return HelperEncryptAes::encrypt($response, true);
                            }
                            /***  Fin  Log de Radicados archivados  ***/
                        }

                        /***    Log de Auditoria radicados archivados ***/
                        $dataLog = '';     
                        // Data para el log de auditoria
                        $dataLog .= 'Edificio: '. $gaArchivo->gaEdificio->nombreGaEdificio.', ';
                        $dataLog .= 'Piso: '. $gaArchivo->gaPiso->numeroGaPiso.', ';
                        $dataLog .= 'Área de archivo: '. $gaArchivo->gaBodega->nombreGaBodega.', ';
                        $dataLog .= 'Estante: '. $gaArchivo->estanteGaArchivo.', ';
                        $dataLog .= 'Módulo: '. $gaArchivo->rackGaArchivo.', ';
                        $dataLog .= 'Entrepaño: '. $gaArchivo->entrepanoGaArchivo.', ';
                        $dataLog .= 'Caja: '. $gaArchivo->cajaGaArchivo.', ';
                        $dataLog .= 'Cuerpo: '. $gaArchivo->cuerpoGaArchivo.', ';
                        $dataLog .= 'Número de conservación: '. $gaArchivo->unidadCampoGaArchivo.', ';
                        $dataLog .= 'Unidad de conservación: '. Yii::$app->params['unidadConservacionGaArchivoNumber'][$gaArchivo->unidadConservacionGaArchivo] ;
            
                        $idRadiSeleccionados[] = $modelArchivado->numeroRadiRadicado;
            
                        $implodeRadicados = implode(', ',$idRadiSeleccionados);
                    
                        $observacionFiling =  Yii::$app->params['eventosLogText']['asignacionEspacioFisico']; 
            
                        $observacionFiling = $observacionFiling.'a el radicado '. $HelperConsecutivo->numeroRadicadoXTipoRadicado($modelArchivado->numeroRadiRadicado, $modelArchivado->idCgTipoRadicado, $modelArchivado->isRadicado);

                        HelperLog::logAdd(
                            true,
                            $idUser, //Id user
                            $idGdTrdDependenciaUser, // Id dependencia
                            Yii::$app->controller->route, //Modulo
                            $observacionFiling,
                            '',
                            $dataLog, //Data
                            array() //No validar estos campos
                        );
                        /***    Log de Auditoria radicados archivados  ***/
                            
                    }
                }
            }
        }

        return [
            'message' => 'Ok',
            'data' => [
                'arrayIncluidos' => $arrayIncluidos,
                'numerosRadicados' => $numerosRadicados,
                'arrayMensajes' => $arrayMensajes,
            ],
            'errors' => [],
            'status' => true,
        ];
    }

    /**
     * Para un documento de un radicado, lo agrega al índice y crea enlace simbólico para cada expediente en el que se encuentre incluido el radicado.
     * Si es un documento principal, solo se hace si ya está firmado.
     * @param RadiRadicados $modelRadicado RadiRadicado al que pertenece el documento
     * @param RadiDocumentos|RadiDocumentosPrincipales $modelDocumento modelo del documento
     * @return array con valor 'status' en true si no ocurrió error o false si sí. En ese caso, también incluye 'errors'
     */
    public static function uploadDocumentToFiling($modelRadicado, $modelDocumento)
    {
        if (
            isset($modelDocumento['estadoRadiDocumentoPrincipal'])
            && $modelDocumento->estadoRadiDocumentoPrincipal !== CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')
            && $modelDocumento->estadoRadiDocumentoPrincipal !== CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')
            && $modelDocumento->estadoRadiDocumentoPrincipal !== CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')
        ) {
            return ['status' => true]; // Cuando no está firmado aún, no se agrega a expediente
        }

        $modelExpedientesInclusion = GdExpedientesInclusion::find()
            ->where(['idRadiRadicado' => $modelRadicado->idRadiRadicado])
            ->all();

        foreach ($modelExpedientesInclusion as $modelExpedienteInclusion) {
            $xml = HelperIndiceElectronico::getXmlParams($modelExpedienteInclusion->gdExpediente);
            $resultado = HelperIndiceElectronico::addDocumentToIndex($modelDocumento, $modelExpedienteInclusion, $xml, $modelRadicado);

            if (!$resultado['ok']) {
                return [
                    'errors' => $resultado['errors'],
                    'status' => false,
                ];
            }

            // realiza los enlaces simbolicos a la carpeta del expediente de los documentos que contenga el radicado que se esta ejecutando

            if (isset($modelDocumento['estadoRadiDocumentoPrincipal'])) {
                $path = dirname($modelDocumento->rutaRadiDocumentoPrincipal);
                $fileName = basename($modelDocumento->rutaRadiDocumentoPrincipal);
            } else { //Si no, es un anexo y almacena la información de radiDocumentos
                $path = $modelDocumento->rutaRadiDocumento;
                $fileName = $modelDocumento->nombreRadiDocumento;
            }

            $link = static::getExpedienteFolder($modelExpedienteInclusion->gdExpediente);

            // Crear directorio destino si no existe
            $createDir = HelperBodega::createDirectory($link);
            if (!$createDir['status']) {
                return $createDir;
            }
            
            if (!HelperBodega::addLink($path, $link, $fileName)) {
                return [
                    'errors' => ['error' => [Yii::t('app', 'errorSymbolico')]],
                    'status' => false,
                ];
            }
        }

        return ['status' => true];
    }

    /**
     * Para un documento de un radicado, lo elimina del índice y elimina el enlace simbólico para cada expediente en el que se encuentre incluido el radicado.
     * @param RadiDocumentos $modelDocumento modelo del documento
     * @return array con valor 'status' en true si no ocurrió error o false si sí. En ese caso, también incluye 'errors'
     */
    public static function deleteDocument($modelDocumento)
    {
        $status = true;

        $modelExpedientesInclusion = GdExpedientesInclusion::find()
            ->where(['idRadiRadicado' => $modelDocumento->idRadiRadicado])
            ->all();

        foreach ($modelExpedientesInclusion as $modelExpedienteInclusion) {
            $resultado = HelperIndiceElectronico::deleteDocumentFromIndex($modelDocumento, $modelExpedienteInclusion);

            if (!$resultado['ok']) {
                $status = false;
                $errors = $resultado['errors'];
            }

            // borra los enlaces simbolicos a la carpeta del expediente de los documentos que contenga el radicado que se esta ejecutando
            $fileName = $modelDocumento->nombreRadiDocumento;

            $expedienteFolder = static::getExpedienteFolder($modelExpedienteInclusion->gdExpediente);
            if (!HelperBodega::deleteLink($expedienteFolder, $fileName)) {
                $status = false;
                $errors = ['error' => [Yii::t('app', 'errorSymbolico')]];
            }
        }

        if (!$status) {
            return [
                'status' => false,
                'errors' => $errors,
            ];
        }

        return ['status' => true];
    }

    /**
     * Obtiene la ruta del directorio de un expediente.
     * @param GdExpedientes $modelExpediente modelo del expediente
     * @return string la ruta del directorio del expediente
     */
    private static function getExpedienteFolder(GdExpedientes $modelExpediente): string
    {
        //terminar la ruta anidada del subexpediente desde el expediente padre
        $expedientelevel = GdSubExpedientes::find()->where(['idGdExpedienteHijo' => $modelExpediente->idGdExpediente])->one();

        $level = [];
        $folders = '';
        array_push($level, $modelExpediente->idGdExpediente);

        while (!empty($expedientelevel)) {
            array_push($level, $expedientelevel->idGdExpedientePadre);
            $id = $expedientelevel->idGdExpedientePadre;
            $expedientelevel = GdSubExpedientes::find()->where(['idGdExpedienteHijo' => $id])->one();
        }

        for ($i = count($level) - 1; $i >= 0; $i--) {
            $exp = GdExpedientes::find()->where(['idGdExpediente' => $level[$i]])->one();
            $folders .= $exp->numeroGdExpediente . "/";
        }

        return Yii::$app->params['routeDocuments'] . "/" . $folders;
    }
}
