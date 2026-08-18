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
namespace api\components;

use api\models\GdIndices;
use DOMDocument;
use Yii;

use api\models\User;
use api\models\RadiRadicados;
use api\models\RadiDocumentos;
use api\models\RadiDocumentosPrincipales;
use api\models\GdExpedientes;
use api\models\GdExpedientesInclusion;
use api\models\GdTrdTiposDocumentales;
use api\models\CgEstados;
use api\components\GenerarIndiceElectronicoJob;

class HelperIndiceElectronico
{

    public static function addFilingDocumentsToIndex($idRadicado, $modelExpedienteInclusion)
    {

        $xml = self::getXmlParams($modelExpedienteInclusion->gdExpediente);

        $modelRadicado = RadiRadicados::find()
            ->where(['idRadiRadicado' => $idRadicado])
            ->one();

        $docuemntosPrincipales = RadiDocumentosPrincipales::find()
            ->where(['idRadiRadicado' => $idRadicado])
            //->andWhere(['imagenPrincipalRadiDocumento' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])
            ->andWhere([
                'estadoRadiDocumentoPrincipal' => [
                    CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado'),
                    CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente'),
                    CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente'),
                ]
            ])
            ->asArray()->all();

        $docuemntos = RadiDocumentos::find()
            ->where(['idRadiRadicado' => $idRadicado])
            ->asArray()->all();

        $documentosMerge = array_merge($docuemntosPrincipales, $docuemntos);

        foreach ($documentosMerge as $documentoItem) {
            $result = self::addDocumentToIndex($documentoItem, $modelExpedienteInclusion, $xml, $modelRadicado);
            if (!$result['ok']) {

                return [
                    'ok' => false,
                    'data' => [
                        'response' => $result['data']['response'],
                    ]
                ];

            }

        }

        return [
            'ok' => true
        ];
    }

