<?php

namespace api\models;

class CgEnvioTarifa extends \yii\db\ActiveRecord
{
        
    /**
     * Nombre de la tabla asociada a este modelo.
     *
     * @return string
     */
    public static function tableName()
    {
        return 'cgEnvioTarifas';
    }

    /**
     * Define las reglas de validación para los atributos del modelo.
     * 
     * Las reglas incluyen:
     * - Validación de tipo entero para IDs y campos numéricos enteros
     * - Validación de tipo decimal para la tarifa de envío
     * - Campo de fecha marcado como 'safe' para procesamiento especial
     *
     * @return array[] Lista de reglas de validación según el formato de Yii2
     *                 [['atributo1', 'atributo2'], 'validador', ...opciones...]
     */
    public function rules()
    {
        return [
            [['idCgEnvioTarifas', 'idCgProveedor', 'idCgEnvioServicios', 'estadoCgEnvioTarifas', 'minimoGramos', 'maximoGramos', 'cobertura'], 'integer'],
            [['tarifaEnvio'], 'number'],
            
        ];
    }

    /**
     * Devuelve las etiquetas (labels) legibles para los atributos del modelo.
     *
     * Se utiliza principalmente en interfaces y mensajes para mostrar nombres descriptivos
     * en lugar de los nombres de columna. Retorna un array asociativo
     * donde la clave es el nombre del atributo y el valor la etiqueta mostrada.
     *
     *@return string[] Array asociativo atributo => etiqueta
     */
    public function attributeLabels()
    {
        return [
            'idCgEnvioTarifas' => 'ID Tarifa de Envío',
            'idCgProveedor' => 'ID Proveedor',
            'idCgEnvioServicios' => 'ID Servicio de Envío',
            'estadoCgEnvioTarifa' => 'Estado de la Tarifa de Envío',
            'minimoGramos' => 'Mínimo en gramos',
            'maximoGramos' => 'Máximo en gramos',
            'tarifaEnvio' => 'Tarifa de Envío',
            'estadoCgEnvioTarifas' => 'Estado de la Tarifa de Envío',
            'creacionCgEnvioTarifas' => 'Fecha de Creación',
            'Cobertura', 'idCgCobertura de CgCoberturas'
        ];
    }

    /**
     * Relación con el modelo CgProveedores.
     * Retorna el proveedor asociado a la tarifa de envío.
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCgProveedor()
    {
        return $this->hasOne(CgProveedores::class, ['idCgProveedor' => 'idCgProveedor']);
    }
    
    /**
     * Relación con el modelo CgEnvioServicios.
     * Retorna el servicio de envío asociado a la tarifa.
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCgServicio()
    {
        return $this->hasOne(CgEnvioServicios::class, ['idCgEnvioServicio' => 'idCgEnvioServicios']);
    }

    /**
     * Relación con el modelo CgEstados.
     * Retorna el estado asociado al servicio de envío de la tarifa.
     *
     * @return \yii\db\ActiveQuery
     */
    public function getEstado()
    {
        return $this->hasOne(CgEstados::class, ['estado' => 'estadoCgEnvioTarifas']);
    }
    /**
     * Relación con el modelo CgCoberturas.
     * Retorna el tipo de cobertura de envío de la tarifa.
     *
     * @return \yii\db\ActiveQuery
     */
    public function getcgCoberturas()
    {
        return $this->hasOne(CgCobertura::class, ['idCgCobertura' => 'cobertura']);
    }
    
}