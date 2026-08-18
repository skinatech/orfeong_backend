<?php
/**
 * Modelo de CgEntidadesTrasladoRadicados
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

 class CgEntidadesTrasladoRadicado extends \yii\db\ActiveRecord
 {
        /**
         * {@inheritdoc}
         */
        public static function tableName()
        {
            return 'cgEntidadesTrasladoRadicado';
        }

        /**
         * {@inheritdoc}
         */
        public function rules()
        {
            return [
                [['nombreEntidad'], 'required'],
            ];
        }

        /**
         * {@inheritdoc}
         */
        public function attributeLabels()
        {
            return [
                'nombreEntidad' => 'Nombre entidad',
                'estadoCgEntidadesTrasladoRadicado' => 'Estado',
                'idCgEntidadestrasladoRadicado' => 'Id dependencias traslado radicado',
            ];
        }
 }
 