    /**
     * Función donde valida que se ha agregado un documento ya sea anexo o plantilla
     * @param $documento [Model de RadiDocumentos o RadiDocumentosPrincipales]
     * @param $modelExpedienteInclusion [Model de expediente inclusion]
     * @return array<string, mixed>
     *  */
    public static function addDocumentToIndex($documento, $modelExpedienteInclusion, $xml, $radicado = null)
    {
        # Se obtiene la numeración del expediente
        $modelExpediente = $modelExpedienteInclusion->gdExpediente;

        # Datos del usuario
        $modelUser = User::find()
            ->where(['id' => $documento['idUser']])
            ->one();

        $userId = $modelUser->id;
        $userName = $modelUser->username;
        $usuario = $modelUser->userDetalles->nombreUserDetalles . ' ' . $modelUser->userDetalles->apellidoUserDetalles;
        $userDependencia = $modelUser->gdTrdDependencia->nombreGdTrdDependencia;

        $fechaIncorporacion = $modelExpedienteInclusion->creacionGdExpedienteInclusion;

        # Si el estado es combinación de correspondencia se agrega la información de la planilla al indice
        if (isset($documento['estadoRadiDocumentoPrincipal'])) {

            # Una ves se valida que es imagen principal para poderlo agregar al indece se valida que sea firmado
            if (
                $documento['estadoRadiDocumentoPrincipal'] == CgEstados::getCodigoEstado('statusDocsPrincipales', 'Firmado')
                || $documento['estadoRadiDocumentoPrincipal'] == CgEstados::getCodigoEstado('statusDocsPrincipales', 'FirmadoFisicamente')
                || $documento['estadoRadiDocumentoPrincipal'] == CgEstados::getCodigoEstado('statusDocsPrincipales', 'firmadoDigitalmente')
            ) {
                $path = dirname($documento['rutaRadiDocumentoPrincipal']);
                $fileName = basename($documento['rutaRadiDocumentoPrincipal']);
                $numPages = self::getNumPages($documento['extensionRadiDocumentoPrincipal'], $path, $fileName);

                self::pushToQueue([
                    'expedienteId' => $modelExpediente->idGdExpediente,
                    'xml' => $xml,
                    'idGdExpedienteInclusion' => $modelExpedienteInclusion->idGdExpedienteInclusion,
                    'idGdExpedienteDocumento' => null,
                    'idGdReferenciaCruzada' => null,
                    'tamanoGdIndice' => $documento['tamanoRadiDocumentoPrincipal'],
                    'nombreDocumentoGdIndice' => $documento['nombreRadiDocumentoPrincipal'],
                    'idGdTrdTipoDocumental' => $radicado['idTrdTipoDocumental'],
                    'creacionDocumentoGdIndice' => $documento['creacionRadiDocumentoPrincipal'],
                    'formatoDocumentoGdIndice' => $documento['extensionRadiDocumentoPrincipal'],
                    'descripcionGdIndice' => 'Documento principal',
                    'usuarioGdIndice' => $usuario . ' - ' . $userDependencia,
                    'origenGdIndice' => Yii::$app->params['origen']['Electronico'],
                    'numPages' => $numPages,
                    'fechaIncorporacion' => $fechaIncorporacion,
                    'usuario' => $usuario,
                    'userId' => $userId,
                    'userName' => $userName,
                ]);
            } else {
                // No se necesita indexar al expediente
                return [
                    'ok' => true,
                ];
            }

        } else { //Si no, es un anexo y almacena la información de radiDocumentos
            $numPages = self::getNumPages($documento['extencionRadiDocumento'], $documento['rutaRadiDocumento'], $documento['nombreRadiDocumento']);

            self::pushToQueue([
                'expedienteId' => $modelExpediente->idGdExpediente,
                'xml' => $xml,
                'idGdExpedienteInclusion' => $modelExpedienteInclusion->idGdExpedienteInclusion,
                'idGdExpedienteDocumento' => null,
                'idGdReferenciaCruzada' => null,
                'tamanoGdIndice' => $documento['tamanoRadiDocumento'],
                'nombreDocumentoGdIndice' => $documento['nombreRadiDocumento'],
                'idGdTrdTipoDocumental' => $documento['idGdTrdTipoDocumental'],
                'creacionDocumentoGdIndice' => $documento['creacionRadiDocumento'],
                'formatoDocumentoGdIndice' => $documento['extencionRadiDocumento'],
                'descripcionGdIndice' => $documento['descripcionRadiDocumento'],
                'usuarioGdIndice' => $usuario . ' - ' . $userDependencia,
                'origenGdIndice' => Yii::$app->params['origen']['Digitalizado'],
                'numPages' => $numPages,
                'fechaIncorporacion' => $fechaIncorporacion,
                'usuario' => $usuario,
                'userId' => $userId,
                'userName' => $userName,
            ]);
        }

        return [
            'ok' => true
        ];
    }

    /**
     * Borra un documento del índice.
     * @param RadiDocumentos $documento modelo del documento
     * @param GdExpedientesInclusion $modelExpedienteInclusion Modelo de inclusión en expediente
     */
    public static function deleteDocumentFromIndex($documento, $modelExpedienteInclusion)
    {
        Yii::$app->indiceElectronicoQueue->push(new BorrarIndiceElectronicoJob([
            'expedienteId' => $modelExpedienteInclusion->idGdExpediente,
            'idGdExpedienteInclusion' => $modelExpedienteInclusion->idGdExpedienteInclusion,
            'idGdExpedienteDocumento' => null,
            'idGdReferenciaCruzada' => null,
            'nombreDocumentoGdIndice' => $documento['nombreRadiDocumento'],
            'bodegaXml' => Yii::$app->params['routeElectronicIndex']
        ]));

        return [
            'ok' => true
        ];
    }

