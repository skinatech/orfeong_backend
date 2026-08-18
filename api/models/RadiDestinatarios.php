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
 * This is the model class for table "clientes".
 *
 * @property int $idCliente
 * @property int $idTipoPersona
 * @property string $nombreCliente
 * @property string $segundoNombreCliente
 * @property string $primerApellidoCliente
 * @property string $segundoApellidoCliente
 * @property string $numeroDocumentoCliente
 * @property string $correoElectronicoCliente
 * @property string $direccionCliente
 * @property string $telefonoCliente
 * @property int $estadoCliente
 * @property string $creacionCliente
 * @property int $idNivelGeografico1
 * @property int $idNivelGeografico3
 * @property int $idNivelGeografico2
 * @property string|null $codigoSap Código SAP
 *
 * @property TiposPersonas $tipoPersona
 * @property ClientesCiudadanosDetalles[] $clientesCiudadanosDetalles
 * @property RadiRadicados[] $radiRadicados
 * @property NivelGeografico2 $idNivelGeografico20
 * @property NivelGeografico1 $idNivelGeografico10
 * @property NivelGeografico3 $idNivelGeografico30
 * 
 * @property string $DirCam1
 * @property string $DirCam2
 * @property string $DirCam3
 * @property string $DirCam4
 * @property string $DirCam5
 * @property string $DirCam6
 * 
 */



class RadiDestinatarios extends \yii\db\ActiveRecord
{
    

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'radiDestinatarios';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['creacionDestinatario'], 'safe'],
            [['destinatario'], 'string', 'max' => 255],
            [['direccionDestinatario'], 'string', 'max' => 150],
            [['idNivelGeografico2'], 'exist', 'skipOnError' => true, 'targetClass' => NivelGeografico2::className(), 'targetAttribute' => ['idNivelGeografico2' => 'nivelGeografico2']],
            [['idNivelGeografico1'], 'exist', 'skipOnError' => true, 'targetClass' => NivelGeografico1::className(), 'targetAttribute' => ['idNivelGeografico1' => 'nivelGeografico1']],
            [['idNivelGeografico3'], 'exist', 'skipOnError' => true, 'targetClass' => NivelGeografico3::className(), 'targetAttribute' => ['idNivelGeografico3' => 'nivelGeografico3']],
            [['idRadiRadicado'], 'exist', 'skipOnError' => true, 'targetClass' => RadiRadicados::className(), 'targetAttribute' => ['idRadiRadicado' => 'idRadiRadicado']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'destinatario' => 'Nombre Destinatario',
            'direccionDestinatario' => 'Dirección Destinatario',
            'creacionDestinatario' => 'Creación Destinatario',
            'idNivelGeografico1' => '',
            'idNivelGeografico3' => '',
            'idNivelGeografico2' => '',
            'idRadiRadicado' => '',

        ];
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
     * @return \yii\db\ActiveQuery
     */

    public function getIdRadiRadicado0()
    {
        return $this->hasOne(RadiRadicados::className(), ['idRadiRadicado' => 'idRadiRadicado']);
    }


 


}

