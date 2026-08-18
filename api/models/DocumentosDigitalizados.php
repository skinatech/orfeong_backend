<?php

namespace api\models;

use Yii;
use yii\base\Model;
use yii\helpers\FileHelper;

/**
 * This is the model class for table "documentosdigitalizados".
 *
 * @property int $idDocumentosDigitalizados
 * @property string $idArchivoPlano
 * @property int $numeroDocumentoCliente
 * @property string $nombreCliente
 * @property string $fechaInicial
 * @property string $notas
 * @property int $serie
 * @property int $subserie
 * @property int $tipoDocumental
 * @property string $nombreGdExpediente
 * @property string $rutaArchivo
 * @property string $nombreArchivo
 * @property string $extensionArchivo
 * @property string $creacionDocumentoDigitalizado
 */
class DocumentosDigitalizados extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'documentosDigitalizados';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idArchivoPlano', 'numeroDocumentoCliente', 'nombreCliente', 'fechaInicial', 'notas', 'serie', 'subserie', 'tipoDocumental', 'nombreGdExpediente', 'rutaArchivo', 'nombreArchivo', 'extensionArchivo', 'creacionDocumentoDigitalizado', 'idUser'], 'required'],
            [['numeroDocumentoCliente', 'idArchivoPlano', 'idUser'], 'integer'],
            [['fechaInicial', 'creacionDocumentoDigitalizado'], 'safe'],
            [['nombreCliente', 'nombreGdExpediente', 'rutaArchivo', 'nombreArchivo', 'serie', 'subserie', 'tipoDocumental'], 'string', 'max' => 255],
            [['notas'], 'string', 'max' => 500],
            [['extensionArchivo'], 'string', 'max' => 11],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idDocumentosDigitalizados' => 'ID',
            'idArchivoPlano' => 'ID Archivo Plano',
            'idUser' => 'ID Usuario',
            'numeroDocumentoCliente' => 'Número de Identificación',
            'nombreCliente' => 'Nombre del Cliente',
            'fechaInicial' => 'Fecha Inicial',
            'notas' => 'Notas',
            'serie' => 'Serie',
            'subserie' => 'Subserie',
            'tipoDocumental' => 'Tipo Documental',
            'nombreGdExpediente' => 'Nombre del Expediente',
            'rutaArchivo' => 'Ruta del Archivo',
            'nombreArchivo' => 'Nombre del Archivo',
            'extensionArchivo' => 'Extensión del Archivo',
            'creacionDocumentoDigitalizado' => 'Fecha de Digitalización',
        ];
    }

    /**
     * Relaciones
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'idUser']);
    }

    
}
