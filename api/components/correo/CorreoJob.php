<?php

namespace api\components\correo;
use api\models\ngConfigs;
use api\models\Clientes;
use Yii;
use yii\base\BaseObject;
use yii\queue\JobInterface;

class CorreoJob extends BaseObject implements JobInterface
{
    public $email;
    public $headMailText;
    public $textBody;
    public $bodyMail;
    public $modelAttach;
    public $link;
    public $subject;
    public $buttonLink;
    public $params;
    public $iconFileName;
    public $buttonDisplay;
    public $debugEmailActive;
    public $debugEmail;
    public $emailFrom = null;
    public $textFooter;
    public $senderName = null;

    public function execute($queue)
    {
        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas
        if ($this->debugEmailActive) {
            $this->email = $this->debugEmail;
        }

        // validacion de que los campos existan en la tabla
        $total = ngConfigs::find()->where(['module' => 'notificacion'])->count();
        $totalInfo = ngConfigs::find()->where(['module' => 'notificacionInfo'])->count();
        $esCliente = Clientes::find()->where(['correoElectronicoCliente' => $this->email])->exists();
        if ($total != 7 || ($esCliente && $totalInfo != 7)) {
            return [
                'status' => false,
                'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
            ];
        }
        if($esCliente){
            $smtpNotificationLoginConfig = ngConfigs::findOne(['name' => 'SmtpInfoLogin']);
        }else{

            $smtpNotificationLoginConfig = ngConfigs::findOne(['name' => 'SmtpNotificationLogin']);
        }
        $mailer = $esCliente ? HelperCorreo::mailerInfo() : HelperCorreo::mailer();


        $mensaje = $mailer->compose(
            ['html' => 'email_html'],
            [
                'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                'headMailText' => $this->headMailText,
                'textBody' => $this->textBody,
                'bodyMail' => $this->bodyMail,
                'buttonDisplay' => $this->buttonDisplay,
                'nameButtonLink' => $this->buttonLink,
                'iconButtonLink' => Yii::getAlias('@api/web/img/' . $this->iconFileName),
                'link' => $this->link,
                'textFooter' => $this->textFooter,
                'params' => $this->params,
            ]
        )
            ->setTo($this->email)
            ->setFrom($this->emailFrom ?? [$smtpNotificationLoginConfig->value => $this->senderName])
            ->setSubject($this->subject);

        if (is_array($this->modelAttach)) {
            foreach ($this->modelAttach as $file) {
                if (is_string($file)) {
                    $mensaje->attach($file);
                } elseif (isset($file['fullpath'])) {
                    $mensaje->attach($file['fullpath'], ['fileName' => $file['fileName'] ?? $file['filename'] ?? null]);
                } else {
                    $file['fullpath'] = $file['rutaRadiDocumento'] . '/' . $file['nombreRadiDocumento'];
                    $mensaje->attach($file['fullpath'], ['fileName' => $file['fileName'] ?? $file['filename'] ?? null]);
                }
            }
        }

        $envioCorreo = $mensaje->send();

        if (!$envioCorreo) {
            throw new \RuntimeException("No se pudo enviar el correo");
        }

        $this->deleteFiles(); // Se borran archivos temporales
    }

    private function deleteFiles(){
        try {
            if (is_array($this->modelAttach)) {
                foreach ($this->modelAttach as $file) {
                    if (!empty($file['deleteFile'])) {
                        @unlink($file['fullpath']);
                    }
                }
            }
        } catch (Throwable) {
            // Se captura para que no reintente enviar el correo
        }
    }
}
