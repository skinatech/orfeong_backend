<?php

namespace api\components\storage;

use yii\helpers\FileHelper;
use yii\web\UploadedFile;

class Local extends StorageInterface
{
    private $basePath;

    public function __construct($basePath)
    {
        $this->basePath = $basePath;
    }

    public function download(string $filePath, string $fileName): string|false
    {
        $fullPath = $this->getFileFullPath($filePath, $fileName);

        if (file_exists($fullPath)) {
            return file_get_contents($fullPath);
        } else {
            return false;
        }
    }

    public function exists(string $filePath, string $fileName): bool
    {
        $fullPath = $this->getFileFullPath($filePath, $fileName);

        return file_exists($fullPath);
    }

    public function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool
    {
        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!$this->createDirectory($filePath)) {
            return false;
        }

        $fullPath = $this->getFileFullPath($filePath, $fileName);

        if ($overwrite || !file_exists($fullPath)) {
            return $fileUpload->saveAs($fullPath, false);
        } else {
            return true;
        }
    }

    public function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool
    {
        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!$this->createDirectory($filePath)) {
            return false;
        }

        $fullPath = $this->getFileFullPath($filePath, $fileName);

        if ($overwrite && file_exists($fullPath)) {
            unlink($fullPath);
        }

        if (file_exists($fullPath)) {
            return true;
        } else {
            return copy($sourceFileFullPath, $fullPath);
        }
    }

    public function saveContent(string $filePath, string $fileName, string $content, bool $overwrite = false): bool
    {
        // Verificar que la carpeta exista y crearla en caso de no exista
        if (!$this->createDirectory($filePath)) {
            return false;
        }

        $fullPath = $this->getFileFullPath($filePath, $fileName);

        if (!file_exists($fullPath) || $overwrite) {
            return file_put_contents($fullPath, $content) !== false;
        } else {
            return true;
        }
    }

    public function delete($filePath, $fileName): bool
    {
        $fullPath = $this->getFileFullPath($filePath, $fileName);
        if (file_exists($fullPath)) {
            return unlink($fullPath);
        } else {
            return true;
        }
    }

    public function addLink(string $originalPath, string $newPath, string $fileName): bool
    {
        $target = $this->getFileFullPath($originalPath, $fileName);
        $link = $this->getFileFullPath($newPath, $fileName);

        if (is_link($link)) {
            return realpath(readlink($link)) === realpath($target);
        }

        return @symlink($target, $link);
    }

    public function deleteLink($filePath, $fileName): bool
    {
        $fullPath = $this->getFileFullPath($filePath, $fileName);
        if (is_link($fullPath)) {
            return unlink($fullPath);
        } else {
            return !file_exists($fullPath); // false si existe pero no es un enlace
        }
    }

    public function createDirectory(string $path): bool
    {
        $fullPath = $this->getFullPath($path);

        // Devuelve falso si no existe el directorio, y no se pudo crear
        if (!file_exists($fullPath) && !FileHelper::createDirectory($fullPath, 0775, true)) {
            return false;
        }

        return true;
    }

    public function getFilesInDirectory(string $dirPath): iterable
    {
        $fullPath = $this->getFullPath($dirPath);

        if (!is_dir($fullPath)) {
            return [];
        }

        return $this->getFilesInDirectoryInternal($fullPath, '');
    }

    private function getFilesInDirectoryInternal($fullLocalPath, $relativePath): iterable
    {
        $dir = opendir($fullLocalPath);
        while ($current = readdir($dir)) {
            if ($current != "." && $current != "..") {
                $fullCurrentPath = $fullLocalPath . '/' . $current;
                $currentRelativePath = $relativePath . $current;
                if (is_dir($fullCurrentPath)) {
                    yield from $this->getFilesInDirectoryInternal($fullCurrentPath, $currentRelativePath . '/');
                } else {
                    yield [
                        'path' => $currentRelativePath,
                        'content' => file_get_contents($fullCurrentPath)
                    ];
                }
            }
        }
    }

    public function anyExists(): bool
    {
        if (!is_dir($this->basePath)) {
            return false;
        }

        $handle = opendir($this->basePath);
        while (false !== ($entry = readdir($handle))) {
            if ($entry != "." && $entry != "..") {
                closedir($handle);
                return true;
            }
        }
        closedir($handle);
        return false;
    }

    private function getFileFullPath($filePath, $fileName)
    {
        return $this->basePath . '/' . $filePath . '/' . $fileName;
    }

    private function getFullPath($path)
    {
        return $this->basePath . '/' . $path;
    }
}
