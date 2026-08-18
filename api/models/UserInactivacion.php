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
use common\models\User;

/**
 * This is the model class for table "userInactivacion".
 *
 * @property int $idUserInactivacion Identificador único de la tabla
 * @property int $idUser Identificador del usuario (FK a tabla user)
 * @property string|null $fechaInicial Fecha inicial de inactivación
 * @property string|null $fechaFinal Fecha final de inactivación
 * @property string|null $motivoInactivacion Motivo de la inactivación del usuario
 * @property int $status Estado del registro: 0=Inactivo, 10=Activo
 * @property string $createdAt Fecha de creación del registro
 * @property string $updatedAt Fecha de última actualización
 *
 * @property User $user
 */
class UserInactivacion extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'userInactivacion';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idUser'], 'required'],
            [['idUser', 'status'], 'integer'],
            [['fechaInicial', 'fechaFinal', 'createdAt', 'updatedAt'], 'safe'],
            [['motivoInactivacion'], 'string'],
            [['idUser'], 'exist', 'skipOnError' => true, 'targetClass' => User::className(), 'targetAttribute' => ['idUser' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idUserInactivacion' => 'Id User Inactivacion',
            'idUser' => 'Id User',
            'fechaInicial' => 'Fecha Inicial',
            'fechaFinal' => 'Fecha Final',
            'motivoInactivacion' => 'Motivo Inactivación',
            'status' => 'Status',
            'createdAt' => 'Created At',
            'updatedAt' => 'Updated At',
        ];
    }

    /**
     * Gets query for [[User]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::className(), ['id' => 'idUser']);
    }
}
