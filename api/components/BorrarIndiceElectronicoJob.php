<?php

namespace api\components;
use api\models\GdExpedientes;
use api\models\GdIndices;
use DOMDocument;
use Yii;
use yii\base\BaseObject;
use yii\queue\JobInterface;

class BorrarIndiceElectronicoJob extends BaseObject implements JobInterface
{
    public $bodegaXml;
    public $expedienteId;
    public $idGdExpedienteInclusion;
    public $idGdExpedienteDocumento;
    public $idGdReferenciaCruzada;
    public $nombreDocumentoGdIndice;

    public function execute($queue)
    {
        // Configura @webroot para acceso correcto a la bodega
        Yii::setAlias('@webroot', realpath(dirname(__FILE__) . '/../web'));

        // GdIndice a borrar
        $modelIndice = GdIndices::findOne([
            'idGdExpedienteDocumento' => $this->idGdExpedienteDocumento,
            'idGdReferenciaCruzada' => $this->idGdReferenciaCruzada,
            'idGdExpedienteInclusion' => $this->idGdExpedienteInclusion,
            'nombreDocumentoGdIndice' => $this->nombreDocumentoGdIndice
        ]);
        $orden = $modelIndice->ordenDocumentoGdIndice;

        $modelExpediente = GdExpedientes::findOne(['idGdExpediente' => $this->expedienteId]);
        $numeroExpediente = $modelExpediente->numeroGdExpediente;

        // Comienza transacción en base de datos
        $transaction = Yii::$app->db->beginTransaction();

        // Lo elimina de base de datos
        if (!$modelIndice->delete()) {
            throw new \RuntimeException('Se obtuvieron errores al guardar índice electrónico: ' . json_encode($modelIndice->getErrors()));
        }

        $fileNameXML = "indice_electronico_$numeroExpediente.xml";
        $dom = $this->getXMLDom($fileNameXML);
        $elementosXML = $dom->getElementsByTagName('DocumentoIndizado');

        // Busca el elemento XML a borrar
        foreach ($elementosXML as $key => $elemento) {
            $ids = $elemento->getElementsByTagName('Id');

            // Verifica si es el elemento a borrar
            if ($ids->item(0)->nodeValue === $modelIndice->indiceContenidoGdIndice) {
                $elemento->parentNode->removeChild($elemento);
                $keyBorrado = $key; // Guarda índice de elemento borrado
                break;
            }
        }

        // Indices para actualizar el orden
        $indicesPosteriores = $this->getIndicesPosteriores($orden);

        $idXML = $keyBorrado;
        $orden--;
        foreach ($indicesPosteriores as $indicePosterior) {
            // Actualiza el orden del GdIndices
            $indicePosterior->ordenDocumentoGdIndice = ++$orden;
            $indicePosterior->save();

            // Actualiza el orden del XML
            $elementoXML = $elementosXML->item($idXML++);
            $elementoXML->getElementsByTagName('Orden_Documento_Expediente')->item(0)->nodeValue = $orden;
            $elementoXML->getElementsByTagName('Id')->item(0)->nodeValue = $modelExpediente->numeroGdExpediente . $orden . 'TD';
        }

        // Guarda el último orden para el expediente
        $modelExpediente->numeracionGdExpediente = $orden;
        $modelExpediente->save();

        // Guarda el XML
        $xml = $dom->saveXML();
        if ($xml === false) {
            $transaction->rollBack();
            throw new \RuntimeException('No se puedo obtener el XML de índice electrónico');
        }

        if (!HelperBodega::saveContent($this->bodegaXml, $fileNameXML, $xml, true)) {
            $transaction->rollBack();
            throw new \RuntimeException('No se pudo guardar el XML de índice electrónico');
        }

        $transaction->commit();
    }

    private function getXMLDom(string $fileNameXML): DOMDocument
    {
        $downloadResult = HelperBodega::download($this->bodegaXml, $fileNameXML);
        if ($downloadResult === false) {
            throw new \RuntimeException("Archivo de índice electrónico $fileNameXML no fue encontrado");
        }

        $dom = new DOMDocument();
        $dom->loadXML($downloadResult);

        return $dom;
    }

    /**
     * Devuelve los GdIndices del expediente que van después del GdIndices borrado
     * @param int $orden orden del índice borrado
     * @return array<GdIndices> los correspondientes a los índices que van después del índice borrado.
     */
    private function getIndicesPosteriores($orden)
    {
        $indicesPosterioresQuery = GdIndices::find()->where(['>', 'ordenDocumentoGdIndice', $orden]);
        HelperQueryDb::getQuery('leftJoin', $indicesPosterioresQuery, 'gdExpedienteDocumentos', ['gdIndices' => 'idGdExpedienteDocumento', 'gdExpedienteDocumentos' => 'idGdExpedienteDocumento']);
        HelperQueryDb::getQuery('leftJoin', $indicesPosterioresQuery, 'gdReferenciasCruzadas', ['gdIndices' => 'idGdReferenciaCruzada', 'gdReferenciasCruzadas' => 'idGdReferenciaCruzada']);
        HelperQueryDb::getQuery('leftJoin', $indicesPosterioresQuery, 'gdExpedientesInclusion', ['gdIndices' => 'idGdExpedienteInclusion', 'gdExpedientesInclusion' => 'idGdExpedienteInclusion']);

        $indicesPosterioresQuery->andWhere([
            'or',
            ['gdExpedienteDocumentos.idGdExpediente' => $this->expedienteId],
            ['gdReferenciasCruzadas.idGdExpediente' => $this->expedienteId],
            ['gdExpedientesInclusion.idGdExpediente' => $this->expedienteId]
        ]);
        $indicesPosterioresQuery->orderBy(['ordenDocumentoGdIndice' => SORT_ASC]);

        return $indicesPosterioresQuery->all();
    }
}
