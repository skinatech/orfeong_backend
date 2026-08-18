<?php

/**
 * Que es este módulo o Archivo
 *
 * Descripcion Larga
 *
 * @category     Gestion Documental
 * @package      Orfeo NG 
 * @subpackage   XXXX 
 * @author       Skina Technologies SAS (http://www.skinatech.com)
 * @license      Mixta <https://orfeolibre.org/inicio/licencia-de-orfeo-ng/>
 * @license      ./LICENSE.txt
 * @link         http://www.orfeolibre.org
 * @since        Archivo disponible desde la version 1.0.0
 *
 * @copyright    2023 Skina Technologies SAS
 */

namespace api\models;

use Yii;

class CgCobertura extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgCoberturas';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['nombreCgCobertura'], 'required'],
            [['creacionCgCobertura'], 'safe'],
            [['estadoCgCobertura'], 'integer'],
            [['nombreCgCobertura'], 'string', 'max' => 100],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idCgCobertura' => 'Id de la cobertura',
            'nombreCgobertura' => 'Nombre de la cobertura',
            'creacionCgCobertura' => 'Fecha de creación de la cobertura',
            'estadoCgCobertura' => 'Estado de la cobertura',
        ];
    }

    public function getCgEnvioServicios()
    {
        return $this->hasMany(CgEnvioServicios::class, ['idCgEnvioServicios' => 'idCgEnvioServicios'])
            ->viaTable('cgEnviosCobertura', ['cobertura' => 'idCgCobertura']);
    }

    public function getServiciosCobertura()
    {
        return $this->hasMany(CgEnvioCobertura::class, ['idCgCobertura' => 'idCgCobertura']);
    }
}