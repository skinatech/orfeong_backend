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

class CgEpsPqrs extends \yii\db\ActiveRecord
{
    public $nombreCgEpsPqrs;
    public $estadoCgEpsPqrs;
    public $creacionCgEpsPqrs;

    public static function tableName()
    {
        return 'cgEpsPqrs';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['nombreCgEpsPqrs'], 'string'],
            [['estadoCgEpsPqrs'], 'integer'],
            [['creacionCgEpsPqrs'], 'safe'],
            [['nombreCgEpsPqrs','estadoCgEpsPqrs'], 'required'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'nombreCgEpsPqrs' => '',
            'estadoCgGeneroPqrs' => '',
            'estadoCgEpsPqrs' => '',
        ];
    }
}