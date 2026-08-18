<?php

namespace api\models\workflow;

use api\components\HelperEncryptAes;
use api\models\RadiRadicados;
use api\models\workflow\WfTransicionMonitor;
use Yii;
use yii\db\ActiveRecord;
use yii\db\StaleObjectException;

class WfWorkflowMonitor extends ActiveRecord
{
    
    /*public $attributes = [
        'idWfWorkflowMonitor',
        'idRadiRadicado',
        'idWfWorkflow',
        'idWfNodo',
        'fechaCreacionWfWorkflowMonitor',
        'fechaActualizacionWfWorkflowMonitor'
    ];*/
    
    public static function tableName(): string
    {
        return 'wfWorkflowMonitor';
    }
    /*
    public function crear($request): bool|array
    {
        $this->idRadiRadicado = $request['idRadiRadicado'];
        $this->idWfWorkflow = $request['idWfWorkflow'];
        $this->idWfNodo = $request['idWfNodo'];
        
        if(!$this->validate()){
            return $this->getErrors();
        }
        return $this->save();
    }
    */
    /*
    public function actualizar($request): bool|array
    {
        $this->findOne($request['idWfWorkflowMonitor']);
        
        if(!empty($request['idRadiRadicado'])){
            $this->idRadiRadicado = $request['idRadiRadicado'];
        }
        if(!empty($request['idWfWorkflow'])){
            $this->idWfWorkflow = $request['idWfWorkflow'];
        }
        if(!empty($request['idWfNodo'])){
            $this->idWfNodo = $request['idWfNodo'];
        }
        $this->fechaActualizacionNodo = new \DateTime('now');
        if(!$this->validate()){
            return $this->getErrors();
        }
        return $this->save();
    }
    */
    /*
    public static function leer($request): ?WfWorkflowMonitor
    {
        return self::findOne($request['idWfWorkflowMonitor']);
    }
    */
    
