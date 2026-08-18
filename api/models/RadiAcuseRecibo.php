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
 * This is the model class for table "radiAcuseRecibo".
 *
 * @property int $idRadiAcuseRecibo
 * @property int $idRadiRadicado id del radicado
 * @property string $ubicacionAperturaRadiAcuseRecibo url del front desde donde se llama la función
 * @property string $fechaAbrioRadiAcuseRecibo timestamp de cuando se abrio
 * @property string $envioRadiAcuseRecibo timestamp de envio
 */
class RadiAcuseRecibo extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'radiAcuseRecibo';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiRadicado', 'idUserEnvio', 'fechaEnvioRadiAcuseRecibo'], 'required'],
            [['idRadiRadicado'], 'integer'],
            [['ubicacionAperturaRadiAcuseRecibo'], 'string', 'max' => 255],
            [['fechaEnvioRadiAcuseRecibo', 'fechaAbrioRadiAcuseRecibo'], 'safe'],
            [['idRadiRadicado'], 'exist', 'skipOnError' => true, 'targetClass' => RadiRadicados::class, 'targetAttribute' => ['idRadiRadicado' => 'idRadiRadicado']],
            
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idRadiAcuseRecibo' => 'Id de Acuse de recibo',
            'idRadiRadicado' => 'Id radicado',
            'idUserEnvio' => 'Id del user que realiza la transacción',
            'fechaEnvioRadiAcuseRecibo' => 'Fecha y hora del apertura de acuse de recibo',
            'idUserAbrio' => 'Id del user que debe abrir el documento',
            'ubicacionAperturaRadiAcuseRecibo' => 'Opción desde donde se accedio a la apertura del radicado',
            'fechaAbrioRadiAcuseRecibo' => 'Fecha y hora de apertura de acuse de recibo',
            
            
        ];
    }

    public static function attributeLabelsExt()
    {
        return [
            'idRadiAcuseRecibo' => 'Id de Acuse de recibo',
            'idRadiRadicado' => 'Id radicado',
            'idUserEnvio' => 'Id del user que realiza la transacción',
            'fechaEnvioRadiAcuseRecibo' => 'Fecha y hora del apertura de acuse de recibo',
            'idUserAbrio' => 'Id del user que debe abrir el documento',
            'ubicacionAperturaRadiAcuseRecibo' => 'Opción desde donde se accedio a la apertura del radicado',
            'fechaAbrioRadiAcuseRecibo' => 'Fecha y hora de apertura de acuse de recibo',
        ];
    }

    /**
     * Gets query for [[IdRadiRadicado0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdRadiRadicado0()
    {
        return $this->hasOne(RadiRadicados::class, ['idRadiRadicado' => 'idRadiRadicado']);
    }

}
