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
 * This is the model class for table "gdFirmasMultiples".
 *
 * @property int $idGdFirmaMultiple
 * @property int $idRadiDocumento Id del documento a firmar
 * @property string $firmaGdFirmaMultiple Identificador {firma#}
 * @property int|null $userGdFirmaMultiple Usuario firmante
 * @property int $estadoGdFirmaMultiple Estado
 * @property string $creacionGdFirmaMultiple Creación 
 *
 * @property RadiDocumentos $idRadiDocumento0
 */
class GdFirmasMultiplesAnexos extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'gdFirmasMultiplesAnexos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiDocumento', 'firmaGdFirmaMultipleAnexos'], 'required'],
            [['idRadiDocumento', 'userGdFirmaMultipleAnexos', 'estadoGdFirmaMultipleAnexos'], 'integer'],
            [['creacionGdFirmaMultipleAnexos'], 'safe'],
            [['firmaGdFirmaMultipleAnexos'], 'string', 'max' => 80],
            [['idRadiDocumento'], 'exist', 'skipOnError' => true, 'targetClass' => RadiDocumentos::class, 'targetAttribute' => ['idRadiDocumento' => 'idRadiDocumento']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idGdFirmaMultipleAnexos' => 'Id Gd Firma Multiple',
            'idRadiDocumento' => 'Id Documento Anexo',
            'firmaGdFirmaMultipleAnexos' => 'Firma Gd Firma Multiple',
            'userGdFirmaMultipleAnexos' => 'User Gd Firma Multiple',
            'estadoGdFirmaMultipleAnexos' => 'Estado Gd Firma Multiple',
            'creacionGdFirmaMultipleAnexos' => 'Creacion Gd Firma Multiple',
        ];
    }

    /**
     * Gets query for [[idRadiDocumento0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdRadiDocumento()
    {
        return $this->hasOne(RadiDocumentos::class, ['idRadiDocumento' => 'idRadiDocumento']);
    }
}
