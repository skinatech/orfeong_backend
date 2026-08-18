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
 * This is the model class for table "planillaRadiEnvios".
 *
 * @property int $idPlanillaRadiEnvio id
 * @property int $idRadiEnvio identificador de la tabla RadiEnvios
 * @property int $idPlanillaInterna identificador de la tabla PlanillasCorrespondencia
 * @property int $idPlanillaExterna identificador de la tabla PlanillasCorrespondencia
 * @property string $creacionPlanillaRadiEnvios fecha y hora del registro en la tabla
 *
 * @property RadiEnvios $radiEnvio
 * @property PlanillasCorrespondencia $planillaInterna
 * @property PlanillasCorrespondencia $planillaExterna
 */
class PlanillaRadiEnvios extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'planillaRadiEnvios';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiEnvio', 'idPlanillaInterna'], 'required'],
            [['idRadiEnvio', 'idPlanillaInterna', 'idPlanillaExterna'], 'integer'],
            [['idRadiEnvio'], 'exist', 'skipOnError' => true, 'targetClass' => RadiEnvios::className(), 'targetAttribute' => ['idRadiEnvio' => 'idRadiEnvio']],
            [['idPlanillaInterna'], 'exist', 'skipOnError' => true, 'targetClass' => PlanillasCorrespondencia::className(), 'targetAttribute' => ['idPlanillaInterna' => 'idPlanillasCorrespondencia']],
            [['idPlanillaExterna'], 'exist', 'skipOnError' => true, 'targetClass' => PlanillasCorrespondencia::className(), 'targetAttribute' => ['idPlanillaExterna' => 'idPlanillasCorrespondencia']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idPlanillaRadiEnvio' => 'Id planilla radiEnvio',
            'idRadiEnvio' => 'Id radiEnvio',
            'idPlanillaInterna' => 'Id planilla interna',
            'idPlanillaExterna' => 'Id planilla externa',
            'creacionPlanillaRadiEnvios' => 'Fecha creación',
        ];
    }

    /**
     * Gets query for [[radiEnvio]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getRadiEnvio()
    {
        return $this->hasOne(RadiEnvios::className(), ['idRadiEnvio' => 'idRadiEnvio']);
    }

    /**
     * Gets query for [[planillaInterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaInterna()
    {
        return $this->hasOne(PlanillasCorrespondencia::className(), ['idPlanillasCorrespondencia' => 'idPlanillaInterna']);
    }

    /**
     * Gets query for [[planillaExterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaExterna()
    {
        return $this->hasOne(PlanillasCorrespondencia::className(), ['idPlanillasCorrespondencia' => 'idPlanillaExterna']);
    }

    /**
     * Devuelve el número de planilla.
     * Si tiene planilla externa, devuelve el de esa. Si no, devuelve el de planilla interna.
     */
    public function getNumeroPlanillasCorrespondencia(): string|null
    {
        return $this->planillaExterna?->numeroPlanillasCorrespondencia ?? $this->planillaInterna->numeroPlanillasCorrespondencia;
    }

    /**
     * Devuelve el código de estado
     * @return int
     */
    public function getEstadoCode(): int
    {
        return $this->radiEnvio->estadoRadiEnvio;
    }
}
