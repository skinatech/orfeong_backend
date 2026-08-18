<?php

namespace api\models\workflow;

use api\models\RadiRadicados;
use yii\base\Model;
use yii\db\Exception;

/**
 *
 */
class WfWorkflowManager extends Model
{
    /***
     * Asignar el workflow y el nodo inicial
     * @param $idRadiRadicado
     * @param $idWfWorkflow
     * @return void
     * @throws Exception
     */
    public static function asignarWorkflowRadicado($idRadiRadicado, $idWfWorkflow = null)
    {
        $radicado = RadiRadicados::findOne($idRadiRadicado);
        if(!$radicado){
            throw new Exception('No existe el radicado');
        }
        if(isset($idWfWorkflow)){
            $workflow = WfWorkflow::findOne([
                'idCgTipoRadicadoWfWorkflow' => $radicado->idCgTipoRadicado
            ]);
        }else{
            $workflow = WfWorkflow::findOne($idWfWorkflow);
        }
        if(!$workflow){
            throw new Exception('No existe el workflow');
        }

        $wfMonitor = new WfWorkflowMonitor();
        $nodoInicial = WfNodo::find()->where([
            'idWfWorkflowNodo' => $workflow->idWfWorkflow
        ])->orderBy([
            'idWfNodo' => SORT_ASC
        ])->one();

        if(!$nodoInicial){
            throw new Exception('No existe el nodo');
        }

        $wfMonitor->crear([
            'idRadiRadicado' => $idRadiRadicado,
            'idWfWorkflow' => $workflow->idWfWorkflow,
            'idWfNodo' => $nodoInicial->idWfNodo,
        ]);
    }

    /***
     * Asignar el siguiente nodo que se encuentre en el workflow
     * @param $idRadiRadicado
     * @param $negacion
     * @return WfWorkflowMonitor|void
     * @throws Exception
     */
    public static function asignarSiguienteNodo($idRadiRadicado, $negacion = false)
    {
        $radicado = RadiRadicados::findOne($idRadiRadicado);
        if(!$radicado){
            throw new Exception('No existe el radicado');
        }

        $nodoActualMonitor = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $idRadiRadicado
        ])->orderBy([
            'fechaCreacionWfWorkflowMonitor' => SORT_DESC
        ])->one();

        $nodo = WfNodo::findOne([
            'idWfNodo' => $nodoActualMonitor->idWfNodo
        ]);

        if($nodo->esDecisionWfNodo && $negacion){
            $siguienteNodo = WfNodo::findOne([
                'idWfNodo' => $nodo->siguienteIdNoWfNodo
            ]);
        }elseif(empty($nodo->siguienteIdwfNodo)){
            throw new Exception('El radicado ha llegado al final del workflow');
        }else{
            $siguienteNodo = WfNodo::findOne([
                'idWfNodo' => $nodo->siguienteIdwfNodo
            ]);

            $workflow = WfWorkflow::findOne([
                'idCgTipoRadicadoWfWorkflow' => $radicado->idCgTipoRadicado
            ]);
            if(!$workflow){
                throw new Exception('No existe el workflow');
            }

            $wfMonitor = new WfWorkflowMonitor();
            $creado = $wfMonitor->crear([
                'idRadiRadicado' => $idRadiRadicado,
                'idWfWorkflow' => $workflow->idWfWorkflow,
                'idWfNodo' => $siguienteNodo->idWfNodo,
            ]);
            if(!$creado){
                throw new Exception('No se asigno el nodo al radicado');
            }
            return $wfMonitor;
        }
    }

    /***
     * Retornar el historico del radicado en el workflow
     * @param $idRadiRadicado
     * @return array|\yii\db\ActiveRecord[]
     */
    public static function getHistorialWorkflowRadicado($idRadiRadicado)
    {
        $historico = WfWorkflowMonitor::find()->where([
            'idRadiRadicado' => $idRadiRadicado
        ])->orderBy([
            'idWfWorkflowMonitor' => SORT_ASC
        ])->all();
        return $historico;
    }

    public static function triggerChange($insert, $changedAttributes)
    {
        self::asignarSiguienteNodo($insert, $negacion = false);
    }


}
