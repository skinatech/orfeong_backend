<?php
/**
 * modelo de la tabla ng_estados para realizar crud de los códigos de estados
 *
 * Se realizan procesos de crud con la tabla ng_estados, esta clase se utiliza
 * para mantener en bases de datos los estados de los diferentes componentes en orfeo
 *
 * @category     Gestion Documental
 * @package      Orfeo NG
 * @subpackage   models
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
 * This is the model class for table "ng_estados".
 *
 * @property int $id Id de la tabla ng_estados
 * @property string $componente  componente donde se encuentra el conjunto de estados
 * @property string $clave nombre clave que se le asigno al estado en el módulo
 * @property string $texto el texto descriptivo que se utilizará en los mensajes o notificaciones informativas
 * @property int $codigo el codigo numérico asignado al estado en el componente
 */
class CgEstados extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgEstados';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['componente', 'clave', 'texto', 'estado'], 'required'],
            [['componente', 'clave', 'texto'], 'string', 'max' => 255],
            [['componente', 'clave'], 'unique', 'targetAttribute' => ['componente', 'clave']]
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'Id configuracion',
            'componente' => 'Componente donde se ubica el estado',
            'clave' => 'Nombre clave del estado',
            'texto' => 'Mensaje descriptivo del estado',
            'estado' => 'Código del estado'

        ];
    }

    /**
     * retorna el código del estado
     *
     * @param string $componente El componente del estado
     * @param string $clave El valor clave asignado
     * @return int
     */
    public static function getCodigoEstado($componente, $clave)
    {
        $data = self::find()->where([
            'componente' => $componente,
            'clave' => $clave
        ])->one();

        if (empty($data)) {
            error_log("No se obtuvo código de estado " . json_encode($data));
            return '';
        }

        return $data->estado;
    }

    /**
     * retorna el texto del estado
     *
     * @param string $componente El componente del estado
     * @param int $estado El valor código del estado asignado
     * @return string el texto del mensaje del código con traducción
     */
    public static function getTextoEstado($componente, $estado)
    {
        $data = self::find()->where([
            'componente' => $componente,
            'estado' => $estado
        ])->one();

        if ($data) {
            return Yii::t('app', $data->texto);
        }
        return '';

    }

    /**
     * @param $componente
     * @return array el array de textos. clave el código, valor el texto asignado
     */
    public static function getTextoEstadosPorComponente($componente){
        $data = self::find()->where([
            'componente' => $componente
        ])->all();
        $estados = [];
        foreach ($data as $d){
            $estados[$d->codigo] = Yii::t('app', $d->texto) ?? '';
        }
        return $estados;
    }
}
