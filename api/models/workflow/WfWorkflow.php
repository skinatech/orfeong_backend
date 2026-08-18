<?php

namespace api\models\workflow;

use yii\db\ActiveRecord;
use yii\db\StaleObjectException;

class WfWorkflow extends ActiveRecord
{
    public $attributes = [
        'idWfWorkflow',
        'identificadorWfWorkflow',
        'descripcionWfWorkflow',
        'estadoWfWorkflow',
        'fechaCreacionWfWorkflow',
        'fechaActualizacionWfWorkflow',
        'diasTerminoWfWorkflow'
    ];
    
    public static function tableName(): string
    {
        return 'wfWorkflow';
    }

    public function rules()
    {
        return [
            [['descripcionWfWorkflow'], 'required'],
            [['identificadorWfWorkflow'], 'unique']
        ];
    }
    
}
