<?php

namespace api\models;

class CgEnvioCobertura extends \yii\db\ActiveRecord
{
    public static function tablename()
    {
        return 'cgServiciosCoberturas';
    }

    public function rules()
    {
        return [
            [['idCgEnVioServicio', 'idCgCobertura'], 'required'],
            [['idCgEnVioServicio', 'idCgCobertura'], 'unique', 'targetAttribute' => ['idCgEnvioServicio', 'idCgCobertura']],
            [['idCgEnVioServicio'], 'exist', 'skipOnError' => true, 'targetClass' => CgEnvioServicios::class, 'targetAttribute' => ['idCgEnvioServicio' => 'idCgEnvioServicio']],
            [['idCgCobertura'], 'exist', 'skipOnError' => true, 'targetClass' => CgCobertura::class, 'targetAttribute' => ['idCgCobertura' => 'idCgCobertura']],
        ];
    }

    public function attributeLabels()
    {
        return [
            'idCgEnvioServcio' => 'Id de CgEnvioServicio',
            'idCgCobertura' => 'Id de CgCobertura'
        ];
    }

    public function getCgEnvioServicios()
    {
        return $this->hasOne(CgEnvioServicios::class, ['idCgEnVioServicio' => 'idCgEnVioServicio']);
    }

    public function getcgCoberturas()
    {
        return $this->hasOne(CgCobertura::class, ['cobertura' => 'idCgCobertura']);
    }


}