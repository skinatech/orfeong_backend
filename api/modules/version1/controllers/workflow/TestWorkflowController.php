<?php

namespace api\modules\version1\controllers\workflow;

use api\models\workflow\WfWorkflowManager;
use yii\rest\Controller;

class TestWorkflowController extends Controller
{
    public function actionShowHistorico()
    {
        $request = \Yii::$app->request->get();
        return WfWorkflowManager::getHistorialWorkflowRadicado($request['idRadiRadicado']);
    }

    public function actionSimularFlujo()
    {
        $request = \Yii::$app->request->get();
        return WfWorkflowManager::getHistorialWorkflowRadicado($request['idRadiRadicado']);
    }

}