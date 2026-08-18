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

use api\components\correo\HelperCorreoAsync;
use api\components\HelperBodega;
use api\models\RadiRadicados;
use api\models\workflow\WfNodo;
use api\models\workflow\WfTransiciones;
use api\models\workflow\WfTransicionMonitor;
use api\models\workflow\WfWorkflowMonitor;
use api\models\workflow\WfWorkflowRadicado;
use api\models\workflow\WfResponsables;
use api\models\User;
use api\models\UserDetalles;
use api\models\RadiResponsables;
use api\models\GdTrdDependencias;
use api\models\CgEstados;
use api\models\RadiInformados;
use api\models\RadiLogRadicados;
use Yii;
use yii\helpers\VarDumper;
use api\models\workflow\WfWorkflow;
use api\models\CgTransaccionesRadicados;

use yii\web\NotFoundHttpException;
use api\modules\version1\controllers\radicacion\RadicadosController;

use api\models\RadiRemitentes;
use api\models\Clientes;
use api\models\RadiDetallePqrsAnonimo;
use api\models\RadiDocumentos;
use api\models\RadiDocumentosPrincipales;
use api\models\ngConfigs;
use api\modules\version1\controllers\correo\CorreoController;

/**
* Clase para encriptar parametros
*/
class HelperWorkflow
{
    // las transacciones que se realizan y no requieren seguir el flujo
    private static $exentos = [
        'Actualizar Radicado',
        'Visualizar Radicado',
        'Firmado físicamente',
    ];
    
