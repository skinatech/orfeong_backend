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
 * This is the model class for table "planillasCorrespondencia".
 *
 * @property int $idPlanillasCorrespondencia
 * @property string $numeroPlanillasCorrespondencia numero de planilla asignado
 * @property int $estadoPlanillasCorrespondencia estado de la planilla
 * @property string $creacionPlanillasCorrespondencia fecha de creación de la planilla
 * @property int $userIdCreador Identificador de la tabla user asociado al usuario que esta creando la planilla
 * @property int $userIdResponsable Identificador de la tabla user haciedo referencia al usuario responsable de la planilla
 * @property int $idDepeUserCreador identificador de la dependencia del usuario creador de la planilla
 * @property int $idDepeUserResponsable identificador de la dependencia del usuario responsable de la planilla
 *
 * @property PlanillaDocumentos[] $planillaDocumentosInterna
 * @property PlanillaRadiEnvios[] $planillaRadiEnviosInterna
 * @property CgEstados $cgEstado
 * @property GdTrdDependencias $depeUserCreador
 * @property GdTrdDependencias $depeUserResponsable
 * @property User $userCreador
 * @property User $userResponsable
 * @property PlanillaLog[] $planillaLogs
 */
class PlanillasCorrespondencia extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'planillasCorrespondencia';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['numeroPlanillasCorrespondencia', 'estadoPlanillasCorrespondencia', 'userIdCreador', 'idDepeUserCreador', 'idDepeUserResponsable'], 'required'],
            [['estadoPlanillasCorrespondencia', 'userIdCreador', 'userIdResponsable', 'idDepeUserCreador', 'idDepeUserResponsable'], 'integer'],
            [['numeroPlanillasCorrespondencia'], 'string', 'max' => 80],
            [['numeroPlanillasCorrespondencia'], 'unique'],
            [['idDepeUserCreador'], 'exist', 'skipOnError' => true, 'targetClass' => GdTrdDependencias::className(), 'targetAttribute' => ['idDepeUserCreador' => 'idGdTrdDependencia']],
            [['idDepeUserResponsable'], 'exist', 'skipOnError' => true, 'targetClass' => GdTrdDependencias::className(), 'targetAttribute' => ['idDepeUserResponsable' => 'idGdTrdDependencia']],
            [['userIdCreador'], 'exist', 'skipOnError' => true, 'targetClass' => User::className(), 'targetAttribute' => ['userIdCreador' => 'id']],
            [['userIdResponsable'], 'exist', 'skipOnError' => true, 'targetClass' => User::className(), 'targetAttribute' => ['userIdResponsable' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idPlanillasCorrespondencia' => 'Id planilla',
            'numeroPlanillasCorrespondencia' => 'Número planilla',
            'estadoPlanillasCorrespondencia' => 'Estado',
            'creacionPlanillasCorrespondencia' => 'Creación planilla',
            'userIdCreador' => 'Usuario creador',
            'idDepeUserResponsable' => 'Dependencia del usuario responsable',
            'userIdResponsable' => 'Usuario responsable',
            'idDepeUserCreador' => 'Dependencia del usuario creador de la planilla',
        ];
    }

    /**
     * Gets query for [[userIdCreador]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getUserCreador()
    {
        return $this->hasOne(User::className(), ['id' => 'userIdCreador']);
    }

    /**
     * Gets query for [[userIdResponsable]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getUserResponsable()
    {
        return $this->hasOne(User::className(), ['id' => 'userIdResponsable']);
    }

    /**
     * Gets query for [[idDepeUserCreador]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getDepeUserCreador()
    {
        return $this->hasOne(GdTrdDependencias::className(), ['idGdTrdDependencia' => 'idDepeUserCreador']);
    }

    /**
     * Gets query for [[idDepeUserResponsable0]].
     * PlanillasCorrespondencia
     * @return \yii\db\ActiveQuery
     */
    public function getDepeUserResponsable()
    {
        return $this->hasOne(GdTrdDependencias::className(), ['idGdTrdDependencia' => 'idDepeUserResponsable']);
    }

    /**
     * Gets query for [[planillaRadiEnviosInterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaRadiEnviosInterna()
    {
        return $this->hasMany(PlanillaRadiEnvios::className(), ['idPlanillaInterna' => 'idPlanillasCorrespondencia'])->inverseOf('planillaInterna');
    }

    /**
     * Gets query for [[planillaDocumentosInterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaDocumentosInterna()
    {
        return $this->hasMany(PlanillaDocumentos::className(), ['idPlanillaInterna' => 'idPlanillasCorrespondencia'])->inverseOf('planillaInterna');
    }

    /**
     * Gets query for [[planillaLogs]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaLogs()
    {
        return $this->hasMany(PlanillaLog::className(), ['idPlanillasCorrespondencia' => 'idPlanillasCorrespondencia'])->inverseOf('planillaCorrespondencia');
    }
}
