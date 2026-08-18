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

namespace api\components\correo;

use yii\swiftmailer\Mailer;
use Yii;
use api\models\ngConfigs;
use api\models\Clientes;
use common\models\User;
use api\components\HelperEncrypt;

/**
 * Clase para envío de correos electrónicos de manera sincrónica.
 *
 * Las respuestas emitidas por las funciones de esta clase solo son para debug de la aplicación
 * Para envío de correos electrónicos sin esperar a que se complete el envío, utilice HelperCorreoAsync.
 *
 * @see HelperCorreoAsync
 */
class HelperCorreo
{

    private static function sendEmailInternal1(
        $email,
        $headMailText,
        $textBody,
        $bodyMail,
        $modelAttach = [],
        $link = null,
        $setSubject = 'rootedAllocation',
        $nameButtonLink = 'buttonLinkRadicado',
        $params = null,
        $iconFileName = 'icon-person.png',
        $buttonDisplay = true
    ): array {
        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas
        if (Yii::$app->params['debugMailActive']) {
            $email = Yii::$app->params['debugEmail'];
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' => 'notificacion'])->count();
            $total2 = ngConfigs::find()->where(['module' => 'notificacionInfo'])->count();
            $esCliente = Clientes::find()->where(['correoElectronicoCliente' => $email])->exists();

            if ($total != 7 || ($esCliente && $total2 != 7)) {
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
            $mailer = $esCliente ? self::mailerInfo() : self::mailer();

            $mensaje = $mailer->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => $bodyMail,
                    'buttonDisplay' => $buttonDisplay,
                    'nameButtonLink' => Yii::t('app', $nameButtonLink),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/' . $iconFileName),
                    'link' => (is_null($link) || $link == '') ? Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['dashboard'] : $link,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                    'params' => $params,
                ]
            )
                ->setTo($email)
                ->setFrom([$smtpNotificationLoginConfig->value => Yii::$app->name])
                ->setSubject($setSubject);

            // No usar setHeader/addTextHeader en yii\swiftmailer\Message (no existen o delegan mal).
            try {
                $swift = $mensaje->getSwiftMessage();
                if ($swift !== null && method_exists($swift, 'getHeaders')) {
                    $swift->getHeaders()->addTextHeader('Disposition-Notification-To', $smtpNotificationLoginConfig->value);
                }
            } catch (\Throwable $e) {
                // Header opcional (notificación de lectura); el envío continúa sin él
            }

            if (is_array($modelAttach)) {
                foreach ($modelAttach as $file) {
                    if (is_string($file)) {
                        $mensaje->attach($file);
                    } elseif (isset($file['fullpath'])) {
                        $mensaje->attach($file['fullpath'], ['fileName' => $file['fileName'] ?? $file['filename'] ?? null]);
                    } else {
                        $mensaje->attach($file['rutaRadiDocumento'] . '/' . $file['nombreRadiDocumento'], ['fileName' => $file['fileName'] ?? $file['filename'] ?? null]);
                    }
                }
            }

            $envioCorreo = $mensaje->send();

            if ($envioCorreo) {
                return [
                    'status' => true
                ];
            } else {
                return [
                    'status' => false,
                    'response' => "No se pudo enviar el correo", // Utilizado solo para debug, no para dar respuesta al usuario
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(), // Utilizado solo para debug, no para dar respuesta al usuario
            ];
        }
    }

    private static function sendEmailInternal(
        $email,
        $headMailText,
        $textBody,
        $bodyMail,
        $modelAttach = [],
        $link = null,
        $setSubject = 'rootedAllocation',
        $nameButtonLink = 'buttonLinkRadicado',
        $params = null,
        $iconFileName = 'icon-person.png',
        $buttonDisplay = true
    ): array {
        // Intentar traducir el asunto
        try {
            $translatedSubject = Yii::t('app', $setSubject);
        } catch (\yii\base\InvalidArgumentException $e) {
            // Si hay un error de traducción, mantener el valor original ya que se le esta pasando un texto plano 
            $translatedSubject = $setSubject;
        }

        return self::sendEmailInternal1(
            $email,
            $headMailText,
            $textBody,
            $bodyMail,
            $modelAttach,
            $link,
            $translatedSubject,
            $nameButtonLink,
            $params,
            $iconFileName,
            $buttonDisplay
        );
    }

    /**
     * Renders the index view for the module
     * @return array
     */
    public static function sendEmail($email, $headMailText, $textBody, $bodyMail, $modelAttach = [], $link = null, $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $params = null, $method = null)
    {
        if(self::verificaEnvioNotificacion($method)){
            return self::sendEmailInternal($email, $headMailText, $textBody, $bodyMail, $modelAttach, $link, $setSubject, $nameButtonLink, $params, 'icon-person_mail.png');
        }
        return false;
    }

