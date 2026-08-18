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

class CgTipoAlmacenamiento extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cgTipoAlmacenamiento';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['proveedorcgTipoAlmacenamiento'], 'required'],
            [['BasePath', 'ClientId', 'ClientSecret', 'TenantId', 'UserId', 'FolderId', 'Key', 'SecretKey', 'BucketName', 'Region'], 'safe'],
            [['creacioncgTipoAlmacenamiento'], 'safe']
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idcgTipoAlmacenamiento' => 'Identificador único del almacenamiento',
            'proveedorcgTipoAlmacenamiento' => 'Proveedor de la base de datos de almacenamiento',
            'BasePath' => 'Ruta del directorio de la bodega',
            'ClientId' => 'Id de cliente',
            'ClientSecret' => 'Secreto de cliente',
            'TenantId' => 'Id de inquilino',
            'UserId' => 'Id de usuario',
            'FolderId' => 'Id de carpeta base',
            'Key' => 'Clave',
            'SecretKey' => 'Clave secreta',
            'BucketName' => 'Nombre de bucket',
            'Region' => 'Region',
            'creacioncgTipoAlmacenamiento' => 'fecha de configuracion del almacenamiento',
        ];
    }
}
