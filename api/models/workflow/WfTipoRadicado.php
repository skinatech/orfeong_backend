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

namespace api\models\workflow;

use Yii;

/**
 * This is the model class for table "WfTipoRadicado".
 *
 * @property int $idwfTipoRadicado Id de la tabla WfTipoRadicado
 * @property string $idCgTipoRadicado 
 * @property string $idWfWorkflow
 * @property string $estadoWfTipoRadicado
 * @property int $creacionWfTipoRadicado
 */
class WfTipoRadicado extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'wfTipoRadicados';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idCgTipoRadicado', 'idWfWorkflow'], 'required'],
            [['creacionWfTipoRadicado'], 'safe'],
            [['idCgTipoRadicado', 'idWfWorkflow', 'estadoWfTipoRadicado'], 'integer'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idwfTipoRadicado' => 'Id flujo tipo de radicado',
            'idCgTipoRadicado' => 'identificador del tipo de radicado',
            'idWfWorkflow' => 'identificador del flujo de trabajo',
            'estadoWfTipoRadicado' => 'estado del radicado para el flujo',
            'creacionWfTipoRadicado' => 'fecha de creacion del flujo'

        ];
    }
}
