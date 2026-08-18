<?php

namespace api\models\workflow;

use yii\db\ActiveRecord;
use yii\db\StaleObjectException;

class WfTransiciones extends ActiveRecord
{
    public $attributes = [
        'idWdTransicion',
        'idWfWorkflow',
        'idWfNodoOrigen',
        'idWfNodoDestino',
        'fechaCreacion',
        'fechaActualizacion',
    ];
    
    public static function tableName(): string
    {
        return 'wfTransiciones';
    }
    
}