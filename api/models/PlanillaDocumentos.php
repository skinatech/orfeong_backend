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
 * This is the model class for table "planillaDocumentos".
 *
 * @property int $idPlanillaDocumento
 * @property int $idPlanillaInterna identificador de la tabla PlanillasCorrespondencia
 * @property int $idPlanillaExterna identificador de la tabla PlanillasCorrespondencia
 * @property string $descripcion descripción del documento
 * @property int $estadoPlanillaDocumentos estado del documento
 * @property string $creacionPlanillaDocumento fecha y hora del registro en la tabla
 * @property string $tipoEnvio tipo de envío
 * @property string $numeroContrato número de contrato
 * @property int $idCgProveedores identificador de la tabla cgProveedores
 * @property int $idCgEnvioServicio identificador de la tabla cgEnviosServicios
 * @property float $pesoEnvio peso en kg del envio
 * @property float $medidasEnvioAt medida altura en cm del envio
 * @property float $medidasEnvioAc medida ancho en cm del envio
 * @property float $medidasEnvioLg medida largo en cm del envio
 * @property string $nombreCliente nombre de destinatario
 * @property string $direccionCliente dirección de destinatario
 * @property int $idNivelGeografico3 id de país de destinatario
 * @property int $idNivelGeografico2 id de departamento de destinatario
 * @property int $idNivelGeografico1 id de municipio de destinatario
 * @property string $destino tipo de destino
 *
 * @property PlanillasCorrespondencia $planillaInterna
 * @property PlanillasCorrespondencia $planillaExterna
 * @property CgProveedores $cgProveedores
 * @property CgEnvioServicios $cgEnvioServicio
 * @property NivelGeografico1 $idNivelGeografico10
 * @property NivelGeografico2 $idNivelGeografico20
 * @property NivelGeografico3 $idNivelGeografico30
 */
class PlanillaDocumentos extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'planillaDocumentos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idPlanillaInterna', 'descripcion', 'tipoEnvio', 'numeroContrato'], 'required'],
            [['idPlanillaInterna', 'idPlanillaExterna', 'idCgEnvioServicio', 'idCgProveedores'], 'integer'],
            [['descripcion', 'numeroContrato'], 'string'],
            [['descripcion', 'numeroContrato'], 'trim'],
            [['pesoEnvio', 'medidasEnvioAt', 'medidasEnvioAc', 'medidasEnvioLg'], 'number', 'min' => 0],
            [['idPlanillaInterna'], 'exist', 'skipOnError' => true, 'targetClass' => PlanillasCorrespondencia::className(), 'targetAttribute' => ['idPlanillaInterna' => 'idPlanillasCorrespondencia']],
            [['idPlanillaExterna'], 'exist', 'skipOnError' => true, 'targetClass' => PlanillasCorrespondencia::className(), 'targetAttribute' => ['idPlanillaExterna' => 'idPlanillasCorrespondencia']],
            [['idCgProveedores'], 'exist', 'skipOnError' => true, 'targetClass' => CgProveedores::className(), 'targetAttribute' => ['idCgProveedores' => 'idCgProveedor']],
            [['idCgEnvioServicio'], 'exist', 'skipOnError' => true, 'targetClass' => CgEnvioServicios::className(), 'targetAttribute' => ['idCgEnvioServicio' => 'idCgEnvioServicio']],
            [['idNivelGeografico3', 'idNivelGeografico2', 'idNivelGeografico1'], 'integer'],
            [['nombreCliente', 'direccionCliente', 'destino'], 'string']
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idPlanillaDocumento' => 'Id planilla documento',
            'idPlanillaInterna' => 'Id planilla interna',
            'idPlanillaExterna' => 'Id planilla externa',
            'descripcion' => 'descripción del documento',
            'creacionPlanillaDocumento' => 'Fecha creación del documento',
            'tipoEnvio' => 'Tipo de envío',
            'numeroContrato' => 'Número de contrato',
            'idCgProveedores' => 'identificador de la tabla cgProveedores',
            'idCgEnvioServicio' => 'identificador de la tabla cgEnviosServicios',
            'pesoEnvio' => 'peso en kg del envio',
            'medidasEnvioAt' => 'medida altura en cm del envio',
            'medidasEnvioAc' => 'medida ancho en cm del envio',
            'medidasEnvioLg' => 'medida largo en cm del envio',
            'destino' => 'Tipo de destino'
        ];
    }

    /**
     * Gets query for [[planillaInterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaInterna()
    {
        return $this->hasOne(PlanillasCorrespondencia::className(), ['idPlanillasCorrespondencia' => 'idPlanillaInterna']);
    }

    /**
     * Gets query for [[planillaExterna]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getPlanillaExterna()
    {
        return $this->hasOne(PlanillasCorrespondencia::className(), ['idPlanillasCorrespondencia' => 'idPlanillaExterna']);
    }

    /**
     * Gets query for [[cgProveedores]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCgProveedores()
    {
        return $this->hasOne(CgProveedores::className(), ['idCgProveedor' => 'idCgProveedores']);
    }

    /**
     * Gets query for [[cgEnvioServicio]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCgEnvioServicio()
    {
        return $this->hasOne(CgEnvioServicios::className(), ['idCgEnvioServicio' => 'idCgEnvioServicio']);
    }

    /**
     * Gets query for [[IdNivelGeografico20]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico20()
    {
        return $this->hasOne(NivelGeografico2::className(), ['nivelGeografico2' => 'idNivelGeografico2']);
    }

    /**
     * Gets query for [[IdNivelGeografico10]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico10()
    {
        return $this->hasOne(NivelGeografico1::className(), ['nivelGeografico1' => 'idNivelGeografico1']);
    }

    /**
     * Gets query for [[IdNivelGeografico30]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico30()
    {
        return $this->hasOne(NivelGeografico3::className(), ['nivelGeografico3' => 'idNivelGeografico3']);
    }

    /**
     * Devuelve el código de estado
     */
    public function getEstadoCode(): int
    {
        return $this->estadoPlanillaDocumentos;
    }

    /**
     * Devuelve el número de planilla del documento.
     * Si tiene planilla externa, devuelve el de esa. Si no, devuelve el de planilla interna.
     */
    public function getNumeroPlanillasCorrespondencia(): string|null
    {
        return $this->planillaExterna?->numeroPlanillasCorrespondencia ?? $this->planillaInterna->numeroPlanillasCorrespondencia;
    }
}
