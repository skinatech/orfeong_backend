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
 * This is the model class for table "cgReportes".
 *
 * @property int $idCgReporteGrafico Identificador único en el sistema de la tabla cgReportes
 * @property string $nombreCgReporteGrafico Nombre del reporte
 * @property string|null $descripcionCgReporteGrafico Descripción del reporte
 * @property string $actionCgReporteGrafico Action que existe para cada reporte
 * @property string $creacionCgReporteGrafico Fecha de creación del registro
 * @property int $estadoCgReporteGrafico 10: Activo; 0: Inactivo
 */
class CgReportesGraficos extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgReportesGraficos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['nombreCgReporteGrafico', 'actionCgReporteGrafico', 'creacionCgReporteGrafico', 'estadoCgReporteGrafico'], 'required'],
            [['creacionCgReporteGrafico'], 'safe'],
            [['estadoCgReporteGrafico'], 'integer'],
            [['nombreCgReporteGrafico', 'actionCgReporteGrafico'], 'string', 'max' => 255],
            [['descripcionCgReporteGrafico'], 'string', 'max' => 500],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idCgReporteGrafico' => 'Id reporte',
            'nombreCgReporteGrafico' => 'Nombre reporte',
            'descripcionCgReporteGrafico' => 'Descripción Reporte',
            'actionCgReporteGrafico' => 'Acción del reporte',
            'creacionCgReporteGrafico' => 'Fecha creación reporte',
            'estadoCgReporteGrafico' => 'Estado',
        ];
    }
}
