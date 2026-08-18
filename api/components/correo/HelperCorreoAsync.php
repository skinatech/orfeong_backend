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

use Yii;
use common\models\User;
use api\components\HelperEncrypt;

/**
 * Clase para envío de correos electrónicos de manera asincrónica.
 *
 * Con esta clase no se bloquea a la espera de completar el envío de correo electrónico.
 * Para envío de correos electrónicos esperando a que se complete el envío, utilice HelperCorreo.
 *
 * @see HelperCorreo
 */
class HelperCorreoAsync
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
    ) {
        $config = [
            "email" => $email,
            "headMailText" => $headMailText,
            "textBody" => $textBody,
            "bodyMail" => $bodyMail,
            "modelAttach" => $modelAttach,
            "link" => (is_null($link) || $link == '') ? Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['dashboard'] : $link,
            "subject" => $setSubject,
            "buttonLink" => Yii::t('app', $nameButtonLink),
            "params" => $params,
            "iconFileName" => $iconFileName,
            "buttonDisplay" => $buttonDisplay,
            "debugEmailActive" => Yii::$app->params['debugMailActive'],
            "debugEmail" => Yii::$app->params['debugEmail'],
            "textFooter" => Yii::t('app', 'mailTextFooter'),
            "senderName" => Yii::$app->name,
        ];

        Yii::$app->emailQueue->push(new CorreoJob($config));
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
    ) {
        self::sendEmailInternal1(
            $email,
            $headMailText,
            $textBody,
            $bodyMail,
            $modelAttach,
            $link,
            Yii::t('app', $setSubject),
            $nameButtonLink,
            $params,
            $iconFileName,
            $buttonDisplay
        );
    }

    /**
     * Renders the index view for the module
     * @return array
     * @param $method [String] [La función desde donde se llama para determinar si esta activo el envío de correos] (opcional)
     */
    public static function sendEmail($email, $headMailText, $textBody, $bodyMail, $modelAttach = [], $link = null, $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $params = null, $method = null)
    {
        if(HelperCorreo::verificaEnvioNotificacion($method)){
            self::sendEmailInternal($email, $headMailText, $textBody, $bodyMail, $modelAttach, $link, $setSubject, $nameButtonLink, $params, 'icon-person_mail.png');
        }
        return false;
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

        self::sendEmailInternal(
            $email,
            $headMailText,
            $textBody,
            'registroUsuario-html',
            null,
            Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['resetTokenPass'] . HelperEncrypt::encrypt($user->password_reset_token),
            'BienvenidoA',
            'buttonLinkEstablecer'
        );
    }

    public static function radicacion($email, $headMailText, $textBody, $bodyMail, $idRadiRadicado, $setSubject = 'rootedAllocation')
    {
        self::envioAdjuntos(
            $email,
            $headMailText,
            $textBody,
            $bodyMail,
            null,
            $idRadiRadicado,
            $setSubject
        );
    }

    public static function envioAdjuntos($email, $headMailText, $textBody, $bodyMail, $modelAttach, $idRadiRadicado = '', $setSubject = 'rootedAllocation', $nameButtonLink = 'buttonLinkRadicado', $buttonDisplay = true)
    {
        self::sendEmailInternal(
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
     * Envio de correo para diferentes radicaciones, con un asunto especifico
     * @param $email [string] [Correo al que se va a enviar]
     * @param $headMailText [String] [Encabezado del email]
     * @param $textBody [String] [Contenido del cuerpo del correo]
     * @param $bodyMail [Estructura de html del email]
     * @param $idRadiRadicado [int] [id del radicado en base 64]
     * @param $subject [String] [Texto del asunto del correo]
     * @param $radicadoUnico [String] [determina si hay un unico radicado]
     **/
    public static function differentFilings($email, $headMailText, $textBody, $bodyMail, $idRadiRadicado, $subject, $radicadoUnico = false)
    {
        if ($radicadoUnico) {
            $dataBase64Params = str_replace(array('/', '+'), array('_', '-'), base64_encode($idRadiRadicado));
            $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $dataBase64Params;
        } else {
            $link = Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['indexRadicado'];
        }

        self::sendEmailInternal1($email, $headMailText, $textBody, $bodyMail, null, $link, $subject);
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
     *
     **/
    public static function addFile($email, $headMailText, $textBody, $bodyMail, $modelAttach, $setSubject, $buttonDisplay = true, $params = null)
    {
        if ($modelAttach != null) {
            $modelAttach = [$modelAttach];
        }
        self::sendEmailInternal(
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

    /**
     * Funcion para envío de correo cuando se ha cargado un documento al radicado, esta notificación se envia
     * al usuario responsable del radicado
     */
    public static function cargaAnexo($email, $headMailText, $textBody, $idRadiRadicado)
    {
        $user = User::findOne(['email' => $email]);

        if (!$user) {
            return [
                'status' => false,
                'response' => 'No existe El usuario'
            ];
        }

        self::sendEmailInternal(
            $email,
            $headMailText,
            $textBody,
            'radicacion-html',
            null,
            Yii::$app->params['ipServer'] . Yii::$app->params['routesFront']['viewRadicado'] . $idRadiRadicado,
            'headMailTextCargueAnexos',
            'buttonLinkCron'
        );
    }
}
