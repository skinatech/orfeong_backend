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

namespace api\modules\version1\controllers\correo;

use yii\web\Controller;
use Yii;
use api\models\ngConfigs;
use common\models\User;
use api\components\HelperEncrypt;
use \yii\base\ErrorException;
 
/**
 * Clase única para envío de correos electrónicos por medio de la aplicación
 * Las respuestas emitidas por las funciones de esta clase solo son para debug de la aplicación
 */
class CorreoController extends Controller
{   
    /**
     * Renders the index view for the module
     * @return string
     */
    public static function sendEmail($email, $headMailText, $textBody, $bodyMail, $modelAttach = [], $link = null, $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $params = null)
    {

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => $bodyMail,
                    'buttonDisplay' => !is_null($nameButtonLink),
                    'nameButtonLink' => is_null($nameButtonLink) ? null : Yii::t('app', $nameButtonLink),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person_mail.png'),
                    'link' => (is_null($link) || $link == '') ? Yii::$app->params['ipServer'] . 'dashboard' : $link,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                    'params' => $params,
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', $setSubject));
            
            if(is_array($modelAttach)){

                foreach ($modelAttach as $file) {
                    $envioCorreo->attach($file['rutaRadiDocumento'] .$file['nombreRadiDocumento']);                    
                }

            }

            $statusEnvio = $envioCorreo->send();

            if ($statusEnvio == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'motivo' => "No se pudo enviar el correo", // Utilizado solo para debug, no para dar respuesta al usuario
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(), // Utilizado solo para debug, no para dar respuesta al usuario
            ];
        }
    }

    /**
     * Funcion para envío de correo de registro en el sistema 
     */
    public static function registro($email, $headMailText, $textBody)
    {
        $user = User::findOne(['email' => $email]);

        if (!$user) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        if (!User::isPasswordResetTokenValid($user->password_reset_token)) {
            $user->generatePasswordResetToken();
            if (!$user->save()) {
                return [
                    'status' => false,
                    'response' => 'No se pudo generar token para recuperar password'
                ];
            }
        }

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => 'registroUsuario-html',
                    'nameButtonLink' => Yii::t('app', 'buttonLinkEstablecer'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => Yii::$app->params['ipServer'].'resettokenpass/'.HelperEncrypt::encrypt($user->password_reset_token),
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', 'BienvenidoA'))
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

     /**
     * Funcion para envío de correo de registro en el sistema 
     */
    public function registroPqrs($email, $headMailText, $textBody)
    {
        $user = User::findOne(['email' => $email]);

        if (!$user) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        $login = Yii::$app->urlManager->createAbsoluteUrl(['site/login']);

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => 'registroUsuario-html',
                    'nameButtonLink' => Yii::t('app', 'buttonLinkCron'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => $login,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', 'BienvenidoA'))
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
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

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        if($userPqrs){
            $resetLink = Yii::$app->urlManager->createAbsoluteUrl(['site/reset-password', 'token' => $user->password_reset_token]);
        }else{
            $resetLink = Yii::$app->params['ipServer'].'resettokenpass/'.HelperEncrypt::encrypt($user->password_reset_token);
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => Yii::t('app','headMailTextResetPassword'),
                    'textBody' => Yii::t('app','textBodyResetPassword'),
                    'bodyMail' => 'passwordResetToken-html',
                    'nameButtonLink' => Yii::t('app', 'buttonLinkRestablecer'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => $resetLink,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', 'subjectResetPassword'))
            ->send();
    
            // echo '<pre>';
            // print_r($resetLink);
            // echo '</pre>';
            // die();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

     /**
     * Funcion para envío de correo de establecer  contraseña para usuarios creados en gestion de terceros 
     */
    public static function personalizePassword($email, $headMailText, $textBody, $bodyMail, $subjectMail, $link = false)
    {
        $user = User::findOne([ 'email' => $email,]);

        if (!$user) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        if (!User::isPasswordResetTokenValid($user->password_reset_token)) {
            $user->generatePasswordResetToken();
            if (!$user->save()) {
                return [
                    'status' => false,
                    'response' => 'No se pudo generar token para recuperar password'
                ];
            }
        }

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => 'registroUsuario-html',
                    'nameButtonLink' => Yii::t('app', 'buttonLinkEstablecer'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => Yii::$app->params['ipServer'].'resettokenpass/'.HelperEncrypt::encrypt($user->password_reset_token),
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', 'BienvenidoA'))
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

    public static function radicacion($email, $headMailText, $textBody, $bodyMail, $idRadiRadicado, $setSubject = 'rootedAllocation')
    {

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => $bodyMail,
                    'nameButtonLink' => Yii::t('app', 'buttonLinkRadicado'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => Yii::$app->params['ipServer'].'filing/filing-view/'.$idRadiRadicado,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', $setSubject))
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

    /**
     * Envía el correo y captura en tiempo real las respuestas del servidor SMTP
     * usando Swift_Plugins_LoggerPlugin para detectar rechazos definitivos
     * de buzón (códigos 5xx en RCPT TO) que no son visibles de otra forma.
     *
     * Retorna:
     *   status           => bool   true si al menos un destinatario fue aceptado
     *   failedRecipients => array  correos rechazados definitivamente (5xx)
     *   smtpLog          => string conversación SMTP completa (para auditía/debug)
     */
    public static function envioAdjuntos($email, $headMailText, $textBody, $bodyMail, $modelAttach, $link = '', $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $buttonDisplay = true, $emailsCc = [], $emailsBcc = [])
    {
        $toRecipients  = is_array($email) ? array_values(array_filter($email)) : [$email];
        $ccRecipients  = is_array($emailsCc) ? array_values(array_filter($emailsCc)) : [];
        $bccRecipients = is_array($emailsBcc) ? array_values(array_filter($emailsBcc)) : [];

        $allRecipients = array_values(array_unique(array_merge(
            $toRecipients,
            $ccRecipients,
            $bccRecipients
        )));

        // Debug: solo cambia el envío real, no la clasificación lógica original
        $sendTo  = $toRecipients;
        $sendCc  = $ccRecipients;
        $sendBcc = $bccRecipients;

        $dnsFailed = [];
        $validRecipients = [];

        if (Yii::$app->params['debugMailActive'] != true) {
            foreach ($allRecipients as $addr) {
                $addr = strtolower(trim((string)$addr));

                if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    $dnsFailed[] = $addr;
                    continue;
                }

                $parts = explode('@', $addr);
                if (count($parts) !== 2) {
                    $dnsFailed[] = $addr;
                    continue;
                }

                $domain = trim($parts[1]);
                $hasMx  = !empty(@dns_get_record($domain, DNS_MX));
                $hasA   = !empty(@dns_get_record($domain, DNS_A));

                if (!$hasMx && !$hasA) {
                    $dnsFailed[] = $addr;
                    Yii::warning('[envioAdjuntos][mx_validation] Dominio ' . $domain . ' sin registros MX ni A — destinatario rechazado: ' . $addr, __METHOD__);
                } else {
                    $validRecipients[] = $addr;
                }
            }

            $validTo  = array_values(array_intersect($toRecipients, $validRecipients));
            $validCc  = array_values(array_intersect($ccRecipients, $validRecipients));
            $validBcc = array_values(array_intersect($bccRecipients, $validRecipients));

            $sendTo  = $validTo;
            $sendCc  = $validCc;
            $sendBcc = $validBcc;

        } else {
            $debugEmail = Yii::$app->params['debugEmail'];
            $sendTo  = [$debugEmail];
            $sendCc  = [];
            $sendBcc = [];
            $validRecipients = $allRecipients;
        }

        if (empty($sendTo) && empty($sendCc) && empty($sendBcc)) {
            return [
                'status'            => false,
                'motivo'            => Yii::t('app', 'emailDominioNoExiste') . ': ' . implode(', ', $dnsFailed),
                'failedRecipients'  => array_values(array_unique($dnsFailed)),
                'successRecipients' => [],
                'smtpLog'           => '',
            ];
        }

        try {
            $total = ngConfigs::find()->where(['module' => 'notificacion'])->count();
            if ($total != 7) {
                return [
                    'status'            => false,
                    'response'          => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general',
                    'failedRecipients'  => $allRecipients,
                    'successRecipients' => [],
                    'smtpLog'           => '',
                ];
            }

            $mailerObj   = self::Mailer();
            $swiftMailer = $mailerObj->getSwiftMailer();

            $smtpLogger = new \Swift_Plugins_Loggers_ArrayLogger();
            $swiftMailer->registerPlugin(new \Swift_Plugins_LoggerPlugin($smtpLogger));

            $envioCorreo = $mailerObj->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado'    => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo'        => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText'   => $headMailText,
                    'textBody'       => $textBody,
                    'bodyMail'       => $bodyMail,
                    'buttonDisplay'  => $buttonDisplay,
                    'nameButtonLink' => Yii::t('app', $nameButtonLink),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link'           => Yii::$app->params['ipServer'] . 'filing/filing-view/' . $link,
                    'textFooter'     => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($sendTo)
            ->setCc($sendCc)
            ->setBcc($sendBcc)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', $setSubject));

            if (is_array($modelAttach)) {
                foreach ($modelAttach as $file) {
                    $envioCorreo->attach($file);
                }
            }

            $failedRecipients = [];
            $swiftMessage = $envioCorreo->getSwiftMessage();
            $countSent = $swiftMailer->send($swiftMessage, $failedRecipients);

            $smtpLog = $smtpLogger->dump();
            Yii::info('[envioAdjuntos] SMTP log: ' . $smtpLog, __METHOD__);

            $logFailedRecipients = self::parseSmtpLogFailedRecipients($smtpLog, $validRecipients);

            $allFailed = array_values(array_unique(array_merge(
                array_map('strtolower', $dnsFailed),
                array_map('strtolower', $failedRecipients),
                array_map('strtolower', $logFailedRecipients)
            )));

            $successRecipients = array_values(array_diff(
                array_map('strtolower', $allRecipients),
                $allFailed
            ));

            Yii::info('[envioAdjuntos] countSent=' . $countSent
                . ' failedRecipients=' . json_encode($failedRecipients)
                . ' logFailed=' . json_encode($logFailedRecipients)
                . ' dnsFailed=' . json_encode($dnsFailed), __METHOD__);

            if (!empty($successRecipients)) {
                return [
                    'status'            => empty($allFailed),
                    'response'          => $envioCorreo,
                    'failedRecipients'  => $allFailed,
                    'successRecipients' => $successRecipients,
                    'smtpLog'           => $smtpLog,
                    'motivo'            => !empty($allFailed)
                        ? 'Envío parcial. Algunos destinatarios fueron rechazados: ' . implode(', ', $allFailed)
                        : null,
                ];
            }

            return [
                'status'            => false,
                'motivo'            => !empty($allFailed)
                    ? 'El servidor SMTP rechazó los siguientes destinatarios: ' . implode(', ', $allFailed)
                    : 'No se pudo enviar el correo (countSent=0)',
                'failedRecipients'  => $allFailed,
                'successRecipients' => [],
                'smtpLog'           => $smtpLog,
            ];

        } catch (\Exception $e) {
            Yii::error('[envioAdjuntos] Excepción: ' . $e->getMessage(), __METHOD__);
            return [
                'status'            => false,
                'response'          => $e->getMessage(),
                'failedRecipients'  => $allRecipients,
                'successRecipients' => [],
                'smtpLog'           => '',
            ];
        }
    }

    /**
     * Parsea el log de la conversación SMTP buscando respuestas 5xx a comandos
     * RCPT TO. Detecta rechazos de buzón que SwiftMailer no incluye en
     * $failedRecipients cuando el relay devuelve el código en mitad de la sesión.
     *
     * Formato esperado en el log:
     *   >> RCPT TO:<usuario@dominio.com>
     *   << 550 5.1.1 The email account that you tried to reach does not exist
     *
     * @param string $smtpLog         Log completo capturado por ArrayLogger
     * @param array  $sentRecipients  Destinatarios que se intentó enviar
     * @return array Correos rechazados encontrados en el log
     */
    public static function parseSmtpLogFailedRecipients(string $smtpLog, array $sentRecipients): array
    {
        $failed = [];

        if (empty($smtpLog)) {
            return $failed;
        }

        $lines = explode("\n", $smtpLog);
        $lastRcptEmail = null;

        foreach ($lines as $line) {
            $line = trim($line);

            // Detectar línea de comando enviado: >> RCPT TO:<correo>
            if (preg_match('/^>>\s*RCPT TO:\s*<([^>]+)>/i', $line, $matches)) {
                $lastRcptEmail = strtolower(trim($matches[1]));
                continue;
            }

            // Detectar respuesta del servidor: << 5xx ...
            if ($lastRcptEmail !== null && preg_match('/^<<\s*(5\d{2})\s+/i', $line, $matches)) {
                $code = (int) $matches[1];
                // Códigos definitivos de rechazo de buzón
                if ($code >= 500 && $code <= 599) {
                    $failed[] = $lastRcptEmail;
                    Yii::warning('[parseSmtpLogFailedRecipients] Rechazado código ' . $code . ': ' . $lastRcptEmail . ' — ' . $line, __METHOD__);
                }
                $lastRcptEmail = null;
                continue;
            }

            // Si hay otra línea de respuesta (2xx/3xx/4xx) tras el RCPT, resetear
            if ($lastRcptEmail !== null && preg_match('/^<<\s*\d{3}/i', $line)) {
                $lastRcptEmail = null;
            }
        }

        return $failed;
    }

    /** 
     * Envio de correo para diferentes radicaciones, con un asunto especifico
     * @param $email [string] [Correo al que se va a enviar]
     * @param $headMailText [String] [Encabezado del email]
     * @param $textBody [String] [Contenido del cuerpo del correo]
     * @param $bodyMail [Estructura de html del email]
     * @param $idRadiRadicado [int] [id del radicado en base 64]
     * @param $subject [String] [Texto del asunto del correo]
     * @param $radicadoUnico [String] [determina si hay un unico radicado]
     **/
    public static function differentFilings($email, $headMailText, $textBody, $bodyMail, $idRadiRadicado, $subject, $radicadoUnico=false)
    {

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        if($radicadoUnico){
            $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($idRadiRadicado));
            $link = Yii::$app->params['ipServer'].'filing/filing-view/'.$dataBase64Params;
        }else{
            $link=  Yii::$app->params['ipServer'].'filing/filing-index/false';
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => $bodyMail,
                    'nameButtonLink' => Yii::t('app', 'buttonLinkRadicado'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => $link,                    
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject($subject)
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {            
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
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
     * @param $link [string] [Ruta de redireccionamiento] (opcional) 
     * @param $nameButtonLink [string] [Nombre del botón]  (opcional) 
     **/
    public static function addFile($email, $headMailText, $textBody, $bodyMail, $modelAttach, $setSubject, $buttonDisplay = true, $params = null, $link = false, $nameButtonLink = false)
    {
        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        if($link){
            $link=  Yii::$app->params['ipServer'].'dashboard/';
        } 

        if($nameButtonLink){
            $nameButtonLink = Yii::t('app', 'buttonLinkCron');
        }

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => $bodyMail,
                    'buttonDisplay' => $buttonDisplay,
                    'nameButtonLink' => $nameButtonLink,
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => $link,
                    'params' => $params,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', $setSubject));

            # Se adjunta archivo al correo
            if(!is_null($modelAttach)){
                $envioCorreo->attach($modelAttach); 
            }            

            $statusCorreo = $envioCorreo->send();

            if ($statusCorreo == true){
                return [
                    'status' => true,
                    'response' => $statusCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    //'response' => $e->getMessage(),
                    'motivo' => "No se pudo enviar el correo", // Utilizado solo para debug, no para dar respuesta al usuario
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

     /**
     * Funcion para envío de correo cuando se ha cargado un documento al radicado, esta notificación se envia
     * al usuario responsable del radicado
     */
    public static function cargaAnexo($email, $headMailText, $textBody, $idRadiRadicado,)
    {
        $user = User::findOne(['email' => $email]);

        if (!$user) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        //Verificar variable de debug de correo para saber si se puede enviar el correo al destinatario o al correo de pruebas 
        if (Yii::$app->params['debugMailActive'] == true) {
            $email = Yii::$app->params['debugEmail'];
        }

        $login = Yii::$app->urlManager->createAbsoluteUrl(['site/login']);

        try {
            // validacion de que los campos existan en la tabla
            $total = ngConfigs::find()->where(['module' =>  'notificacion'])->count();
            if ($total != 7){
                return [
                    'status' => false,
                    'response' => 'Se necesita suministrar los datos para notificaciones de correo en la seccion Configuracion general'
                ];
            }
            $envioCorreo = SELF::Mailer()->compose(
                ['html' => 'email_html'],
                [
                    'imgCabezado' => Yii::getAlias('@api/web/img/logo_header_correo.jpg'),
                    'imgLogo' => Yii::getAlias('@api/web/img/logo_correo.png'),
                    'imgLogoCliente' => Yii::getAlias('@api/web/img/logoEntidad.png'),
                    'headMailText' => $headMailText,
                    'textBody' => $textBody,
                    'bodyMail' => 'radicacion-html',
                    'nameButtonLink' => Yii::t('app', 'buttonLinkCron'),
                    'iconButtonLink' => Yii::getAlias('@api/web/img/icon-person.png'),
                    'link' => Yii::$app->params['ipServer'].'filing/filing-view/'.$idRadiRadicado,
                    'textFooter' => Yii::t('app', 'mailTextFooter'),
                ]
            )
            ->setTo($email)
            ->setFrom([Yii::$app->params['supportEmail'] => Yii::$app->name])
            ->setSubject(Yii::t('app', 'BienvenidoA'))
            ->send();

            if ($envioCorreo == true){
                return [
                    'status' => true,
                    'response' => $envioCorreo,
                ];
            } else {
                return [
                    'status' => false,
                    'response' => $envioCorreo,
                ];
            }
        } catch (\Exception $e) {
            return [
                'status' => false,
                'response' => $e->getMessage(),
            ];
        }
    }

    public static function Mailer() {
        $mail = Yii::createObject([
            'class' => 'yii\swiftmailer\Mailer',
            'useFileTransport' => false,
            'transport' => [
                'class' => 'Swift_SmtpTransport',
                'host' => ngConfigs::findOne(['name' =>  'SmtpNotificationServer'])->value,
                'username' => ngConfigs::findOne(['name' =>  'SmtpNotificationLogin'])->value,
                'password' => ngConfigs::findOne(['name' =>  'SmtpNotificationPass'])->value,
                'port' => ngConfigs::findOne(['name' =>  'SmtpNotificationPort'])->value,
                'encryption' => ngConfigs::findOne(['name' =>  'SmtpNotificationTls'])->value,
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
        return $mail;
    }
}
