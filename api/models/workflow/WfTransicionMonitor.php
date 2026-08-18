<?php
namespace api\models\workflow;
use yii\db\ActiveRecord;

class WfTransicionMonitor extends ActiveRecord
{
    public $attributes = [
        'idTransicionMonitor',
        'idWfWorkflow',
        'idRadiRadicado',
        'idWfTransicion',
        'creacionWfTransicionMonitor'
    ];
    public static function tableName()
    {
        return 'wfTransicionesMonitor';
    }


}