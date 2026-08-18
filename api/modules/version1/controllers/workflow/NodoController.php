<?php

namespace api\modules\version1\controllers\workflow;

use api\models\workflow\WfNodo;
use yii\rest\Controller;

class NodoController extends Controller
{
    public function actionIndex(): array
    {
        return WfNodo::find()->all();
    }

    public function actionCreate(): bool
    {
        $request = \Yii::$app->request->post();
        $workflow = new WfNodo();
        return $workflow->crear($request);
    }

    public function actionUpdate(): bool
    {
        $request = \Yii::$app->request->post();
        $workflow = WfNodo::findOne($request['idWfNodo']);
        return $workflow->actualizar($request);

    }

    public function actionView(): ?WfNodo
    {
        $request = \Yii::$app->request->get();
        return WfNodo::leer($request);
    }

    public function actionDelete(): bool|int
    {
        $request = \Yii::$app->request->post();
        return WfNodo::eliminar($request);
    }
}