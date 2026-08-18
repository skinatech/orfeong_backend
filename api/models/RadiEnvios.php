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
 * This is the model class for table "radiEnvios".
 *
 * @property int $idRadiEnvio
 * @property string $numeroGuiaRadiEnvio
 * @property string $observacionRadiEnvio Observación ingresada en la correspondencia
 * @property int $idUser     Identificador del usuario que cargo el documento
 * @property int $idRadiRadicado identificador de la tabla radiRadicados
 * @property int $idCgRegional identificador de la tabla cgRegionales
 * @property int $idCgProveedores identificador de la tabla cgProveedores
 * @property int $idCgEnvioServicio identificador de la tabla cgEnviosServicios
 * @property string|null $rutaRadiEnvio     Ruta donde se encuentra el documento que se cargo para el radicado
 * @property string|null $extensionRadiEnvio     Guarda la extención del documento que se esta cargando
 * @property int $estadoRadiEnvio Estado que se le aplica al documento
 * @property string $creacionRadiEnvio Fecha en la que se crea el documento
 *
 * @property RadiRadicados $idRadiRadicado0
 * @property CgEnvioServicios $idCgEnvioServicio0
 * @property CgProveedores $idCgProveedores0
 * @property CgRegionales $idCgRegional0
 * @property UserDetalles $idUser0
 * @property RadiEnviosDevolucion[] $radiEnviosDevolucions
 */
class RadiEnvios extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'radiEnvios';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idUser', 'idRadiRadicado', 'idCgRegional', 'idCgProveedores', 'idCgEnvioServicio'], 'required'],
            [['idUser', 'idRadiRadicado', 'idCgRegional', 'idCgProveedores', 'idCgEnvioServicio', 'estadoRadiEnvio'], 'integer'],
            [['creacionRadiEnvio'], 'safe'],
            [['numeroGuiaRadiEnvio', 'extensionRadiEnvio', 'destino'], 'string', 'max' => 20],
            [['direccionCliente'], 'string', 'max' => 150],
            [['observacionRadiEnvio'], 'string', 'max' => 500],
            [['rutaRadiEnvio'], 'string', 'max' => 250],
            [['idRadiRadicado'], 'exist', 'skipOnError' => true, 'targetClass' => RadiRadicados::class, 'targetAttribute' => ['idRadiRadicado' => 'idRadiRadicado']],
            //[['idCgEnvioServicio'], 'exist', 'skipOnError' => true, 'targetClass' => CgEnvioServicios::class, 'targetAttribute' => ['idCgEnvioServicio' => 'idCgEnvioServicio']],
            //[['idCgProveedores'], 'exist', 'skipOnError' => true, 'targetClass' => CgProveedores::class, 'targetAttribute' => ['idCgProveedores' => 'idCgProveedor']],
            [['idCgRegional'], 'exist', 'skipOnError' => true, 'targetClass' => CgRegionales::class, 'targetAttribute' => ['idCgRegional' => 'idCgRegional']],
            [['idUser'], 'exist', 'skipOnError' => true, 'targetClass' => User::class, 'targetAttribute' => ['idUser' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idRadiEnvio' => 'Id envío',
            'numeroGuiaRadiEnvio' => 'Número guía de envío',
            'pesoEnvio' => 'peso total del envio',
            'medidasEnvioAt' => 'medidas del ennvio Alto',
            'medidasEnvioAc' => 'medidas del ennvio Ancho',
            'medidasEnvioLg' => 'medidas del ennvio Largo',
            'observacionRadiEnvio' => 'Observación',
            'idUser' => 'Usuario',
            'idRadiRadicado' => 'Radicado',
            'idCgRegional' => 'Regional',
            'idCgProveedores' => 'Proveedor',
            'idCgEnvioServicio' => 'Servicio',
            'rutaRadiEnvio' => 'Ruta archivo',
            'extensionRadiEnvio' => 'Extensión',
            'estadoRadiEnvio' => 'Estado envío',
            'creacionRadiEnvio' => 'Creación envío',
            'tarifaEnvio' => 'Tarifa de envío',
            'destino' => 'Tipo de destino',
            'direccionCliente' => 'Dirección de destino',
            'idNivelGeografico3' => 'Municipio de destino',
            'idNivelGeografico2' => 'Departamento de destino',
            'idNivelGeografico1' => 'País de destino'
        ];
    }

    /**
     * Gets query for [[IdRadiRadicado0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdRadiRadicado0()
    {
        return $this->hasOne(RadiRadicados::class, ['idRadiRadicado' => 'idRadiRadicado']);
    }

    /**
     * Gets query for [[IdCgEnvioServicio0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdCgEnvioServicio0()
    {
        return $this->hasOne(CgEnvioServicios::class, ['idCgEnvioServicio' => 'idCgEnvioServicio']);
    }

    /**
     * Gets query for [[IdCgProveedores0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdCgProveedores0()
    {
        return $this->hasOne(CgProveedores::class, ['idCgProveedor' => 'idCgProveedores']);
    }

    /**
     * Gets query for [[IdCgRegional0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdCgRegional0()
    {
        return $this->hasOne(CgRegionales::class, ['idCgRegional' => 'idCgRegional']);
    }

    /**
     * Gets query for [[IdUser0]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdUser0()
    {
        return $this->hasOne(User::class, ['id' => 'idUser']);
    }

    /**
     * Gets query for [[RadiEnviosDevolucions]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getRadiEnviosDevolucions()
    {
        return $this->hasMany(RadiEnviosDevolucion::class, ['idRadiEnvio' => 'idRadiEnvio']);
    }

    /**
     * Gets query for [[IdNivelGeografico20]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico20()
    {
        return $this->hasOne(NivelGeografico2::class, ['nivelGeografico2' => 'idNivelGeografico2']);
    }

    /**
     * Gets query for [[IdNivelGeografico10]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico10()
    {
        return $this->hasOne(NivelGeografico1::class, ['nivelGeografico1' => 'idNivelGeografico1']);
    }

    /**
     * Gets query for [[IdNivelGeografico30]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getIdNivelGeografico30()
    {
        return $this->hasOne(NivelGeografico3::class, ['nivelGeografico3' => 'idNivelGeografico3']);
    }

    /**
     * Devuelve el código de estado
     * @return int
     */
    public function getEstadoCode(): int
    {
        return $this->estadoRadiEnvio;
    }
}
