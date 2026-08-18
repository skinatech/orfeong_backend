<?php

namespace api\components;
use api\models\GdExpedientes;
use api\models\GdIndices;
use api\models\GdTrdTiposDocumentales;
use Yii;
use yii\base\BaseObject;
use yii\queue\JobInterface;

class GenerarIndiceElectronicoJob extends BaseObject implements JobInterface
{
    public $bodegaXml;
    public $expedienteId;
    public $xml;
    public $idGdExpedienteInclusion;
    public $idGdExpedienteDocumento;
    public $idGdReferenciaCruzada;
    public $tamanoGdIndice;
    public $nombreDocumentoGdIndice;
    public $idGdTrdTipoDocumental;
    public $creacionDocumentoGdIndice;
    public $formatoDocumentoGdIndice;
    public $descripcionGdIndice;
    public $usuarioGdIndice;
    public $fechaIncorporacion;
    public $origenGdIndice;
    public $numPages;
    public $usuario;

    // Campos para log
    public $ipCliente;
    public $identityUserId;
    public $identityUsername;
    public $controllerRoute;
    public $crearEventoTextLog;
    public $origenText;
    public $userId;
    public $userName; 


    public function execute($queue)
    {
        Yii::setAlias('@webroot', realpath(dirname(__FILE__) . '/../web'));

        $already = GdIndices::find()->where([
            'idGdExpedienteDocumento' => $this->idGdExpedienteDocumento,
            'idGdReferenciaCruzada' => $this->idGdReferenciaCruzada,
            'idGdExpedienteInclusion' => $this->idGdExpedienteInclusion,
            'nombreDocumentoGdIndice' => $this->nombreDocumentoGdIndice
        ])->exists();

        if ($already) { // Ya está en el índice
            return;
        }

        $transaction = Yii::$app->db->beginTransaction();
        $modelExpediente = GdExpedientes::find()->where(['idGdExpediente' => $this->expedienteId])->one();

        # Se obtiene la numeración del expediente
        $orden = $modelExpediente->numeracionGdExpediente;
        $orden++;

        # Se almacena información a indices.
        $modelIndice = new GdIndices();

        $modelIndice->indiceContenidoGdIndice = $modelExpediente->numeroGdExpediente . $orden . 'TD';
        $modelIndice->idGdExpedienteInclusion = $this->idGdExpedienteInclusion;
        $modelIndice->idGdExpedienteDocumento = $this->idGdExpedienteDocumento;
        $modelIndice->idGdReferenciaCruzada = $this->idGdReferenciaCruzada;
        $modelIndice->valorHuellaGdIndice = $this->xml['hash']['encryptedData']['encrypted'];
        $modelIndice->funcionResumenGdIndice = $this->xml['hash']['function'];
        $modelIndice->ordenDocumentoGdIndice = $orden;
        $modelIndice->tamanoGdIndice = $this->tamanoGdIndice;
        $modelIndice->rutaXmlGdIndice = $this->xml['rutaXml'];
        $modelIndice->nombreDocumentoGdIndice = $this->nombreDocumentoGdIndice;
        $modelIndice->idGdTrdTipoDocumental = $this->idGdTrdTipoDocumental;
        $modelIndice->creacionDocumentoGdIndice = $this->creacionDocumentoGdIndice;
        $modelIndice->formatoDocumentoGdIndice = $this->formatoDocumentoGdIndice;
        $modelIndice->descripcionGdIndice = $this->descripcionGdIndice;
        $modelIndice->usuarioGdIndice = $this->usuarioGdIndice;
        $modelIndice->origenGdIndice = $this->origenGdIndice;

        $modelIndice->paginaInicioGdIndice = 1;
        $modelIndice->paginaFinalGdIndice = $this->numPages;

        if (!$modelIndice->save()) {
            $transaction->rollBack();
            return [
                'ok' => false,
                'data' => [
                    'response' => [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $modelIndice->getErrors(),
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ]
                ]
            ];
        }

        $numeroExpediente = $modelExpediente->numeroGdExpediente;

        $generacionIndice = $this->generateIndiceXml($modelIndice, $numeroExpediente);

        if (!$generacionIndice['ok']) {
            $transaction->rollBack();
            return [
                'ok' => false,
                'data' => [
                    'response' => [
                        'message' => Yii::t('app', 'errorValidacion'),
                        'data' => $generacionIndice['data']['message'],
                        'status' => Yii::$app->params['statusErrorValidacion'],
                    ]
                ]
            ];
        }

        $this->logIndice($modelIndice, $modelExpediente);

        $modelExpediente->numeracionGdExpediente = $orden;
        $modelExpediente->save();

        $transaction->commit();
    }