    /**
     * Función donde valida que se ha agregado un documento de forma manual al expediente
     * @param $documento [Model de GdExpedienteDocumentos]
     * @param $modelExpediente [Model de expediente]
     * @return array<string, mixed>
     */
    public static function addDocumentUploadToExpedient($documento, $modelExpediente, $xml)
    {
        # Datos del usuario
        $modelUser = User::find()
            ->where(['id' => $documento->idUser])
            ->one();

        $usuario = $modelUser->userDetalles->nombreUserDetalles . ' ' . $modelUser->userDetalles->apellidoUserDetalles;
        $userDependencia = $modelUser->gdTrdDependencia->nombreGdTrdDependencia;
        $numPages = self::getNumPages($documento['extensionGdExpedienteDocumento'], $documento['rutaGdExpedienteDocumento'], $documento['nombreGdExpedienteDocumento']);

        self::pushToQueue([
            'expedienteId' => $modelExpediente->idGdExpediente,
            'xml' => $xml,
            'idGdExpedienteInclusion' => null,
            'idGdExpedienteDocumento' => $documento->idGdExpedienteDocumento,
            'idGdReferenciaCruzada' => null,
            'tamanoGdIndice' => $documento->tamanoGdExpedienteDocumento,
            'nombreDocumentoGdIndice' => $documento->nombreGdExpedienteDocumento,
            'idGdTrdTipoDocumental' => $documento->idGdTrdTipoDocumental,
            'creacionDocumentoGdIndice' => $documento->creacionGdExpedienteDocumento,
            'formatoDocumentoGdIndice' => $documento->extensionGdExpedienteDocumento,
            'descripcionGdIndice' => $documento->observacionGdExpedienteDocumento,
            'usuarioGdIndice' => $usuario . ' - ' . $userDependencia,
            'origenGdIndice' => Yii::$app->params['origen']['Digitalizado'],
            'numPages' => $numPages,
            'fechaIncorporacion' => $documento->creacionGdExpedienteDocumento,
            'usuario' => $usuario,
        ]);

        return [
            'ok' => true
        ];
    }

    /**
     * Función donde valida que se ha agregado una referencia cruzada al expediente
     * @param $documento [Model de GdReferenciasCruzadas]
     * @param $modelExpediente [Model de expediente]
     * @return array<string, mixed>
     */
    public static function addCrossReferenceToExpedient($documento, $modelExpediente, $xml, $tamano)
    {
        # Datos del usuario
        $modelUser = User::find()
            ->where(['id' => $documento->idUserGdReferenciaCruzada])
            ->one();

        $usuario = $modelUser->userDetalles->nombreUserDetalles . ' ' . $modelUser->userDetalles->apellidoUserDetalles;
        $userDependencia = $modelUser->gdTrdDependencia->nombreGdTrdDependencia;

        $numPages = self::getPDFNumPages($documento->rutaGdReferenciasCruzada, $documento->nombreGdReferenciaCruzada);

        self::pushToQueue([
            'expedienteId' => $modelExpediente->idGdExpediente,
            'xml' => $xml,
            'idGdExpedienteInclusion' => null,
            'idGdExpedienteDocumento' => null,
            'idGdReferenciaCruzada' => $documento->idGdReferenciaCruzada,
            'tamanoGdIndice' => $tamano,
            'nombreDocumentoGdIndice' => $documento->nombreGdReferenciaCruzada,
            'idGdTrdTipoDocumental' => $documento->idGdTrdTipoDocumental,
            'creacionDocumentoGdIndice' => $documento->creacionGdReferenciaCruzada,
            'formatoDocumentoGdIndice' => 'pdf',
            'descripcionGdIndice' => 'Referencia cruzada',
            'usuarioGdIndice' => $usuario . ' - ' . $userDependencia,
            'origenGdIndice' => Yii::$app->params['origen']['Fisico'],
            'numPages' => $numPages,
            'fechaIncorporacion' => $documento->creacionGdReferenciaCruzada,
            'usuario' => $usuario,
        ]);

        return [
            'ok' => true
        ];
    }

