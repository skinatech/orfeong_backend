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
 * This is the model class for table "radiRadicadosDetallePqrs".
 *
 * @property int $idRadiRadicadoDetalle Identificador de la tabla
 * @property int $idRadiRadicado Este campo referencia el id del radicado que se esta creando y asociando a una persona (cliente o usuario)
 * @property int $tipoRadiRadicado
 *
 * @property RadiRadicados $idRadiRadicado0
 */
class RadiRadicadosDetalle extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'radiRadicadosDetalle';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiradicadosDetalle', 'idRadiRadicado'/*'tipoRadiRadicado' , 'delitoRadiRadicado', 'tipoTramiteRadiRadicado', 'ValFacturaRadiRadicado'*/], 'integer'],
            [['idRadiRadicado'], 'exist', 'skipOnError' => true, 'targetClass' => RadiRadicados::class, 'targetAttribute' => ['idRadiRadicado' => 'idRadiRadicado']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idRadiradicadosDetalle' => 'Id Radi Detalle',
            'idRadiRadicado' => 'Id Radi Radicado',
            // 'tipoRadiRadicado' =>'Tipo',
        ];
    }

    /**
     * Gets query for [[IdRadiRadicado0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdRadiRadicado0() {
        return $this->hasOne(RadiRadicados::class, ['idRadiRadicado' => 'idRadiRadicado']);
    }
}