    private function generateIndiceXml($modelIndice, $numeroExpediente)
    {
        $path = $this->bodegaXml;
        $fileName = "indice_electronico_$numeroExpediente.xml";

        $downloadResult = HelperBodega::download($path, $fileName);

        /** Verifica si ya existe el indice electronico en html */
        if ($downloadResult !== false) {
            $xml = $downloadResult;

            $xml = str_replace('</TipoDocumentoFoliado>', '', $xml);

        } else {
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $xml .= "\n";
            $xml .= '<TipoDocumentoFoliado xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
            $xml .= "\n";
        }

        $xml .= " <DocumentoIndizado>\n";

        $xml .= " <Id>$modelIndice->indiceContenidoGdIndice</Id>\n ";
        $xml .= " <Nombre_Documento>$modelIndice->nombreDocumentoGdIndice</Nombre_Documento>\n ";
        $xml .= " <Tipologia_Documental>" . $modelIndice->gdTrdTipoDocumental->nombreTipoDocumental . "</Tipologia_Documental>\n ";
        $xml .= " <Fecha_Creacion_Documento>$modelIndice->creacionDocumentoGdIndice</Fecha_Creacion_Documento>\n ";
        $xml .= " <Fecha_Incorporacion_Expediente>" . $this->fechaIncorporacion . "</Fecha_Incorporacion_Expediente>\n ";
        $xml .= " <Valor_Huella>$modelIndice->valorHuellaGdIndice</Valor_Huella>\n ";
        $xml .= " <Funcion_Resumen>$modelIndice->funcionResumenGdIndice</Funcion_Resumen>\n ";
        $xml .= " <Orden_Documento_Expediente>$modelIndice->ordenDocumentoGdIndice</Orden_Documento_Expediente>\n ";
        $xml .= " <Pagina_Inicio>$modelIndice->paginaInicioGdIndice</Pagina_Inicio>\n ";
        $xml .= " <Pagina_Fin>$modelIndice->paginaFinalGdIndice</Pagina_Fin>\n ";
        $xml .= " <Formato>$modelIndice->formatoDocumentoGdIndice</Formato>\n ";
        $xml .= " <Tamano>$modelIndice->tamanoGdIndice</Tamano>\n ";
        $xml .= " <Origen>$this->origenGdIndice</Origen>\n ";

        $xml .= " </DocumentoIndizado>\n";

        $xml .= " </TipoDocumentoFoliado>\n";

        if (!HelperBodega::saveContent($path, $fileName, $xml, true)) {
            return [
                'ok' => false,
                'data' => [
                    'message' => Yii::t('app', 'notPermissionsDirectory')
                ]
            ];
        }

        return [
            'ok' => true
        ];
    }

    private function logIndice($modelIndice, $modelExpediente)
    {
        $numeroExpediente = $modelExpediente->numeroGdExpediente;

        $tipoDocuental = GdTrdTiposDocumentales::find()
            ->where(['idGdTrdTipoDocumental' => $modelIndice->idGdTrdTipoDocumental])
            ->one()->nombreTipoDocumental;

        $dataIndice = 'Id: ' . $modelIndice->idGdIndice;
        $dataIndice .= ', Índice contenido: ' . $modelIndice->indiceContenidoGdIndice;
        $dataIndice .= ', Función resumen: ' . $modelIndice->funcionResumenGdIndice;
        $dataIndice .= ', Nombre documento: ' . $modelIndice->nombreDocumentoGdIndice;
        $dataIndice .= ', Orden documento: ' . $modelIndice->ordenDocumentoGdIndice;
        $dataIndice .= ', Tamaño documento: ' . $modelIndice->tamanoGdIndice;
        $dataIndice .= ', Fecha documento: ' . $modelIndice->creacionDocumentoGdIndice;
        $dataIndice .= ', Formato documento: ' . $modelIndice->formatoDocumentoGdIndice;
        $dataIndice .= ', Tipo documental: ' . $tipoDocuental;
        $dataIndice .= ', Descripción: ' . $modelIndice->descripcionGdIndice;
        $dataIndice .= ', Ruta xml: ' . $modelIndice->rutaXmlGdIndice;
        $dataIndice .= ', Origen: ' . $this->origenText;
        $dataIndice .= ', Fecha creación: ' . $modelIndice->CreacionGdIndice;
        $dataIndice .= ', Usuario: ' . $this->usuario;

        /***    Log de Auditoria  ***/
        HelperLog::logAdd(
            true,
            $this->identityUserId, //Id user
            $this->identityUsername, //username
            $this->controllerRoute, //Modulo
            $this->crearEventoTextLog . ", en la tabla gdIndices relacionado al expediente con número: $numeroExpediente", //texto para almacenar en el evento
            '',
            $dataIndice, //Data
            array(), //No validar estos campos
            $this->ipCliente
        );
        /***    Fin log Auditoria   ***/
    }
}