    public static function getXmlParams($gdExpediente)
    {
        $xml['pathXml'] = 'indices_xml';
        $xml['fileNameXml'] = 'indice_electronico_' . $gdExpediente->numeroGdExpediente . '.xml';
        $xml['rutaXml'] = $xml['pathXml'] . "/" . $xml['fileNameXml'];
        $xml['hash'] = self::createHash($gdExpediente->idGdExpediente);

        return $xml;
    }

    /**
     * Función que permite crear el hash por cada radicado incluido en el expediente
     * @param $idExpediente [Int] [Id del expediente de inclusión]
     **/
    public static function createHash($idExpediente)
    {

        # Consulta de radicados incluidos en expedientes 
        $tablaInclusion = GdExpedientesInclusion::tableName() . ' AS EIN';
        $tablaRadicado = RadiRadicados::tableName() . ' AS RD';
        $tablaExpediente = GdExpedientes::tableName() . ' AS EX';
        $tablaTipoDoc = GdTrdTiposDocumentales::tableName() . ' AS TD';


        $modelRelation = (new \yii\db\Query())
            ->from($tablaInclusion);
        // ->innerJoin($tablaRadicado, '`rd`.`idRadiRadicado` = `in`.`idRadiRadicado`')
        $modelRelation = HelperQueryDb::getQuery('innerJoinAlias', $modelRelation, $tablaRadicado, ['RD' => 'idRadiRadicado', 'EIN' => 'idRadiRadicado']);
        // ->innerJoin($tablaExpediente, '`ex`.`idGdExpediente` = `in`.`idGdExpediente`')
        $modelRelation = HelperQueryDb::getQuery('innerJoinAlias', $modelRelation, $tablaExpediente, ['EX' => 'idGdExpediente', 'EIN' => 'idGdExpediente']);
        // ->innerJoin($tablaTipoDoc, '`td`.`idGdTrdTipoDocumental` = `rd`.`idTrdTipoDocumental`')
        $modelRelation = HelperQueryDb::getQuery('innerJoinAlias', $modelRelation, $tablaTipoDoc, ['TD' => 'idGdTrdTipoDocumental', 'RD' => 'idTrdTipoDocumental']);
        $modelRelation = $modelRelation->where(['EIN.idGdExpedienteInclusion' => $idExpediente])
            ->all();


        $data = [];
        foreach ($modelRelation as $dataRelation) {
            $data = [
                'nombreExpediente' => $dataRelation['nombreGdExpediente'],
                'fechaExpediente' => $dataRelation['creacionGdExpediente'],
                'fechaInclusion' => $dataRelation['creacionGdExpedienteInclusion'],
                'numeroRadicado' => $dataRelation['numeroRadiRadicado'],
                'nombreTipoDoc' => $dataRelation['nombreTipoDocumental'],
            ];
        }

        $encryptedData = HelperEncryptAes::encrypt($data, false);

        $response = [
            'message' => 'Hash creado',
            'encryptedData' => $encryptedData,
            'function' => 'Encrypt AES',  //Función resumen
            'status' => 200,
        ];

        return $response;
    }

    private static function pushToQueue(array $config)
    {
        $config['bodegaXml'] = Yii::$app->params['routeElectronicIndex'];
        $config['ipCliente'] = HelperLog::getIpCliente();
        $config['identityUserId'] = Yii::$app->user->identity->id ?? $config['userId']; //Id user
        $config['identityUsername'] = Yii::$app->user->identity->username ??  $config['userName']; //username
        $config['controllerRoute'] = Yii::$app->controller->route; //Modulo
        $config['crearEventoTextLog'] = Yii::$app->params['eventosLogText']['crear'];
        $config['origenText'] = $config['origenGdIndice'];

        Yii::$app->indiceElectronicoQueue->push(new GenerarIndiceElectronicoJob($config));
    }

