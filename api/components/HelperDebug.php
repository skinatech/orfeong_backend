<?php
namespace api\components;
use Yii;

class HelperDebug
{
    public static function showDebug($data)
    {
        Yii::$app->response->statusCode = 200;
        $response = [
            'message' => Yii::t('app', 'Debug response'),
            'data' => json_encode($data),
            'status' => Yii::$app->params['statusErrorEncrypt'],
        ];
        return HelperEncryptAes::encrypt($response, true);
    }
}

