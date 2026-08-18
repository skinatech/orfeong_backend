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

use api\models\RadiAcuseRecibo;
use api\models\RadiResponsables;
use api\models\UserDetalles;
use DateTimeZone;
use Webklex\PHPIMAP\ClientManager;
use Yii;
use DateTime;
use api\models\ngConfigs;
use Html2Text\Html2Text;

use api\modules\version1\controllers\pdf\PdfController;
use api\modules\version1\controllers\radicacion\TransaccionesController;

use api\models\RadiDocumentos;
use api\models\RadiRemitentes;
use api\models\Clientes;
use api\models\User;
use api\models\GdTrdDependencias;
use api\models\RadiCorreosRadicados;
use api\models\CgDiasNoLaborados;
use api\models\CgHorarioLaboral;
use api\models\FacturacionElectronica;
use api\models\EmailDocument;
use api\models\CgEstados;

/**
 * Clase que contiene funciones utilizadas para la radicacion
 */
class HelperRadicacion
{
    
    public static function generatePdfEmail($modelRadiRadicados, $dataEmail, $dataUserEmail, $mailBox)
    {
        return self::generateCustomPdfEmail($modelRadiRadicados, $dataEmail, $dataUserEmail, $mailBox, true);
    }

    public static function generatePdfEmailOauth($modelRadiRadicados, $dataEmail, $dataUserEmail, $mailBox)
    {

        # Se realiza la consulta en la tabla remitentes con el id del radicado para obtener la información de un usuario
        # o de un cliente y asi mostrar la información
        $remitentes = RadiRemitentes::findOne(['idRadiRadicado' => $modelRadiRadicados->idRadiRadicado]);

        if ($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
            $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);
            $idCliente = $modelRemitente->idCliente;
        } else {
            $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
            $idCliente = $modelRemitente->id;
        }