    /**
     * Función para general Xml Inventario
     **/
    public static function generateInventarioXml($filename, $pathUploadFile, $data, $dataUser)
    {

        $filename = $filename . '.xml';
        $GdExpedientePdf = $data['GdExpedientePdf'][0];

        /** Verifica si ya existe el indice electronico en html */
        if (file_exists($pathUploadFile . $filename)) {
            $archivoExistente = fopen($pathUploadFile . $filename, 'r');
            $xml = '';

            while (!feof($archivoExistente)) {
                $xml .= fgets($archivoExistente);
            }
            $xml = str_replace('</TipoDocumentoFoliado>', '', $xml);
        } else {
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $xml .= "\n";
            $xml .= '<TipoDocumentoFoliado xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
            $xml .= "\n";
            $xml .= " <Titulo>FORMATO UNICO DE INVENTIARIO DOCUMENTAL</Titulo>\n ";
        }
        $xml .= " <DocumentoIndizado>\n";

        $xml .= " <NoOrden>" . $GdExpedientePdf['no_orden'] . "</NoOrden>\n ";
        $xml .= " <OficinaProductora>" . $data['oficinaProductora'] . "</OficinaProductora>\n ";
        $xml .= " <CodigoOficina>" . $data['codigoOficina'] . "</CodigoOficina>\n ";
        $xml .= " <NumeroExpediente>" . $GdExpedientePdf['no_expediente'] . "</NumeroExpediente>\n ";
        $xml .= " <Serie>" . $GdExpedientePdf['codigo_serie'] . "</Serie>\n ";
        $xml .= " <Subserie>" . $GdExpedientePdf['codigo_subserie'] . "</Subserie>\n ";
        $xml .= " <FechaExternaInicial>" . $GdExpedientePdf['fechas_extrena_inicial'] . "</FechaExternaInicial>\n ";
        $xml .= " <FechaExternaFinal>" . $GdExpedientePdf['fechas_extrena_final'] . "</FechaExternaFinal>\n ";
        $xml .= " <UnidadObservacion>" . $GdExpedientePdf['unidad_conservacion'] . "</UnidadObservacion>\n ";
        $xml .= " <NoCarpetas>" . $GdExpedientePdf['numero_carpetas'] . "</NoCarpetas>\n ";
        $xml .= " <NoFolios>" . $GdExpedientePdf['numero_folios'] . "</NoFolios>\n ";
        $xml .= " <SoporteDocumental>" . $GdExpedientePdf['soporte_documental'] . "</SoporteDocumental>\n ";
        $xml .= " <Observaciones>" . $GdExpedientePdf['observaciones'] . "</Observaciones>\n ";
        $xml .= " <Titulo>ELABORADO POR</Titulo>\n ";
        $xml .= " <Nombre>" . $dataUser['nombre'] . "</Nombre>\n ";
        $xml .= " <Cargo>" . $dataUser['cargo'] . "</Cargo>\n ";
        $xml .= " <FechaCreacion>" . $dataUser['fecha'] . "</FechaCreacion>\n ";

        $xml .= " </DocumentoIndizado>\n";
        $xml .= " </TipoDocumentoFoliado>\n";

        $archivo = fopen($pathUploadFile . $filename, 'w+');

        fwrite($archivo, $xml);
        fclose($archivo);

        return [
            'ok' => true,
            'data' => []
        ];
    }

