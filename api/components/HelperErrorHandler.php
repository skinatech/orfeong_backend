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

use Yii;
use yii\base\ErrorHandler;
use yii\web\Response;

class HelperErrorHandler extends ErrorHandler
{
    protected function renderException($exception)
    {
        if ($exception !== null) {

            //Bitacora de errores al Log
            $message = "Bitacoras: ";
            $message .= method_exists($exception, 'getName') ? $exception->getName() : get_class($exception);
            $message .= " [file: ". $exception->getFile(). "]";
            $message .= " [line: ".$exception->getLine()."]";
            $message .= " [msg: ". $exception->getMessage(). "]";
            $message .= " [type: ". get_class($exception). "]";  
            error_log($message);

            //Personalizacion de envio de respuesta
            $exceptionClass = get_class($exception);
            $translatedMessage = Yii::t('app', $exceptionClass);
            if ($translatedMessage === $exceptionClass) { 
                $translatedMessage = 'Ha ocurrido un error inesperado.';
            }

            Yii::$app->response->statusCode = $exception->statusCode ?? 500;
            Yii::$app->response->data = [
                'status' => $exception->statusCode ?? 500,
                'name' => method_exists($exception, 'getName') ? $exception->getName() : get_class($exception),
                'type' => $exceptionClass, 
                'message' => $translatedMessage,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode(),
                'trace' => YII_DEBUG ? $exception->getTraceAsString() : null, // Solo en modo debug
            ];
            Yii::$app->response->send();
            return;
        }
    }
}