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
 * This is the model class for table "radiResponsables".
 *
 * @property int $idRadiResponsables identificador unico del radi responsable
 * @property int $idRadiRadicado identificador del radicado tratado
 * @property int $idUsersRadiResponsables identificador del usuario asociado responsable al radicado
 * @property int $idDepeRadiResponsables identificador de la dependencia asociado responsable al radicado
 * @property string $creacionRadiResponsables fecha de creacion de responsables
 * @property int $estadoRadiResponsables Estado del responsable 10 activo 0 Inactivo
 *
 * @property idRadiRadicado[] $idRadiRadicado
 * @property idUsersRadiResponsables[] $idUsersRadiResponsables
 * @property idDepeRadiResponsables[] $idDepeRadiResponsables
 */
class RadiResponsables extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'radiResponsables';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiRadicado', 'idUsersRadiResponsables', 'idDepeRadiResponsables'], 'required'],
            [['estadoRadiResponsables'], 'integer'],
            [['creacionRadiResponsables'], 'safe']
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idRadiResponsables' => 'Identificador único del radiresponsables',
            'idRadiRadicado' => 'identificador del radicado tratado',
            'idDepeRadiResponsables' => 'identificador de la dependencia asociada al responsable del radicado',
            'idUsersRadiResponsables' => 'identificador del usuario responsable al radicado',
            'creacionRadiResponsables' => 'fecha de creacion de responsables',
            'estadoRadiResponsables' => 'Estado del responsable 10 activo 0 Inactivo',
        ];
    }

        /**
     * Gets query for [[UserIdTramitador]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getUserIdTramitador()
    {
        return $this->hasOne(User::class, ['id' => 'idUsersRadiResponsables']);
    }

    /** 
    * Gets query for [[IdTrdDepeUserTramitador0]]. 
    * 
    * @return \yii\db\ActiveQuery 
    */ 
    public function getIdTrdDepeUserTramitador0() 
    { 
        return $this->hasOne(GdTrdDependencias::class, ['idGdTrdDependencia' => 'idDepeRadiResponsables']);
    } 
}