        $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadiRadicados->idTrdDepeUserCreador]);
        $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

        $status = false;
        $rutaOk = true;

        /** Recibir y decodificar datos del correo */
        if (isset($dataUserEmail['data'])) {
            $dataEmailDecrypted = HelperEncryptAes::decrypt($dataUserEmail['data'], false);
            if ($dataEmailDecrypted['status'] == false) {
                return [
                    'status' => false,
                    'message' => Yii::t('app', 'errorValidacion'),
                    'errors' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                ];
            }

            $authUser = [
                'username' => $dataEmailDecrypted['request']['username'],
                'password' => $dataEmailDecrypted['request']['password'],
            ];
        } else {
            return [
                'status' => false,
                'message' => Yii::t('app', 'emptyJsonSend'),
                'errors' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
            ];
        }
        /** Fin Recibir y decodificar datos del correo */

        /** Coneccion IMAP con el el servicio de correo */
        
       
        // Obtener todos los valores IMAP desde la tabla ng_configs
        $host           = ngConfigs::findOne(['name' => 'ImapAuthenticationServerP'])->value;
        $port           = ngConfigs::findOne(['name' => 'ImapAuthenticationPortP'])->value;
        $encryption     = ngConfigs::findOne(['name' => 'ImapAuthenticationTlsP'])->value;
        $authentication = ngConfigs::findOne(['name' => 'ImapTypeAuthentication'])->value;

        // Parsear encryption desde "imap/ssl/novalidate-cert"
        //  extraer "ssl"
        $encryptionParts = explode('/', $encryption);
        $encryptionValue = $encryptionParts[1] ?? $encryption; // "ssl"
        $validateCert    = !in_array('novalidate-cert', $encryptionParts); // false

        $cm   = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
        $mailbox = $cm->make([
            'host'           => $host,
            'port'           => (int) $port,
            'encryption'     => $encryptionValue,
            'validate_cert'  => $validateCert,
            'username'      => $authUser['username'],
            'password'      => $authUser['password'],
            'protocol'       => Yii::$app->params['imapOptions']['provider']['protocol'],
            'authentication' => $authentication,
        ]);
        $mailbox->connect();
        /** Fin Coneccion IMAP con el el servicio de correo */

        $mailBoxName = explode('}', $mailBox);
        $mailBoxName = end($mailBoxName);
        
        if($mailBoxName == 'Inbox'){
            $folder = $mailbox->getFolderByName('INBOX');
        }else{
            $folder = $mailbox->getFolderByName($mailBoxName);
        }
        
        $infoMailProcess = 'Nombre de la bandeja: ' . $mailBoxName . ', correo: ' . $authUser['username'];
        $idsCorreosProcesados = [];
        // Variable que permite que se cree un archivo html
        $statusHTML = false;

        /** Procesar lista de correos recibidos */
        $countCorreosProcesados = 0;
        foreach ($dataEmail as $rowDataMail) {
            $countCorreosProcesados++;

            $mailObject = $folder->query()->getMessage($rowDataMail['id']);

            $idsCorreosProcesados[] = $rowDataMail['id'];

            $emailData = [];
            // From
            $emailData['From'] = $emailData['From'] = self::detecteString($mailObject->fromName);
            $emailData['fromAddress'] = $mailObject->getFrom()[0]->mail;
            // to
            /*
            foreach ($mailObject->to as $key => $value) {
                $emailData['to'][] = $key;
            }*/
            
            if(isset($mailObject->getAttributes()['to'])){
                $emailData['to'][] = $mailObject->getAttributes()['to']->toString();
            }elseif(isset($mailObject->getAttributes()['reply_to'])){
                $emailData['to'][] = $mailObject->getAttributes()['reply_to']->toString();
            }
            
            // subject
            $emailData['subject'] = self::detecteString($mailObject->get("subject")->toString());

            // Date
            $formatoFrontend = self::getFormatosFecha($mailObject->getAttributes()['date']->toString())['formatoFrontend'];

            // Obtener la fecha como texto
            $dateString = $mailObject->getAttributes()['date']->toDate();

            // Detectar si la fecha ya tiene zona horaria (busca un +HH:MM o -HH:MM al final del string)
            if (preg_match('/[+-]\d{2}:\d{2}$/', trim($dateString))) {
                // ✅ La fecha ya tiene zona horaria, créala tal cual
                $time = new DateTime($dateString);
            } else {
                // ⚠️ No tiene zona horaria, asumir la zona local
                $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
                $time = new DateTime($dateString, $localTimezone);
            }

            // Asegurar que la zona horaria sea la configurada en la app (por si acaso)
            $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
            $time->setTimeZone($localTimezone);

            // Formatear la fecha final
            $emailData['date'] = $formatoFrontend . ' ' . $time->format('Y-m-d H:i:s');
            // Cuerpo Correo
            if ($mailObject->hasHTMLBody() && $mailObject->hasTextBody()) {

                $html = new Html2Text($mailObject->getTextBody());
                $textoExtraido = $html->getText();
                $textoExtraido = self::detecteString($textoExtraido);
                $statusHTML = true;
                $isBodyHtml = true;
                $vistaDisponible = 'Texto y Html';

                if ($textoExtraido == ' \n\n ') {
                    $emailData['body'] = 'El correo no posee cuerpo';
                } else {
                    $emailData['body'] = str_replace("\n", '<br>', $textoExtraido);
                    $emailData['body'] = $textoExtraido;
                }

            } elseif ($mailObject->hasHTMLBody()) {

                $html = new Html2Text($mailObject->getHTMLBody());
                $textoExtraido = $html->getText();
                $textoExtraido = self::detecteString($textoExtraido);
                $statusHTML = true;
                $isBodyHtml = true;
                $vistaDisponible = 'Html';
                if ($textoExtraido == ' \n\n ') {
                    $emailData['body'] = 'El correo no posee cuerpo';
                } else {
                    $emailData['body'] = $textoExtraido;
                }

            } elseif ($mailObject->hasTextBody()) {

                $html = new Html2Text($mailObject->getTextBody());
                $textoExtraido = $html->getText();
                $textoExtraido = self::detecteString($textoExtraido);
                $vistaDisponible = 'Texto';
                $isBodyHtml = false;
                if ($textoExtraido == ' \n\n ') {
                    $emailData['body'] = 'El correo no posee cuerpo';
                } else {
                    $emailData['body'] = str_replace("\n", '<br>', $textoExtraido);
                    $emailData['body'] = $textoExtraido;
                }
            } else {
                $emailData['body'] = 'El correo no posee cuerpo';
            }

            $mailBody = $emailData['body'];

            // Adjuntos
            $adjuntos = [];
            $attachments = $mailObject->getAttachments();
            //$transaction = Yii::$app->db->beginTransaction(); //Inicio de la transacción

            $anio = date('Y');
            $pathUploadFile = $anio . "/" . $codigoGdTrdDependencia;

            $pathFileRadiDocumento = $pathUploadFile;

            // Verificar que la carpeta exista y crearla en caso de no exista
            $createDirectoryResponse = HelperBodega::createDirectory($pathFileRadiDocumento);
            if (!$createDirectoryResponse['status']) {
                return [
                    'status' => false,
                    'message' => Yii::t('app', 'errorValidacion'),
                    'errors' => $createDirectoryResponse['errors'],
                ];
            }


            /** Procesar archivos adjuntos del correo iterado */
            $numeroRadiDocumento = 0;

            /** Datos de la Etiqueta del Correo electrónico */
            $username = User::findOne(['id' => Yii::$app->user->identity->id]);
            $depename = GdTrdDependencias::findOne(['idGdTrdDependencia' => $username->idGdTrdDependencia]);
            $emailData['numeroRadicado'] = $modelRadiRadicados['numeroRadiRadicado'];
            $emailData['fechaRadicado'] = date("Y-m-d H:i:s");
            $emailData['usuaRadicado'] = $username->userDetalles->nombreUserDetalles . ' ' . $username->userDetalles->apellidoUserDetalles;
            $emailData['depeRadicado'] = $depename->nombreGdTrdDependencia;
            $emailData['folioRadicado'] = $modelRadiRadicados['foliosRadiRadicado'];
            $emailData['descAnexos'] = count($attachments);
            $emailData['body'] = strip_tags($emailData['body'], '<br>');

            foreach ($attachments as $attachment) {
                //Si el archivo adjunto es una imagen del cuerpo del mensaje
                if (!preg_match('/<img.*src="cid:(' . $attachment->getAttributes()['id'] . ')"/', $mailBody)) {

                    // $attachment->name = utf8_encode($attachment->name);

                    $adjuntos[] = $attachment->getAttributes()['name'];
                    $numeroRadiDocumento++;
                    $nombreRadiDocumento = $modelRadiRadicados['numeroRadiRadicado'];
                    //$extension = explode('.', $attachment->name);
                    $extension = Self::getMimeTypes($attachment->getMimeType());
                    if(empty($extension)){
                        $extension = $attachment->getExtension();
                    }
                    $model = new RadiDocumentos;
                    $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                    // valida si el nombre de los adjuntos llegan con caracteres especiales para reemplazarlos con ningun campo
                    $nombreAdjunto = preg_replace('([^A-Za-z0-9 \._\-@])', '', $attachment->name);

                    $model->numeroRadiDocumento = $numeroRadiDocumento;
                    // $model->nombreRadiDocumento =  $attachment->name;
                    $model->nombreRadiDocumento = $nombreAdjunto;
                    $model->rutaRadiDocumento = $pathFileRadiDocumento;
                    $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                    $model->extencionRadiDocumento =  $extension;
                    $model->idGdTrdTipoDocumental = $modelRadiRadicados['idTrdTipoDocumental'];
                    $model->idUser = Yii::$app->user->id;
                    // $model->descripcionRadiDocumento = $attachment->name;
                    $model->descripcionRadiDocumento = $nombreAdjunto;
                    if(isset($attachment->filepath) && !empty($attachment->filePath)){
                        $tamano = filesize($attachment->filePath) / 1000;
                        $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                    }else{
                        $model->tamanoRadiDocumento = number_format(0, 2, '.', '') . ' KB';
                    }
                    
                    if (!$model->save()) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $model->getErrors(),
                            'status' => false
                        ];
                    }
                    $extension = str_replace('.', '', $extension);
                    $nomArchivo = $modelRadiRadicados['numeroRadiRadicado'] . "-" . $numeroRadiDocumento . '.' . $extension;
                    HelperBodega::saveContent($pathFileRadiDocumento, $nomArchivo, $attachment->getContent());

                    $status = true;

                    /** Guardar de nuevo para actualizar nombre */
                    $model->nombreRadiDocumento = $nomArchivo;
                    if (!$model->save()) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $model->getErrors(),
                            'status' => false
                        ];
                    }
                }
            }
            /** Fin Procesar archivos adjuntos del correo iterado */

            $filename = 'RadiMail' . $modelRadiRadicados['numeroRadiRadicado'];
            $descripcionRadiDocumento = 'Radicación email';
            if ($countCorreosProcesados > 1) {
                $filename = $filename . '_' . $countCorreosProcesados;
                $descripcionRadiDocumento = 'Radicación email ' . $countCorreosProcesados;
            }

            $pathHTML = $pathUploadFile;
            $nombreHTML = $filename . '.html';
            $rutaHTML = Yii::getAlias('@webroot') . "/tmp_mail/" . $nombreHTML;
            
            if(!is_dir(Yii::getAlias('@webroot') . "/tmp_mail/")){ 
                @mkdir(Yii::getAlias('@webroot') . "/tmp_mail/", 0755); 
            }

            if ($mailObject->hasHTMLBody()) {
                file_put_contents($rutaHTML, $mailObject->getHTMLBody());
            } else {
                file_put_contents($rutaHTML, $mailObject->getTextBody());
            }

            if (!file_exists($rutaHTML)) {
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    //'error al guardar en base de datos',
                    'errors' => ['error' => 'Error en la generacion del archivo html'],
                    'status' => false
                ];
            }

            HelperBodega::saveFile($pathHTML, $nombreHTML, $rutaHTML, true);

            $tamano = filesize($rutaHTML) / 1000;
            unlink($rutaHTML);

            // Guarda el HTML del correo
            $model = new RadiDocumentos;
            $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

            // $model->numeroRadiDocumento = (int) count($attachments)+1;
            $model->numeroRadiDocumento = ++$numeroRadiDocumento;
            $model->nombreRadiDocumento = $nombreHTML;
            $model->rutaRadiDocumento = $pathUploadFile;
            $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $model->creacionRadiDocumento = date("Y-m-d H:i:s");
            $model->extencionRadiDocumento = 'html';
            $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
            $model->idUser = Yii::$app->user->id;
            $model->descripcionRadiDocumento = $descripcionRadiDocumento;

            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

            if (!$model->save()) {
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    //'error al guardar en base de datos',
                    'errors' => $model->getErrors(),
                    'status' => false
                ];
            }

            $tempPath = Yii::getAlias('@webroot') . "/tmp_mail";
            $pdfFilename = "$filename.pdf";
            $tempFullPath = "$tempPath/$pdfFilename";

            PdfController::generar_pdf('RadicacionEmail', 'radiEmailContentView', $filename, $tempPath, $emailData, $adjuntos);
            HelperBodega::saveFile($pathUploadFile, $pdfFilename, $tempFullPath);

            $tamano = filesize($tempFullPath) / 1000;
            unlink($tempFullPath);

            $model = new RadiDocumentos;
            $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

            // $model->numeroRadiDocumento = (int) count($attachments)+1;
            $model->numeroRadiDocumento = ++$numeroRadiDocumento;
            $model->nombreRadiDocumento = $pdfFilename;
            $model->rutaRadiDocumento = $pathUploadFile;
            $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
            $model->creacionRadiDocumento = date("Y-m-d H:i:s");
            $model->extencionRadiDocumento = 'pdf';
            $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
            $model->idUser = Yii::$app->user->id;
            $model->descripcionRadiDocumento = $descripcionRadiDocumento;

            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

            if ($model->save()) {

                /** Generar Xml */
                $filename = 'RadiMail' . $modelRadiRadicados['numeroRadiRadicado'] . '.xml';
                $descripcionRadiDocumento = 'Radicación email XML';
                if ($countCorreosProcesados > 1) {
                    $filename = $filename . '_' . $countCorreosProcesados;
                    $descripcionRadiDocumento = 'Radicación email XML ' . $countCorreosProcesados . '.xml';
                }

                $tempPath = Yii::getAlias('@webroot') . "/tmp_mail";
                $tempFullPath = "$tempPath/$filename";

                $generateXml = self::generateXml($filename, $tempPath, $emailData, $adjuntos);
                if (!$generateXml['status']) {
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        //'error al guardar en base de datos',
                        'errors' => ['error' => [Yii::t('app', 'errorProcessXml')]],
                        'status' => false
                    ];
                }

                HelperBodega::saveFile($pathUploadFile, $filename, $tempFullPath);

                $tamano = filesize($tempFullPath) / 1000;
                unlink($tempFullPath);
                /** Fin Generar Xml */

                /** Guardar datos del XML */
                $model = new RadiDocumentos;
                $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                // $model->numeroRadiDocumento = (int) count($attachments)+2;
                $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                $model->nombreRadiDocumento = $filename;
                $model->rutaRadiDocumento = $pathUploadFile;
                $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                $model->extencionRadiDocumento = 'xml';
                $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                $model->idUser = Yii::$app->user->id;
                $model->descripcionRadiDocumento = $descripcionRadiDocumento;

                $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                /** Fin Guardar datos del XML */

                if ($model->save()) {

                    /** Guardar registro de coreo procesado con id de radicado */
                    $radiCorreosRadicados = new RadiCorreosRadicados;
                    $radiCorreosRadicados->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];
                    $radiCorreosRadicados->bandeja = $mailBox;
                    $radiCorreosRadicados->idCorreo = $rowDataMail['id'];
                    $radiCorreosRadicados->email = $authUser['username'];
                    /** Fin Guardar registro de coreo procesado con id de radicado */

                    if ($radiCorreosRadicados->save()) {

                        /***    Log de Auditoria  ***/
                        // HelperLog::logAdd(
                        //     false,
                        //     Yii::$app->user->identity->id, //Id user
                        //     Yii::$app->user->identity->username, //username
                        //     Yii::$app->controller->route, //Modulo
                        //     Yii::$app->params['eventosLogText']['NewRadiMail'], //texto para almacenar en el evento
                        //     [], //dataOld
                        //     [$radiCorreosRadicados], //Data
                        //     array() //No validar estos campos
                        // );
                        /***    Fin log Auditoria   ***/

                    } else {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $radiCorreosRadicados->getErrors(),
                            'status' => false
                        ];
                    }

                } else {
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        //'error al guardar en base de datos',
                        'errors' => $model->getErrors(),
                        'status' => false
                    ];
                }

            } else {
                return [
                    'message' => Yii::t('app', 'errorValidacion'),
                    //'error al guardar en base de datos',
                    'errors' => $model->getErrors(),
                    'status' => false
                ];
            }

        }
        /** Fin Procesar lista de correos recibidos */

        $infoMailProcess .= ', Identificador de correos procesados: (' . implode(', ', $idsCorreosProcesados) . ')';

        return [
            '$countCorreosProcesados' => $countCorreosProcesados,
            'infoMailProcess' => $infoMailProcess,
            // Información de correos procesados
            'message' => 'Ok',
            'errors' => [],
            'status' => true
        ];

    }

    public static function generateXml($file_name, $pathUploadFile, $emailData, $adjuntos = [])
    {
        $objetoXML = new \XMLWriter();

        /** Estructura básica del XML */
        $objetoXML->openURI($pathUploadFile . '/' . $file_name);

        $objetoXML->setIndent(true);
        $objetoXML->setIndentString("\t");
        $objetoXML->startDocument('1.0', 'utf-8');

        /** Inicio del nodo raíz */
        $objetoXML->startElement("RadicacionEmail");

        $objetoXML->startElement("Datos");
        $objetoXML->writeAttribute("NumeroRadicado", $emailData["numeroRadicado"]);
        $objetoXML->writeAttribute("De", $emailData["From"] . '<' . $emailData["fromAddress"] . '>');
        $objetoXML->writeAttribute("Asunto", $emailData["subject"]);
        $objetoXML->writeAttribute("Fecha", $emailData["date"]);

        /** Cuerpo del correo */
        $objetoXML->startElement("CuerpoCorreo");
        $objetoXML->text($emailData['body']);
        $objetoXML->endElement();
        /** Fin Cuerpo del correo */

        /** Destinatarios */
        $objetoXML->startElement("Destinatarios");
        if(isset($emailData['to'])){
            for ($i = 0; $i < sizeof($emailData['to']); $i++) {
                $objetoXML->startElement("Destinatario");
                $objetoXML->writeAttribute("Correo", $emailData['to'][$i]);
                $objetoXML->endElement();
            }
        }
        
        $objetoXML->endElement();
        /** Fin Destinatarios */

        /** Archivos Adjuntos */
        $objetoXML->startElement("ArchivosAdjuntos");
        foreach ($adjuntos as $adjunto) {
            $objetoXML->startElement("Adjunto");
            $objetoXML->writeAttribute("Nombre", $adjunto);
            $objetoXML->endElement();
        }
        $objetoXML->endElement();
        /** Fin Archivos Adjuntos */

        $objetoXML->endElement();
        $objetoXML->fullEndElement();

        $objetoXML->endElement();
        $objetoXML->endDocument();
        /** Fin del nodo raíz */

        return [
            'status' => true,
        ];
    }

    /**
     * Funcion que retorna un array de dias de la semana no validos a partir del dia inicio y dia fin del horario laboral
     */
    public static function getArrayDiasNoValidos($diaInicio, $diaFin)
    {
        $arrayDiasSemana = [0, 1, 2, 3, 4, 5, 6]; // [D,L,M,M,J,V,S]
        $arrayDiasNoValidos = [];

        if ($diaInicio == $diaFin) {
            foreach ($arrayDiasSemana as $dia) {
                if ($dia != $diaInicio) {
                    $arrayDiasNoValidos[] = $dia;
                }
            }
            return $arrayDiasNoValidos;
        } else {
            if ($diaInicio < $diaFin) {
                foreach ($arrayDiasSemana as $dia) {
                    if (!in_array($dia, range($diaInicio, $diaFin))) {
                        $arrayDiasNoValidos[] = $dia;
                    }
                }
            } else { // ($diaInicio > $diaFin
                foreach ($arrayDiasSemana as $dia) {
                    if (in_array($dia, range($diaFin, $diaInicio)) && !in_array($dia, [$diaFin, $diaInicio])) {
                        $arrayDiasNoValidos[] = $dia;
                    }
                }
            }
            return $arrayDiasNoValidos;
        }
    }

    /** 
     * Funicion que retorna la cantidad de dias habiles entre dos fechas
     * Nota: Si la fecha Desde es mayor a la fecha Hasta, entonces devuelve un numero negativo
     * @param $fechaDesde [DateTime] Date('Y-m-d H:i:s')
     * @param $fechaHasta [DateTime] Date('Y-m-d H:i:s')
     * @return $diasRestantes [int]
     */
    public static function calcularDiasEntreFechas($fechaDesde, $fechaHasta)
    {
        $horaDesde = date("H:i:s", strtotime($fechaDesde));
        $horaHasta = date("H:i:s", strtotime($fechaHasta));

        $dateInicio = date("Y-m-d", strtotime($fechaDesde));
        $dateFin = date("Y-m-d", strtotime($fechaHasta));

        $dateTimeInicio = new DateTime($dateInicio); // Se inicializa con hora 00:00:00 para cálculo inicial
        $dateTimeFin = new DateTime($dateFin); // Se inicializa con hora 00:00:00 para cálculo inicial

        $diasRestantes = $dateTimeInicio->diff($dateTimeFin);
        $diasRestantes = (int) $diasRestantes->days;

        if ($diasRestantes == 0) {
            return $diasRestantes;
        }

        $isFechaExpirada = false;
        if ($dateFin < $dateInicio) {
            $isFechaExpirada = true;
            $diasRestantes = 0 - $diasRestantes;
        }

        /** Días no laborables */
        $modelDiasNoLaborados = CgDiasNoLaborados::find()->select(['fechaCgDiaNoLaborado']);
        if ($isFechaExpirada == true) {
            $modelDiasNoLaborados->where(['BETWEEN', 'fechaCgDiaNoLaborado', $dateFin, $dateInicio]);
        } else {
            $modelDiasNoLaborados->where(['BETWEEN', 'fechaCgDiaNoLaborado', $dateInicio, $dateFin]);
        }
        $modelDiasNoLaborados->andWhere(['estadoCgDiaNoLaborado' => CgEstados::getCodigoEstado('statusTodoText', 'activo')]);
        $modelDiasNoLaborados->groupBy(['fechaCgDiaNoLaborado']);
        $modelDiasNoLaborados = $modelDiasNoLaborados->all();

        $arrayDiasNoLaborados = [];
        foreach ($modelDiasNoLaborados as $diaNoLaboral) {
            $arrayDiasNoLaborados[] = date("Y-m-d", strtotime($diaNoLaboral->fechaCgDiaNoLaborado));
        }
        /** Fin días no laborables */

        /** Días de la semana NO válidos según horario laboral activo */
        $arrayDiasNoValidos = [];
        $cgHorarioLaboral = CgHorarioLaboral::find()->where(['estadoCgHorarioLaboral' => CgEstados::getCodigoEstado('statusTodoText', 'activo')])->one();

        $countDiasNoValidos = 0;
        if ($cgHorarioLaboral != null) {
            $diaInicioHorarioLaboral = $cgHorarioLaboral->diaInicioCgHorarioLaboral;
            $diaFinHorarioLaboral = $cgHorarioLaboral->diaFinCgHorarioLaboral;
            $horaIniHorarioLaboral = $cgHorarioLaboral->horaInicioCgHorarioLaboral;
            $horaFinHorarioLaboral = $cgHorarioLaboral->horaFinCgHorarioLaboral;

            $arrayDiasNoValidos = self::getArrayDiasNoValidos($diaInicioHorarioLaboral, $diaFinHorarioLaboral);

            /** Validar hora inicio y hora fin de Horario laboral para armar array de fechas inválidas */
            $arrayFechasInvalidas = [];
            if ($isFechaExpirada == false) {
                if ($horaDesde > $horaFinHorarioLaboral) {
                    $arrayFechasInvalidas[] = $dateInicio;
                }
                if ($horaHasta < $horaIniHorarioLaboral) {
                    $arrayFechasInvalidas[] = $dateFin;
                }
            } elseif ($isFechaExpirada == true) {
                if ($horaDesde < $horaIniHorarioLaboral) {
                    $arrayFechasInvalidas[] = $dateInicio;
                }
                if ($horaHasta > $horaFinHorarioLaboral) {
                    $arrayFechasInvalidas[] = $dateFin;
                }
            }
            /** Fin validar hora inicio y hora fin de Horario laboral para armar array de fechas inválidas */

            foreach ($arrayFechasInvalidas as $fechaInvalida) {
                if (!in_array($fechaInvalida, $arrayDiasNoLaborados)) {
                    $arrayDiasNoLaborados[] = $fechaInvalida;
                }
            }

            if (count($arrayDiasNoValidos) > 0) {

                /** Validar cantidad de días de la semana no laborados, excluyendo a los días feriados o no laborados  */
                $fechaBucle = $dateInicio;
                $variable = 0;
                while ($variable <= 500) {
                    $variable++;

                    $numDia = date('w', strtotime($fechaBucle));

                    if (in_array($numDia, $arrayDiasNoValidos) && !in_array($fechaBucle, $arrayDiasNoLaborados)) {
                        $countDiasNoValidos++;
                    }

                    if ($isFechaExpirada == true) {
                        $fechaBucle = date("Y-m-d", strtotime($fechaBucle . "-1 days"));
                    } else {
                        $fechaBucle = date("Y-m-d", strtotime($fechaBucle . "+1 days"));
                    }

                    if ($dateFin == $fechaBucle) {
                        /** Validar ultima fecha del bucle */
                        $numDia = date('w', strtotime($fechaBucle));
                        if (in_array($numDia, $arrayDiasNoValidos) && !in_array($fechaBucle, $arrayDiasNoLaborados)) {
                            $countDiasNoValidos++;
                        }
                        /** Validar ultima fecha del bucle */
                        break; // bucle de fecha actual igual a la fecha de vencimiento
                    }
                }
                /** Fin validar cantidad de días de la semana no laborados, excluyendo a los días feriados o no laborados  */
            }


        }
        /** Fin días de la semana NO válidos según horario laboral activo */

        if ($isFechaExpirada == true) {
            $resultado = $diasRestantes + count($arrayDiasNoLaborados) + $countDiasNoValidos;
            //
            if ($resultado > 0) { // Sucede solamente cuando todos los días fueron inválidos
                $resultado = 0;
            }
        } else {
            $resultado = $diasRestantes - count($arrayDiasNoLaborados) - $countDiasNoValidos;
            //
            if ($resultado < 0) { // Sucede solamente cuando todos los días fueron inválidos
                $resultado = 0;
            }
        }

        return $resultado;
    }

    /**
     * Funcion creada solo para retornar una fecha recibida formateada de dos maneras utilizadas en la aplicacion
     * @param $fecha [Date]
     * @return [
     *      $formatoFrontend: 'dia' de 'mes' del 'año',
     *      $formatoBaseDatos: "d-m-Y"
     * ]
     */
    public static function getFormatosFecha($fecha)
    {
        $fechaFormatoDB = date("d-m-Y", strtotime($fecha));

        /* Formato Fecha Frontend */
        $arrayDias = Yii::t('app', 'days');
        $dia = $arrayDias[date('w', strtotime($fechaFormatoDB))];
        $arrayMeses = Yii::t('app', 'months');
        $mes = $arrayMeses[date('n', strtotime($fechaFormatoDB))];
        $explode = explode("-", $fechaFormatoDB);

        return [
            'formatoFrontend' => $dia . ' ' . $explode[0] . ' ' . Yii::t('app', 'from') . ' ' . $mes . ' ' . Yii::t('app', 'of') . ' ' . $explode[2],
            'formatoBaseDatos' => $fechaFormatoDB,
        ];
    }

    /**
     * Función que realiza la limpieza de una cadena solo con los caracteres permitidos
     * Esto se realiza para que no genere error al momento de procesar el pdf y el xml
     */
    public static function limpiarCadena($cadena)
    {
        $permitidos = [
            'A',
            'B',
            'C',
            'D',
            'E',
            'F',
            'G',
            'H',
            'I',
            'J',
            'K',
            'L',
            'M',
            'N',
            'Ñ',
            'O',
            'P',
            'Q',
            'R',
            'S',
            'T',
            'U',
            'V',
            'W',
            'X',
            'Y',
            'Z',
            'a',
            'b',
            'c',
            'd',
            'e',
            'f',
            'g',
            'h',
            'i',
            'j',
            'k',
            'l',
            'm',
            'n',
            'ñ',
            'o',
            'p',
            'q',
            'r',
            's',
            't',
            'u',
            'v',
            'w',
            'x',
            'y',
            'z',
            'Á',
            'É',
            'Í',
            'Ó',
            'Ú',
            'á',
            'é',
            'í',
            'ó',
            'ú',
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7',
            '8',
            '9',
            '0',
            '<',
            '>',
            ' ',
            '[',
            ']',
            '(',
            ')',
            '.',
            ',',
            ':',
            ';',
            '°',
            '|',
            '=',
            '¬',
            '#',
            '$',
            '%',
            '&',
            '/',
            '¿',
            '¡',
            '!',
            '~',
            '+',
            '-',
            '*',
            '{',
            '}',
            '_',
            '-',
            '\\',
            "'",
            '"',
            '`'
        ];

        $cadena = str_replace("\n", '<br>', $cadena);
        $cadenaSalida = '';

        for ($i = 0; $i < strlen($cadena); $i++) {
            if (in_array($cadena[$i], $permitidos)) {
                $cadenaSalida .= $cadena[$i];
            } else {
                $cadenaSalida .= ' ';
            }
        }
        return $cadenaSalida;
    }

    /*
     * Función que detecta el lenguaje y retorrna el valor codificado
     */
    public static function detecteString($cadena)
    {
        // Decodificar RFC 2047 encoded-words (=?utf-8?Q?...?=) si están presentes
        if (preg_match('/=\?[^?]+\?[QB]\?/i', $cadena)) {
            $normalized = preg_replace('/\?=\s*=\?/', '?= =?', $cadena);
            $decoded = mb_decode_mimeheader($normalized);
            if ($decoded !== false && $decoded !== $normalized) {
                return $decoded;
            }
            $fallback = iconv_mime_decode($normalized, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (!empty($fallback)) {
                return $fallback;
            }
        }

        /* Verifica la codificación del texto  */
        if (json_encode($cadena) == false) {
            try {
                // Convierte la decodificación en UFT-8
                $text = iconv('iso-8859-9', 'UTF-8', $cadena);
            } catch (\Throwable $th) {
                // limpia caracteres extranos 
                $text = self::limpiarCadena($cadena);
            }

        } else {
            try {
                // Convierte la decodificación en UFT-8
                $text = iconv('UTF-8', 'UTF-8', $cadena);
            } catch (\Throwable $th) {
                // limpia caracteres extranos 
                $text = self::limpiarCadena($cadena);
            }
        }

        return $text;

    }

    /**
     * Obtener la extensión del documento a partir del Mime Type
     */
    private static function getMimeTypes($mime)
    {
        $mime_types = [
            '.3dm' => 'x-world/x-3dmf',
            '.3dmf' => 'x-world/x-3dmf',
            '.a' => 'application/octet-stream',
            '.aab' => 'application/x-authorware-bin',
            '.aam' => 'application/x-authorware-map',
            '.aas' => 'application/x-authorware-seg',
            '.abc' => 'text/vnd.abc',
            '.acgi' => 'text/html',
            '.afl' => 'video/animaflex',
            '.ai' => 'application/postscript',
            '.aif' => 'audio/aiff',
            '.aif' => 'audio/x-aiff',
            '.aifc' => 'audio/aiff',
            '.aifc' => 'audio/x-aiff',
            '.aiff' => 'audio/aiff',
            '.aiff' => 'audio/x-aiff',
            '.aim' => 'application/x-aim',
            '.aip' => 'text/x-audiosoft-intra',
            '.ani' => 'application/x-navi-animation',
            '.aos' => 'application/x-nokia-9000-communicator-add-on-software',
            '.aps' => 'application/mime',
            '.arc' => 'application/octet-stream',
            '.arj' => 'application/arj',
            '.arj' => 'application/octet-stream',
            '.art' => 'image/x-jg',
            '.asf' => 'video/x-ms-asf',
            '.asm' => 'text/x-asm',
            '.asp' => 'text/asp',
            '.asx' => 'application/x-mplayer2',
            '.asx' => 'video/x-ms-asf',
            '.asx' => 'video/x-ms-asf-plugin',
            '.au' => 'audio/basic',
            '.au' => 'audio/x-au',
            '.avi' => 'application/x-troff-msvideo',
            '.avi' => 'video/avi',
            '.avi' => 'video/msvideo',
            '.avi' => 'video/x-msvideo',
            '.avs' => 'video/avs-video',
            '.bcpio' => 'application/x-bcpio',
            '.bin' => 'application/mac-binary',
            '.bin' => 'application/macbinary',
            '.bin' => 'application/octet-stream',
            '.bin' => 'application/x-binary',
            '.bin' => 'application/x-macbinary',
            '.bm' => 'image/bmp',
            '.bmp' => 'image/bmp',
            '.bmp' => 'image/x-windows-bmp',
            '.boo' => 'application/book',
            '.book' => 'application/book',
            '.boz' => 'application/x-bzip2',
            '.bsh' => 'application/x-bsh',
            '.bz' => 'application/x-bzip',
            '.bz2' => 'application/x-bzip2',
            '.c' => 'text/plain',
            '.c++' => 'text/plain',
            '.cat' => 'application/vnd.ms-pki.seccat',
            '.cc' => 'text/plain',
            '.cc' => 'text/x-c',
            '.ccad' => 'application/clariscad',
            '.cco' => 'application/x-cocoa',
            '.cdf' => 'application/cdf',
            '.cdf' => 'application/x-cdf',
            '.cdf' => 'application/x-netcdf',
            '.cer' => 'application/pkix-cert',
            '.cer' => 'application/x-x509-ca-cert',
            '.cha' => 'application/x-chat',
            '.chat' => 'application/x-chat',
            '.class' => 'application/java',
            '.class' => 'application/java-byte-code',
            '.class' => 'application/x-java-class',
            '.com' => 'application/octet-stream',
            '.com' => 'text/plain',
            '.conf' => 'text/plain',
            '.cpio' => 'application/x-cpio',
            '.cpp' => 'text/x-c',
            '.cpt' => 'application/mac-compactpro',
            '.cpt' => 'application/x-compactpro',
            '.cpt' => 'application/x-cpt',
            '.crl' => 'application/pkcs-crl',
            '.crl' => 'application/pkix-crl',
            '.crt' => 'application/pkix-cert',
            '.crt' => 'application/x-x509-ca-cert',
            '.crt' => 'application/x-x509-user-cert',
            '.csh' => 'application/x-csh',
            '.csh' => 'text/x-script.csh',
            '.css' => 'application/x-pointplus',
            '.css' => 'text/css',
            '.cxx' => 'text/plain',
            '.dcr' => 'application/x-director',
            '.deepv' => 'application/x-deepv',
            '.def' => 'text/plain',
            '.der' => 'application/x-x509-ca-cert',
            '.dif' => 'video/x-dv',
            '.dir' => 'application/x-director',
            '.dl' => 'video/dl',
            '.dl' => 'video/x-dl',
            '.doc' => 'application/msword',
            '.docx'=> 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            '.dot' => 'application/msword',
            '.dp' => 'application/commonground',
            '.drw' => 'application/drafting',
            '.dump' => 'application/octet-stream',
            '.dv' => 'video/x-dv',
            '.dvi' => 'application/x-dvi',
            '.dwf' => 'drawing/x-dwf (old)',
            '.dwf' => 'model/vnd.dwf',
            '.dwg' => 'application/acad',
            '.dwg' => 'image/vnd.dwg',
            '.dwg' => 'image/x-dwg',
            '.dxf' => 'application/dxf',
            '.dxf' => 'image/vnd.dwg',
            '.dxf' => 'image/x-dwg',
            '.dxr' => 'application/x-director',
            '.el' => 'text/x-script.elisp',
            '.elc' => 'application/x-bytecode.elisp (compiled elisp)',
            '.elc' => 'application/x-elc',
            '.env' => 'application/x-envoy',
            '.eps' => 'application/postscript',
            '.es' => 'application/x-esrehber',
            '.etx' => 'text/x-setext',
            '.evy' => 'application/envoy',
            '.evy' => 'application/x-envoy',
            '.exe' => 'application/octet-stream',
            '.f' => 'text/plain',
            '.f' => 'text/x-fortran',
            '.f77' => 'text/x-fortran',
            '.f90' => 'text/plain',
            '.f90' => 'text/x-fortran',
            '.fdf' => 'application/vnd.fdf',
            '.fif' => 'application/fractals',
            '.fif' => 'image/fif',
            '.fli' => 'video/fli',
            '.fli' => 'video/x-fli',
            '.flo' => 'image/florian',
            '.flx' => 'text/vnd.fmi.flexstor',
            '.fmf' => 'video/x-atomic3d-feature',
            '.for' => 'text/plain',
            '.for' => 'text/x-fortran',
            '.fpx' => 'image/vnd.fpx',
            '.fpx' => 'image/vnd.net-fpx',
            '.frl' => 'application/freeloader',
            '.funk' => 'audio/make',
            '.g' => 'text/plain',
            '.g3' => 'image/g3fax',
            '.gif' => 'image/gif',
            '.gl' => 'video/gl',
            '.gl' => 'video/x-gl',
            '.gsd' => 'audio/x-gsm',
            '.gsm' => 'audio/x-gsm',
            '.gsp' => 'application/x-gsp',
            '.gss' => 'application/x-gss',
            '.gtar' => 'application/x-gtar',
            '.gz' => 'application/x-compressed',
            '.gz' => 'application/x-gzip',
            '.gzip' => 'application/x-gzip',
            '.gzip' => 'multipart/x-gzip',
            '.h' => 'text/plain',
            '.h' => 'text/x-h',
            '.hdf' => 'application/x-hdf',
            '.help' => 'application/x-helpfile',
            '.hgl' => 'application/vnd.hp-hpgl',
            '.hh' => 'text/plain',
            '.hh' => 'text/x-h',
            '.hlb' => 'text/x-script',
            '.hlp' => 'application/hlp',
            '.hlp' => 'application/x-helpfile',
            '.hlp' => 'application/x-winhelp',
            '.hpg' => 'application/vnd.hp-hpgl',
            '.hpgl' => 'application/vnd.hp-hpgl',
            '.hqx' => 'application/binhex',
            '.hqx' => 'application/binhex4',
            '.hqx' => 'application/mac-binhex',
            '.hqx' => 'application/mac-binhex40',
            '.hqx' => 'application/x-binhex40',
            '.hqx' => 'application/x-mac-binhex40',
            '.hta' => 'application/hta',
            '.htc' => 'text/x-component',
            '.htm' => 'text/html',
            '.html' => 'text/html',
            '.htmls' => 'text/html',
            '.htt' => 'text/webviewhtml',
            '.htx' => 'text/html',
            '.ice' => 'x-conference/x-cooltalk',
            '.ico' => 'image/x-icon',
            '.ics' => 'text/calendar',
            '.idc' => 'text/plain',
            '.ief' => 'image/ief',
            '.iefs' => 'image/ief',
            '.iges' => 'application/iges',
            '.iges' => 'model/iges',
            '.igs' => 'application/iges',
            '.igs' => 'model/iges',
            '.ima' => 'application/x-ima',
            '.imap' => 'application/x-httpd-imap',
            '.inf' => 'application/inf',
            '.ins' => 'application/x-internett-signup',
            '.ip' => 'application/x-ip2',
            '.isu' => 'video/x-isvideo',
            '.it' => 'audio/it',
            '.iv' => 'application/x-inventor',
            '.ivr' => 'i-world/i-vrml',
            '.ivy' => 'application/x-livescreen',
            '.jam' => 'audio/x-jam',
            '.jav' => 'text/plain',
            '.jav' => 'text/x-java-source',
            '.java' => 'text/plain',
            '.java' => 'text/x-java-source',
            '.jcm' => 'application/x-java-commerce',
            '.jfif' => 'image/jpeg',
            '.jfif' => 'image/pjpeg',
            '.jfif-tbnl' => 'image/jpeg',
            '.jpe' => 'image/jpeg',
            '.jpe' => 'image/pjpeg',
            '.jpeg' => 'image/jpeg',
            '.jpeg' => 'image/pjpeg',
            '.jpg' => 'image/jpeg',
            '.jpg' => 'image/pjpeg',
            '.jps' => 'image/x-jps',
            '.js' => 'application/x-javascript',
            '.jut' => 'image/jutvision',
            '.kar' => 'audio/midi',
            '.kar' => 'music/x-karaoke',
            '.ksh' => 'application/x-ksh',
            '.ksh' => 'text/x-script.ksh',
            '.la' => 'audio/nspaudio',
            '.la' => 'audio/x-nspaudio',
            '.lam' => 'audio/x-liveaudio',
            '.latex' => 'application/x-latex',
            '.lha' => 'application/lha',
            '.lha' => 'application/octet-stream',
            '.lha' => 'application/x-lha',
            '.lhx' => 'application/octet-stream',
            '.list' => 'text/plain',
            '.lma' => 'audio/nspaudio',
            '.lma' => 'audio/x-nspaudio',
            '.log' => 'text/plain',
            '.lsp' => 'application/x-lisp',
            '.lsp' => 'text/x-script.lisp',
            '.lst' => 'text/plain',
            '.lsx' => 'text/x-la-asf',
            '.ltx' => 'application/x-latex',
            '.lzh' => 'application/octet-stream',
            '.lzh' => 'application/x-lzh',
            '.lzx' => 'application/lzx',
            '.lzx' => 'application/octet-stream',
            '.lzx' => 'application/x-lzx',
            '.m' => 'text/plain',
            '.m' => 'text/x-m',
            '.m1v' => 'video/mpeg',
            '.m2a' => 'audio/mpeg',
            '.m2v' => 'video/mpeg',
            '.m3u' => 'audio/x-mpequrl',
            '.man' => 'application/x-troff-man',
            '.map' => 'application/x-navimap',
            '.mar' => 'text/plain',
            '.mbd' => 'application/mbedlet',
            '.mc' => 'application/x-magic-cap-package-1.0',
            '.mcd' => 'application/mcad',
            '.mcd' => 'application/x-mathcad',
            '.mcf' => 'image/vasa',
            '.mcf' => 'text/mcf',
            '.mcp' => 'application/netmc',
            '.me' => 'application/x-troff-me',
            '.mht' => 'message/rfc822',
            '.mhtml' => 'message/rfc822',
            '.mid' => 'application/x-midi',
            '.mid' => 'audio/midi',
            '.mid' => 'audio/x-mid',
            '.mid' => 'audio/x-midi',
            '.mid' => 'music/crescendo',
            '.mid' => 'x-music/x-midi',
            '.midi' => 'application/x-midi',
            '.midi' => 'audio/midi',
            '.midi' => 'audio/x-mid',
            '.midi' => 'audio/x-midi',
            '.midi' => 'music/crescendo',
            '.midi' => 'x-music/x-midi',
            '.mif' => 'application/x-frame',
            '.mif' => 'application/x-mif',
            '.mime' => 'message/rfc822',
            '.mime' => 'www/mime',
            '.mjf' => 'audio/x-vnd.audioexplosion.mjuicemediafile',
            '.mjpg' => 'video/x-motion-jpeg',
            '.mm' => 'application/base64',
            '.mm' => 'application/x-meme',
            '.mme' => 'application/base64',
            '.mod' => 'audio/mod',
            '.mod' => 'audio/x-mod',
            '.moov' => 'video/quicktime',
            '.mov' => 'video/quicktime',
            '.movie' => 'video/x-sgi-movie',
            '.mp2' => 'audio/mpeg',
            '.mp2' => 'audio/x-mpeg',
            '.mp2' => 'video/mpeg',
            '.mp2' => 'video/x-mpeg',
            '.mp2' => 'video/x-mpeq2a',
            '.mp3' => 'audio/mpeg3',
            '.mp3' => 'audio/x-mpeg-3',
            '.mp3' => 'video/mpeg',
            '.mp3' => 'video/x-mpeg',
            '.mpa' => 'audio/mpeg',
            '.mpa' => 'video/mpeg',
            '.mpc' => 'application/x-project',
            '.mpe' => 'video/mpeg',
            '.mpeg' => 'video/mpeg',
            '.mpg' => 'audio/mpeg',
            '.mpg' => 'video/mpeg',
            '.mpga' => 'audio/mpeg',
            '.mpp' => 'application/vnd.ms-project',
            '.mpt' => 'application/x-project',
            '.mpv' => 'application/x-project',
            '.mpx' => 'application/x-project',
            '.mrc' => 'application/marc',
            '.ms' => 'application/x-troff-ms',
            '.mv' => 'video/x-sgi-movie',
            '.my' => 'audio/make',
            '.mzz' => 'application/x-vnd.audioexplosion.mzz',
            '.nap' => 'image/naplps',
            '.naplps' => 'image/naplps',
            '.nc' => 'application/x-netcdf',
            '.ncm' => 'application/vnd.nokia.configuration-message',
            '.nif' => 'image/x-niff',
            '.niff' => 'image/x-niff',
            '.nix' => 'application/x-mix-transfer',
            '.nsc' => 'application/x-conference',
            '.nvd' => 'application/x-navidoc',
            '.o' => 'application/octet-stream',
            '.oda' => 'application/oda',
            '.omc' => 'application/x-omc',
            '.omcd' => 'application/x-omcdatamaker',
            '.omcr' => 'application/x-omcregerator',
            '.p' => 'text/x-pascal',
            '.p10' => 'application/pkcs10',
            '.p10' => 'application/x-pkcs10',
            '.p12' => 'application/pkcs-12',
            '.p12' => 'application/x-pkcs12',
            '.p7a' => 'application/x-pkcs7-signature',
            '.p7c' => 'application/pkcs7-mime',
            '.p7c' => 'application/x-pkcs7-mime',
            '.p7m' => 'application/pkcs7-mime',
            '.p7m' => 'application/x-pkcs7-mime',
            '.p7r' => 'application/x-pkcs7-certreqresp',
            '.p7s' => 'application/pkcs7-signature',
            '.part' => 'application/pro_eng',
            '.pas' => 'text/pascal',
            '.pbm' => 'image/x-portable-bitmap',
            '.pcl' => 'application/vnd.hp-pcl',
            '.pcl' => 'application/x-pcl',
            '.pct' => 'image/x-pict',
            '.pcx' => 'image/x-pcx',
            '.pdb' => 'chemical/x-pdb',
            '.pdf' => 'application/pdf',
            '.pfunk' => 'audio/make',
            '.pgm' => 'image/x-portable-greymap',
            '.pic' => 'image/pict',
            '.pict' => 'image/pict',
            '.pkg' => 'application/x-newton-compatible-pkg',
            '.pko' => 'application/vnd.ms-pki.pko',
            '.pl' => 'text/plain',
            '.pl' => 'text/x-script.perl',
            '.plx' => 'application/x-pixclscript',
            '.pm' => 'image/x-xpixmap',
            '.pm' => 'text/x-script.perl-module',
            '.pm4' => 'application/x-pagemaker',
            '.pm5' => 'application/x-pagemaker',
            '.png' => 'image/png',
            '.pnm' => 'application/x-portable-anymap',
            '.pnm' => 'image/x-portable-anymap',
            '.pot' => 'application/mspowerpoint',
            '.pot' => 'application/vnd.ms-powerpoint',
            '.pov' => 'model/x-pov',
            '.ppa' => 'application/vnd.ms-powerpoint',
            '.ppm' => 'image/x-portable-pixmap',
            '.pps' => 'application/mspowerpoint',
            '.pps' => 'application/vnd.ms-powerpoint',
            '.ppt' => 'application/mspowerpoint',
            '.ppt' => 'application/powerpoint',
            '.ppt' => 'application/vnd.ms-powerpoint',
            '.ppt' => 'application/x-mspowerpoint',
            '.pptx'=> 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            '.ppz' => 'application/mspowerpoint',
            '.pre' => 'application/x-freelance',
            '.prt' => 'application/pro_eng',
            '.ps' => 'application/postscript',
            '.psd' => 'application/octet-stream',
            '.pvu' => 'paleovu/x-pv',
            '.pwz' => 'application/vnd.ms-powerpoint',
            '.py' => 'text/x-script.phyton',
            '.pyc' => 'applicaiton/x-bytecode.python',
            '.qcp' => 'audio/vnd.qcelp',
            '.qd3' => 'x-world/x-3dmf',
            '.qd3d' => 'x-world/x-3dmf',
            '.qif' => 'image/x-quicktime',
            '.qt' => 'video/quicktime',
            '.qtc' => 'video/x-qtc',
            '.qti' => 'image/x-quicktime',
            '.qtif' => 'image/x-quicktime',
            '.ra' => 'audio/x-pn-realaudio',
            '.ra' => 'audio/x-pn-realaudio-plugin',
            '.ra' => 'audio/x-realaudio',
            '.ram' => 'audio/x-pn-realaudio',
            '.ras' => 'application/x-cmu-raster',
            '.ras' => 'image/cmu-raster',
            '.ras' => 'image/x-cmu-raster',
            '.rast' => 'image/cmu-raster',
            '.rexx' => 'text/x-script.rexx',
            '.rf' => 'image/vnd.rn-realflash',
            '.rgb' => 'image/x-rgb',
            '.rm' => 'application/vnd.rn-realmedia',
            '.rm' => 'audio/x-pn-realaudio',
            '.rmi' => 'audio/mid',
            '.rmm' => 'audio/x-pn-realaudio',
            '.rmp' => 'audio/x-pn-realaudio',
            '.rmp' => 'audio/x-pn-realaudio-plugin',
            '.rng' => 'application/ringing-tones',
            '.rng' => 'application/vnd.nokia.ringing-tone',
            '.rnx' => 'application/vnd.rn-realplayer',
            '.roff' => 'application/x-troff',
            '.rp' => 'image/vnd.rn-realpix',
            '.rpm' => 'audio/x-pn-realaudio-plugin',
            '.rt' => 'text/richtext',
            '.rt' => 'text/vnd.rn-realtext',
            '.rtf' => 'application/rtf',
            '.rtf' => 'application/x-rtf',
            '.rtf' => 'text/richtext',
            '.rtx' => 'application/rtf',
            '.rtx' => 'text/richtext',
            '.rv' => 'video/vnd.rn-realvideo',
            '.s' => 'text/x-asm',
            '.s3m' => 'audio/s3m',
            '.saveme' => 'aapplication/octet-stream',
            '.sbk' => 'application/x-tbook',
            '.scm' => 'application/x-lotusscreencam',
            '.scm' => 'text/x-script.guile',
            '.scm' => 'text/x-script.scheme',
            '.scm' => 'video/x-scm',
            '.sdml' => 'text/plain',
            '.sdp' => 'application/sdp',
            '.sdp' => 'application/x-sdp',
            '.sdr' => 'application/sounder',
            '.sea' => 'application/sea',
            '.sea' => 'application/x-sea',
            '.set' => 'application/set',
            '.sgm' => 'text/sgml',
            '.sgm' => 'text/x-sgml',
            '.sgml' => 'text/sgml',
            '.sgml' => 'text/x-sgml',
            '.sh' => 'application/x-bsh',
            '.sh' => 'application/x-sh',
            '.sh' => 'application/x-shar',
            '.sh' => 'text/x-script.sh',
            '.shar' => 'application/x-bsh',
            '.shar' => 'application/x-shar',
            '.shtml' => 'text/html',
            '.shtml' => 'text/x-server-parsed-html',
            '.sid' => 'audio/x-psid',
            '.sit' => 'application/x-sit',
            '.sit' => 'application/x-stuffit',
            '.skd' => 'application/x-koan',
            '.skm' => 'application/x-koan',
            '.skp' => 'application/x-koan',
            '.skt' => 'application/x-koan',
            '.sl' => 'application/x-seelogo',
            '.smi' => 'application/smil',
            '.smil' => 'application/smil',
            '.snd' => 'audio/basic',
            '.snd' => 'audio/x-adpcm',
            '.sol' => 'application/solids',
            '.spc' => 'application/x-pkcs7-certificates',
            '.spc' => 'text/x-speech',
            '.spl' => 'application/futuresplash',
            '.spr' => 'application/x-sprite',
            '.sprite' => 'application/x-sprite',
            '.src' => 'application/x-wais-source',
            '.ssi' => 'text/x-server-parsed-html',
            '.ssm' => 'application/streamingmedia',
            '.sst' => 'application/vnd.ms-pki.certstore',
            '.step' => 'application/step',
            '.stl' => 'application/sla',
            '.stl' => 'application/vnd.ms-pki.stl',
            '.stl' => 'application/x-navistyle',
            '.stp' => 'application/step',
            '.sv4cpio' =>'application/x-sv4cpio',
            '.sv4crc' => 'application/x-sv4crc',
            '.svf' => 'image/vnd.dwg',
            '.svf' => 'image/x-dwg',
            '.svr' => 'application/x-world',
            '.svr' => 'x-world/x-svr',
            '.swf' => 'application/x-shockwave-flash',
            '.t' => 'application/x-troff',
            '.talk' => 'text/x-speech',
            '.tar' => 'application/x-tar',
            '.tbk' => 'application/toolbook',
            '.tbk' => 'application/x-tbook',
            '.tcl' => 'application/x-tcl',
            '.tcl' => 'text/x-script.tcl',
            '.tcsh' => 'text/x-script.tcsh',
            '.tex' => 'application/x-tex',
            '.texi' => 'application/x-texinfo',
            '.texinfo' =>' lication/x-texinfo',
            '.text' => 'application/plain',
            '.text' => 'text/plain',
            '.tgz' => 'application/gnutar',
            '.tgz' => 'application/x-compressed',
            '.tif' => 'image/tiff',
            '.tif' => 'image/x-tiff',
            '.tiff' => 'image/tiff',
            '.tiff' => 'image/x-tiff',
            '.tr' => 'application/x-troff',
            '.tsi' => 'audio/tsp-audio',
            '.tsp' => 'application/dsptype',
            '.tsp' => 'audio/tsplayer',
            '.tsv' => 'text/tab-separated-values',
            '.turbot' => 'image/florian',
            '.txt' => 'text/plain',
            '.uil' => 'text/x-uil',
            '.uni' => 'text/uri-list',
            '.unis' => 'text/uri-list',
            '.unv' => 'application/i-deas',
            '.uri' => 'text/uri-list',
            '.uris' => 'text/uri-list',
            '.ustar' => 'application/x-ustar',
            '.ustar' => 'multipart/x-ustar',
            '.uu' => 'application/octet-stream',
            '.uu' => 'text/x-uuencode',
            '.uue' => 'text/x-uuencode',
            '.vcd' => 'application/x-cdlink',
            '.vcs' => 'text/x-vcalendar',
            '.vda' => 'application/vda',
            '.vdo' => 'video/vdo',
            '.vew' => 'application/groupwise',
            '.viv' => 'video/vivo',
            '.viv' => 'video/vnd.vivo',
            '.vivo' => 'video/vivo',
            '.vivo' => 'video/vnd.vivo',
            '.vmd' => 'application/vocaltec-media-desc',
            '.vmf' => 'application/vocaltec-media-file',
            '.voc' => 'audio/voc',
            '.voc' => 'audio/x-voc',
            '.vos' => 'video/vosaic',
            '.vox' => 'audio/voxware',
            '.vqe' => 'audio/x-twinvq-plugin',
            '.vqf' => 'audio/x-twinvq',
            '.vql' => 'audio/x-twinvq-plugin',
            '.vrml' => 'application/x-vrml',
            '.vrml' => 'model/vrml',
            '.vrml' => 'x-world/x-vrml',
            '.vrt' => 'x-world/x-vrt',
            '.vsd' => 'application/x-visio',
            '.vst' => 'application/x-visio',
            '.vsw' => 'application/x-visio',
            '.w60' => 'application/wordperfect6.0',
            '.w61' => 'application/wordperfect6.1',
            '.w6w' => 'application/msword',
            '.wav' => 'audio/wav',
            '.wav' => 'audio/x-wav',
            '.wb1' => 'application/x-qpro',
            '.wbmp' => 'image/vnd.wap.wbmp',
            '.web' => 'application/vnd.xara',
            '.wiz' => 'application/msword',
            '.wk1' => 'application/x-123',
            '.wmf' => 'windows/metafile',
            '.wml' => 'text/vnd.wap.wml',
            '.wmlc' => 'application/vnd.wap.wmlc',
            '.wmls' => 'text/vnd.wap.wmlscript',
            '.wmlsc' => 'application/vnd.wap.wmlscriptc',
            '.word' => 'application/msword',
            '.wp' => 'application/wordperfect',
            '.wp5' => 'application/wordperfect',
            '.wp5' => 'application/wordperfect6.0',
            '.wp6' => 'application/wordperfect',
            '.wpd' => 'application/wordperfect',
            '.wpd' => 'application/x-wpwin',
            '.wq1' => 'application/x-lotus',
            '.wri' => 'application/mswrite',
            '.wri' => 'application/x-wri',
            '.wrl' => 'application/x-world',
            '.wrl' => 'model/vrml',
            '.wrl' => 'x-world/x-vrml',
            '.wrz' => 'model/vrml',
            '.wrz' => 'x-world/x-vrml',
            '.wsc' => 'text/scriplet',
            '.wsrc' => 'application/x-wais-source',
            '.wtk' => 'application/x-wintalk',
            '.xbm' => 'image/x-xbitmap',
            '.xbm' => 'image/x-xbm',
            '.xbm' => 'image/xbm',
            '.xdr' => 'video/x-amt-demorun',
            '.xgz' => 'xgl/drawing',
            '.xif' => 'image/vnd.xiff',
            '.xl' => 'application/excel',
            '.xla' => 'application/excel',
            '.xla' => 'application/x-excel',
            '.xla' => 'application/x-msexcel',
            '.xlb' => 'application/excel',
            '.xlb' => 'application/vnd.ms-excel',
            '.xlb' => 'application/x-excel',
            '.xlc' => 'application/excel',
            '.xlc' => 'application/vnd.ms-excel',
            '.xlc' => 'application/x-excel',
            '.xld' => 'application/excel',
            '.xld' => 'application/x-excel',
            '.xlk' => 'application/excel',
            '.xlk' => 'application/x-excel',
            '.xll' => 'application/excel',
            '.xll' => 'application/vnd.ms-excel',
            '.xll' => 'application/x-excel',
            '.xlm' => 'application/excel',
            '.xlm' => 'application/vnd.ms-excel',
            '.xlm' => 'application/x-excel',
            '.xls' => 'application/excel',
            '.xls' => 'application/vnd.ms-excel',
            '.xls' => 'application/x-excel',
            '.xls' => 'application/x-msexcel',
            '.xlsx'=> 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            '.xlt' => 'application/excel',
            '.xlt' => 'application/x-excel',
            '.xlv' => 'application/excel',
            '.xlv' => 'application/x-excel',
            '.xlw' => 'application/excel',
            '.xlw' => 'application/vnd.ms-excel',
            '.xlw' => 'application/x-excel',
            '.xlw' => 'application/x-msexcel',
            '.xm' => 'audio/xm',
            '.xml' => 'application/xml',
            '.xml' => 'text/xml',
            '.xmz' => 'xgl/movie',
            '.xpix' => 'application/x-vnd.ls-xpix',
            '.xpm' => 'image/x-xpixmap',
            '.xpm' => 'image/xpm',
            '.x-png' => 'image/png',
            '.xsr' => 'video/x-amt-showrun',
            '.xwd' => 'image/x-xwd',
            '.xwd' => 'image/x-xwindowdump',
            '.xyz' => 'chemical/x-pdb',
            '.z' => 'application/x-compress',
            '.z' => 'application/x-compressed',
            '.zip' => 'application/x-compressed',
            '.zip' => 'application/x-zip-compressed',
            '.zip' => 'application/zip',
            '.zip' => 'multipart/x-zip',
            '.zoo' => 'application/octet-stream',
            '.zsh' => 'text/x-script.zsh)'
        ];

        $key = array_search($mime, $mime_types);

        if ( $key !== false) {
            return $key;
        } 

        return null;
    }

    public static function generateCustomPdfEmail($modelRadiRadicados, $dataEmail, $dataUserEmail, $mailBox, $isMail = false)
    {
        // Genera de pdf tradicional del correo 
        if ($isMail){
            # Se realiza la consulta en la tabla remitentes con el id del radicado para obtener la información de un usuario
            # o de un cliente y asi mostrar la información
            $remitentes = RadiRemitentes::findOne(['idRadiRadicado' => $modelRadiRadicados->idRadiRadicado]);

            if ($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);
                $idCliente = $modelRemitente->idCliente;
            } else {
                $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
                $idCliente = $modelRemitente->id;
            }

            $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadiRadicados->idTrdDepeUserCreador]);
            $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

            $status = false;
            $rutaOk = true;

            /** Recibir y decodificar datos del correo */
            if (isset($dataUserEmail['data'])) {
                $dataEmailDecrypted = HelperEncryptAes::decrypt($dataUserEmail['data'], false);
                if ($dataEmailDecrypted['status'] == false) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app', 'errorValidacion'),
                        'errors' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                    ];
                }

                $authUser = [
                    'username' => $dataEmailDecrypted['request']['username'],
                    'password' => $dataEmailDecrypted['request']['password'],
                ];
            } else {
                return [
                    'status' => false,
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'errors' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                ];
            }
            /** Fin Recibir y decodificar datos del correo */

            /** Coneccion IMAP con el el servicio de correo */
            $attachmentsDir = Yii::getAlias('@webroot') . "/tmp_mail";
            if (!is_dir($attachmentsDir)) {
                @mkdir($attachmentsDir, 0755, true);
            }
            $attachments = []; $attachmentss = [];

            $ngEncryptionRaw = ngConfigs::findOne(['name' => 'ImapAuthenticationTlsP'])->value ?? '';
            $ngEncParts = array_map('trim', explode('/', strtolower($ngEncryptionRaw)));
            $ngEncryption = $ngEncParts[0];
            $ngValidateCert = in_array('novalidate-cert', $ngEncParts) ? false : Yii::$app->params['imapOptions']['provider']['validate_cert'];
            if ($ngEncryption === 'false' || $ngEncryption === 'none' || $ngEncryption === '') {
                $ngEncryption = false;
            }
            $ngAuthParam = Yii::$app->params['imapOptions']['provider']['authentication'] ?? '';
            $ngAuthentication = ($ngAuthParam !== '' && $ngAuthParam !== null) ? $ngAuthParam : null;

            $cm = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
            $mailbox = $cm->make([
                'host'           => ngConfigs::findOne(['name' => 'ImapAuthenticationServerP'])->value,
                'port'           => (int)(ngConfigs::findOne(['name' => 'ImapAuthenticationPortP'])->value),
                'encryption'     => $ngEncryption,
                'validate_cert'  => $ngValidateCert,
                'username'       => $authUser['username'],
                'password'       => $authUser['password'],
                'protocol'       => Yii::$app->params['imapOptions']['provider']['protocol'],
                'authentication' => $ngAuthentication,
            ]);
            $mailbox->connect();
            /** Fin Coneccion IMAP con el el servicio de correo */

            $mailBoxParts = explode('}', $mailBox);
            $mailBoxName = end($mailBoxParts);

            if (strtoupper($mailBoxName) === 'INBOX' || $mailBoxName === 'Inbox') {
                $folder = $mailbox->getFolderByName('INBOX');
            } else {
                $folder = $mailbox->getFolderByName($mailBoxName);
            }

            $infoMailProcess = 'Nombre de la bandeja: ' . $mailBoxName . ', correo: ' . $authUser['username'];
            $idsCorreosProcesados = [];
            // Variable que permite que se cree un archivo html
            $statusHTML = false;

            /** Procesar lista de correos recibidos */
            $countCorreosProcesados = 0;
            foreach ($dataEmail as $rowDataMail) {
                $countCorreosProcesados++;

                $mailObject = $folder->query()->getMessage($rowDataMail['id']);

                $idsCorreosProcesados[] = $rowDataMail['id'];

                $emailData = [];
                // From
                $emailData['From'] = self::detecteString($mailObject->fromName);
                $emailData['fromAddress'] = $mailObject->getFrom()[0]->mail ?? '';
                // to
                if (isset($mailObject->getAttributes()['to'])) {
                    $emailData['to'][] = $mailObject->getAttributes()['to']->toString();
                } elseif (isset($mailObject->getAttributes()['reply_to'])) {
                    $emailData['to'][] = $mailObject->getAttributes()['reply_to']->toString();
                }
                // subject
                $emailData['subject'] = self::detecteString($mailObject->get("subject")->toString());

                // Date
                $formatoFrontend = self::getFormatosFecha($mailObject->getAttributes()['date']->toString())['formatoFrontend'];
                $dateString = $mailObject->getAttributes()['date']->toDate();
                if (preg_match('/[+-]\d{2}:\d{2}$/', trim($dateString))) {
                    $time = new DateTime($dateString);
                } else {
                    $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
                    $time = new DateTime($dateString, $localTimezone);
                }
                $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
                $time->setTimeZone($localTimezone);
                $emailData['date'] = $formatoFrontend . ' ' . $time->format('Y-m-d H:i:s');

                // Cuerpo Correo
                if ($mailObject->hasHTMLBody() && $mailObject->hasTextBody()) {
                    $html = new Html2Text($mailObject->getTextBody());
                    $textoExtraido = $html->getText();
                    $textoExtraido = self::detecteString($textoExtraido);
                    $statusHTML = true;
                    $emailData['body'] = ($textoExtraido == ' \n\n ') ? 'El correo no posee cuerpo' : $textoExtraido;
                } elseif ($mailObject->hasHTMLBody()) {
                    $html = new Html2Text($mailObject->getHTMLBody());
                    $textoExtraido = $html->getText();
                    $textoExtraido = self::detecteString($textoExtraido);
                    $statusHTML = true;
                    $emailData['body'] = ($textoExtraido == ' \n\n ') ? 'El correo no posee cuerpo' : $textoExtraido;
                } elseif ($mailObject->hasTextBody()) {
                    $textPlain = self::detecteString($mailObject->getTextBody());
                    $emailData['body'] = str_replace("\n", '<br>', $textPlain);
                } else {
                    $emailData['body'] = 'El correo no posee cuerpo';
                }

                // Adjuntos — guardar en temp para obtener filePath, necesario para FacturacionElectronica y HelperBodega
                $adjuntos = [];
                $attachments = $mailObject->getAttachments();
                $attachmentss = [];
                foreach ($attachments as $a) {
                    $savedPath = $a->save($attachmentsDir);
                    if ($savedPath === false || $savedPath === null) {
                        $savedPath = $attachmentsDir . '/' . $a->getName();
                    }
                    $attachmentss[$a->getAttributes()['id']] = [
                        'id'          => $a->getAttributes()['id'],
                        'name'        => $a->getName(),
                        'filePath'    => $savedPath,
                        '_attachment' => $a,
                    ];
                }

                $anio = date('Y');
                $pathUploadFile = $anio . "/" . $codigoGdTrdDependencia;

                $pathFileRadiDocumento = $pathUploadFile;

                // Verificar que la carpeta exista y crearla en caso de no exista
                $createDirectoryResponse = HelperBodega::createDirectory($pathFileRadiDocumento);
                if (!$createDirectoryResponse['status']) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app', 'errorValidacion'),
                        'errors' => $createDirectoryResponse['errors'],
                    ];
                }

                /* extracion de documentos de Drive o Dropbox */
                $emailDoc = new EmailDocument;
                $links = $emailDoc->ExtracLinksToArray($mailObject->hasHTMLBody() ? $mailObject->getHTMLBody() : '');

                foreach($links as $link){
                    $documentosExt = $emailDoc->findManufacturerName($link);
                    if (array_key_exists('mensaje', $documentosExt)) {
                        if ($documentosExt['mensaje'] == false){
                            $attachmentss[$documentosExt['data']['id']] = $documentosExt['data'];
                        } elseif ($documentosExt['mensaje'] == true && !array_key_exists('onedrive', $documentosExt)) {
                            return [
                                'status' => false,
                                'message' => Yii::t('app', 'errorValidacion'),
                                'errors' => ['error' => ['El enlace ' . $link . ' no se logro extraer documentos asociado. Requiere anexado manual.']],
                            ];
                        }
                        else {
                            return [
                                'status' => false,
                                'message' => Yii::t('app', 'errorValidacion'),
                                'errors' => ['error' => ['NO se encuentra habilitado para procesar enlaces de OneDrive. Requiere anexado manual.']],
                            ];
                        }
                    }
                }
                /** Procesar archivos adjuntos del correo iterado */
                $numeroRadiDocumento = 0;

                // Obtiene el cuerpo del mensaje
                if ($mailObject->hasHTMLBody()) {
                    $isBodyHtml = true;
                    $mailBody = $mailObject->getHTMLBody();
                    $vistaDisponible = $mailObject->hasTextBody() ? 'Texto y Html' : 'Html';
                } else {
                    $isBodyHtml = false;
                    $mailBody = str_replace("\n", '<br>', $mailObject->getTextBody() ?? '');
                    $vistaDisponible = 'Texto';
                }
                /** Datos de la Etiqueta del Correo electrónico */
                $username = User::findOne(['id' => Yii::$app->user->identity->id]);
                $depename = GdTrdDependencias::findOne(['idGdTrdDependencia' => $username->idGdTrdDependencia]);
                $emailData['numeroRadicado'] = $modelRadiRadicados['numeroRadiRadicado'];
                $emailData['fechaRadicado'] = date("Y-m-d H:i:s");
                $emailData['usuaRadicado'] = $username->userDetalles->nombreUserDetalles . ' ' . $username->userDetalles->apellidoUserDetalles;
                $emailData['depeRadicado'] = $depename->nombreGdTrdDependencia;
                $emailData['folioRadicado'] = $modelRadiRadicados['foliosRadiRadicado'];
                $emailData['descAnexos'] = count($attachments);
                $emailData['body'] = strip_tags($emailData['body'], '<br>');

                foreach ($attachmentss as $attachment) {
                    $supplier = ''; 
                    if(pathinfo($attachment['name'], PATHINFO_EXTENSION) == 'zip' || pathinfo($attachment['name'], PATHINFO_EXTENSION) == 'ZIP'){
                        $feModel = new FacturacionElectronica();
                        $supplier = $feModel->unzipDescAttachment($attachment);

                    }
                    //Si el archivo adjunto es una imagen del cuerpo del mensaje
                    if(!preg_match('/<img.*src="cid:('. $attachment['id'] . ')"/', $mailBody) && empty($supplier)){

                        $adjuntos[] = $attachment['name'];
                        $numeroRadiDocumento++;
                        $nombreRadiDocumento = $modelRadiRadicados['numeroRadiRadicado'];
                        $extensionArray = explode('.', $attachment['name']);
                        $extensionLength = count($extensionArray);
                        $extension = $extensionArray[$extensionLength - 1];

                        if(!str_contains($extension, '.')){
                            $extension = '.' . $extension;
                        }

                        $model = new RadiDocumentos;
                        $model->idRadiRadicado =  $modelRadiRadicados['idRadiRadicado'];
                            
                        // valida si el nombre de los adjuntos llegan con caracteres especiales para reemplazarlos con ningun campo
                        $nombreAdjunto = preg_replace('([^A-Za-z0-9 \._\-@])', '', $attachment['name']);

                        $model->numeroRadiDocumento = $numeroRadiDocumento;
                        $model->nombreRadiDocumento = $nombreAdjunto;
                        $model->rutaRadiDocumento = $pathFileRadiDocumento;
                        $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                        $model->extencionRadiDocumento = $extension;
                        $model->idGdTrdTipoDocumental = $modelRadiRadicados['idTrdTipoDocumental'];
                        $model->idUser = Yii::$app->user->id;
                        $model->descripcionRadiDocumento = $nombreAdjunto;
                        
                        if (isset($attachment['filePath']) && file_exists($attachment['filePath'])) {
                            $tamano = filesize($attachment['filePath']) / 1000;
                            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                        } else {
                            $model->tamanoRadiDocumento = number_format(0, 2, '.', '') . ' KB';
                        }

                        if (!$model->save()) {
                            return [
                                'message' => Yii::t('app', 'errorValidacion'),
                                //'error al guardar en base de datos',
                                'errors' => $model->getErrors(),
                                'status' => false
                            ];
                        }

                        $extension = str_replace('.', '', $extension);
                        $nomArchivo = $modelRadiRadicados['numeroRadiRadicado'] . "-" . $numeroRadiDocumento . '.' . $extension;

                        if (isset($attachment['filePath']) && file_exists($attachment['filePath'])) {
                            HelperBodega::saveFile($pathFileRadiDocumento, $nomArchivo, $attachment['filePath'], true);
                            unlink($attachment['filePath']);
                        } elseif (isset($attachment['_attachment'])) {
                            HelperBodega::saveContent($pathFileRadiDocumento, $nomArchivo, $attachment['_attachment']->getContent());
                        }

                        $status = true;

                        /** Guardar de nuevo para actualizar nombre */
                        $model->nombreRadiDocumento = $nomArchivo;
                        if (!$model->save()) {
                            return [
                                'message' => Yii::t('app', 'errorValidacion'),
                                //'error al guardar en base de datos',
                                'errors' => $model->getErrors(),
                                'status' => false
                            ];
                        }
                    } elseif(!empty($supplier)){
                        foreach ($supplier as $supp) {
                            $adjuntos[] = $supp['name'];
                            $numeroRadiDocumento++;
                            $nombreRadiDocumento = $modelRadiRadicados['numeroRadiRadicado'];
                            $extension = Self::getMimeTypes($supp->getMimeType());
                            if(empty($extension)){
                                $extension = $supp->getExtension();
                            }

                            $model = new RadiDocumentos;
                            $model->idRadiRadicado =  $modelRadiRadicados['idRadiRadicado'];
                            
                            // valida si el nombre de los adjuntos llegan con caracteres especiales para reemplazarlos con ningun campo
                            $nombreAdjunto = preg_replace('([^A-Za-z0-9 \._\-@])', '', $supp['name']);

                            $model->numeroRadiDocumento = $numeroRadiDocumento;
                            $model->nombreRadiDocumento =  $nombreAdjunto;
                            $model->rutaRadiDocumento = $pathFileRadiDocumento;
                            $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                            $model->extencionRadiDocumento = trim(end($extension));
                            $model->idGdTrdTipoDocumental = $modelRadiRadicados['idTrdTipoDocumental'];
                            $model->idUser = Yii::$app->user->id;
                            $model->descripcionRadiDocumento = $nombreAdjunto;
                        
                            $tamano = filesize($supp['file']) / 1000; 
                            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

                            if(!$model->save()){
                                return [
                                    'message' => Yii::t('app', 'errorValidacion'), //'error al guardar en base de datos',
                                    'errors'   => $model->getErrors(),
                                    'status'  => false
                                ];
                            }

                            $nomArchivo = $modelRadiRadicados['numeroRadiRadicado'] . "-" . $numeroRadiDocumento . '.' . trim(end($extension));
                            HelperBodega::saveFile($pathFileRadiDocumento, $nomArchivo, $supp['file'], true);

                            // Eliminar de temp
                            unlink($supp['file']);

                            $status = true;

                            /** Guardar de nuevo para actualizar nombre */
                            $model->nombreRadiDocumento = $nomArchivo;
                            if(!$model->save()){
                                return [
                                    'message' => Yii::t('app', 'errorValidacion'), //'error al guardar en base de datos',
                                    'errors'   => $model->getErrors(),
                                    'status'  => false
                                ];
                            }
                        }
                    }
                }
                /** Fin Procesar archivos adjuntos del correo iterado */

                $filename = 'RadiMail' . $modelRadiRadicados['numeroRadiRadicado'];
                $descripcionRadiDocumento = 'Radicación email';
                if ($countCorreosProcesados > 1) {
                    $filename = $filename . '_' . $countCorreosProcesados;
                    $descripcionRadiDocumento = 'Radicación email ' . $countCorreosProcesados;
                }

                if ($mailObject->hasHTMLBody() || $mailObject->hasTextBody()) {
                    $pathHTML = $pathUploadFile;
                    $nombreHTML = $filename . '.html';

                    $rutaHTML = Yii::getAlias('@webroot') . "/tmp_mail/" . $nombreHTML;

                    if ($mailObject->hasHTMLBody()) {
                        file_put_contents($rutaHTML, $mailObject->getHTMLBody());
                    } else {
                        file_put_contents($rutaHTML, $mailObject->getTextBody());
                    }

                    if (!file_exists($rutaHTML)) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => ['error' => 'Error en la generacion del archivo html'],
                            'status' => false
                        ];
                    }

                    HelperBodega::saveFile($pathHTML, $nombreHTML, $rutaHTML, true);

                    $tamano = filesize($rutaHTML) / 1000;
                    unlink($rutaHTML);

                    // Guarda el HTML del correo
                    $model = new RadiDocumentos;
                    $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                    $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                    $model->nombreRadiDocumento = $nombreHTML;
                    $model->rutaRadiDocumento = $pathUploadFile;
                    $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                    $model->extencionRadiDocumento = 'html';
                    $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                    $model->idUser = Yii::$app->user->id;
                    $model->descripcionRadiDocumento = $descripcionRadiDocumento;

                    $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

                    if (!$model->save()) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $model->getErrors(),
                            'status' => false
                        ];
                    }
                }

                $tempPath = Yii::getAlias('@webroot') . "/tmp_mail";
                $pdfFilename = "$filename.pdf";
                $tempFullPath = "$tempPath/$pdfFilename";
                
                PdfController::generar_pdf('RadicacionEmail', 'radiEmailContentView', $filename, $tempPath, $emailData, $adjuntos);
                HelperBodega::saveFile($pathUploadFile, $pdfFilename, $tempFullPath);

                $tamano = filesize($tempFullPath) / 1000;
                unlink($tempFullPath);

                $model = new RadiDocumentos;
                $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                $model->nombreRadiDocumento = $pdfFilename;
                $model->rutaRadiDocumento = $pathUploadFile;
                $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                $model->extencionRadiDocumento = 'pdf';
                $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                $model->idUser = Yii::$app->user->id;
                $model->descripcionRadiDocumento = $descripcionRadiDocumento;

                $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

                if ($model->save()) {

                    /** Generar Xml */
                    $filename = 'RadiMail' . $modelRadiRadicados['numeroRadiRadicado'];
                    $descripcionRadiDocumento = 'Radicación email XML';
                    if ($countCorreosProcesados > 1) {
                        $filename = $filename . '_' . $countCorreosProcesados;
                        $descripcionRadiDocumento = 'Radicación email XML ' . $countCorreosProcesados . '.xml';
                    }
                    $filename = $filename . '.xml';

                    $tempPath = Yii::getAlias('@webroot') . "/tmp_mail";
                    $tempFullPath = "$tempPath/$filename";

                    $generateXml = self::generateXml($filename, $tempPath, $emailData, $adjuntos);
                    if (!$generateXml['status']) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => ['error' => [Yii::t('app', 'errorProcessXml')]],
                            'status' => false
                        ];
                    }

                    HelperBodega::saveFile($pathUploadFile, $filename, $tempFullPath);

                    $tamano = filesize($tempFullPath) / 1000;
                    unlink($tempFullPath);
                    /** Fin Generar Xml */

                    /** Guardar datos del XML */
                    $model = new RadiDocumentos;
                    $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                    $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                    $model->nombreRadiDocumento = $filename;
                    $model->rutaRadiDocumento = $pathUploadFile;
                    $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                    $model->extencionRadiDocumento = 'xml';
                    $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                    $model->idUser = Yii::$app->user->id;
                    $model->descripcionRadiDocumento = $descripcionRadiDocumento;

                    $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                    /** Fin Guardar datos del XML */

                    if ($model->save()) {

                        /** Guardar registro de coreo procesado con id de radicado */
                        $radiCorreosRadicados = new RadiCorreosRadicados;
                        $radiCorreosRadicados->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];
                        $radiCorreosRadicados->bandeja = $mailBox;
                        $radiCorreosRadicados->idCorreo = $rowDataMail['id'];
                        $radiCorreosRadicados->email = $authUser['username'];
                        /** Fin Guardar registro de coreo procesado con id de radicado */

                        if (!$radiCorreosRadicados->save()) {

                            return [
                                'message' => Yii::t('app', 'errorValidacion'),
                                //'error al guardar en base de datos',
                                'errors' => $radiCorreosRadicados->getErrors(),
                                'status' => false
                            ];
                        }

                    } else {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $model->getErrors(),
                            'status' => false
                        ];
                    }

                } else {
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        //'error al guardar en base de datos',
                        'errors' => $model->getErrors(),
                        'status' => false
                    ];
                }

            }
            /** Fin Procesar lista de correos recibidos */

            $infoMailProcess .= ', Identificador de correos procesados: (' . implode(', ', $idsCorreosProcesados) . ')';

            return [
                '$countCorreosProcesados' => $countCorreosProcesados,
                'infoMailProcess' => $infoMailProcess,
                // Información de correos procesados
                'message' => 'Ok',
                'errors' => [],
                'status' => true
            ];
        }else{ // Genera plantilla y hace combinación inicial del documento
           
            # Se realiza la consulta en la tabla remitentes con el id del radicado para obtener la información de un usuario
            # o de un cliente y asi mostrar la información
            $pathPqrsTemplate = str_replace('\\', '/', Yii::getAlias('@frontend/web/plantillas/'));
            $templateName = 'plantilla_anexo_principal.docx'; // Nombre plantilla personalizada 
            $fullPathPqrsTemplate = $pathPqrsTemplate . $templateName; // Ruta Completa
            $remitentes = RadiRemitentes::findOne(['idRadiRadicado' => $modelRadiRadicados->idRadiRadicado]);

            if ($remitentes->idTipoPersona != Yii::$app->params['tipoPersonaText']['funcionario']) {
                $modelRemitente = Clientes::findOne(['idCliente' => $remitentes->idRadiPersona]);
                $idCliente = $modelRemitente->idCliente;
            } else {
                $modelRemitente = User::findOne(['id' => $remitentes->idRadiPersona]);
                $idCliente = $modelRemitente->id;
            }

            $gdTrdDependencias = GdTrdDependencias::findOne(['idGdTrdDependencia' => $modelRadiRadicados->idTrdDepeUserCreador]);
            $codigoGdTrdDependencia = $gdTrdDependencias->codigoGdTrdDependencia;

            $status = false;
            $rutaOk = true;

            /** Recibir y decodificar datos del correo */
            if (isset($dataUserEmail['data'])) {
                $dataEmailDecrypted = HelperEncryptAes::decrypt($dataUserEmail['data'], false);
                if ($dataEmailDecrypted['status'] == false) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app', 'errorValidacion'),
                        'errors' => ['error' => [Yii::t('app', 'AuthenticationFailed')]],
                    ];
                }

                $authUser = [
                    'username' => $dataEmailDecrypted['request']['username'],
                    'password' => $dataEmailDecrypted['request']['password'],
                ];
            } else {
                return [
                    'status' => false,
                    'message' => Yii::t('app', 'emptyJsonSend'),
                    'errors' => ['error' => [Yii::t('app', 'emptyJsonSend')]],
                ];
            }
            /** Fin Recibir y decodificar datos del correo */

            /** Coneccion IMAP con el el servicio de correo */
            $attachmentsDir = Yii::getAlias('@webroot') . "/tmp_mail";
            if (!is_dir($attachmentsDir)) {
                @mkdir($attachmentsDir, 0755, true);
            }
            $attachments = []; $attachmentss = [];

            $ngEncryptionRaw3 = ngConfigs::findOne(['name' => 'ImapAuthenticationTlsP'])->value ?? '';
            $ngEncParts3 = array_map('trim', explode('/', strtolower($ngEncryptionRaw3)));
            $ngEncryption3 = $ngEncParts3[0];
            $ngValidateCert3 = in_array('novalidate-cert', $ngEncParts3) ? false : Yii::$app->params['imapOptions']['provider']['validate_cert'];
            if ($ngEncryption3 === 'false' || $ngEncryption3 === 'none' || $ngEncryption3 === '') {
                $ngEncryption3 = false;
            }
            $ngAuthParam3 = Yii::$app->params['imapOptions']['provider']['authentication'] ?? '';
            $ngAuthentication3 = ($ngAuthParam3 !== '' && $ngAuthParam3 !== null) ? $ngAuthParam3 : null;

            $cm3 = new ClientManager(Yii::$app->params['imapOptions']['configuration']);
            $mailbox = $cm3->make([
                'host'           => ngConfigs::findOne(['name' => 'ImapAuthenticationServerP'])->value,
                'port'           => (int)(ngConfigs::findOne(['name' => 'ImapAuthenticationPortP'])->value),
                'encryption'     => $ngEncryption3,
                'validate_cert'  => $ngValidateCert3,
                'username'       => $authUser['username'],
                'password'       => $authUser['password'],
                'protocol'       => Yii::$app->params['imapOptions']['provider']['protocol'],
                'authentication' => $ngAuthentication3,
            ]);
            $mailbox->connect();
            /** Fin Coneccion IMAP con el el servicio de correo */

            $mailBoxParts3 = explode('}', $mailBox);
            $mailBoxName = end($mailBoxParts3);

            if (strtoupper($mailBoxName) === 'INBOX' || $mailBoxName === 'Inbox') {
                $folder = $mailbox->getFolderByName('INBOX');
            } else {
                $folder = $mailbox->getFolderByName($mailBoxName);
            }

            $infoMailProcess = 'Nombre de la bandeja: ' . $mailBoxName . ', correo: ' . $authUser['username'];
            $idsCorreosProcesados = [];
            // Variable que permite que se cree un archivo html
            $statusHTML = false;

            /** Procesar lista de correos recibidos */
            $countCorreosProcesados = 0;
            foreach ($dataEmail as $rowDataMail) {
                $countCorreosProcesados++;

                $mailObject = $folder->query()->getMessage($rowDataMail['id']);

                $idsCorreosProcesados[] = $rowDataMail['id'];

                $emailData = [];
                // From
                $emailData['From'] = self::detecteString($mailObject->fromName);
                $emailData['fromAddress'] = $mailObject->getFrom()[0]->mail ?? '';
                // to
                if (isset($mailObject->getAttributes()['to'])) {
                    $emailData['to'][] = $mailObject->getAttributes()['to']->toString();
                } elseif (isset($mailObject->getAttributes()['reply_to'])) {
                    $emailData['to'][] = $mailObject->getAttributes()['reply_to']->toString();
                }
                // subject
                $emailData['subject'] = self::detecteString($mailObject->get("subject")->toString());

                // Date
                $formatoFrontend = self::getFormatosFecha($mailObject->getAttributes()['date']->toString())['formatoFrontend'];
                $dateString = $mailObject->getAttributes()['date']->toDate();
                if (preg_match('/[+-]\d{2}:\d{2}$/', trim($dateString))) {
                    $time = new DateTime($dateString);
                } else {
                    $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
                    $time = new DateTime($dateString, $localTimezone);
                }
                $localTimezone = new DateTimeZone(Yii::$app->params['imapOptions']['timezone']);
                $time->setTimeZone($localTimezone);
                $emailData['date'] = $formatoFrontend . ' ' . $time->format('Y-m-d H:i:s');

                // Cuerpo Correo
                if ($mailObject->hasHTMLBody() && $mailObject->hasTextBody()) {
                    $html = new Html2Text($mailObject->getTextBody());
                    $textoExtraido = $html->getText();
                    $textoExtraido = self::detecteString($textoExtraido);
                    $statusHTML = true;
                    $emailData['body'] = ($textoExtraido == ' \n\n ') ? 'El correo no posee cuerpo' : $textoExtraido;
                } elseif ($mailObject->hasHTMLBody()) {
                    $html = new Html2Text($mailObject->getHTMLBody());
                    $textoExtraido = $html->getText();
                    $textoExtraido = self::detecteString($textoExtraido);
                    $statusHTML = true;
                    $emailData['body'] = ($textoExtraido == ' \n\n ') ? 'El correo no posee cuerpo' : $textoExtraido;
                } elseif ($mailObject->hasTextBody()) {
                    $textPlain = self::detecteString($mailObject->getTextBody());
                    $emailData['body'] = str_replace("\n", '<br>', $textPlain);
                } else {
                    $emailData['body'] = 'El correo no posee cuerpo';
                }

                // Adjuntos — guardar en temp para obtener filePath, necesario para FacturacionElectronica y HelperBodega
                $adjuntos = [];
                $attachments = $mailObject->getAttachments();
                $attachmentss = [];
                foreach ($attachments as $a) {
                    $savedPath = $a->save($attachmentsDir);
                    if ($savedPath === false || $savedPath === null) {
                        $savedPath = $attachmentsDir . '/' . $a->getName();
                    }
                    $attachmentss[$a->getAttributes()['id']] = [
                        'id'          => $a->getAttributes()['id'],
                        'name'        => $a->getName(),
                        'filePath'    => $savedPath,
                        '_attachment' => $a,
                    ];
                }

                $anio = date('Y');
                $pathUploadFile = $anio . "/" . $codigoGdTrdDependencia;

                $pathFileRadiDocumento = $pathUploadFile;

                // Verificar que la carpeta exista y crearla en caso de no exista
                $createDirectoryResponse = HelperBodega::createDirectory($pathFileRadiDocumento);
                if (!$createDirectoryResponse['status']) {
                    return [
                        'status' => false,
                        'message' => Yii::t('app', 'errorValidacion'),
                        'errors' => $createDirectoryResponse['errors'],
                    ];
                }

                /* extracion de documentos de Drive o Dropbox */
                $emailDoc = new EmailDocument;
                $links = $emailDoc->ExtracLinksToArray($mailObject->hasHTMLBody() ? $mailObject->getHTMLBody() : '');

                foreach($links as $link){
                    $documentosExt = $emailDoc->findManufacturerName($link);
                    if (array_key_exists('mensaje', $documentosExt)) {
                        if ($documentosExt['mensaje'] == false){
                            $attachmentss[$documentosExt['data']['id']] = $documentosExt['data'];
                        } elseif ($documentosExt['mensaje'] == true && !array_key_exists('onedrive', $documentosExt)) {
                            return [
                                'status' => false,
                                'message' => Yii::t('app', 'errorValidacion'),
                                'errors' => ['error' => ['El enlace ' . $link . ' no se logro extraer documentos asociado. Requiere anexado manual.']],
                            ];
                        }
                        else {
                            return [
                                'status' => false,
                                'message' => Yii::t('app', 'errorValidacion'),
                                'errors' => ['error' => ['NO se encuentra habilitado para procesar enlaces de OneDrive. Requiere anexado manual.']],
                            ];
                        }
                    }
                }
                /** Procesar archivos adjuntos del correo iterado */
                $numeroRadiDocumento = 0;

                // Obtiene el cuerpo del mensaje
                if ($mailObject->hasHTMLBody()) {
                    $isBodyHtml = true;
                    $mailBody = $mailObject->getHTMLBody();
                    $vistaDisponible = $mailObject->hasTextBody() ? 'Texto y Html' : 'Html';
                } else {
                    $isBodyHtml = false;
                    $mailBody = str_replace("\n", '<br>', $mailObject->getTextBody() ?? '');
                    $vistaDisponible = 'Texto';
                }
                /** Datos de la Etiqueta del Correo electrónico */
                $username = User::findOne(['id' => Yii::$app->user->identity->id]);
                $depename = GdTrdDependencias::findOne(['idGdTrdDependencia' => $username->idGdTrdDependencia]);
                $emailData['numeroRadicado'] = $modelRadiRadicados['numeroRadiRadicado'];
                $emailData['fechaRadicado'] = date("Y-m-d H:i:s");
                $emailData['usuaRadicado'] = $username->userDetalles->nombreUserDetalles . ' ' . $username->userDetalles->apellidoUserDetalles;
                $emailData['depeRadicado'] = $depename->nombreGdTrdDependencia;
                $emailData['folioRadicado'] = $modelRadiRadicados['foliosRadiRadicado'];
                $emailData['descAnexos'] = count($attachments);
                $emailData['body'] = strip_tags($emailData['body'], '<br>');

                foreach ($attachmentss as $attachment) {
                    $supplier = ''; 
                    if(pathinfo($attachment['name'], PATHINFO_EXTENSION) == 'zip' || pathinfo($attachment['name'], PATHINFO_EXTENSION) == 'ZIP'){
                        $feModel = new FacturacionElectronica();
                        $supplier = $feModel->unzipDescAttachment($attachment);

                    }
                    //Si el archivo adjunto es una imagen del cuerpo del mensaje
                    if(!preg_match('/<img.*src="cid:('. $attachment['id'] . ')"/', $mailBody) && empty($supplier)){

                        $adjuntos[] = $attachment['name'];
                        $numeroRadiDocumento++;
                        $nombreRadiDocumento = $modelRadiRadicados['numeroRadiRadicado'];
                        $extensionArray = explode('.', $attachment['name']);
                        $extensionLength = count($extensionArray);
                        $extension = $extensionArray[$extensionLength - 1];

                        if(!str_contains($extension, '.')){
                            $extension = '.' . $extension;
                        }

                        $model = new RadiDocumentos;
                        $model->idRadiRadicado =  $modelRadiRadicados['idRadiRadicado'];
                            
                        // valida si el nombre de los adjuntos llegan con caracteres especiales para reemplazarlos con ningun campo
                        $nombreAdjunto = preg_replace('([^A-Za-z0-9 \._\-@])', '', $attachment['name']);

                        $model->numeroRadiDocumento = $numeroRadiDocumento;
                        $model->nombreRadiDocumento = $nombreAdjunto;
                        $model->rutaRadiDocumento = $pathFileRadiDocumento;
                        $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                        $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                        $model->extencionRadiDocumento = $extension;
                        $model->idGdTrdTipoDocumental = $modelRadiRadicados['idTrdTipoDocumental'];
                        $model->idUser = Yii::$app->user->id;
                        $model->descripcionRadiDocumento = $nombreAdjunto;
                        
                        if (isset($attachment['filePath']) && file_exists($attachment['filePath'])) {
                            $tamano = filesize($attachment['filePath']) / 1000;
                            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                        } else {
                            $model->tamanoRadiDocumento = number_format(0, 2, '.', '') . ' KB';
                        }

                        if (!$model->save()) {
                            return [
                                'message' => Yii::t('app', 'errorValidacion'),
                                //'error al guardar en base de datos',
                                'errors' => $model->getErrors(),
                                'status' => false
                            ];
                        }

                        $extension = str_replace('.', '', $extension);
                        $nomArchivo = $modelRadiRadicados['numeroRadiRadicado'] . "-" . $numeroRadiDocumento . '.' . $extension;

                        if (isset($attachment['filePath']) && file_exists($attachment['filePath'])) {
                            HelperBodega::saveFile($pathFileRadiDocumento, $nomArchivo, $attachment['filePath'], true);
                            unlink($attachment['filePath']);
                        } elseif (isset($attachment['_attachment'])) {
                            HelperBodega::saveContent($pathFileRadiDocumento, $nomArchivo, $attachment['_attachment']->getContent());
                        }

                        $status = true;

                        /** Guardar de nuevo para actualizar nombre */
                        $model->nombreRadiDocumento = $nomArchivo;
                        if (!$model->save()) {
                            return [
                                'message' => Yii::t('app', 'errorValidacion'),
                                //'error al guardar en base de datos',
                                'errors' => $model->getErrors(),
                                'status' => false
                            ];
                        }
                    } elseif(!empty($supplier)){
                        foreach ($supplier as $supp) {
                            $adjuntos[] = $supp['name'];
                            $numeroRadiDocumento++;
                            $nombreRadiDocumento = $modelRadiRadicados['numeroRadiRadicado'];
                            $extension = Self::getMimeTypes($supp->getMimeType());
                            if(empty($extension)){
                                $extension = $supp->getExtension();
                            }

                            $model = new RadiDocumentos;
                            $model->idRadiRadicado =  $modelRadiRadicados['idRadiRadicado'];
                            
                            // valida si el nombre de los adjuntos llegan con caracteres especiales para reemplazarlos con ningun campo
                            $nombreAdjunto = preg_replace('([^A-Za-z0-9 \._\-@])', '', $supp['name']);

                            $model->numeroRadiDocumento = $numeroRadiDocumento;
                            $model->nombreRadiDocumento =  $nombreAdjunto;
                            $model->rutaRadiDocumento = $pathFileRadiDocumento;
                            $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                            $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                            $model->extencionRadiDocumento = trim(end($extension));
                            $model->idGdTrdTipoDocumental = $modelRadiRadicados['idTrdTipoDocumental'];
                            $model->idUser = Yii::$app->user->id;
                            $model->descripcionRadiDocumento = $nombreAdjunto;
                        
                            $tamano = filesize($supp['file']) / 1000; 
                            $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

                            if(!$model->save()){
                                return [
                                    'message' => Yii::t('app', 'errorValidacion'), //'error al guardar en base de datos',
                                    'errors'   => $model->getErrors(),
                                    'status'  => false
                                ];
                            }

                            $nomArchivo = $modelRadiRadicados['numeroRadiRadicado'] . "-" . $numeroRadiDocumento . '.' . trim(end($extension));
                            HelperBodega::saveFile($pathFileRadiDocumento, $nomArchivo, $supp['file'], true);

                            // Eliminar de temp
                            unlink($supp['file']);

                            $status = true;

                            /** Guardar de nuevo para actualizar nombre */
                            $model->nombreRadiDocumento = $nomArchivo;
                            if(!$model->save()){
                                return [
                                    'message' => Yii::t('app', 'errorValidacion'), //'error al guardar en base de datos',
                                    'errors'   => $model->getErrors(),
                                    'status'  => false
                                ];
                            }
                        }
                    }
                }
                /** Fin Procesar archivos adjuntos del correo iterado */

                $filename = 'RadiMail' . $modelRadiRadicados['numeroRadiRadicado'];
                $descripcionRadiDocumento = 'Radicación email';
                if ($countCorreosProcesados > 1) {
                    $filename = $filename . '_' . $countCorreosProcesados;
                    $descripcionRadiDocumento = 'Radicación email ' . $countCorreosProcesados;
                }

                if ($mailObject->hasHTMLBody() || $mailObject->hasTextBody()) {
                    $pathHTML = $pathUploadFile;
                    $nombreHTML = $filename . '.html';

                    $rutaHTML = Yii::getAlias('@webroot') . "/tmp_mail/" . $nombreHTML;

                    if ($mailObject->hasHTMLBody()) {
                        file_put_contents($rutaHTML, $mailObject->getHTMLBody());
                    } else {
                        file_put_contents($rutaHTML, $mailObject->getTextBody());
                    }

                    if (!file_exists($rutaHTML)) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => ['error' => 'Error en la generacion del archivo html'],
                            'status' => false
                        ];
                    }

                    HelperBodega::saveFile($pathHTML, $nombreHTML, $rutaHTML, true);

                    $tamano = filesize($rutaHTML) / 1000;
                    unlink($rutaHTML);

                    // Guarda el HTML del correo
                    $model = new RadiDocumentos;
                    $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];

                    $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                    $model->nombreRadiDocumento = $nombreHTML;
                    $model->rutaRadiDocumento = $pathUploadFile;
                    $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                    $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                    $model->extencionRadiDocumento = 'html';
                    $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                    $model->idUser = Yii::$app->user->id;
                    $model->descripcionRadiDocumento = $descripcionRadiDocumento;

                    $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';

                    if (!$model->save()) {
                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $model->getErrors(),
                            'status' => false
                        ];
                    }
                }

                # Generar pdf de la radicacion externa
                $tempPath = Yii::getAlias('@webroot') . "/tmp";
                
                // Verificar que la carpeta exista y crearla en caso de que no exista
                if (!FileHelper::createDirectory($tempPath, 0775, true)) {
                    $transaction->rollBack();
                    $messageAlert .= Yii::$app->session->setFlash('error', 'El directorio no existe');
                    break;
                }
                
                # Gestion de Documentos de la solicitud PQRS
                $anio = date("Y");
                $pdfFiles = [];
                $pathUploadFile = Yii::getAlias('@webroot') . "/bodega/" . $anio . "/" . $codigoGdTrdDependencia;

                // Verificar que la carpeta exista y crearla en caso de que no exista
                if (!FileHelper::createDirectory($pathUploadFile, 0775, true)) {
                    $transaction->rollBack();
                    $messageAlert .= Yii::$app->session->setFlash('error', 'El directorio no existe');
                    break;
                }
                 
                $pdfFilename =  "$filename.docx";
                $tempFullPath = "$pathUploadFile/$pdfFilename";

                // Ruta de origen y destino
                $sourcePath = $fullPathPqrsTemplate; 
                $destinationPath = $tempFullPath; 

                // Verifica si el archivo existe antes de copiar
                if (file_exists($sourcePath)) {
                    copy($sourcePath, $destinationPath);
                } 
                
                $model = new RadiDocumentos;
                $model->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];
                
                $model->numeroRadiDocumento = ++$numeroRadiDocumento;
                $model->nombreRadiDocumento = $pdfFilename;
                // $model->nombreRadiDocumento = $modelRadiRadicados->numeroRadiRadicado . '-1.docx';
                $model->rutaRadiDocumento = $anio . "/" . $codigoGdTrdDependencia;

                $documentStatus = CgEstados::getCodigoEstado('statusDocumentoPrincipalPqrs', 'DocumentoPrincipalPqrs');
                if (!empty($documentStatus)){
                    $model->descripcionRadiDocumento = Yii::$app->params['statusDocumentoPrincipalPqrsNumber'][$documentStatus]; 
                    $model->estadoRadiDocumento = $documentStatus; 
                }else {
                    $model->estadoRadiDocumento = CgEstados::getCodigoEstado('statusTodoText', 'activo');
                }
 
                $model->creacionRadiDocumento = date("Y-m-d H:i:s");
                $model->extencionRadiDocumento = 'docx';
                $model->idGdTrdTipoDocumental = $modelRadiRadicados->idTrdTipoDocumental;
                $model->idUser = Yii::$app->user->id;
                $model->descripcionRadiDocumento = 'Anexo principal del documento';

                $model->tamanoRadiDocumento = number_format($tamano, 2, '.', '') . ' KB';
                if ($model->save()) {
                    // Se realiza combinacion inicial de correspondencia

                    $correspondenceMatch = TransaccionesController::correspondenceMatchAttachment($modelRadiRadicados, $model);
                    
                    /** Guardar registro de coreo procesado con id de radicado */
                    $radiCorreosRadicados = new RadiCorreosRadicados;
                    $radiCorreosRadicados->idRadiRadicado = $modelRadiRadicados['idRadiRadicado'];
                    $radiCorreosRadicados->bandeja = $mailBox;
                    $radiCorreosRadicados->idCorreo = $rowDataMail['id'];
                    $radiCorreosRadicados->email = $authUser['username'];
                    /** Fin Guardar registro de coreo procesado con id de radicado */

                    if (!$radiCorreosRadicados->save()) {

                        return [
                            'message' => Yii::t('app', 'errorValidacion'),
                            //'error al guardar en base de datos',
                            'errors' => $radiCorreosRadicados->getErrors(),
                            'status' => false
                        ];

                    }

                } else {
                    return [
                        'message' => Yii::t('app', 'errorValidacion'),
                        //'error al guardar en base de datos',
                        'errors' => $model->getErrors(),
                        'status' => false
                    ];
                }

            }
            /** Fin Procesar lista de correos recibidos */

            $infoMailProcess .= ', Identificador de correos procesados: (' . implode(', ', $idsCorreosProcesados) . ')';

            return [
                '$countCorreosProcesados' => $countCorreosProcesados,
                'infoMailProcess' => $infoMailProcess,
                // Información de correos procesados
                'message' => 'Ok',
                'errors' => [],
                'status' => true
            ];
        }
    }

    /**
     * Crea los responsables para un radicado.
     * @param mixed $modelRadicado modelo del radicado al cual se le crean los responsables
     * @param mixed $funcionarios lista de funcionarios seleccionados como responsables del radicado. Si el primer valor es "todos", se asignan todos los funcionarios de las dependencias seleccionadas.
     * @param mixed $dependencias lista de dependencias seleccionadas para asignar responsables. Solo se utiliza si el primer valor de $funcionarios es "todos".
     * @return array{errors: array, status: bool}
     */
    public static function createResponsables($modelRadicado, $funcionarios, $dependencias)
    {
        # se producede a asociar los usuarios seleccionados como responsables del radicado
        if ($funcionarios[0] == 'todos') {
            foreach ($dependencias as $depe) {

                $modeluser = User::find()->select(['user.idGdTrdDependencia', 'user.id'])->where(['user.idGdTrdDependencia' => $depe])->all();

                if (!empty($modeluser)) {
                    foreach ($modeluser as $users) {
                        $userresponsable = RadiResponsables::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado, 'idUsersRadiResponsables' => $users->id]);
                        if (empty($userresponsable)) {
                            $modelresponsabel = new RadiResponsables;
                            $modelresponsabel->idRadiRadicado = $modelRadicado->idRadiRadicado;
                            $modelresponsabel->idUsersRadiResponsables = $users->id;
                            $modelresponsabel->idDepeRadiResponsables = $users->idGdTrdDependencia;
                            if (!$modelresponsabel->save()) {
                                $errores[] = $modelresponsabel->getErrors();
                            }
                        }
                        /** Crear un nuevo acuse de recibo uno por cada usuario que deba ser notificado*/
                        $radiAcuseRecibo = new RadiAcuseRecibo();
                        $radiAcuseRecibo->idRadiRadicado = $modelRadicado->idRadiRadicado;
                        $radiAcuseRecibo->idUserEnvio = Yii::$app->user->identity->id;
                        $radiAcuseRecibo->fechaEnvioRadiAcuseRecibo = date('Y-m-d H:i:s');
                        $radiAcuseRecibo->idUserAbrio = $users->id;
                        $radiAcuseRecibo->save();
                    }
                } else {
                    $modelgroup = UserDetalles::find(); //buscar el grupo
                    $modelgroup = HelperQueryDb::getQuery('innerJoin', $modelgroup, 'cgTiposGruposUsuarios', ['userDetalles' => 'idUser', 'cgTiposGruposUsuarios' => 'idUser']);
                    $modelgroup = HelperQueryDb::getQuery('innerJoin', $modelgroup, 'cgGruposUsuarios', ['cgTiposGruposUsuarios' => 'idCgGrupoUsuarios', 'cgGruposUsuarios' => 'idCgGrupoUsuarios']);
                    $separar = explode("/", $depe);
                    $modelgroup = $modelgroup->where(['cgGruposUsuarios.idCgGrupoUsuarios' => (int) $separar[0]])->all();
                    foreach ($modelgroup as $mg) {
                        $userresponsable = RadiResponsables::findOne(['idRadiRadicado' => $modelRadicado->idRadiRadicado, 'idUsersRadiResponsables' => $mg->idUser]);
                        if (empty($userresponsable)) {
                            $userdepe = User::find()->where(['id' => $mg->idUser])->select('idGdTrdDependencia')->one();
                            $modelresponsabel = new RadiResponsables;
                            $modelresponsabel->idRadiRadicado = $modelRadicado->idRadiRadicado;
                            $modelresponsabel->idUsersRadiResponsables = $mg->idUser;
                            $modelresponsabel->idDepeRadiResponsables = $userdepe->idGdTrdDependencia;
                            if (!$modelresponsabel->save()) {
                                $errores[] = $modelresponsabel->getErrors();
                            }
                            /** Crear un nuevo acuse de recibo uno por cada usuario que deba ser notificado*/
                            $radiAcuseRecibo = new RadiAcuseRecibo();
                            $radiAcuseRecibo->idRadiRadicado = $modelRadicado->idRadiRadicado;
                            $radiAcuseRecibo->idUserEnvio = Yii::$app->user->identity->id;
                            $radiAcuseRecibo->fechaEnvioRadiAcuseRecibo = date('Y-m-d H:i:s');
                            $radiAcuseRecibo->idUserAbrio = $mg->idUser;
                            $radiAcuseRecibo->save();
                        }
                    }
                }
            }
        } else {

            foreach ($funcionarios as $users) {
                $modeluser = User::find()->where(['id' => $users])->select(['idGdTrdDependencia', 'id'])->one();
                $modelresponsabel = new RadiResponsables;
                $modelresponsabel->idRadiRadicado = $modelRadicado->idRadiRadicado;
                $modelresponsabel->idUsersRadiResponsables = $modeluser->id;
                $modelresponsabel->idDepeRadiResponsables = $modeluser->idGdTrdDependencia;
                if (!$modelresponsabel->save()) {
                    $errores[] = $modelresponsabel->getErrors();
                }
                /** Crear un nuevo acuse de recibo uno por cada usuario que deba ser notificado*/
                $radiAcuseRecibo = new RadiAcuseRecibo();
                $radiAcuseRecibo->idRadiRadicado = $modelRadicado->idRadiRadicado;
                $radiAcuseRecibo->idUserEnvio = Yii::$app->user->identity->id;
                $radiAcuseRecibo->fechaEnvioRadiAcuseRecibo = date('Y-m-d H:i:s');
                $radiAcuseRecibo->idUserAbrio = $modeluser->id;
                $radiAcuseRecibo->save();
            }
        }

        $sinResponsables = RadiResponsables::find()->where(['idRadiRadicado' => $modelRadicado->idRadiRadicado])->count() == 0;
        return [
            'status' => !$sinResponsables && empty($errores),
            'errors' => $errores ?? ['No han quedado asignados responsables al radicado.']
        ];
    }
}
