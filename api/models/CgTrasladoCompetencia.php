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
 * This is the model class for table "cgTrasladoCompetencia".
 *
 * @property int $idTrasladoCompetencia ID primario de la tabla traslado competencia
 * @property int $idRadiRadicado id radicado
 * @property int $idCgEntidadestrasladoRadicado id entidad traslado competencia
 * @property string $creacionTrasladoCompetencia Creación del registro
 *
 */
class CgTrasladoCompetencia extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgTrasladoCompetencia';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiRadicado', 'idCgEntidadesTrasladoRadicado'], 'required'],
            [['idRadiRadicado', 'idCgEntidadesTrasladoRadicado'], 'integer'],
            [[ 'nombreTrasladoCompetencia', 'correoTrasladoCompetencia'], 'string', 'max' => 255],
            [['creacionTrasladoCompetencia'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idTrasladoCompetencia' => 'Id TRaslado competencia',
            'idRadiRadicado' => 'Id del radicado',
            'idCgEntidadestrasladoRadicado' => 'id entidad traslado competencia',
            'creacionTrasladoCompetencia' => 'Creacion traslado competencia',
            'nombreTrasladoCompetencia' => 'Nombre de aquien se traslada',
            'correoTrasladoCompetencia' => 'Correo de aquien se traslada',
        ];
    }

     /**
     * Gets query for [[Clientes]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getRadicado()
    {
        return $this->hasOne(RadiRadicados::class, ['idRadiRadicado' => 'idRadiRadicado']);
    }

}
