<?php

namespace api\components;

use api\models\CgTipoAlmacenamiento;
use yii\helpers\FileHelper;
use yii\web\UploadedFile;
use Yii;

use api\components\storage\StorageInterface;
use api\components\storage\Local;
use api\components\storage\OneDrive;
use api\components\storage\GoogleDrive;
use api\components\storage\S3;

class HelperBodega
{
    private static StorageInterface $storage;

    private static function getStorage(): StorageInterface
    {
        if (!isset(static::$storage)) {
            $config = CgTipoAlmacenamiento::find()->one();

            if (!$config) {
                throw new Exception("Storage provider not configured");
            } else {
                switch ($config->proveedorcgTipoAlmacenamiento) {
                    case 'local':
                        static::$storage = new Local($config->BasePath);
                        break;
                    case 'onedrive':
                        static::$storage = new OneDrive($config->BasePath, $config->UserId, $config->TenantId, $config->ClientId, $config->ClientSecret);
                        break;
                    case 'google':
                        $folderId = $config->FolderId;
                        $folderId = $folderId !== null || strlen($folderId) != 0 ? $folderId : null;
                        static::$storage = new GoogleDrive(
                            $config->BasePath,
                            Yii::getAlias('@api/web') . "/" . Yii::$app->params['pathAuth'] . "/" . Yii::$app->params['googleAuthName'],
                            $folderId
                        );
                        break;
                    case 's3':
                        static::$storage = new S3($config->BasePath, $config->Region, $config->Key, $config->SecretKey, $config->BucketName);
                        break;
                    default:
                        throw new Exception("Storage provider not recognized");
                }
            }
        }

        return static::$storage;
    }

    public static function download(string $filepath, string $filename): string|false
    {
        return static::getStorage()->download($filepath, $filename);
    }

    public static function downloadToFile(string $filepath, string $filename, $targetFileFullPath)
    {
        if (!FileHelper::createDirectory(dirname($targetFileFullPath), 0775, true)) {
            return [
                'notFound' => false,
                'errors' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'status' => false,
            ];
        }

        $downloadResult = static::getStorage()->download($filepath, $filename);
        $notFound = $downloadResult === false;

        if ($notFound || file_put_contents($targetFileFullPath, $downloadResult) === false) {
            return [
                'notFound' => $notFound,
                'errors' => ['error' => [Yii::t('app', 'fileDonotDownloaded')]],
                'status' => false,
            ];
        }

        return ['status' => true];
    }

    /**
     * Indica si existe un archivo.
     * @param string $filePath ruta del directorio
     * @param string $fileName nombre del archivo
     * @return bool true si existe o false si no.
     */
    public static function exists(string $filePath, string $fileName): bool
    {
        return static::getStorage()->exists($filePath, $fileName);
    }

    /**
     * Carga un archivo a la bodega.
     * Si ya existe un archivo con el mismo nombre y $overwrite es false, no sube el archivo.
     * @param string $filePath ruta del directorio a donde se va a subir el archivo
     * @param string $fileName nombre del archivo con el que se va a guardar
     * @param UploadedFile $fileUpload información del archivo a cargar
     * @param bool $overwrite indica si el archivo se debe sobreescribir si ya existe
     * @return bool true si el archivo fue guardado exitosamente, o ya existe un archivo con el nombre y la ruta dada
     */
    public static function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool
    {
        return static::getStorage()->saveUploadedFile($filePath, $fileName, $fileUpload, $overwrite);
    }

    public static function saveContent(string $filepath, string $filename, string $content, bool $overwrite = false): bool
    {
        return static::getStorage()->saveContent($filepath, $filename, $content, $overwrite);
    }

    public static function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool
    {
        return static::getStorage()->saveFile($filePath, $fileName, $sourceFileFullPath, $overwrite);
    }

    public static function delete(string $filepath, string $filename): bool
    {
        return static::getStorage()->delete($filepath, $filename);
    }

    /**
     * Crea un enlace desde un directorio a un archivo en otro directorio.
     * @param string $originalPath ruta del directorio original
     * @param string $newPath ruta del directorio donde se va a crear el enlace
     * @param string $fileName nombre del archivo
     * @return bool true si el enlace se creo exitosamente o ya existía
     */
    public static function addLink(string $originalPath, string $newPath, string $fileName): bool
    {
        return static::getStorage()->addLink($originalPath, $newPath, $fileName);
    }

    /**
     * Borra un enlace.
     * @param string $filepath ruta del directorio donde está el enlace
     * @param string $fileName nombre del archivo
     * @return bool true si el enlace se borró o no existía
     */
    public static function deleteLink(string $filepath, string $filename): bool
    {
        return static::getStorage()->deleteLink($filepath, $filename);
    }

    /**
     * Crea un directorio en la ruta dada, si no existe aún.
     * @param string $path la ruta del directorio
     * @return array con status indicando
     */
    public static function createDirectory(string $path)
    {
        if (!static::getStorage()->createDirectory($path)) {
            return [
                'data' => [],
                'errors' => ['error' => [Yii::t('app', 'notPermissionsDirectory')]],
                'status' => false,
            ];
        }

        return ['status' => true];
    }

    /**
     * Obtiene los archivos contenidos en un directorio y sus subdirectorios.
     * @param string $dirPath la ruta del directorio
     * @return iterable<array<string,string>> un array donde cada elemento es un array asociativo
     * con el contenido ('content') del archivo y la ruta ('path') del archivo relativo al directorio.
     */
    public static function getFilesInDirectory(string $dirPath): iterable
    {
        return static::getStorage()->getFilesInDirectory($dirPath);
    }

    /**
     * Indica si se puede conectar a la bodega y esta ya tiene archivos.
     * @return bool false si la bodega está vacía u ocurre un error al conectarse a esta, o true la bodega ya tiene archivos
     */
    public static function alreadyInUse(): bool
    {
        try {
            return static::getStorage()->anyExists();
        } catch (\Throwable) {
            return false;
        }
    }
}
