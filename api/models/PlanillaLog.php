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
 * This is the model class for table "planillaLog".
 *
 * @property int $idPlanillaLog identificador unico de la tabla
 * @property int $idUser identificador del usuario que esta realizando la operación con la planilla
 * @property int $idDependencia identificador de la dependencia perteneciente al usuario que esta realizando la operación con la planilla
 * @property int $idPlanillasCorrespondencia identificador de la tabla de planillas
 * @property string $operacion operación realizada
 * @property string $fechaPlanillaLog fecha en la que se realizó la operación de la planilla
 *
 * @property User $user
 * @property GdTrdDependencias $dependencia
 * @property PlanillasCorrespondencia $planillaCorrespondencia
 */
class PlanillaLog extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'planillaLog';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idUser', 'idDependencia', 'idPlanillasCorrespondencia', 'operacion'], 'required'],
            [['idUser', 'idDependencia', 'idPlanillasCorrespondencia'], 'integer'],
            [['idDependencia'], 'exist', 'skipOnError' => true, 'targetClass' => GdTrdDependencias::className(), 'targetAttribute' => ['idDependencia' => 'idGdTrdDependencia']],
            [['idPlanillasCorrespondencia'], 'exist', 'skipOnError' => true, 'targetClass' => PlanillasCorrespondencia::className(), 'targetAttribute' => ['idPlanillasCorrespondencia' => 'idPlanillasCorrespondencia']],
            [['idUser'], 'exist', 'skipOnError' => true, 'targetClass' => User::className(), 'targetAttribute' => ['idUser' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idPlanillaLog' => 'Id log planilla',
            'idUser' => 'Id User',
            'idDependencia' => 'Id Dependencia',
            'idPlanillasCorrespondencia' => 'Id planilla',
            'operacion' => 'Operación',
            'fechaPlanillaLog' => 'Fecha Log planilla',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::className(), ['id' => 'idUser']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getDependencia()
    {
        return $this->hasOne(GdTrdDependencias::className(), ['idGdTrdDependencia' => 'idDependencia']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaCorrespondencia()
    {
        return $this->hasOne(PlanillasCorrespondencia::className(), ['idPlanillasCorrespondencia' => 'idPlanillasCorrespondencia']);
    }
}