    /**
     * Función para general Xml Inventario Documental
     **/
    public static function generateInventarioDocumentalXml($filename, $pathUploadFile, $data, $dataUser)
    {

        $filename = $filename . '.xml';
        $GdExpedienteXmls = $data['GdExpedientePdf'];

        /** Verifica si ya existe el indice electronico en html */
        if (file_exists($pathUploadFile . $filename)) {
            $archivoExistente = fopen($pathUploadFile . $filename, 'r');
            $xml = '';

            while (!feof($archivoExistente)) {
                $xml .= fgets($archivoExistente);
            }
            $xml = str_replace('</TipoDocumentoFoliado>', '', $xml);
        } else {
            $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
            $xml .= "\n";
            $xml .= '<TipoDocumentoFoliado xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
            $xml .= "\n";
            $xml .= " <Titulo>FORMATO UNICO DE INVENTIARIO DOCUMENTAL</Titulo>\n ";
        }
        $xml .= " <DocumentoIndizado>\n";
        $xml .= " <EntidadProductora>" . $data['entidadProductora'] . "</EntidadProductora>\n ";
        $xml .= " <EntidadAdministrativa>" . $data['entidadAdministrativa'] . "</EntidadAdministrativa>\n ";
        $xml .= " <OficinaProductora>" . $data['codigoOficina'] . "</OficinaProductora>\n ";
        $xml .= " <Objeto>" . $data['objeto'] . "</Objeto>\n ";

        foreach ($GdExpedienteXmls as $GdExpedientePdf) {
            $xml .= " <Document>\n";
            $xml .= " <NoOrden>" . $GdExpedientePdf['no_orden'] . "</NoOrden>\n ";
            $xml .= " <NumeroExpediente>" . $GdExpedientePdf['no_expediente'] . "</NumeroExpediente>\n ";
            $xml .= " <Serie>" . $GdExpedientePdf['codigo_serie'] . "</Serie>\n ";
            $xml .= " <Subserie>" . $GdExpedientePdf['codigo_subserie'] . "</Subserie>\n ";
            $xml .= " <FechaExternaInicial>" . $GdExpedientePdf['fechas_extrena_inicial'] . "</FechaExternaInicial>\n ";
            $xml .= " <FechaExternaFinal>" . $GdExpedientePdf['fechas_extrena_final'] . "</FechaExternaFinal>\n ";
            $xml .= " <UnidadObservacion>" . $GdExpedientePdf['unidad_conservacion'] . "</UnidadObservacion>\n ";
            $xml .= " <NoCarpetas>" . $GdExpedientePdf['numero_carpeta'] . "</NoCarpetas>\n ";
            $xml .= " <NoFolios>" . $GdExpedientePdf['numero_folios'] . "</NoFolios>\n ";
            $xml .= " <SoporteDocumental>" . $GdExpedientePdf['soporte_documental'] . "</SoporteDocumental>\n ";
            $xml .= " <Observaciones>" . $GdExpedientePdf['observaciones'] . "</Observaciones>\n ";
            $xml .= " </Document>\n";
        }

        $xml .= " <Titulo>ELABORADO POR</Titulo>\n ";
        $xml .= " <Nombre>" . $dataUser['nombre'] . "</Nombre>\n ";
        $xml .= " <Cargo>" . $dataUser['cargo'] . "</Cargo>\n ";
        $xml .= " <FechaCreacion>" . $dataUser['fecha'] . "</FechaCreacion>\n ";

        $xml .= " </DocumentoIndizado>\n\n";

        $xml .= " </TipoDocumentoFoliado>\n";

        $archivo = fopen($pathUploadFile . $filename, 'w+');

        fwrite($archivo, $xml);
        fclose($archivo);

        return [
            'ok' => true,
            'data' => []
        ];
    }

    private static function getPDFNumPages($path, $filename)
    {
        $tempPath = HelperTempDocs::getTempPath("HIE", $filename);
        HelperBodega::downloadToFile($path, $filename, $tempPath);
        exec('pdfinfo ' . escapeshellarg($tempPath), $output);

        @unlink($tempPath);

        $numPages = 1;
        foreach ($output as $line) {
            if (strpos($line, 'Pages:') !== false) {
                $parts = explode(':', $line);
                $numPages = trim($parts[1]);
                $numPages = (int) $numPages;
                break;
            }
        }

        return $numPages;
    }

    private static function getNumPages($extension, $path, $filename)
    {
        if ($extension === 'pdf') {
            $numPages = self::getPDFNumPages($path, $filename);
        } else {
            $numPages = 1;
        }

        return $numPages;
    }
}