    /**
     * @throws StaleObjectException
     * @throws \Throwable
     */
    /*
    public static function eliminar($request): bool|int
    {
        return self::findOne($request['idNodo'])->delete();
    }
    */
    /***
     * Guardar el paso del nodo en el monitor de nodos por el workflow
     * @param int $idRadiRadicado
     * @param string $identificadorNodo
     * @return boolean
     */
    public static function guardarPasoNodo($idRadiRadicado, $identificadorNodo, $idUser, $idDependencia, $observacion = '')
    {
        $status = false;
        //consultar el radicado
        $radicado = RadiRadicados::findOne([
            'idRadiRadicado' => $idRadiRadicado
        ]);

        if(!$radicado){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => $radicado->getErrors(),
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        //buscar el workflow al que pertenece por radicado
        $relacionWorkflowRadicado = WfWorkflowRadicado::findOne([
            'idRadiRadicado' => $idRadiRadicado
        ]);
        
        if(!$relacionWorkflowRadicado){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => [ 'No existe el workflow asociado al radicado' ],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        $workflow = WfWorkflow::findOne([
            'idWfWorkflow' => $relacionWorkflowRadicado->idWfWorkflow
        ]);
        
        if(!$workflow){
            Yii::$app->response->statusCode = 200;
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => [ 'No existe el workflow' ],
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        //consultar el ultimo nodo donde se encontraba
        
        $ultimoMonitor = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $radicado->idRadiRadicado,
            'idWfWorkflow' => $workflow->idWfWorkflow
        ])->orderBy([
            'fechaCreacionWfWorkflowMonitor' => SORT_DESC
        ])->one();

        if(empty($ultimoMonitor)){
            $ultimoNodoRegistrado = WfNodo::findOne([
               'idWfWorkflowNodo' => $workflow->idWfWorkflow,
               'identificadorWfNodo' => 'inicio' 
            ]);
        }else{
            $ultimoNodoRegistrado = WfNodo::findOne([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'idWfNodo' => $ultimoMonitor->idWfNodo 
            ]);
        }
        //return json_encode($ultimoNodoregistrado);
        
        //consultar el nodo que se va asignar en el paso
        
        $nodoParaRegistrar = WfNodo::findOne([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow,
            'descripcionWfNodo' => $identificadorNodo
        ]);
        
        /*
        $nodoParaRegistrar = WfNodo::find()->where([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow,
            'descripcionWfNodo' => $identificadorNodo
        ]);
        return $nodoParaRegistrar->createCommand()->getRawSql();
        die();
        */
        //return json_encode($nodoParaRegistrar);
        /*
        if(!in_array($nodoParaRegistrar->idWfNodo, $pasosPosibles) && $ultimoNodoregistrado){
            error_log('EL paso no se encuentra en el listado de opciones posibles. nodo: '. json_encode($nodoParaRegistrar) . ' Pasos Posibles ' . json_encode($pasosPosibles));
        }
        */
        $pasoNodo = new WfWorkflowMonitor();
        $pasoNodo->idRadiRadicado = $idRadiRadicado;
        $pasoNodo->idWfWorkflow = $workflow->idWfWorkflow;
        $pasoNodo->idWfNodo = $nodoParaRegistrar->idWfNodo ?? 0;
        $pasoNodo->idWfUser = $idUser;
        $pasoNodo->idWfTrdDependencia = $idDependencia;
        $pasoNodo->observacionWfWorkflow = $observacion;
        $status = $pasoNodo->save();

        //encontrar la transicion entre los dos nodos
        $transicion = WfTransiciones::findOne([
           'idWfWorkflow' => $workflow->idWfWorkflow,
           'idWfNodoOrigen' => $ultimoNodoRegistrado->idWfNodo,
           'idWfNodoDestino' => $nodoParaRegistrar->idWfNodo
        ]);        
        //registrar la transicion
        $WfTransicionMonitor = new WfTransicionMonitor();
        $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
        $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
        $WfTransicionMonitor->idWfTransicion = $transicion->idWdTransicion;
        $WfTransicionMonitor->save();

        //buscar siguiente transicion para saber si es una decisión
        $siguienteTransicion = WfTransiciones::findOne([
            'idWfWorkflow' => $workflow->idWfWorkflow,
            'idWfNodoOrigen' => $nodoParaRegistrar->idWfNodo,
         ]);
        
        if(!empty($siguienteTransicion)){
            $siguienteNodo = WfNodo::findOne([
                'idWfWorkflowNodo' => $workflow->idWfWorkflow,
                'idWfNodo' =>  $siguienteTransicion->idWfNodoDestino 
            ]);
           
            if($siguienteNodo->esDecisionWfNodo){
                //registrar la transicion
                $WfTransicionMonitor = new WfTransicionMonitor();
                $WfTransicionMonitor->idWfWorkflow = $workflow->idWfWorkflow;
                $WfTransicionMonitor->idRadiRadicado = $radicado->idRadiRadicado;
                $WfTransicionMonitor->idWfTransicion = $siguienteTransicion->idWdTransicion;
                $WfTransicionMonitor->save();
                
                
                $pasoNodoDecision = new WfWorkflowMonitor();
                $pasoNodoDecision->idRadiRadicado = $idRadiRadicado;
                $pasoNodoDecision->idWfWorkflow = $workflow->idWfWorkflow;
                $pasoNodoDecision->idWfNodo = $siguienteNodo->idWfNodo ?? 0;
                $pasoNodoDecision->idWfUser = $idUser;
                $pasoNodoDecision->idWfTrdDependencia = $idDependencia;
                $pasoNodoDecision->observacionWfWorkflow = 'entra a decisión ' . $siguienteNodo->identificadorWfNodo;
                $pasoNodoDecision->save();

                //encontrar la transicion entre los dos nodos
                $transicionDecision = WfTransiciones::findOne([
                    'idWfWorkflow' => $nodoParaRegistrar->idWfNodo,
                    'idWfNodoDestino' => $siguienteNodo->idWfNodo
                ]);
                //var_export($transicionDecision);
                if(!empty($transicionDesicion)){
                    //registrar la transicion
                    
                }
                
            }
        }

        if(!$status){
            $response = [
                'message' => Yii::t('app', 'errorValidacion'),
                'data' => $pasoNodo->getErrors(),
                'status' => Yii::$app->params['statusErrorValidacion'],
            ];
            return HelperEncryptAes::encrypt($response, true);
        }
        
        $response = [
            'message' => Yii::t('app', 'errorValidacion'),
            'data' => $pasoNodo->getErrors(),
            'status' => Yii::$app->params['statusErrorValidacion'],
        ];
        return HelperEncryptAes::encrypt($response, true);
          
     }
    
    /**
     * Validar si los pasos anteriores se encuentran disyuntos (O) o conjuntos (Y)
     * @param int $idradiRadicado
     * @param int $nodo1
     * @param string $compare
     * @param int $nodo2
     * @return boolean
     */
     /*
    public static function validaDecision($idWorkflow, $idradiRadicado, $nodoDestino)
    {
        //traer la comparacion a realizar
        $comparacion = WfOperador::findAll([
            'idWfWorkflow' => $idWorkflow,
            'idWfWorkflowNodoDestino' => $nodoDestino
        ]);
        // si esta vacio es que no existe restriccion
        if(empty($comparacion)){
            return true;
        }
        //buscar los dos nodos en el histórico del workflow para realizar la comparacion
        $findNodo1 = WfWorkflowMonitor::findOne([
            'idWfNodo' => $comparacion->idWfNodo1,
            'idRadiRadicado' => $idradiRadicado
        ]);
        
        $findNodo2 = WfWorkflowMonitor::findOne([
            'idWfNodo' => $comparacion->idWfNodo2,
            'idRadiRadicado' => $idradiRadicado
        ]);
        //segun la comparación validar el valor de verdad por defecto es verdadero sino existe el comparador
        switch ($comparacion->comparador){
            case 'Y':
            case 'y':
                return !empty($findNodo1) && !empty($findNodo2);
                break;
            case 'O':
            case 'o':
                return !empty($findNodo1) || !empty($findNodo2);
                break;
            default:
                return true;
                break;
        }
        
        return true;
    }
    */
    /***
     * Enviar mensaje informativo que el paso que se está realizando no se encuentra en el workflow
     * @param int $idRadiRadicado
     * @param string $identificadorNodo
     * @param int $idWorkflow
     * @return string
     */
     /*
    public static function notificarPasoEquivocado($idRadiRadicado, $identificadorNodo, $idWorkflow, $idUSer, $idDependencia)
    {
        //enviar una notificacion a pantalla o correo
        // por definir
        return "El nodo $identificadorNodo no se encuentra registrado en el workflow $idWorkflow para el radicado $idRadiRadicado . realizado por el usuario $idUser de la dependencia $idDependencia";
    }
    */
    
    /***
     * Notificar el registro del nodo
     * @param int $idRadiRadicado
     * @param string $identificadorNodo
     * @param int $idWorkflow
     * @return string
     */
     /*
    public static function notificarPasoNodo($idRadiRadicado, $identificadorNodo, $idWorkflow, $idUSer, $idDependencia)
    {
        //enviar una notificacion a pantalla o correo
        // por definir
        return "Se ha registrado el paso por el nodo $identificadorNodo del radicado $idRadiRadicado en el workflow $idWorkflow realizado por el usuario $idUser de la dependencia $idDependencia";
    }
    */
}
