<?php
namespace api\models;


use yii\db\ActiveRecord;

class SolicitudFtp extends ActiveRecord
{
    /**
     * Nombre de la tabla
     * @return string
     */
    public static function tableName()
    {
        return 'solicitudFtp';
    }
    
    /**
     * Validación de las columnas
     * {@inheritDoc}
     * @see \yii\base\Model::rules()
     */
    public function rules()
    {
        return [
            
        ];    
    }
    
    /**
     * las columnas de la tablas
     * @return string[]
     */
    public function atributeLabels()
    {
        return [
            'idSolicitudFtp' => 'id de la solicitud de acceso ftp',
            'usuarioFtp' => 'nombre de usuario ftp',
            'claveUsuarioFtp' => 'clave de acceso del usuario ftp',
            'estadoSolicitudFtp' => 'estado de la solicitud de Ftp',
            'creacionSolicitudFTp' => 'fecha y hora de creación del acceso ftp'
        ];
    }
}