    /**
     * Funcion para envío de correo de recuperación o reestablecimiento de contraseña
     */
    public static function resetPassword($email, $username, $userPqrs = false)
    {
        $user = User::findOne([
            'email' => $email,
            'username' => $username,
        ]);

        if ($user == null) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        if (!User::isPasswordResetTokenValid($user->password_reset_token)) {
            $user->generatePasswordResetToken();
            if (!$user->save()) {
                return [
                    'errors' => $user->getErrors(),
                    'status' => false,
                    'response' => 'No se pudo generar token para recuperar password'
                ];
            }
        }

        if ($userPqrs) {
            $resetLink = Yii::$app->urlManager->createAbsoluteUrl(['site/reset-password', 'token' => $user->password_reset_token]);
        } else {
            $resetLink = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['resetTokenPass'] . HelperEncrypt::encrypt($user->password_reset_token);
        }

        return self::sendEmailInternal(
            $email,
            Yii::t('app', 'headMailTextResetPassword'),
            Yii::t('app', 'textBodyResetPassword'),
            'passwordResetToken-html',
            null,
            $resetLink,
            'subjectResetPassword',
            'buttonLinkRestablecer'
        );
    }

    /**
     * Funcion para envío de correo de mfa
     */
    public static function mfa($email, $code)
    {
        return self::sendEmail(
            $email,
            $code,
            Yii::t('app', 'textMfaCode'),
            'mfaCode-html',
            setSubject: 'subjectMfaCode',
        );
    }

    public static function envioAdjuntos($email, $headMailText, $textBody, $bodyMail, $modelAttach, $idRadiRadicado = '', $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $buttonDisplay = true)
    {
        return self::sendEmailInternal(
            $email,
            $headMailText,
            $textBody,
            $bodyMail,
            $modelAttach,
            Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $idRadiRadicado,
            $setSubject,
            $nameButtonLink,
            buttonDisplay: $buttonDisplay
        );
    }

    /**
     * Envia correo con archivo adjunto si se requiere o con una tabla en el cuerpo del correo,
     * además se tiene la opción de que no haya un botón de redirección.
     * @param $email [string] [Correo al que se va a enviar]
     * @param $headMailText [String] [Encabezado del email]
     * @param $textBody [String] [Contenido del cuerpo del correo]
     * @param $bodyMail [Estructura de html del email]
     * @param $modelAttach [string] [ruta y nombre del archivo adjunto]
     * @param $setSubject [String] [Texto del asunto del correo]
     * @param $buttonDisplay [boleano] [Si es true aparece el boton] (opcional)
     * @param $params [array] [Array donde contiene la construccion de una tabla] (opcional)
     **/
    public static function addFile($email, $headMailText, $textBody, $bodyMail, $modelAttach, $setSubject, $buttonDisplay = true, $params = null)
    {
        if ($modelAttach != null) {
            $modelAttach = [$modelAttach];
        }
        return self::sendEmailInternal(
            $email,
            $headMailText,
            $textBody,
            $bodyMail,
            $modelAttach,
            null,
            $setSubject,
            'buttonLinkCron',
            $params,
            buttonDisplay: $buttonDisplay
        );
    }

    public static function mailer(): Mailer
    {
        return Yii::createObject([
            'class' => 'yii\swiftmailer\Mailer',
            'useFileTransport' => false,
            'transport' => [
                'class' => 'Swift_SmtpTransport',
                'host' => ngConfigs::findOne(['name' => 'SmtpNotificationServer'])->value,
                'username' => ngConfigs::findOne(['name' => 'SmtpNotificationLogin'])->value,
                'password' => ngConfigs::findOne(['name' => 'SmtpNotificationPass'])->value,
                'port' => ngConfigs::findOne(['name' => 'SmtpNotificationPort'])->value,
                'encryption' => ngConfigs::findOne(['name' => 'SmtpNotificationTls'])->value,
                'streamOptions' => [
                    'ssl' => [
                        'allow_self_signed' => true,
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                    ],
                ]
            ],
            'viewPath' => '@common/mail',
            // send all mails to a file by default. You have to set
            // 'useFileTransport' to false and configure transport
            // for the mailer to send real emails
        ]);
    }

    /***
     * @param $transaccion
     * @return bool
     * Verifica si esta activa el envio de notificacion
     * true si la transaccion es vacia o si la transaccion está activa en la configuracion
     * false si está desactivada en la transacción
     */
    public static function verificaEnvioNotificacion($transaccion): bool
    {
        if(!empty($transaccion)){
            $notificarCorreo = ngConfigs::findOne(['module' => 'envioNotificaciones', 'name' => $transaccion]);
            if((int) $notificarCorreo->value === 10){
                return true;
            }
            return false;
        }

        return true;
    }

    /***
     * Crea y retorna una instancia de Mailer configurada con los parámetros SMTP Info.
     *
     * @return Mailer instancia de yii\swiftmailer\Mailer lista para enviar correos
    */
    public static function mailerInfo(): Mailer
    {
        return Yii::createObject([
            'class' => 'yii\swiftmailer\Mailer',
            'useFileTransport' => false,
            'transport' => [
                'class' => 'Swift_SmtpTransport',
                'host' => ngConfigs::findOne(['name' => 'SmtpInfoServer'])->value,
                'username' => ngConfigs::findOne(['name' => 'SmtpInfoLogin'])->value,
                'password' => ngConfigs::findOne(['name' => 'SmtpInfoPass'])->value,
                'port' => ngConfigs::findOne(['name' => 'SmtpInfoPort'])->value,
                'encryption' => ngConfigs::findOne(['name' => 'SmtpInfoTls'])->value,
                'streamOptions' => [
                    'ssl' => [
                        'allow_self_signed' => true,
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                    ],
                ]
            ],
            'viewPath' => '@common/mail',
            // send all mails to a file by default. You have to set
            // 'useFileTransport' to false and configure transport
            // for the mailer to send real emails
        ]);
    }
}
