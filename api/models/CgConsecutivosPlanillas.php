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
 * This is the model class for table "cgConsecutivosPlanillas".
 *
 * @property int $idCgConsecutivoPlanilla Clave primaria de la tabla cgConsecutivosPlanillas
 * @property string $sistema Identificador único del sistema
 * @property int $anioCgConsecutivoPlanilla Año del consecutivo
 * @property int $cgConsecutivoPlanilla Consecutivo de planilla
 * @property string $creacionCgConsecutivoPlanilla Fecha en que se creó la fila
 */
class CgConsecutivosPlanillas extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgConsecutivosPlanillas';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idCgConsecutivoPlanilla', 'anioCgConsecutivoPlanilla', 'cgConsecutivoPlanilla'], 'integer'],
            [['sistema', 'anioCgConsecutivoPlanilla', 'cgConsecutivoPlanilla'], 'required'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idCgConsecutivoPlanilla' => 'Id Cg Consecutivo Planilla',
            'sistema' => 'Identificador de sistema de origen',
            'anioCgConsecutivoPlanilla' => 'Año del consecutivo',
            'cgConsecutivoPlanilla' => 'Consecutivo',
            'creacionCgConsecutivoPlanilla' => 'Fecha Creación Consecutivo Planilla'
        ];
    }
}

