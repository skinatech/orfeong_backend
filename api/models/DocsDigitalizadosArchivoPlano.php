<?php

namespace api\models;

use Yii;

/**
 * This is the model class for table "docsdigitalizadosArchivoPlano".
 *
 * @property int $idArchivoPlano
 * @property string $nombreArchivoPlano
 * @property string $rutaArchivoPlano
 * @property int $cantidadRegistros
 * @property string $fechaCarga
 * @property int $idUser
 *
 * @property User $user
 * @property DocumentosDigitalizados[] $documentosDigitalizados
 */
class DocsdigitalizadosArchivoPlano extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'docsDigitalizadosArchivoPlano';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['nombreArchivoPlano', 'rutaArchivoPlano', 'cantidadRegistros', 'idUser'], 'required'],
            [['cantidadRegistros', 'idUser'], 'integer'],
            [['fechaCarga'], 'safe'],
            [['nombreArchivoPlano', 'rutaArchivoPlano'], 'string', 'max' => 255],
            [['idUser'], 'exist', 'skipOnError' => true, 'targetClass' => User::class, 'targetAttribute' => ['idUser' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idArchivoPlano' => 'ID Archivo Plano',
            'nombreArchivoPlano' => 'Nombre Archivo Plano',
            'rutaArchivoPlano' => 'Ruta Archivo Plano',
            'cantidadRegistros' => 'Cantidad de Registros',
            'fechaCarga' => 'Fecha de Carga',
            'idUser' => 'Usuario que cargó',
        ];
    }

    /**
     * Gets query for [[User]].
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'idUser']);
    }

    /**
     * Gets query for [[DocumentosDigitalizados]].
     */
    public function getDocumentosDigitalizados()
    {
        return $this->hasMany(DocumentosDigitalizados::class, ['idArchivoPlano' => 'idArchivoPlano']);
    }
}
