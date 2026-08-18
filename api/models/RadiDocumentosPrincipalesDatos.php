<?php
/**
 * Módulo de Gestión Documental
 *
 * Este archivo define el modelo ActiveRecord para la tabla RadiDocumentosPrincipalesDatos,
 * que almacena los datos del documento principal generado (proyección, respuesta, respuesta rápida).
 *
 * @category     Gestion Documental
 * @package      Orfeo NG 
 * @subpackage   Documentos Principales Datos
 * @author       Skina Technologies SAS (http://www.skinatech.com)
 * @license      Mixta <https://orfeolibre.org/inicio/licencia-de-orfeo-ng/>
 * @license      ./LICENSE.txt
 * @link         http://www.orfeolibre.org
 * @since        Archivo disponible desde la versión 1.0.0
 *
 * @copyright    2023 Skina Technologies SAS
 */

namespace api\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * This is the model class for table "RadiDocumentosPrincipalesDatos".
 *
 * @property int $idRadiDocumentoPrincipalDato Identificador único del registro
 * @property int $idRadiRadicado Identificador del radicado asociado
 * @property int $idUser Usuario que generó el documento
 * @property string $tipoDocumento Tipo de documento (proyeccion, respuesta, respuestaRapida)
 * @property int|null $idCgPlantilla Identificador de la plantilla usada (si aplica)
 * @property string|null $encabezado Texto del encabezado
 * @property string|null $remitentes Remitentes del documento
 * @property string|null $asunto Asunto del documento
 * @property string|null $cuerpo Cuerpo del documento
 * @property string|null $proyectoRevisoAprobo Texto de revisión/aprobación
 * @property string|null $destinatario Nombre del destinatario (respuesta)
 * @property string|null $direccionDestinatario Dirección del destinatario
 * @property string|null $paisDestinatario País del destinatario
 * @property string|null $departamentoDestinatario Departamento del destinatario
 * @property string|null $municipioDestinatario Municipio del destinatario
 * @property string|null $emailDestinatario Email del destinatario
 * @property string|null $fechaRadicado Fecha del radicado
 * @property string|null $rutaArchivo Ruta física del archivo PDF
 * @property string|null $nombreArchivo Nombre del archivo PDF
 * @property string|null $tamanoArchivo Tamaño del archivo PDF
 * @property string|null $estadoDocumento Estado del documento
 * @property string $fechaCreacion Fecha de creación del registro
 * @property string|null $piePagina Texto del pie de página
 */
class RadiDocumentosPrincipalesDatos extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'RadiDocumentosPrincipalesDatos';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['idRadiRadicado', 'idUser', 'tipoDocumento', 'idRadiDocumentoPrincipal'], 'required'],
            [['idRadiRadicado', 'idUser', 'idCgPlantilla', 'idRadiDocumentoPrincipal'], 'integer'],
            [['encabezado', 'remitentes', 'asunto', 'cuerpo', 'proyectoRevisoAprobo', 'destinatario', 'direccionDestinatario','piePagina'], 'string'],
            [['fechaRadicado', 'fechaCreacion'], 'safe'],
            [['paisDestinatario', 'departamentoDestinatario', 'municipioDestinatario'], 'string', 'max' => 100],
            [['emailDestinatario'], 'string', 'max' => 255],
            [['rutaArchivo'], 'string', 'max' => 500],
            [['nombreArchivo'], 'string', 'max' => 255],
            [['tamanoArchivo', 'estadoDocumento'], 'string', 'max' => 50],
            [['tipoDocumento'], 'in', 'range' => ['proyeccion','respuesta','respuestaRapida']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'idRadiDocumentoPrincipalDato' => 'Id documento principal dato',
            'idRadiRadicado' => 'Id radicado',
            'idRadiDocumentoPrincipal' => 'Id documento principal',
            'idUser' => 'Usuario creador',
            'tipoDocumento' => 'Tipo de documento',
            'idCgPlantilla' => 'Id plantilla',
            'encabezado' => 'Encabezado',
            'remitentes' => 'Remitentes',
            'asunto' => 'Asunto',
            'cuerpo' => 'Cuerpo',
            'proyectoRevisoAprobo' => 'Proyecto revisó/aprobó',
            'destinatario' => 'Destinatario',
            'direccionDestinatario' => 'Dirección destinatario',
            'paisDestinatario' => 'País destinatario',
            'departamentoDestinatario' => 'Departamento destinatario',
            'municipioDestinatario' => 'Municipio destinatario',
            'emailDestinatario' => 'Email destinatario',
            'fechaRadicado' => 'Fecha radicado',
            'rutaArchivo' => 'Ruta archivo',
            'nombreArchivo' => 'Nombre archivo',
            'tamanoArchivo' => 'Tamaño archivo',
            'estadoDocumento' => 'Estado documento',
            'fechaCreacion' => 'Fecha creación',
            'piePagina' => 'Pie de página',
        ];
    }
}
