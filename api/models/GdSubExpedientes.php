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

/**
 * This is the model class for table "gdSubExpedientes".
 *
 * @property int $idGdSubExpediente Identificador único del sub-expediente
 * @property int $idGdExpedientePadre Identificador único del expediente con jerarquía padre
 * @property int $idGdExpedienteHijo Identificador único del expediente con jerarquía hijo
 * @property int $estadoGdSubExpediente Estado del sub-expediente 10 activo 0 Inactivo
 * @property string $creacionGdSubExpediente Fecha de creación del sub-expediente
 * 
 * @property GdTrdDependencias $idGdExpedientes
 */
class gdSubExpedientes extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'gdSubExpedientes';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idGdExpedientePadre', 'idGdExpedienteHijo'], 'required'],
            [['estadoGdSubExpediente'], 'integer'],
            [['creacionGdSubExpediente'], 'safe']
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idGdsubExpediente' => 'Identificador único del sub-expediente',
            'idGdExpedientePadre' => 'Identificador único del expediente con jerarquía padre',
            'idGdExpedienteHijo' => 'Identificador único del expediente con jerarquía hijo',
            'estadoGdSubExpediente' => 'Estado del sub-expediente 10 activo 0 Inactivo',
            'creacionGdSubExpediente' => 'Fecha de creación del sub-expediente',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getGdExpedientes()
    {
        return $this->hasOne(GdExpedientes::class, ['idGdExpediente' => 'idGdExpedientePadre']);
    }
}