<?php
namespace api\models\workflow;

use yii\db\ActiveRecord;
use Yii;


class WfWorkflowRadicado extends ActiveRecord
{
    public $attributes = [
        'idWfWorkflowRadicado',
        'idRadiRadicado',
        'idWfWorkflow',
        'estadoWfWorkflowRadicado',
        'creacionWfWorkflowRadicado'
    ];
    
    public static function tableName()
    {
        return 'wfWorkflowRadicado';
    }
    
    
}