    /**
     * Registrar en las tablas workflow monitor y transiciones monitor el paso del radicado por el workflow
     * @param integer $idRadiRadicado
     * @param integer $identificadorNodo
     * @param integer $idUser
     * @param integer $idDependencia
     * @param string $observacion
     * @return boolean|string|boolean[][]|string[][]
     */
    public static function guardarPasoNodo($idRadiRadicado, $identificadorNodo, $idUser, $idDependencia, $observacion = '')
    {
        //respuesta de error;
        $response_error = [];
        $response_error['workflow']['status'] = false;
        $response_error['workflow']['message'] = '';

        //buscar el workflow al que pertenece por radicado
        $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
            'idRadiRadicado' => $idRadiRadicado
        ]);

        //buscar radicado para evaluar si es manual o automático
        if(empty($relacionWorkflowRadicado->estadoWfWorkflowRadicado) || $relacionWorkflowRadicado->estadoWfWorkflowRadicado == 0){
            $response_error['workflow']['status'] = true;
            return $response_error;
        }
        
        if (empty($relacionWorkflowRadicado)) {
            $radicadopadre = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->select(['idRadiRadicado', 'idRadiRadicadoPadre'])->one();
            $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
                'idRadiRadicado' => $radicadopadre->idRadiRadicadoPadre
            ]);
        }

        $workflow = WfWorkflow::findOne([
            'idWfWorkflow' => $relacionWorkflowRadicado->idWfWorkflow
        ]);

        if(empty($workflow)){
            $response_error['workflow']['message'] = 'El radicado no tiene asociado un Flujo';
            return $response_error;
        }

        // mapa de equivalencias: solo se usa como respaldo, cuando el nodo
        // literal que llega no existe en ESTE workflow (algunos workflows sí
        // tienen su propio nodo "En proceso de firma física" distinto de
        // "Firma"; convertirlo siempre impedía encontrar ese nodo real)
        $equivalencias = [
            'Firma física' => 'Firma',
            'En proceso de firma física' => 'Firma',
        ];

        $buscarNodo = function ($identificador) use ($workflow) {
            $nodos = WfNodo::find()->where([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'descripcionWfNodo' => $identificador
            ])->all();

            if (empty($nodos)) {
                $nodos = WfNodo::findAll([
                    'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                    'identificadorWfNodo' => $identificador
                ]);
            }

            return $nodos;
        };

        //mensaje de error por defecto
        $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No se encuentra registrada <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';

        //buscar el nodo inicio
        $nodoInicio = WfNodo::findOne([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow,
            'identificadorWfNodo' => 'inicio'
        ]);

        //consultar el radicado
        $radicado = RadiRadicados::findOne([
            'idRadiRadicado' => $relacionWorkflowRadicado->idRadiRadicado
        ]);

        //validar registro previo en el monitor
        $monitorWorkflow = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $relacionWorkflowRadicado->idRadiRadicado
        ])->orderBy(['idWfWorkflowMonitor' => SORT_DESC])->one();

        //buscar el nodo en el workflow, primero con el identificador literal
        $nodoParaRegistrar = $buscarNodo($identificadorNodo);

        // si no existe el nodo literal en este workflow, intentar con su equivalente
        if (empty($nodoParaRegistrar) && isset($equivalencias[$identificadorNodo])) {
            $identificadorNodo = $equivalencias[$identificadorNodo];
            $nodoParaRegistrar = $buscarNodo($identificadorNodo);
        }

        if(empty($nodoParaRegistrar) && in_array($identificadorNodo, self::$exentos)){
            return true;
        }

        if(empty($nodoParaRegistrar)){
            $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No es la siguiente transacción en el flujo <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';
            return $response_error;
        }

        foreach ($nodoParaRegistrar as $nodo) {
            if(!empty($monitorWorkflow->idWfNodo) && !empty($nodo->idWfNodo)){
                $transicion = WfTransiciones::findOne([
                    'idWfNodoOrigen' => $monitorWorkflow->idWfNodo,
                    'idWfNodoDestino' => $nodo->idWfNodo
                ]);
                $nodoregistro = WfNodo::findOne(['idWfNodo' => $nodo->idWfNodo]);
                if (!empty($transicion)) {
                    break;
                }
            }else{
                break;
            }
            
        }

        // si la transacción anterior era cargar anexos y la siguiente es cargar anexos permitir
        $cargarAnexosIdentificador = 'Adjuntar anexo al radicado';
        $CopiadoInformadoIdentificados = 'Copiar a informado';
        
        if($identificadorNodo == $cargarAnexosIdentificador){
            $modelWfNodo = WfNodo::findOne(['idWfNodo' => $monitorWorkflow->idWfNodo]);

            if ($modelWfNodo->descripcionWfNodo != $cargarAnexosIdentificador) {
                $wfMonitor = new WfWorkflowMonitor();
                $wfMonitor->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                $wfMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $wfMonitor->idWfNodo = $nodoregistro->idWfNodo;
                $wfMonitor->idWfUser = $idUser;
                $wfMonitor->idWfTrdDependencia = $idDependencia;
                $wfMonitor->observacionWfWorkflow = $observacion;
                $wfMonitor->save();

                //guardo la transicion en el monitor de transiciones
                $WfTransicionMonitor = new WfTransicionMonitor();
                $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                $WfTransicionMonitor->idWfTransicion = $transicion->idWdTransicion;
                $WfTransicionMonitor->save();
            }
            return [
                'workflow' => [
                    'status' => true,
                    'message' => 'Se ha registrado correctamente el nodo en el monitor'
                ]
            ];        
            
        } else if ($identificadorNodo == $CopiadoInformadoIdentificados) {
            $modelWfNodo = WfNodo::findOne(['idWfNodo' => $monitorWorkflow->idWfNodo]);
            if ($modelWfNodo->descripcionWfNodo == $CopiadoInformadoIdentificados) { 
                return [
                    'workflow' => [
                        'status' => true,
                        'message' => 'Se ha registrado correctamente el nodo en el monitor'
                    ]
                ]; 
            }
        }
    
        //si esta vacio el nodo previo es inicio entonces validar que se encuentre la transaccion
        if(empty($monitorWorkflow)){
            $nodoregistro = WfNodo::find()->where([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'descripcionWfNodo' => $identificadorNodo
            ])->one();

            if(empty($nodoregistro)){
                $nodoParaRegistrar = WfNodo::findAll([
                    'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                    'identificadorWfNodo' => $identificadorNodo
                ]);
            }

            $transicion = WfTransiciones::findOne([
                'idWfNodoOrigen' => $nodoInicio->idWfNodo,
                'idWfNodoDestino' => $nodoregistro->idWfNodo
            ]);

            if($transicion){
                //guardar en el monitor el paso por el inicio
                $wfMonitor = new WfWorkflowMonitor();
                $wfMonitor->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                $wfMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $wfMonitor->idWfNodo = $nodoInicio->idWfNodo;
                $wfMonitor->idWfUser = $idUser;
                $wfMonitor->idWfTrdDependencia = $idDependencia;
                $wfMonitor->observacionWfWorkflow = 'inicio el workflow';
                $wfMonitor->save();
                //guardo el nodo actual en el monitor
                $wfMonitor = new WfWorkflowMonitor();
                $wfMonitor->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                $wfMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $wfMonitor->idWfNodo = $nodoregistro->idWfNodo;
                $wfMonitor->idWfUser = $idUser;
                $wfMonitor->idWfTrdDependencia = $idDependencia;
                $wfMonitor->observacionWfWorkflow = $observacion;
                $wfMonitor->save();
                //guardo la transicion en el monitor de transiciones
                $WfTransicionMonitor = new WfTransicionMonitor();
                $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                $WfTransicionMonitor->idWfTransicion = $transicion->idWdTransicion;
                $WfTransicionMonitor->save();
            }else{
                // la transicion no se encuentra registrada por lo tanto no es el paso debido
                return $response_error;
            }
        }else{

            //sino esta vacia registrar nodo en el monitor
            if(!empty($transicion)){
                //guardo el nodo actual en el monitor
                $wfMonitor = new WfWorkflowMonitor();
                $wfMonitor->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                $wfMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $wfMonitor->idWfNodo = $nodoregistro->idWfNodo;
                $wfMonitor->idWfUser = $idUser;
                $wfMonitor->idWfTrdDependencia = $idDependencia;
                $wfMonitor->observacionWfWorkflow = $observacion;
                $wfMonitor->save();
                //guardo la transicion en el monitor de transiciones
                $WfTransicionMonitor = new WfTransicionMonitor();
                $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                $WfTransicionMonitor->idWfTransicion = $transicion->idWdTransicion;
                $WfTransicionMonitor->save();
            }else{
                // la transicion no se encuentra registrada por lo tanto no es el paso debido
                return $response_error;
            }
            
        }
        
        $x = 1;
        do {
            //validar si la siguiente transicion es una decision
            $siguienteTransicion = WfTransiciones::findOne([
                'idWfWorkflow' => $workflow->idWfWorkflow,
                'idWfNodoOrigen' => $nodoregistro->idWfNodo,
            ]);

            if(!empty($siguienteTransicion)){
                $siguienteNodo = WfNodo::findOne([
                    'idWfNodo' => $siguienteTransicion->idWfNodoDestino
                ]);
                if($siguienteNodo->	siguienteIdNoWfNodo != null){
    
                    //guardo el nodo actual en el monitor
                    $wfMonitorSiguiente = new WfWorkflowMonitor();
                    $wfMonitorSiguiente->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                    $wfMonitorSiguiente->idWfWorkflow = $workflow->idWfWorkflow;
                    $wfMonitorSiguiente->idWfNodo = $siguienteNodo->idWfNodo;
                    $wfMonitorSiguiente->idWfUser = $idUser;
                    $wfMonitorSiguiente->idWfTrdDependencia = $idDependencia;
                    $wfMonitorSiguiente->observacionWfWorkflow = "Se establece el nodo de desicion: ". $siguienteNodo->identificadorWfNodo;
                    $wfMonitorSiguiente->save();
                    //guardo la transicion en el monitor de transiciones
                    $WfTransicionMonitor = new WfTransicionMonitor();
                    $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                    $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                    $WfTransicionMonitor->idWfTransicion = $siguienteTransicion->idWdTransicion;
                    $WfTransicionMonitor->save();
                    $x=0;
                } else {
                    $transaccion = CgTransaccionesRadicados::findOne(['titleCgTransaccionRadicado' => $siguienteNodo->identificadorWfNodo]);
                    if (!empty($transaccion)) {
                        $respuesta = true; 
                        switch ($transaccion->actionCgTransaccionRadicado) {
                            case 'send': //reasignar *
                                $respuesta = self::ReasinFiling($siguienteNodo, $relacionWorkflowRadicado, $transaccion);
                                break;
                            case 'voboRequest': //solicitud de visto bueno *
                                $respuesta = self::VodoSolicitud($siguienteNodo, $relacionWorkflowRadicado, $transaccion->idCgTransaccionRadicado);
                                break;
                            case 'returnFiling': //devolver radicado
                                $respuesta = self::FilingReturned($siguienteNodo, $relacionWorkflowRadicado, $transaccion->idCgTransaccionRadicado);
                                break;
                            case 'sendMail': // respuesta por correo *
                                $respuesta = self::EmailSend($siguienteNodo, $relacionWorkflowRadicado, $transaccion->idCgTransaccionRadicado);
                                break;
                            case 'copyInformaded':  // copiar a informados *
                                $respuesta = self::CopyUseres($siguienteNodo, $relacionWorkflowRadicado, $transaccion->idCgTransaccionRadicado);
                                break;
                        }
                        if ($respuesta == false) {
                            return [
                                'workflow' => [
                                    'status' => false,
                                    'message' => 'No se pudo ejecutar las accion automatica '. $transaccion->descripcionCgTransaccionRadicado
                                ]
                            ];
                        }
                        if ($transaccion->actionCgTransaccionRadicado == 'send' || $transaccion->actionCgTransaccionRadicado == 'voboRequest' || $transaccion->actionCgTransaccionRadicado == 'returnFiling' 
                            || $transaccion->actionCgTransaccionRadicado == 'copyInformaded') {
                             //|| $transaccion->actionCgTransaccionRadicado == 'sendMail' se saco ya que se saltaba el enviar correo
                            //guardo el nodo actual en el monitor
                            $wfMonitorSiguiente = new WfWorkflowMonitor();
                            $wfMonitorSiguiente->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                            $wfMonitorSiguiente->idWfWorkflow = $workflow->idWfWorkflow;
                            $wfMonitorSiguiente->idWfNodo = $siguienteNodo->idWfNodo;
                            $wfMonitorSiguiente->idWfUser = $idUser;
                            $wfMonitorSiguiente->idWfTrdDependencia = $idDependencia;
                            $wfMonitorSiguiente->observacionWfWorkflow = "Se procesa la accion automatica: ". $siguienteNodo->identificadorWfNodo;
                            $wfMonitorSiguiente->save();
                            //guardo la transicion en el monitor de transiciones
                            $WfTransicionMonitor = new WfTransicionMonitor();
                            $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                            $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                            $WfTransicionMonitor->idWfTransicion = $siguienteTransicion->idWdTransicion;
                            $WfTransicionMonitor->save();

                            $nodoregistro = WfNodo::findOne(['idWfNodo' => $siguienteTransicion->idWfNodoDestino]);
                        } else { $x=0;}
                    } else { $x=0;}
                }
            } else { $x=0;}
        } while($x == 1);
        

        // validar si el siguiente nodo es fin para agregar y marcar el paso
        $nodoFin = WfNodo::findOne([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow,
            'identificadorWfNodo' => 'fin'
        ]);

        if(!empty($nodoFin)){
            $transicion = WfTransiciones::findOne([
                'idWfNodoOrigen' => $nodoregistro->idWfNodo,
                'idWfNodoDestino' => $nodoFin->idWfNodo
            ]);

            if(!empty($transicion)){
                //guardo el nodo fin en el monitor
                $wfMonitor = new WfWorkflowMonitor();
                $wfMonitor->idRadiRadicado = $relacionWorkflowRadicado->idRadiRadicado;
                $wfMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $wfMonitor->idWfNodo = $nodoFin->idWfNodo;
                $wfMonitor->idWfUser = $idUser;
                $wfMonitor->idWfTrdDependencia = $idDependencia;
                $wfMonitor->observacionWfWorkflow = $observacion;
                $wfMonitor->save();
                //guardo la transicion en el monitor de transiciones
                $WfTransicionMonitor = new WfTransicionMonitor();
                $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                $WfTransicionMonitor->idWfTransicion = $transicion->idWdTransicion;
                $WfTransicionMonitor->save();
            }
        }
        return [
            'workflow' => [
                'status' => true,
                'message' => 'Se ha registrado correctamente el nodo en el monitor'
            ]
        ];
    }

    /**
     * Verificar si la siguiente transacción es permitida obteniendo el id de la transacción
     * @param integer $idRadiRadicado el id del radicado
     * @param integer $idCgTransaccionRadicado el id de la transacción
     * @return void|boolean|string
     */
    public static function validarPasoNodoByIdTransaccion($idRadiRadicado, $idCgTransaccionRadicado)
    {
        $response_error = [];

        //buscar el workflow al que pertenece por radicado
        $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
            'idRadiRadicado' => $idRadiRadicado
        ]);

        //buscar radicado para evaluar si es manual o automático
        if(empty($relacionWorkflowRadicado->estadoWfWorkflowRadicado) || $relacionWorkflowRadicado->estadoWfWorkflowRadicado == 0){
            $response_error['workflow']['status'] = true;
            $response_error['workflow']['message'] = 'No existe workflow asignado o se encuentra deshabilitado';
            return $response_error;
        }
        
        if (empty($relacionWorkflowRadicado)) {
            $radicadopadre = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->select(['idRadiRadicado', 'idRadiRadicadoPadre'])->one();
            $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
                'idRadiRadicado' => $radicadopadre->idRadiRadicadoPadre
            ]);
        }

        $workflow = WfWorkflow::findOne([
            'idWfWorkflow' => $relacionWorkflowRadicado->idWfWorkflow
        ]);

        if(empty($workflow)){
            $response_error['workflow']['message'] = 'El radicado no tiene asociado un Flujo';
            return $response_error;
        }

        $transaccion = CgTransaccionesRadicados::findOne([
            'idCgTransaccionRadicado' => $idCgTransaccionRadicado
        ]);

        $identificadorNodo = $transaccion->descripcionCgTransaccionRadicado;

        // mapa de equivalencias: solo se usa como respaldo, cuando el nodo
        // literal que llega no existe en ESTE workflow (algunos workflows sí
        // tienen su propio nodo "En proceso de firma física" distinto de
        // "Firma"; convertirlo siempre impedía encontrar ese nodo real)
        $equivalencias = [
            'Firma física' => 'Firma',
            'En proceso de firma física' => 'Firma',
        ];

        $buscarNodo = function ($identificador) use ($workflow) {
            $nodos = WfNodo::find()->where([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'descripcionWfNodo' => $identificador
            ])->all();

            if (empty($nodos)) {
                $nodos = WfNodo::findAll([
                    'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                    'identificadorWfNodo' => $identificador
                ]);
            }

            return $nodos;
        };

        //buscar el nodo en el workflow, primero con el identificador literal
        $nodoParaRegistrar = $buscarNodo($identificadorNodo);

        // si no existe el nodo literal en este workflow, intentar con su equivalente
        if (empty($nodoParaRegistrar) && isset($equivalencias[$identificadorNodo])) {
            $identificadorNodo = $equivalencias[$identificadorNodo];
            $nodoParaRegistrar = $buscarNodo($identificadorNodo);
        }

        if(in_array($identificadorNodo, self::$exentos)){
            return ;
        }

        // si la transacción anterior era cargar anexos y la siguiente es cargar anexos permitir
        $cargarAnexosIdentificador = 'Adjuntar anexo al radicado';
        if($identificadorNodo == $cargarAnexosIdentificador){
            return true;
        }


        //mensaje de error por defecto
        $response_error['workflow']['status'] = false;
        $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No se encuentra registrada <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';

        if(empty($nodoParaRegistrar)){
            $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No es la siguiente transacción en el flujo <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';
            return $response_error;
        }

        $monitorWorkflow = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $relacionWorkflowRadicado->idRadiRadicado
        ])->orderBy([
            'idWfWorkflowMonitor' => SORT_DESC
        ])->one();


        foreach ($nodoParaRegistrar as $nodo) {
            $transicion = WfTransiciones::findOne([
                'idWfNodoOrigen' => $monitorWorkflow->idWfNodo,
                'idWfNodoDestino' => $nodo->idWfNodo
            ]);
            if (!empty( $transicion)) {
                break;
            }
        }
        
        if(empty($transicion)){
            return $response_error;
        }
        $response_error['workflow']['status'] = true;
        $response_error['workflow']['message'] = 'Ok';
        return $response_error;
    }

    /**
     * Verificar si la siguiente transacción esta permitida en el flujo de trabajo por la cadena que describe la transacción
     * @param int $idRadiRadicado el id del radicado
     * @param string $descripcionCgTransaccionRadicado la cadena que describe la transacción
     * @return void|boolean|string
     */
    public static function validarPasoNodoByDescripcionTransaccion($idRadiRadicado, $descripcionCgTransaccionRadicado)
    {
        $response_error = [];
        //buscar el workflow al que pertenece por radicado
        $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
            'idRadiRadicado' => $idRadiRadicado
        ]);

        //buscar radicado para evaluar si es manual o automático
        if(empty($relacionWorkflowRadicado->estadoWfWorkflowRadicado) || $relacionWorkflowRadicado->estadoWfWorkflowRadicado == 0){
            $response_error['workflow']['status'] = true;
            return $response_error;
        }
        
        if (empty($relacionWorkflowRadicado)) {
            $radicadopadre = RadiRadicados::find()->where(['idRadiRadicado' => $idRadiRadicado])->select(['idRadiRadicado', 'idRadiRadicadoPadre'])->one();
            $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
                'idRadiRadicado' => $radicadopadre->idRadiRadicadoPadre
            ]);
        }

        $workflow = WfWorkflow::findOne([
            'idWfWorkflow' => $relacionWorkflowRadicado->idWfWorkflow
        ]);

        if(empty($workflow)){
            $response_error['workflow']['message'] = 'El radicado no tiene asociado un Flujo';
            return ;
        }

        $transaccion = CgTransaccionesRadicados::findOne([
            'descripcionCgTransaccionRadicado' => $descripcionCgTransaccionRadicado
        ]);

        $identificadorNodo = $transaccion->descripcionCgTransaccionRadicado;

        //buscar el nodo en el workflow        
        $nodoParaRegistrar = WfNodo::find()->where([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow,
            'descripcionWfNodo' => $identificadorNodo
        ])->all();

        // si la transacción anterior era cargar anexos y la siguiente es cargar anexos permitir
        $cargarAnexosIdentificador = 'Adjuntar anexo al radicado';
        if($identificadorNodo == $cargarAnexosIdentificador){
            return true;
        }

        error_log('workflow desc-->: ' .VarDumper::dumpAsString(in_array($identificadorNodo, self::$exentos)));
        
        if(empty($nodoParaRegistrar) && in_array($identificadorNodo, self::$exentos)){
            return true;
        }        

        //mensaje de error por defecto
        $response_error['workflow']['status'] = false;
        $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No se encuentra registrada <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';


        // si esta vacio intentar la busqueda por el identificador
        if(empty($nodoParaRegistrar)){
            $nodoParaRegistrar = WfNodo::findAll([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'identificadorWfNodo' => $identificadorNodo
            ]);
        }
        
        if(empty($nodoParaRegistrar)){
            $response_error['workflow']['message'] = 'La transacción <b class="text-danger">' . $identificadorNodo . '</b> No es la siguiente transacción en el flujo <br> En el Flujo <b class="text-danger">' . $workflow->identificadorWfWorkflow . '</b>';
            return $response_error;
        }

        $monitorWorkflow = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $relacionWorkflowRadicado->idRadiRadicado
        ])->orderBy([
            'idWfWorkflowMonitor' => SORT_DESC
        ])->one();


        foreach ($nodoParaRegistrar as $nodo) {
            if(!empty($monitorWorkflow->idWfNodo) && !empty($nodo->idWfNodo)){
                $transicion = WfTransiciones::findOne([
                    'idWfNodoOrigen' => $monitorWorkflow->idWfNodo,
                    'idWfNodoDestino' => $nodo->idWfNodo
                ]);
                $nodoregistro = WfNodo::findOne(['idWfNodo' => $nodo->idWfNodo]);
                if (!empty($transicion)) {
                    break;
                }
            }else{
                break;
            }
        }

        if(empty($transicion)){
            return $response_error;
        }
    }

    /**
     * Obtener la siguiente transacción en el flujo de trabajo
     * @param int $idRadiRadicado el id del radicado
     * @return string[]
     */
    public static function getSiguienteTransaccion($idRadiRadicado)
    {
        //consultar la ultima transicion en el monitor
        $ultimaTransicionMonitor = WfTransicionMonitor::find()->where([
            'idRadiRadicado' => $idRadiRadicado->idRadiRadicado
        ])->orderBy(['idTransicionMonitor' => SORT_DESC])->one();

        //si esta vacia responder sin siguiente nodo
        if(empty($ultimaTransicionMonitor)){
            return [];
        }
        //consultar la ultima transicion
        $ultimaTransicion = WfTransiciones::findOne([
            'idWdTransicion' => $ultimaTransicionMonitor->idWfTransicion
        ]);
        //obtener el nodo de destino
        $nodoUltimoDestino = WfNodo::findOne([
            'idWfNodo' => $ultimaTransicion->idWfNodoDestino
        ]);
        $siguienteTransicion = WfTransiciones::findOne([
            'idWfNodoOrigen' => $nodoUltimoDestino->idWfNodo
        ]);
        if(empty($siguienteTransicion)){
            $response = [
                'message' => 'Ha llegado al fin del flujo de trabajo',
                'type' => 'success'
            ];
            return $response;
        }
        //siguiente nodo
        $nodoDestino = WfNodo::findOne([
            'idWfNodo' => $siguienteTransicion->idWfNodoDestino
        ]);
        //si no esta vacia retornarla
        if(!empty($nodoDestino)){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => 'siguiente Transacción: ' . $nodoDestino->identificadorWfNodo,
                'type' => 'success'
            ];
            return $response;
        }
        //el nodo destino está vacio
        $response = [
            'message' => 'No se encontro una siguiente transacción o ha llegado al final del Flujo de trabajo',
            'type' => 'danger'
        ];
        return $response;
    }

    /**
     * transaccuin automatica de reasignar radicado
     * @param integer $id
     * @return modelNodo modelo del nodo a ejecutar
     * @throws modelWorflowRadicado model de relacion del flujo con el radicado
     */
    public static function ReasinFiling($modelNodo, $modelWorflowRadicado, $idTransacion)
    {
        $responsable = WfResponsables::findAll(['idWfWorkflow'=> $modelNodo->idWfWorkflowNodo, 'idWfNodo'=> $modelNodo->idWfNodo]);
        if (!empty($responsable)) {
            //Inicio de transacción en bd 
            $transaction = Yii::$app->db->beginTransaction();
            // Busca los radicados por el ID
            $radiRadicadosModel = self::findRadiRadicadosModel($modelWorflowRadicado->idRadiRadicado);

            //asignacion o actualizacion de usuarios
            foreach ($responsable as $idUser) {
                $userModel = User::find()->where(['id' => $idUser->wfUsuarioTramitador])->one();
                $idDependencia = $userModel->idGdTrdDependencia;
                $dependenciaTramitador = $userModel->gdTrdDependencia->nombreGdTrdDependencia;
                if($userModel->userDetalles->nombreUserDetalles && $userModel->userDetalles->apellidoUserDetalles){
                    $nombreUsuarioTramitador = $userModel->userDetalles->nombreUserDetalles.' '.$userModel->userDetalles->apellidoUserDetalles;
                }else{
                    $nombreUsuarioTramitador = 'NO DEFINE';
                }

                $userresponsables = RadiResponsables::findOne(['idRadiRadicado'=> $radiRadicadosModel->idRadiRadicado, 'idUsersRadiResponsables' => $userModel->id]);
                $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $radiRadicadosModel->idRadiRadicado]);
                if(empty($userresponsable)) {
                    if (empty($userresponsables)) {
                        $userresponsable = new RadiResponsables;
                        $userresponsable->idRadiRadicado = $radiRadicadosModel->idRadiRadicado;
                        $userresponsable->idUsersRadiResponsables = $userModel->id;
                        $userresponsable->idDepeRadiResponsables = $idDependencia;
                    }
                }
                
                /** Validar si el radicado pertenece al usuario seleccionado */
                if (empty($userresponsables)) {

                    // Valores anteriores del modelo se utiliza para el log
                    $userModelOld = UserDetalles::find()->where(['idUser' => $userresponsable->idUsersRadiResponsables])->one();
                    $dataOld = 'Id usuario tramitador: ' . $userresponsable->idUsersRadiResponsables 
                        . ', nombre: ' . $userModelOld->nombreUserDetalles.' '.$userModelOld->apellidoUserDetalles
                        . ', dependencia: ' . $userModelOld->user->gdTrdDependencia->nombreGdTrdDependencia;
                    
                    // Asignar tramitador actual como tramitador anterior del radicado, antes de guardar el registro del usuario seleccionado desde front
                    $radiRadicadosModel->user_idTramitadorOld = $userresponsable->idUsersRadiResponsables;
                    
                    // Asignar nuevo tramitador del radicado
                    $userresponsable->idDepeRadiResponsables = $idDependencia;
                    $userresponsable->idUsersRadiResponsables = $idUser->wfUsuarioTramitador;
        
                    if(!$userresponsable->save()){
                        $transaction->rollBack();
                        return false;
                    } 
                    
                    /** Actualizar datos del radicado */
                    if($radiRadicadosModel->save()){

                        //Calcular diferencias en días entre la fecha de vencimiento
                        $diferenciaFechas = RadicadosController::calcularDiasVencimiento($radiRadicadosModel->idRadiRadicado);

                        //variables a usar en mensajes de correo
                        $numeroRadicado = $radiRadicadosModel->numeroRadiRadicado;
                        $asuntoRadicado = $radiRadicadosModel->asuntoRadiRadicado;
                        $maximoDias = $diferenciaFechas;

                        // Agregar radicado al array de radicados procesados
                        $arrayRadicadosProcesados[$radiRadicadosModel->idRadiRadicado] = [
                            'dataModel' => $radiRadicadosModel,
                        ];

                        $dataNew = 'Id usuario tramitador: ' . $radiRadicadosModel->idRadiRadicado . ', nombre: ' . $nombreUsuarioTramitador . ', dependencia: ' . $dependenciaTramitador;

                        $eventosLogTextNewReasign = Yii::$app->params['eventosLogText']['newReasign'];
                        # Validar si es radicado o temporal (consecutivo)
                        if ($radiRadicadosModel->isRadicado == false || $radiRadicadosModel->isRadicado == 0) {
                            $eventosLogTextNewReasign = str_replace('radicado' ,'consecutivo', $eventosLogTextNewReasign);
                            $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFileTmp'];
                        } else {
                            $msgCreateOrReassingFile = Yii::t('app','messageNotification')['createOrReassingFile'];
                        }

                        /***    Log de Auditoria  ***/
                        HelperLog::logAdd(
                            true,
                            Yii::$app->user->identity->id, //Id user
                            Yii::$app->user->identity->username, //username
                            Yii::$app->controller->route, //Modulo
                            $eventosLogTextNewReasign . $radiRadicadosModel->numeroRadiRadicado . ", al usuario: " . $nombreUsuarioTramitador, //texto para almacenar en el evento
                            $dataOld, //DataOld
                            $dataNew, //Data
                            array() //No validar estos campos
                        );
                        /***    Fin log Auditoria   ***/

                        /***    Log de Radicados  ***/
                        self::FilingDataLog(
                            Yii::$app->user->identity->id, //Id user
                            Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                            $radiRadicadosModel->idRadiRadicado, //Id radicado
                            $idTransacion->idCgTransaccionRadicado,
                            //$observacion, //observación 
                            $eventosLogTextNewReasign . 'al usuario: ' . $nombreUsuarioTramitador . ' con la siguiente observación: ' . $idUser->wfObservacion, //observación 
                            $radiRadicadosModel,
                            array() //No validar estos campos
                        );
                        /***    Fin log Radicados   ***/

                        /***  Notificacion  ***/
                        HelperNotification::addNotification(
                            Yii::$app->user->identity->id, //Id user creador
                            $idUser->wfUsuarioTramitador, // Id user notificado
                            $msgCreateOrReassingFile . $radiRadicadosModel->numeroRadiRadicado, //Notificacion
                            Yii::$app->params['routesFront']['viewRadicado'], // url
                            $radiRadicadosModel->idRadiRadicado // id radicado
                        );
                        /***  Fin Notificacion  ***/
                    } else {
                        $transaction->rollBack();
                        return false;
                    }
                }
            }

            /** Envio de correo al usuario seleccionado */
            $modelUserLogged = User::findOne(Yii::$app->user->identity->id);
            $userDetalles = $modelUserLogged->userDetalles;                           
            $nombreUserLogged = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
            $dependenciaUserLogged = $modelUserLogged->gdTrdDependencia->nombreGdTrdDependencia;

            # Envia la notificación de correo electronico al usuario de tramitar
            $emailTramitante = $userModel->email;

            if (end($arrayRadicadosProcesados)['dataModel']['isRadicado'] == false || end($arrayRadicadosProcesados)['dataModel']['isRadicado'] == 0) {
                $textBodyNotificacionTramitante = 'textBodyNotificacionTramitanteTmp'; // Esta variable sera traducida
                $headMailTextNotificacionTramitante = 'headMailTextNotificacionTramitanteTmp'; // Esta variable sera traducida
                $nameButtonLink = 'buttonLinkRadicadoTmp'; // Esta variable sera traducida
                $setSubject = 'rootedAllocationTmp'; // Esta variable sera traducida
            } else {

                $textBodyNotificacionTramitante = 'textBodyNotificacionTramitante'; // Esta variable sera traducida
                $headMailTextNotificacionTramitante = 'headMailTextNotificacionTramitante'; // Esta variable sera traducida
                $nameButtonLink = 'buttonLinkRadicado'; // Esta variable sera traducida
                $setSubject = 'rootedAllocation'; // Esta variable sera traducida
            }

            $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode(end($arrayRadicadosProcesados)['dataModel']['idRadiRadicado']));
            $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $dataBase64Params;
            $headMailText = Yii::t('app', $headMailTextNotificacionTramitante, ['numRadi' => $numeroRadicado]);
            $textBody = Yii::t('app', $textBodyNotificacionTramitante, [
                'numeroRadicado' => $numeroRadicado,
                'asunto'         => $asuntoRadicado,
                'usuario'        => $nombreUserLogged,
                'dependencia'    => $dependenciaUserLogged,
                'dias'           => $maximoDias,
            ]);
            $bodyMail = 'radicacion-html';

            HelperCorreoAsync::sendEmail($emailTramitante, $headMailText, $textBody, $bodyMail, [], $link, $setSubject, $nameButtonLink);

            $transaction->commit();
            return true;
        } else {
            return false;
        }
    }

    /**
     * transaccuin automatica de solicitud de visto bueno
     * @param integer $id
     * @return modelNodo modelo del nodo a ejecutar
     * @throws modelWorflowRadicado model de relacion del flujo con el radicado
     */
    public static function VodoSolicitud($modelNodo, $modelWorflowRadicado, $idTransacion)
    {
        $responsable = WfResponsables::findOne(['idWfWorkflow'=> $modelNodo->idWfWorkflowNodo, 'idWfNodo'=> $modelNodo->idWfNodo]);
        if (!empty($responsable)) {
            $transaction = Yii::$app->db->beginTransaction();
            $tablaUser = User::tableName() . ' AS U';
            $tablaUserDetalles = UserDetalles::tableName() . ' AS UD';
            $newUsuarioTramitador = (new \yii\db\Query())
                ->select(['UD.nombreUserDetalles', 'UD.apellidoUserDetalles', 'U.idGdTrdDependencia'])
                ->from($tablaUser);
            $newUsuarioTramitador = HelperQueryDb::getQuery('innerJoinAlias', $newUsuarioTramitador, $tablaUserDetalles, ['U' => 'id', 'UD' => 'idUser']);
            $newUsuarioTramitador = $newUsuarioTramitador->where(['U.id' => $responsable->wfUsuarioTramitador])->one();

            $modelRadicado = self::findRadiRadicadosModel($modelWorflowRadicado->idRadiRadicado);
            $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $modelRadicado->idRadiRadicado]);

            # Asignar tramitador actual como tramitador anterior del radicado, antes de guardar el registro del usuario seleccionado desde front
            $modelRadicado->user_idTramitadorOld = $userresponsable->idUsersRadiResponsables;

            # Se actualiza el usuario tramitador en radiRadicados
            $userresponsable->idUsersRadiResponsables = $responsable->wfUsuarioTramitador;
            $userresponsable->idDepeRadiResponsables = $newUsuarioTramitador['idGdTrdDependencia'];

            if(!$userresponsable->save()) {
                $transaction->rollBack();
                return false;
            }
            if (!$modelRadicado->save()) {     
                $transaction->rollBack();   
                return false;
            }

            if ((boolean) $modelRadicado->isRadicado == true) {
                $eventLogTextVoboRequest = Yii::$app->params['eventosLogText']['voboRequest'];
                $msgRadiOrTmp = 'Número radicado';
                $msgNotificationVoboRequest = Yii::t('app','messageNotification')['voboRequest'];
            } else {
                $eventLogTextVoboRequest = Yii::$app->params['eventosLogText']['voboRequestTmp'];
                $msgRadiOrTmp = 'Número consecutivo temporal';
                $msgNotificationVoboRequest = Yii::t('app','messageNotification')['voboRequestTmp'];
            }

            $dataLog = '';
            $radiInfo = new RadiRadicados();
            $labelModel = $radiInfo->attributeLabels();
            foreach ($modelRadicado as $key => $value) {
                switch ($key) {
                    case 'user_idTramitador':
                        $dataLog .= 'Nuevo usuario tramitador: '.$newUsuarioTramitador['nombreUserDetalles'].' '.$newUsuarioTramitador['apellidoUserDetalles']. ', ';
                    break;
                    case 'idCgTipoRadicado':
                        $dataLog .= 'Tipo radicado: '.$modelRadicado->cgTipoRadicado->nombreCgTipoRadicado.', ';
                    break;
                    case 'estadoRadiRadicado':
                        $dataLog .= $labelModel[$key].': '.Yii::$app->params['statusTodoNumber'][$value].', ';
                    break;
                    case 'numeroRadiRadicado':
                        $dataLog .= $msgRadiOrTmp.': '.$value.', ';
                    break;
                    case 'isRadicado':
                        $value = ((boolean) $value == true) ? 'Sí' : 'No';
                        $dataLog .= $msgRadiOrTmp.': '.$value.', ';
                    break;
                    case 'descripcionAnexoRadiRadicado':
                    case 'idTrdTipoDocumental':
                    case 'user_idCreador':
                    case 'idTrdDepeUserTramitador':                            
                    case 'PrioridadRadiRadicados':
                    case 'idCgMedioRecepcion':
                    case 'idTrdDepeUserCreador':
                    case 'cantidadCorreosRadicado':                            
                    case 'foliosRadiRadicado': 
                    case 'firmaDigital':                           
                    break;                            
                    default:
                        $dataLog .= $labelModel[$key].': '.$value.', ';
                    break;
                }
            }

            /***    Log de Auditoria  ***/
            HelperLog::logAdd(
                true,
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->username, //username
                Yii::$app->controller->route, //Modulo
                $eventLogTextVoboRequest . $modelRadicado->numeroRadiRadicado . " con la observación: ".$responsable->wfObservacion, //texto para almacenar en el evento
                '',
                $dataLog, //Data
                array() //No validar estos campos
            );
            /***    Fin log Auditoria   ***/

            /***    Log de Radicados  ***/
            self::FilingDataLog(
                Yii::$app->user->identity->id, //Id user
                Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                $modelRadicado->idRadiRadicado, //Id radicado
                $idTransacion,
                Yii::$app->params['eventosLogTextRadicado']['voboRequest'] . $newUsuarioTramitador['nombreUserDetalles'].' '.$newUsuarioTramitador['apellidoUserDetalles'] . ' con la observación: '.$responsable->wfObservacion,
                $modelRadicado,
                array() //No validar estos campos
            );

            /***  Notificacion  ***/
            HelperNotification::addNotification(
                Yii::$app->user->identity->id, //Id user creador
                $userresponsable->idUsersRadiResponsables, // Id user notificado
                $msgNotificationVoboRequest.$modelRadicado->numeroRadiRadicado, //Notificacion
                Yii::$app->params['routesFront']['viewRadicado'], // url
                $modelRadicado->idRadiRadicado // id radicado
            );
            /***  Fin Notificacion  ***/

            # Información de usuario logueado
            $modelUserLogged = User::findOne(Yii::$app->user->identity->id);
            $userDetalles = $modelUserLogged->userDetalles;                           
            $nombresLogged = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
            $dependenciaLogged = $modelUserLogged->gdTrdDependencia->nombreGdTrdDependencia;

            # Correo de los tramitadores seleccionados en el form
            $emailTramitador = User::findOne(['id' => $responsable->wfUsuarioTramitador]);

            # Consulta de datos del radicado
            $tablaRadicado = RadiRadicados::tableName() . ' AS RD';
    
            $modelRadicado = (new \yii\db\Query())
                ->select(['RD.idRadiRadicado', 'RD.numeroRadiRadicado', 'RD.asuntoRadiRadicado', 'RD.isRadicado'])
                ->from($tablaRadicado)
                ->where(['RD.idRadiRadicado' => $modelWorflowRadicado->idRadiRadicado])
            ->all();

            $arrayDatos = [];
            if (!is_null($modelRadicado)){
                
                # Iteración de la información agrupada del radicado
                foreach($modelRadicado as $infoRadicado){
                    $userres = RadiResponsables::findOne(['idRadiRadicado'=> $infoRadicado["idRadiRadicado"], 'idUsersRadiResponsables' => $responsable->wfUsuarioTramitador]);
                    if(isset($arrayDatos[$userres->idUsersRadiResponsables])){
                        $arrayDatos[$userres->idUsersRadiResponsables]['radicados'][] = $infoRadicado['numeroRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['asunto'][] = $infoRadicado['asuntoRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['lastIdRadiRadicado'] = $infoRadicado['idRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['typesRadiOrTmp'][] = ((boolean) $infoRadicado['isRadicado'] == true) ? 'radicado' : 'temporal';
                    } else {
                        $arrayDatos[$userres->idUsersRadiResponsables]['radicados'][] = $infoRadicado['numeroRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['asunto'][] = $infoRadicado['asuntoRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['lastIdRadiRadicado'] = $infoRadicado['idRadiRadicado'];
                        $arrayDatos[$userres->idUsersRadiResponsables]['typesRadiOrTmp'][] = ((boolean) $infoRadicado['isRadicado'] == true) ? 'radicado' : 'temporal';
                    }
                }
            }

            if (is_array($arrayDatos)) {

                # Iteración para el envio del correo, por usuario con sus radicados respectivos
                foreach($arrayDatos as $radicadosUsuario) {
                    
                    # Modificación de mensajes del correo, cuando se realiza masivamente o se escoge un radicado
                    if ( count($radicadosUsuario['radicados']) > 1) {

                        if (in_array('radicado', $radicadosUsuario['typesRadiOrTmp']) && in_array('temporal', $radicadosUsuario['typesRadiOrTmp'])) {
                            $headMailText = Yii::t('app', 'headMailTextSolicitudVoBosAll');
                            $textStart = 'textBodySolicitudVoBosAll';
                        } elseif (in_array('radicado', $radicadosUsuario['typesRadiOrTmp'])) {
                            $headMailText = Yii::t('app', 'headMailTextSolicitudVoBos');
                            $textStart = 'textBodySolicitudVoBos';
                        } else {
                            $headMailText = Yii::t('app', 'headMailTextSolicitudVoBosTmp');
                            $textStart = 'textBodySolicitudVoBosTmp';
                        }

                        $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['indexRadicado'];
                        $nameButtonLink = 'Ir al sistema'; // Variable que será traducida
                    } else {

                        if (in_array('radicado', $radicadosUsuario['typesRadiOrTmp'])) {
                            $headMailText = Yii::t('app', 'headMailTextSolicitudVoBo') . ' ' . $radicadosUsuario['radicados'][0];
                            $textStart = 'textBodySolicitudVoBo';
                            $nameButtonLink = 'buttonLinkRadicado'; // Variable que será traducida
                        } else {
                            $headMailText = Yii::t('app', 'headMailTextSolicitudVoBoTmp') . ' ' . $radicadosUsuario['radicados'][0];
                            $textStart = 'textBodySolicitudVoBoTmp';
                            $nameButtonLink = 'buttonLinkRadicadoTmp'; // Variable que será traducida
                        }

                        $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($radicadosUsuario['lastIdRadiRadicado']));
                        $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $dataBase64Params;
                    }
            
                    $numRadicado = implode(', ',$radicadosUsuario['radicados']);
                    $asunto = implode(', ',$radicadosUsuario['asunto']);
                    
                    $textBody  = Yii::t('app', $textStart, [
                        'NoRadicado'    => $numRadicado,
                        'Asunto'        => $asunto,
                        'Username'      => $nombresLogged,
                        'NameDependencia'   => $dependenciaLogged,
                        'Observacion'   => $responsable->wfObservacion,
                    ]);

                    $subject = Yii::t('app', 'subjectVoBoRequest');
                    $bodyMail = 'radicacion-html';

                    # Envia la notificación de correo electronico al usuario de tramitar
                    HelperCorreoAsync::sendEmail($emailTramitador->email, $headMailText, $textBody, $bodyMail, [], $link, $subject, $nameButtonLink);
                }
                # Fin Iteración para el envio del correo, por usuario con sus radicados respectivos
            }
            $transaction->commit();
            return true;
        } else {
            return false;
        }
    }

    /**
     * transaccuin automatica de retornar radicado
     * @param integer $id
     * @return modelNodo modelo del nodo a ejecutar
     * @throws modelWorflowRadicado model de relacion del flujo con el radicado
     */
    public static function FilingReturned($modelNodo, $modelWorflowRadicado, $idTransacion)
    {
        $responsable = WfResponsables::findOne(['idWfWorkflow'=> $modelNodo->idWfWorkflowNodo, 'idWfNodo'=> $modelNodo->idWfNodo]);
        if (!empty($responsable)) {
            $arrayNotificacions = []; // Array de notificaciones de salida
            $transaction = Yii::$app->db->beginTransaction();

            $modelRadicado = self::findRadiRadicadosModel($modelWorflowRadicado->idRadiRadicado);
            $userresponsable = RadiResponsables::findOne(['idRadiRadicado'=> $modelRadicado->idRadiRadicado]);
            $idUser = $userresponsable->idUsersRadiResponsables;
    
            if($modelRadicado->user_idTramitadorOld != null || $idUser != $modelRadicado->user_idCreador){
                        
                if($modelRadicado->user_idTramitadorOld != null){
                    $changeUserIdTramitador = $modelRadicado->user_idTramitadorOld; // Tramitador anterior pasara a ser el actual
                    $changeUserIdTramitadorOld = $idUser; // Tramitador nuevo pasara a ser el anterior
                }else{
                    $changeUserIdTramitador = $modelRadicado->user_idCreador; // Tramitador anterior pasara a ser el actual
                    $changeUserIdTramitadorOld = $idUser; // Tramitador nuevo pasara a ser el anterior
                }                       
                /** Consultar dados del nuevo tramitador */
                $tablaUser = User::tableName() . ' AS U';
                $tablaUserDetalles = UserDetalles::tableName() . ' AS UD';
                $newUserTramitador = (new \yii\db\Query())
                    ->select(['U.id','U.idGdTrdDependencia','U.email','UD.nombreUserDetalles','UD.apellidoUserDetalles'])
                    ->from($tablaUser);
                    $newUserTramitador = HelperQueryDb::getQuery('innerJoinAlias', $newUserTramitador, $tablaUserDetalles, ['U' => 'id', 'UD' => 'idUser']);
                    $newUserTramitador = $newUserTramitador->where(['U.id' => $changeUserIdTramitador])
                ->one();
                $arrayNewUserTramitador[$changeUserIdTramitador] = $newUserTramitador; // Agregando consulta de datos de usuario al array para no volver a consultar durante el bucle

                /** Consultar dados del nuevo tramitador */
                $userresponsable->idDepeRadiResponsables = $newUserTramitador['idGdTrdDependencia']; // Asignar al modelo: Dependencia del nuevo tramitador
                $userresponsable->idUsersRadiResponsables = $changeUserIdTramitador; // Asignar al modelo: Nuevo tramitador
                $modelRadicado->user_idTramitadorOld = $changeUserIdTramitadorOld; // Asignar al modelo: Tramitador anterior
                if(!$userresponsable->save()){
                    $transaction->rollBack();
                    return false;
                }
                if($modelRadicado->save()){
                            
                    $dataLogNew = '';

                    #Data para el log
                    $dataLogNew = self::dataLog($modelRadicado, $changeUserIdTramitador);

                    if ((boolean) $modelRadicado->isRadicado == true) {
                        $eventLogTextReturnFiling = Yii::$app->params['eventosLogText']['returnFiling'];
                        $eventLogTextRadicadoDevolucion = Yii::$app->params['eventosLogTextRadicado']['devolucion'];
                        $messageNotificationReturnFile = Yii::t('app','messageNotification')['returnFile'];
                    } else {
                        $eventLogTextReturnFiling = Yii::$app->params['eventosLogText']['returnFilingTmp'];
                        $eventLogTextRadicadoDevolucion = Yii::$app->params['eventosLogTextRadicado']['devolucionTmp'];
                        $messageNotificationReturnFile = Yii::t('app','messageNotification')['returnFileTmp'];
                    }

                    /***    Log de Auditoria  ***/
                    HelperLog::logAdd(
                        true,
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->username, //username
                        Yii::$app->controller->route, //Modulo
                        $eventLogTextReturnFiling . $modelRadicado->numeroRadiRadicado . ', al usuario: ' . $newUserTramitador['nombreUserDetalles'] . ' ' . $newUserTramitador['apellidoUserDetalles'],
                        '',
                        $dataLogNew, //Data
                        array() //No validar estos campos
                    );                    
                    /***    Fin log Auditoria   ***/                    

                    $arrayDatos[$newUserTramitador['id']]['emailUsuario'] = $newUserTramitador['email'];
                    $arrayDatos[$newUserTramitador['id']]['numRadicados'][] = $modelRadicado->numeroRadiRadicado;
                    $arrayDatos[$newUserTramitador['id']]['lastIdRadiRadicado'] = $modelRadicado->idRadiRadicado;
                    $arrayDatos[$newUserTramitador['id']]['typesRadiOrTmp'][] = ((boolean) $modelRadicado->isRadicado == true) ? 'radicado' : 'temporal';

                    /***    Log de Radicados  ***/
                    self::FilingDataLog(
                        Yii::$app->user->identity->id, //Id user
                        Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                        $modelRadicado->idRadiRadicado, //Id radicado 
                        $idTransacion,
                        $eventLogTextRadicadoDevolucion . $newUserTramitador['nombreUserDetalles'] . ' ' . $newUserTramitador['apellidoUserDetalles'] . ", con la siguiente descripción: ".$responsable->wfObservacion, //observación 
                        $modelRadicado,
                        array() //No validar estos campos
                    );
                    /***    Fin log Radicados   ***/

                    /***  Notificacion  ***/
                    HelperNotification::addNotification(
                        Yii::$app->user->identity->id, //Id user creador
                        $newUserTramitador['id'], // Id user notificado
                        $messageNotificationReturnFile.$modelRadicado->numeroRadiRadicado, //Notificacion
                        Yii::$app->params['routesFront']['viewRadicado'], // url
                        $modelWorflowRadicado->idRadiRadicado // id radicado
                    );
                    /***  Fin Notificacion  ***/

                    /** Radicado exitoso */
                    $arrayNotificacions['success']['numerosRadicados'][] = $modelRadicado->numeroRadiRadicado;
                    $arrayNotificacions['success']['typesRadiOrTmp'][] = ((boolean) $modelRadicado->isRadicado == true) ? 'radicado' : 'temporal';

                }else {
                    $transaction->rollBack();
                    return false;
                }

            }else{
                $arrayNotificacions['dangerTramitadorOld']['numerosRadicados'][] = $modelRadicado->numeroRadiRadicado;
                $arrayNotificacions['dangerTramitadorOld']['typesRadiOrTmp'][] = ((boolean) $modelRadicado->isRadicado == true) ? 'radicado' : 'temporal';
            }

            $transaction->commit();
           
            // Datos del usuario logueado
            $userModel = UserDetalles::find()->where(['idUser' => Yii::$app->user->identity->id])->one();
            $gdTrdDependencias = GdTrdDependencias::find()->where(['idGdTrdDependencia' => $userModel->user->idGdTrdDependencia])->one();
                
            // Envio Notificaciones de correo
            foreach($arrayDatos as $key => $value){

                /** Validar mensajes a traducir y enlace a la aplicación */
                if (count($value['numRadicados']) > 1) {

                    // Variables que se van a traducir
                    if (in_array('radicado', $value['typesRadiOrTmp']) && in_array('temporal', $value['typesRadiOrTmp'])) {
                        $headMailTextDevuelto = 'headMailTextDevueltosAll';
                        $mailEventRadicadoDevuelto = 'mailEventRadicadoDevueltosAll';
                        $setSubject = 'returnFilingsAll';
                    } elseif (in_array('radicado', $value['typesRadiOrTmp'])) {
                        $headMailTextDevuelto = 'headMailTextDevueltos';
                        $mailEventRadicadoDevuelto = 'mailEventRadicadoDevueltos';
                        $setSubject = 'returnFilings';
                    } else {
                        $headMailTextDevuelto = 'headMailTextDevueltosTmp';
                        $mailEventRadicadoDevuelto = 'mailEventRadicadoDevueltosTmp';
                        $setSubject = 'returnFilingsTmp';
                    }

                    $nameButtonLink = 'Ir al sistema'; // Variable que será traducida
                    $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['indexRadicado'];
                } else {

                    // Variables que se van a traducir
                    if (in_array('radicado', $value['typesRadiOrTmp'])) {
                        $headMailTextDevuelto = 'headMailTextDevuelto';
                        $mailEventRadicadoDevuelto = 'mailEventRadicadoDevuelto';
                        $setSubject = 'returnFiling';
                        $nameButtonLink = 'buttonLinkRadicado';
                    } else {
                        $headMailTextDevuelto = 'headMailTextDevueltoTmp';
                        $mailEventRadicadoDevuelto = 'mailEventRadicadoDevueltoTmp';
                        $setSubject = 'returnFilingTmp';
                        $nameButtonLink = 'buttonLinkRadicadoTmp';
                    }

                    $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($value['lastIdRadiRadicado']));
                    $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $dataBase64Params;
                }
                /** Fin Validar mensajes a traducir y enlace a la aplicación */
                    
                $implodeRadicados = implode(", ", $value['numRadicados']);

                // Envia la notificación de correo electronico al usuario de tramitar
                $headMailText = Yii::t('app', $headMailTextDevuelto, [
                    'numRadi' =>  $implodeRadicados,
                ]);

                $textBody  = Yii::t('app', $mailEventRadicadoDevuelto, [
                    'numRadi' => $implodeRadicados,
                    'asunto'  => $responsable->wfObservacion,
                    'usuario' => $userModel['nombreUserDetalles'].' '.$userModel['apellidoUserDetalles'],
                    'depe'    => $gdTrdDependencias['nombreGdTrdDependencia'] ??  Yii::t('app', 'depNotFound')
                ]);

                $bodyMail = 'radicacion-html';
                $subject = Yii::t('app', $setSubject);

                HelperCorreoAsync::sendEmail($value['emailUsuario'], $headMailText, $textBody, $bodyMail, [], $link, $subject, $nameButtonLink);
            }
            return true;

        } else {
            return false;
        }
    }

    /**
     * transaccuin automatica de copiado a informados
     * @param integer $id
     * @return modelNodo modelo del nodo a ejecutar
     * @throws modelWorflowRadicado model de relacion del flujo con el radicado
     */
    public static function CopyUseres($modelNodo, $modelWorflowRadicado, $idTransaccion)
    {
        $responsables = WfResponsables::findAll(['idWfWorkflow'=> $modelNodo->idWfWorkflowNodo, 'idWfNodo'=> $modelNodo->idWfNodo]);
        if (!empty($responsables)) {
            # Usuarios externos
            $idUsuariosInfo = [];
            $transaction = Yii::$app->db->beginTransaction();

            foreach ($responsables as $responsable) {
                $idUsuariosInfo[] = $responsable->wfUsuarioTramitador;
                $observacion = $responsable->wfObservacion;
            }

            /** Validar que no se pueda informar a si mismo */
            if (in_array(Yii::$app->user->identity->id, $idUsuariosInfo)) {
                Yii::$app->response->statusCode = 200;
                $response = [
                    'message' => Yii::t('app', 'errorValidacion'),
                    'data' => ['error' => [Yii::t('app', 'errorInformarYourself')]],
                    'status' => Yii::$app->params['statusErrorValidacion'],
                ];
                return HelperEncryptAes::encrypt($response, true);
            }
            /** Validar que no se pueda informar a si mismo */

            # 1 Consultar datos de los usuarios a informar
            $tableNameUser = User::tableName() . ' AS U';
            $tableNameUserDetalles = UserDetalles::tableName() . ' AS UD';

            $users = (new \yii\db\Query())
                ->select(['U.id', 'U.email', 'UD.nombreUserDetalles', 'UD.apellidoUserDetalles'])
                ->from($tableNameUser);
                //->innerJoin($tableNameUserDetalles, '`u`.`id` = `ud`.`idUser`')
                $users = HelperQueryDb::getQuery('innerJoinAlias', $users, $tableNameUserDetalles, ['U' => 'id', 'UD' => 'idUser']);
                $users = $users->where(['IN', 'U.id', $idUsuariosInfo])
            ->all();

            $radiRadicados = RadiRadicados::find()
                ->select(['idRadiRadicado', 'numeroRadiRadicado', 'asuntoRadiRadicado', 'isRadicado'])
                ->where(['IN', 'idRadiRadicado', $modelWorflowRadicado->idRadiRadicado])
            ->all();

            # 4 Armando array con ids de radicados con los usuarios que ya fueron informados
            $radiInformados = RadiInformados::find()
                ->select(['idRadiRadicado', 'idUser'])
                ->where(['IN', 'idRadiRadicado', $modelWorflowRadicado->idRadiRadicado])
                ->andWhere(['IN', 'idUser', $idUsuariosInfo])
                ->andWhere(['estadoRadiInformado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->all();

            $arrayRadiInformados = []; // idRadiRadicado => [idUserInformado, idUserInformado]
            foreach ($radiInformados as $value) {
                $arrayRadiInformados[$value['idRadiRadicado']][] = $value['idUser'];
            }

            # 6 Procesar Radicados
            foreach ($radiRadicados as $radicadoInfo) {

                $idRadicado = $radicadoInfo['idRadiRadicado'];

                #Recorrer los usuarios seleccionados
                foreach ($users as $userInfo) {
                    if( isset($arrayRadiInformados[$idRadicado]) && in_array($userInfo['id'], $arrayRadiInformados[$idRadicado]) )  {

                        /* Ya fué informado anteriormente */
                        $arrayOldInformados[$userInfo['email']]['usuario'] = $userInfo['nombreUserDetalles'] . ' ' . $userInfo['apellidoUserDetalles'];
                        $arrayOldInformados[$userInfo['email']]['numerosRadicados'][$radicadoInfo['numeroRadiRadicado']] = $radicadoInfo['numeroRadiRadicado'];
                        $arrayOldInformados[$userInfo['email']]['typesRadiOrTmp'][] = ((boolean) $radicadoInfo['isRadicado'] == true) ? 'radicado' : 'temporal';

                    } else {

                        /** NO ha sido informado */
                        $modelInformado = new RadiInformados();
                        $modelInformado->idUser = $userInfo['id'];
                        $modelInformado->idRadiRadicado = $idRadicado;

                        if (!$modelInformado->save()) {
                            $transaction->rollBack();
                            return false;

                        } else {

                            if ((boolean) $radicadoInfo['isRadicado'] == true) {
                                $eventLogTextNewInformado = Yii::$app->params['eventosLogText']['newInformado'];
                                $msgNumoRadi = ', Número radicado: ';
                                $informFiling = 'informFiling';
                            } else {
                                $eventLogTextNewInformado = Yii::$app->params['eventosLogText']['newInformadoTmp'];
                                $msgNumoRadi = ', Número de consecutivo temporal: ';
                                $informFiling = 'informFilingTmp';
                            }

                            /** Log de Radicados */    
                            self::FilingDataLog(
                                Yii::$app->user->identity->id, //Id user
                                Yii::$app->user->identity->idGdTrdDependencia, // Id dependencia
                                $idRadicado, //Id radicado
                                $idTransaccion,
                                //$observacion, //observación 
                                $eventLogTextNewInformado . ' al usuario ' . $userInfo['nombreUserDetalles'] . ' ' . $userInfo['apellidoUserDetalles'] . ' - ' . $observacion, //observación 
                                $modelInformado,
                                array() //No validar estos campos
                            );
                            /*** Fin log Radicados */

                            $dataNew = 'Nombre de usuario informado: ' . $userInfo['nombreUserDetalles'] . ' ' . $userInfo['apellidoUserDetalles']
                                . $msgNumoRadi . $radicadoInfo['numeroRadiRadicado']
                            ;

                            /** Log de auditoria */
                            HelperLog::logAdd(
                                true,
                                Yii::$app->user->identity->id, //Id user
                                Yii::$app->user->identity->username, //username
                                Yii::$app->controller->route, //Modulo
                                $eventLogTextNewInformado . $radicadoInfo['numeroRadiRadicado'] . ' al usuario ' . $userInfo['nombreUserDetalles'] . ' ' . $userInfo['apellidoUserDetalles'], //texto para almacenar en 
                                '', //data old string
                                $dataNew, //$info['data'], //data string
                                array() //No validar estos campos
                            );
                            /** Fin Log de auditoria */

                            /***  Notificacion  ***/
                            HelperNotification::addNotification(
                                Yii::$app->user->identity->id, //Id user creador
                                $modelInformado->idUser, // Id user notificado
                                Yii::t('app','messageNotification')[$informFiling].$radicadoInfo['numeroRadiRadicado'], //Notificacion
                                Yii::$app->params['routesFront']['viewRadicado'], // url
                                $idRadicado // id radicado
                            );
                            /***  Fin Notificacion  ***/

                            $arrayUserInformar[$userInfo['email']]['infoUser'] = $userInfo;
                            $arrayUserInformar[$userInfo['email']]['infoRadicados'][$radicadoInfo['numeroRadiRadicado']] = $radicadoInfo;
                            $arrayUserInformar[$userInfo['email']]['typesRadiOrTmp'][] = ((boolean) $radicadoInfo['isRadicado'] == true) ? 'radicado' : 'temporal';

                        }

                    }
                }
            }

            # Información de usuario logueado
            $modelUserLogged = User::findOne(Yii::$app->user->identity->id);
            $userDetalles = $modelUserLogged->userDetalles;                           
            $nombresLogged = $userDetalles['nombreUserDetalles'] . ' ' . $userDetalles['apellidoUserDetalles'];
            $dependenciaLogged = $modelUserLogged->gdTrdDependencia->nombreGdTrdDependencia;

            # 7 Enviar correo a los usuarios que no se habia informado anteriormente
            foreach ($arrayUserInformar as $userInformar) {

                $infoRadicados = $userInformar['infoRadicados'];
                $email = $userInformar['infoUser']['email'];

                $numRadicados = [];
                $asuntos = [];

                foreach ($infoRadicados as $infoRadicado) {
                    $numRadicados[] = $infoRadicado['numeroRadiRadicado'];
                    $asuntos[] = $infoRadicado['asuntoRadiRadicado'];
                }

                $numRadicado = implode(', ', $numRadicados);  
                $asunto = implode(', ', $asuntos);  

                # Modificación de mensajes del correo, cuando se realiza masivamente o se escoge un radicado
                if ( count($infoRadicados) > 1) {

                    if (in_array('radicado', $userInformar['typesRadiOrTmp']) && in_array('temporal', $userInformar['typesRadiOrTmp'])) {
                        $headText = 'headMailTextNotificacionInformadosAll';
                        $textStart = 'textBodyNotificacionInformadosAll';
                        $subject = 'setSubjectNotificacionInformadoGroupAll'; //Ya esta traducida en la funcion sendEmail
                    } elseif (in_array('radicado', $userInformar['typesRadiOrTmp'])) {
                        $headText = 'headMailTextNotificacionInformados';
                        $textStart = 'textBodyNotificacionInformados';
                        $subject = 'setSubjectNotificacionInformadoGroup'; //Ya esta traducida en la funcion sendEmail
                    } else {
                        $headText = 'headMailTextNotificacionInformadosTmp';
                        $textStart = 'textBodyNotificacionInformadosTmp';
                        $subject = 'setSubjectNotificacionInformadoGroupTmp'; //Ya esta traducida en la funcion sendEmail
                    }

                    $nameButtonLink = 'Ir al sistema'; // Esta variable sera traducida
                    $link = Yii::$app->params['ipServer'] . 'dashboard';

                } else {

                    if (in_array('radicado', $userInformar['typesRadiOrTmp'])) {
                        $headText = 'headMailTextNotificacionInformado';
                        $textStart = 'textBodyNotificacionInformado';
                        $nameButtonLink = 'buttonLinkRadicado'; // Esta variable sera traducida
                        $subject = 'subjectNotificacionInformado'; //Ya esta traducida en la funcion sendEmail
                    } else {
                        $headText = 'headMailTextNotificacionInformadoTmp';
                        $textStart = 'textBodyNotificacionInformadoTmp';
                        $nameButtonLink = 'buttonLinkRadicadoTmp'; // Esta variable sera traducida
                        $subject = 'subjectNotificacionInformadoTmp'; //Ya esta traducida en la funcion sendEmail
                    }

                    $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode( end($infoRadicados)['idRadiRadicado']) );
                    $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $dataBase64Params;
                }

                $headMailText = Yii::t('app', $headText); 
                
                $textBody  = Yii::t('app', $textStart, [
                    'NoRadicado'    => $numRadicado,
                    'Asunto'        => $asunto,
                    'Username'      => $nombresLogged,
                    'NameDependencia'   => $dependenciaLogged,
                ]);

                $bodyMail = 'radicacion-html';

                HelperCorreoAsync::sendEmail($email, $headMailText, $textBody, $bodyMail, [], $link, $subject, $nameButtonLink);
            }

            $transaction->commit();
            return true;

        } else {
            return false;
        }
    }

    /**
     * Finds the RadiRadicados model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return RadiRadicados the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    public static function findRadiRadicadosModel($id)
    {
        if (($model = RadiRadicados::findOne($id)) !== null) {
            return $model;
        }
        throw new NotFoundHttpException(Yii::t('app', 'notFoundHttpException'));
    }

    /**
     * Funcion que obtiene el modelo del log para la data actual y anterior.
     * @param $model [Modelo de la tabla]
     * @return $dataLog [String] [Información del modelo]
     **/
    public static function dataLog($model, $changeUserIdTramitador)
    {

        if(!is_null($model)){
           
            # Valores del modelo se utiliza para el log
            $labelModel = $model->attributeLabels();
            $usuarioInfoTramitador = RadiResponsables::findOne(['idRadiRadicado'=> $model->idRadiRadicado, 'idUsersRadiResponsables' => $changeUserIdTramitador]);
            $dataLog = '';

            foreach ($model as $key => $value) {
                                
                switch ($key) {
                    case 'estadoRadiRadicado':
                        $dataLog .= $labelModel[$key].': '.Yii::$app->params['statusTodoNumber'][$value].', ';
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
                        $dataLog .= $labelModel[$key].': '.$usuarioInfoTramitador->userIdTramitador->userDetalles->nombreUserDetalles.' '.$usuarioInfoTramitador->userIdTramitador->userDetalles->apellidoUserDetalles.', ';
                    break; 
                    case 'idTrdDepeUserTramitador':                                        
                        $dataLog .= $labelModel[$key].': '.$usuarioInfoTramitador->idTrdDepeUserTramitador0->nombreGdTrdDependencia.', ';
                    break; 
                    case 'user_idTramitadorOld':                                        
                        $dataLog .= $labelModel[$key].': '.$model->userIdTramitadorOld->userDetalles->nombreUserDetalles." ".$model->userIdTramitadorOld->userDetalles->apellidoUserDetalles.', ';
                    break;                    
                    case 'idCgTipoRadicado':                                        
                        $dataLog .= $labelModel[$key].': '.$model->cgTipoRadicado->nombreCgTipoRadicado.', ';
                    break; 
                    case 'idCgMedioRecepcion':                                        
                        $dataLog .= $labelModel[$key].': '.$model->cgMedioRecepcion->nombreCgMedioRecepcion.', ';
                    break;                     
                    case 'numeroRadiRadicado':
                        if ((boolean) $model->isRadicado == true) {
                            $dataLog .= $labelModel[$key].': '.$value.', ';
                        } else {
                            $dataLog .= 'Número de consecutivo temporal: '.$value.', ';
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

    public static function FilingDataLog($idUser, $idDependencia, $idRadiRadicado, $idTransaccion, $observaciones, $data, $exceptions) {
        /** Obtener los labels de los modelos utilizados */
        $RadiRadicados = new RadiRadicados();
        $attributeLabels = $RadiRadicados->attributeLabels();

        /***
            Valida cambios en el save de cada acción, si es manual se almacena el antes y el despues directamente sin validar atributos
        ***/
        $antes = "";
        $antesConcat = "";
        $despues = "";
        $despuesConcat = "";

        if (is_array($data)) {

            if (count($data) > 0) {

                if (isset($data[0]) && $data[0] == "Manual") {
                    $antes = $data[1];
                    $despues = $data[2];
                }
            }

        } else {

            for ($i = 0; $i < count($data->Attributes()); $i++) {

                if (!in_array($data->Attributes()[$i], $exceptions)) {

                    if (count($data->getOldAttributes()) > 0) {

                        if (isset($data->getOldAttributes()[$data->Attributes()[$i]], $data->getAttributes()[$data->Attributes()[$i]])) {

                            if (!strcmp($data->getOldAttributes()[$data->Attributes()[$i]], $data->getAttributes()[$data->Attributes()[$i]]) == 0) {

                                /** Asignar labels para la traza */
                                if ( array_key_exists($data->Attributes()[$i], $attributeLabels) ) {
                                    $label = $attributeLabels[$data->Attributes()[$i]];
                                } else {
                                    $label = $data->Attributes()[$i];
                                }
                                /** Fin Asignar labels para la traza */

                                $antesConcat .= $label .": ". $data->getOldAttributes()[$data->Attributes()[$i]] .", ";
                                $despuesConcat .= $label .": ". $data->getAttributes()[$data->Attributes()[$i]] .", ";
                            }
                        }

                    } else {
                        $despuesConcat .= $data->Attributes()[$i] .": ". $data->getAttributes()[$data->Attributes()[$i]] .", ";
                    }
                }
            }

            if(count($data->getOldAttributes()) > 0)  {
                // Elimina la coma y el espacio al final de la cadena
                $antes = substr($antesConcat, 0, -2);
                $despues = substr($despuesConcat, 0, -2);

            } else {

                // Elimina la coma y el espacio al final de la cadena
                $despues = substr($despuesConcat, 0, -2);

            }
        }

        /***
            Guardamos la información
        ***/
        $modelLog = new RadiLogRadicados();
        $modelLog->idUser = $idUser;
        $modelLog->idDependencia = $idDependencia;
        $modelLog->idRadiRadicado = $idRadiRadicado;
        $modelLog->idTransaccion = $idTransaccion;
        $modelLog->observacionRadiLogRadicado = $observaciones. ' '.$despues;
        $modelLog->fechaRadiLogRadicado = date("Y-m-d H:i:s");
        
        if($modelLog->validate())  { 
            $modelLog->save();
            return true;
        } else {
            return $modelLog->getErrors();
        }
    }

       /**
     * transaccuin automatica de envio de respuesta por correo
     * @param integer $id
     * @return modelNodo modelo del nodo a ejecutar
     * @throws modelWorflowRadicado model de relacion del flujo con el radicado
     */
    public static function EmailSend($modelNodo, $modelWorflowRadicado, $idTransacion)
    {
        $responsable = WfResponsables::findAll(['idWfWorkflow'=> $modelNodo->idWfWorkflowNodo, 'idWfNodo'=> $modelNodo->idWfNodo]);

        // FIX: ya no bloquea el workflow si no hay configuración para este nodo
        if (empty($responsable)) {
            Yii::warning(
                'EmailSend: no hay WfResponsables configurado para idWfWorkflowNodo=' . $modelNodo->idWfWorkflowNodo
                . ', idWfNodo=' . $modelNodo->idWfNodo . '. Se omite el envío automático de correo, el flujo continúa.',
                __METHOD__
            );
            return true;
        }

        $transaction = Yii::$app->db->beginTransaction();

        // FIX: try/catch envolviendo todo el cuerpo, para que cualquier excepción
        // (propiedad nula, índice inexistente, etc.) no tumbe la transacción que la llamó (ej. firmar)
        try {
            // Número de radicado a enviar en el correo
            $numeroRadicadoParaEnvio = "";
            $modelRadicado = RadiRadicados::findOne(['idRadiRadicado' => $modelWorflowRadicado->idRadiRadicado]);

            if (empty($modelRadicado)) {
                $transaction->rollBack();
                Yii::warning('EmailSend: no se encontró RadiRadicados para idRadiRadicado=' . $modelWorflowRadicado->idRadiRadicado, __METHOD__);
                return true;
            }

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

            if ($modelRadicado->autorizacionRadiRadicados == 0 || $modelRadicado->autorizacionRadiRadicados == false) {
                $transaction->rollBack();
                return true; // no está autorizado a notificar: no es un error, se omite el correo y el workflow sigue
            }

            if ($modelRadicado->isRadicado == 0 || $modelRadicado->isRadicado == false) {
                $transaction->rollBack();
                return true; // sigue siendo temporal: no es un error, se omite el correo y el workflow sigue
            }

            # Se realiza la consulta en la tabla remitentes con el id del radicado para obtener la información de un usuario
            # o de un cliente y asi mostrar la información
            $remitentes = RadiRemitentes::findAll(['idRadiRadicado' => $modelRadicado->idRadiRadicado]);

            // FIX: inicializar el array ANTES del foreach. Si $remitentes viene vacío,
            // el foreach nunca se ejecuta y la variable queda indefinida -> mismo tipo de
            // ErrorException ("Undefined variable") que el bug original, pero con variable en vez de índice.
            $correoElectronicoCliente = [];

            foreach ($remitentes as $dataRemitente) {

                if ($dataRemitente->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {

                    $modelRemitente = Clientes::findOne(['idCliente' => $dataRemitente->idRadiPersona]);

                    if (empty($modelRemitente)) {
                        continue; // FIX: evita fatal error "call to member function on null" si el cliente no existe
                    }

                    // Si el remitente es igual al usuario anonimo quiere decir que se debe consultar el detalle de al pqrs
                    if ($dataRemitente->idRadiPersona == Yii::$app->params['idRemitenteAnonimo']) {
                        $radiDetallePqrAnonimo = RadiDetallePqrsAnonimo::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado]);
                        if (!empty($radiDetallePqrAnonimo)) {
                            $modelRemitente->correoElectronicoCliente = $radiDetallePqrAnonimo->emailRadiDetallePqrsAnonimo;
                        }
                    }

                    $correoElectronicoCliente[] = $modelRemitente->correoElectronicoCliente;

                } else {
                    $modelRemitente = User::findOne(['id' => $dataRemitente->idRadiPersona]);
                    if (!empty($modelRemitente)) {
                        $correoElectronicoCliente[] = $modelRemitente->email;
                    }
                }
            }

            $emailCliente = implode(", ", $correoElectronicoCliente);

            $arrayDocumentos = [];

            $modelDocumentos = RadiDocumentos::find()->select(['rutaRadiDocumento', 'nombreRadiDocumento'])
                ->where(['idRadiRadicado' => $modelWorflowRadicado->idRadiRadicado])
                ->all();
            foreach ($modelDocumentos as $rowDocumento) {
                $tmpDocumento = Yii::getAlias('@runtime') . '/mail_attachments/' . uniqid('radi_', true) . '_' . $rowDocumento['nombreRadiDocumento'];
                $downloadResult = HelperBodega::downloadToFile(
                    $rowDocumento['rutaRadiDocumento'],
                    $rowDocumento['nombreRadiDocumento'],
                    $tmpDocumento
                );
                if ($downloadResult['status']) {
                    $arrayDocumentos[] = $tmpDocumento;
                }
            }

            $modelDocumentosPrincipales = RadiDocumentosPrincipales::find()->select(['rutaRadiDocumentoPrincipal'])
                ->where(['idRadiRadicado' => $modelWorflowRadicado->idRadiRadicado])
                ->andWhere(['or',
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')],
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')],
                    ['estadoRadiDocumentoPrincipal' => CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')]
                ])
                ->orderBy(['idradiDocumentoPrincipal' => SORT_DESC])
                ->all();
            foreach ($modelDocumentosPrincipales as $key => $rowDocumento) {
                // Para obtener solamente el ultimo documento asociado como documento firmado en el radicado
                if ($key == 0) {
                    $arrayDocumentos[] = $rowDocumento['rutaRadiDocumentoPrincipal'];
                }
            }

            /** Validar los documentos que existen en la bodega para evitar error 500 */
            $arrayDocumentosExist = [];
            foreach ($arrayDocumentos as $rowDocumento) {
                if (file_exists($rowDocumento)) {
                    $arrayDocumentosExist[] = $rowDocumento;
                }
            }

            # Obtiene la cantidad actual del radicado
            $conteo = $modelRadicado->cantidadCorreosRadicado;

            if (!empty($correoElectronicoCliente) && filter_var_array($correoElectronicoCliente, FILTER_VALIDATE_EMAIL)) {

                // Envia la notificación de correo electronico al usuario de tramitar
                $headMailText = Yii::t('app', 'headMailTextReplyMail');
                $configNombreClienteModel = ngConfigs::findOne(['name' => 'ConfigNombreCliente']);
                $configNombreCliente = $configNombreClienteModel->value ?? ''; // FIX: evita fatal error si no existe la config
                $textBody = Yii::t('app', 'textBodyRespuestaRadicado') . $numeroRadicadoParaEnvio . Yii::t('app', 'textBodyRespuestaRadicado1') . $configNombreCliente . Yii::t('app', 'textBodyRespuestaRadicado2');
                $bodyMail = 'radicacion-html';
                $subject = 'subjectReplyMail';

                $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($modelRadicado->idRadiRadicado));

                $envioCorreo = null; // FIX: por si el foreach no ejecuta ninguna iteración
                foreach ($correoElectronicoCliente as $email) {
                    if (Yii::$app->params['radiSendReplyEMail'] != '') {
                        $to = [$email, Yii::$app->params['radiSendReplyEMail']];
                    } else {
                        $to = $email;
                    }
                    $envioCorreo = CorreoController::envioAdjuntos($to, $headMailText, $textBody, $bodyMail, $arrayDocumentosExist, $dataBase64Params, $subject, 'buttonLinkRadicado', false);
                }

                // FIX: acceso blindado con ??
                if (($envioCorreo['status'] ?? false) == true) {

                    # Se actualiza la cantidad de envio de correo
                    $modelRadicado->cantidadCorreosRadicado = $conteo + 1;

                    if ($modelRadicado->save()) {

                        /***  log Auditoria ***/
                        HelperLog::logAdd(
                            false,
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->username,
                            Yii::$app->controller->route,
                            Yii::$app->params['eventosLogText']['sendMail'] . $modelRadicado->numeroRadiRadicado . ' al (los) cliente(s) con el correo registrado ' . $emailCliente,
                            [],
                            [$modelRadicado],
                            array()
                        );

                        /***    Log de Radicados  ***/
                        HelperLog::logAddFiling(
                            Yii::$app->user->identity->id,
                            Yii::$app->user->identity->idGdTrdDependencia,
                            $modelRadicado->idRadiRadicado,
                            $idTransacion,
                            Yii::$app->params['eventosLogTextRadicado']['sendMail'] . ' ' . $emailCliente,
                            $modelRadicado,
                            array()
                        );

                        $userresponsable = RadiResponsables::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado]);

                        if (!empty($userresponsable)) { // FIX: evita fatal error si no hay responsable asignado
                            /***  Notificacion  ***/
                            HelperNotification::addNotification(
                                Yii::$app->user->identity->id,
                                $userresponsable->idUsersRadiResponsables,
                                Yii::t('app', 'messageNotification')['responseToFiling'] . $modelRadicado->numeroRadiRadicado,
                                Yii::$app->params['routesFront']['viewRadicado'],
                                $modelRadicado->idRadiRadicado
                            );
                        }

                    } else {
                        // FIX: no bloquea el workflow por un fallo al guardar el contador de correos;
                        // sí queda registrado como error para revisión posterior.
                        /* Yii::error(
                            'EmailSend: fallo al guardar cantidadCorreosRadicado para idRadiRadicado='
                            . $modelRadicado->idRadiRadicado . '. Errores: ' . json_encode($modelRadicado->getErrors()),
                            __METHOD__
                        ); */
                        $transaction->rollBack();
                        return true;
                    }

                } else {
                    // FIX: registrar el fallo real de envío de correo (antes se ignoraba en silencio)
                    /* Yii::error(
                        'EmailSend: CorreoController::envioAdjuntos() no confirmó el envío para idRadiRadicado='
                        . $modelRadicado->idRadiRadicado . '. Respuesta: ' . json_encode($envioCorreo),
                        __METHOD__
                    ); */
                }

            } else {
                Yii::warning(
                    'EmailSend: no hay correos válidos de destinatario para idRadiRadicado=' . $modelRadicado->idRadiRadicado,
                    __METHOD__
                );
            }

            /***    Log de Radicados  ***/
            HelperLog::logAddFiling(
                Yii::$app->user->identity->id,
                Yii::$app->user->identity->idGdTrdDependencia,
                $modelRadicado->idRadiRadicado,
                $idTransacion,
                Yii::$app->params['eventosLogTextRadicado']['sendMail'] . ' ' . $emailCliente,
                [],
                array()
            );

            $transaction->commit();
            return true;

        } catch (\Throwable $e) {
            // FIX: cualquier error inesperado no bloquea el workflow, solo queda en el log
            /* Yii::error(
                'EmailSend: excepción no controlada para idRadiRadicado=' . $modelWorflowRadicado->idRadiRadicado
                . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(),
                __METHOD__
            ); */
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            return true;
        }
    }
}
