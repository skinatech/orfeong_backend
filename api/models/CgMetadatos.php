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

class CgMetadatos extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgMetadatos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idEstrucutraCgMetadatos', 'nombreCgMetadatos'], 'required'],
            [['estadoCgMetadatos'], 'integer'],
            [['creacionCgMetadatos'], 'safe'],
            [['nombreCgMetadatos'], 'string', 'max' => 80],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idCgMetadatos' => 'Id metadato',
            'idEstrucutraCgMetadatos' => 'Estrucutra a la cual pertenece',
            'nombreCgMetadatos' => 'Nombre del metadato',
            'creacionCgMetadatos' => 'fecha de creacion del metadato',
            'estadoCgMetadatos' => 'Estado del metadato',
        ];
    }
}