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
 * This is the model class for table "cgEncuestaCalificacion".
 *
 * @property int $idCgEncuestaCalificacion Identificador único de la tabla cgEncuestaCalificacion
 * @property int $idCgEncuestaPregunta Identificador único de la tabla CgEncuestaPregunta
 * @property string $calCgEncuestaCalificacion Nombre de la encuesta calificacion
 * @property int $estadoCgEncuestaCalificacion Estado de la calificacion de la encuesta 10 activo 0 Inactivo
 * @property int $creacionCgEncuestaCalificacion Fecha de calificacion de la pregunta de la encuesta
 *
 */
class CgEncuestaCalificacion extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgEncuestaCalificacion';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['calCgEncuestaCalificacion'], 'required'],
            [['idCgEncuestaCalificacion', 'idCgEncuestaPregunta', 'estadoCgEncuestaCalificacion'], 'integer'],
            [['calCgEncuestaCalificacion'], 'string', 'max' => 250],
            [['creacionCgEncuestaCalificacion'], 'safe'],
            [['idCgEncuestaCalificacion'], 'exist', 'skipOnError' => true, 'targetClass' => CgEncuestaPreguntas::class, 'targetAttribute' => ['idCgEncuestaPregunta' => 'idCgEncuestaPregunta']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idCgEncuestaCalificacion' => 'Id Cg Encuesta Calificacion',
            'idCgEncuestaPregunta' => 'Id Cg Encuesta Pregunta',
            'calCgEncuestaCalificacion' => 'Nombre de la encuesta calificacion',
            'estadoCgEncuestaCalificacion' => 'Estado Creacion Encuesta calificacion',
            'creacionCgEncuestaCalificacion' => 'Fecha Creacion Encuesta calificacion',
        ];
    }

    /**
     * Gets query for [[IdCgEncuesta0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdCgEncuestaPregunta0()
    {
        return $this->hasOne(CgEncuestaPreguntas::class, ['idCgEncuestaPregunta' => 'idCgEncuestaPregunta']);
    }
}
