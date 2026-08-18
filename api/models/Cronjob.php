<?php
/**
 * Modelo para la tabla cronjob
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
 * This is the model class for table "cronjob".
 *
 * @property int         $id              Identificador único del cronjob
 * @property int         $activa          1 Activo - 0 Inactivo
 * @property string|null $min             Minuto de ejecución (cron expression)
 * @property string|null $hora            Hora de ejecución (cron expression)
 * @property string|null $dia             Día del mes de ejecución (cron expression)
 * @property string|null $mes             Mes de ejecución (cron expression)
 * @property string|null $diasem          Día de la semana de ejecución (cron expression)
 * @property string      $nombre          Nombre descriptivo del cronjob
 * @property string      $clase           Nombre de la clase que ejecuta el cronjob
 * @property string      $metodo          Nombre del método que ejecuta el cronjob
 * @property string      $modo_ejecucion  Modo de ejecución: 'single' o 'recurrent'
 * @property string|null $ultima_ejecucion Fecha y hora de la última ejecución
 * @property string|null $created_at      Fecha de creación del registro
 * @property string|null $updated_at      Fecha de última actualización del registro
 */
class Cronjob extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cronjob';
    }

    /**
     * {@inheritdoc}
     * Definir la clave primaria explícitamente para evitar errores
     * de configuración cuando la metadata no pueda detectarse.
     */
    public static function primaryKey()
    {
        return ['id'];
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            // Campos requeridos
            [['nombre', 'clase', 'metodo', 'modo_ejecucion'], 'required'],

            // Enteros
            [['activa'], 'integer'],

            // Valores por defecto
            [['activa'], 'default', 'value' => 1],
            [['modo_ejecucion'], 'default', 'value' => 'single'],

            // Fechas seguras
            [['ultima_ejecucion', 'created_at', 'updated_at'], 'safe'],

            // Longitudes máximas
            [['min', 'hora', 'dia', 'mes', 'diasem'], 'string', 'max' => 50,
                'tooLong' => Yii::t('app', 'tooLong', [
                    'attribute' => '{attribute}',
                    'max'       => 50,
                ])
            ],
            [['nombre', 'clase', 'metodo'], 'string', 'max' => 70,
                'tooLong' => Yii::t('app', 'tooLong', [
                    'attribute' => '{attribute}',
                    'max'       => 70,
                ])
            ],
            [['modo_ejecucion'], 'string', 'max' => 20,
                'tooLong' => Yii::t('app', 'tooLong', [
                    'attribute' => '{attribute}',
                    'max'       => 20,
                ])
            ],

            // Valores permitidos para modo_ejecucion
            [['modo_ejecucion'], 'in', 'range' => ['single', 'recurrent'],
                'message' => Yii::t('app', 'El modo de ejecución debe ser single o recurrent.')
            ],
            [['ultima_ejecucion_resultado'], 'in', 'range' => ['exitosa', 'fallida']],
            [['ultima_ejecucion_detalle'], 'string'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id'               => 'Id',
            'activa'           => 'Activa',
            'min'              => 'Minuto',
            'hora'             => 'Hora',
            'dia'              => 'Día',
            'mes'              => 'Mes',
            'diasem'           => 'Día de la semana',
            'nombre'           => 'Nombre',
            'clase'            => 'Clase',
            'metodo'           => 'Método',
            'modo_ejecucion'   => 'Modo de ejecución',
            'ultima_ejecucion' => 'Última ejecución',
            'ultima_ejecucion_resultado' => 'Resultado última ejecución',
            'ultima_ejecucion_detalle'   => 'Detalle última ejecución',
            'created_at'       => 'Fecha creación',
            'updated_at'       => 'Fecha actualización',
        ];
    }
}
