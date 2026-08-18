<?php

namespace api\components;
use Yii;
use yii\helpers\FileHelper;

class HelperTempDocs
{
    const DIR_NAME = 'tmp_docs';

    /**
     * Crea el directorio temporal, si aún no existe, y devuelve la ruta de este.
     * @return string|false la ruta del directorio, o false si no existe el directorio temporal y no se pudo crear
     */
    public static function getTempDirPath(): string|false
    {
        $tempDirPath = Yii::getAlias('@webroot') . "/" . self::DIR_NAME . "/";
        if (!FileHelper::createDirectory($tempDirPath, 0775, true)) {
            return false;
        }

        return $tempDirPath;
    }

    /**
     * Crea el directorio temporal, si aún no existe, y devuelve la ruta para el archivo temporal.
     * @return string|false la ruta para le archivo temporal, o false si no existe el directorio temporal y no se pudo crear
     */
    public static function getTempPath(string $prefix, string $filename): string|false
    {
        $tempDirPath = self::getTempDirPath();
        if ($tempDirPath === false) {
            return false;
        }

        return "$tempDirPath/{$prefix}_" . date('Y-m-d-h-i-s') . $filename;
    }
}
