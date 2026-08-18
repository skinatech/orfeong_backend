<?php
namespace api\models\workflow;

use yii\db\ActiveRecord;
use yii\db\StaleObjectException;

class WfOperador extends ActiveRecord
{
    public $attributes = [
        'idWfOperador',
        'idWfWorkflow',
        'idWfNodoDestino',
        'idWfNodo1',
        'comparador',
        'idWfNodo2',
        'fechaCreacionWfNodo',
        'fechaActualizacionWfNodo'
    ];
    
    public static function tableName(): string
    {
        return 'wfOperadores';
    }
}

