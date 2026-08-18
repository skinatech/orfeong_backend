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

namespace api\models\workflow;

use Yii;

/**
 * This is the model class for table "WfResponsables".
 *
 * @property int $idWdResponsables 
 * @property int $idWfWorkflow 
 * @property int $idWfNodo 
 * @property int $wfDependenciaTramitador 
 * @property int $wfUsuarioTramitador 
 * @property string $wfObservacion 
 * @property string $creacionWfResponsables 
 */
class WfResponsables extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'wfResponsables';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idWfWorkflow', 'idWfNodo'], 'required'],
            [['wfDependenciaTramitador', 'wfUsuarioTramitador'], 'integer'],
            [['wfObservacion'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idWdResponsables' => 'Identificador único del flujo de responsables',
            'idWfWorkflow' => 'Identificador único del flujo de trabajo',
            'idWfNodo' => 'Identificador único del nodo del flujo',
            'wfDependenciaTramitador' => 'Identificador de la dependencia tramitadora',
            'wfUsuarioTramitador' => 'Identificador del usuario tramitador',
            'wfObservacion' => 'Observaciones del responsable',
            'creacionWfResponsables' => 'Fecha de creación del responsable',
        ];
    }
}