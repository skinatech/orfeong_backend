<?php

namespace api\components\storage;

use Google\Exception;
use yii\web\UploadedFile;
use Yii;

use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;

class GoogleDrive extends StorageInterface
{
    private $basePath;
    private $folderId;

    private Drive $service;

    public function __construct($basePath, $authConfig, $folderId = null)
    {
        $this->basePath = $basePath;

        $client = new Client();
        $client->setAuthConfig($authConfig);
        $client->addScope(Drive::DRIVE);

        $this->service = new Drive($client);
        $this->folderId = $folderId;
    }

    public function download(string $filePath, string $fileName): string|false
    {
        try {
            $fileId = $this->getIdByFolderPath($filePath, $fileName);

            if (!$fileId) {
                return false;
            }

            return $this->getContent($fileId);
        } catch (Exception $ex) {
            Yii::warning("Google Drive Download exception: " . $ex->getMessage());
            throw $ex;
        }
    }

    private function getContent($fileId)
    {
        $response = $this->service->files->get($fileId, ['fields' => 'id, mimeType, shortcutDetails']);

        if ($response->mimeType === "application/vnd.google-apps.shortcut") { // Revisa si es un shortcut
            $fileId = $response->shortcutDetails->targetId;
        }

        $response = $this->service->files->get($fileId, ['alt' => 'media']); // Descarga el contenido
        return $response->getBody()->getContents();
    }

    public function exists(string $filePath, string $fileName): bool
    {
        try {
            return $this->getIdByFolderPath($filePath, $fileName) !== false;
        } catch (Exception $ex) {
            Yii::warning("Google Drive Exists exception: " . $ex->getMessage());
            throw $ex;
        }
    }

    public function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, file_get_contents($fileUpload->tempName), $overwrite, $fileUpload->type);
    }

    public function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, file_get_contents($sourceFileFullPath), $overwrite, mime_content_type($sourceFileFullPath));
    }

    public function saveContent(string $filePath, string $fileName, string $content, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, $content, $overwrite);
    }

    private function save(string $filePath, string $fileName, $content, bool $overwrite, $mimeType = null)
    {
        $folderId = $this->getOrCreateFolderIdByPath($filePath);

        $id = $this->getIdByFolderId($folderId, $fileName);
        $alreadyExists = $id !== false;
        if (!$overwrite && $alreadyExists) {
            return true;
        }

        $file = new DriveFile();
        if ($alreadyExists && $overwrite) {
            $this->service->files->update($id, $file, [
                'data' => $content,
                'uploadType' => 'media',
            ]);
        } else {
            $file->setName($fileName);
            $file->setParents([$folderId]);
            $file->setMimeType($mimeType);

            $this->service->files->create($file, [
                'data' => $content,
                'mimeType' => $mimeType,
                'uploadType' => 'media',
            ]);
        }

        return true;
    }

    public function delete($filePath, $fileName): bool
    {
        $fileId = $this->getIdByFolderPath($filePath, $fileName);

        if ($fileId) {
            $this->service->files->delete($fileId);
        }

        return true;
    }

    public function addLink(string $originalPath, string $newPath, string $fileName): bool
    {
        $originalFileId = $this->getIdByFolderPath($originalPath, $fileName);
        if ($originalFileId === false) { // No existe el archivo
            return false;
        }

        $targetFolderId = $this->getOrCreateFolderIdByPath($newPath);

        $currentFileId = $this->getIdByFolderId($targetFolderId, $fileName);
        if ($currentFileId !== false) { // Si ya existe un archivo con ese nombre en el directorio objetivo
            $response = $this->service->files->get($currentFileId, ['fields' => 'id, mimeType, shortcutDetails']);

            // True si el enlace ya existe, o false si el archivo existente no es un enlace, o no apunta al mismo archivo
            return $response->mimeType === "application/vnd.google-apps.shortcut" && $response->shortcutDetails->targetId === $originalFileId;
        }

        $file = new DriveFile([
            'name' => $fileName,
            'mimeType' => 'application/vnd.google-apps.shortcut',
            'parents' => [$targetFolderId],
            'shortcutDetails' => ['targetId' => $originalFileId]
        ]);

        $this->service->files->create($file);

        return true;
    }

    public function createDirectory(string $path): bool
    {
        $this->getOrCreateFolderIdByPath($path);

        return true;
    }

    public function getFilesInDirectory(string $dirPath): iterable
    {
        $folderId = $this->getFolderIdByPath($dirPath);
        return $this->getFilesInDirectoryInternal($folderId, '');
    }

    private function getFilesInDirectoryInternal(string $folderId, string $path): iterable
    {
        $files = $this->service->files->listFiles(['q' => "'$folderId' in parents"])->getFiles();
        foreach ($files as $file) {
            $filePath = $path . $file->name;
            if ($file->mimeType === "application/vnd.google-apps.folder") {
                yield from $this->getFilesInDirectoryInternal($file->getId(), $filePath . '/');
            } else {
                yield [
                    'path' => $filePath,
                    'content' => $this->getContent($file->id)
                ];
            }
        }
    }

    public function anyExists(): bool
    {
        $folderId = $this->getFolderIdByPath('');
        if ($folderId === false) {
            return false;
        }

        return count($this->service->files->listFiles(['q' => "'$folderId' in parents"])->getFiles()) != 0;
    }

    private function getOrCreateFolderIdByPath($filePath)
    {
        $folders = $this->getFolders($filePath);
        $parentFolderId = $this->folderId ?? 'root';
        foreach ($folders as $folderName) {
            $parentFolderId = $this->getOrCreateFolder($folderName, $parentFolderId);
        }

        return $parentFolderId;
    }

    private function getOrCreateFolder($folderName, $parentFolderId = 'root')
    {
        $mimeType = "application/vnd.google-apps.folder";
        $query = "mimeType='$mimeType' and name='$folderName' and '$parentFolderId' in parents";
        $response = $this->service->files->listFiles(['q' => $query]);

        if (count($response->files) == 0) { // Si no existe, se crea
            $folder = new DriveFile();
            $folder->setName($folderName);
            $folder->setMimeType($mimeType);
            $folder->setParents([$parentFolderId]);

            $result = $this->service->files->create($folder, ['fields' => 'id']);

            return $result->id;
        } else {
            return $response->files[0]->id;
        }
    }

    private function getFolderIdByPath($filePath)
    {
        $folders = $this->getFolders($filePath);
        $parentFolderId = $this->folderId ?? 'root';
        foreach ($folders as $folderName) {
            $parentFolderId = $this->getIdByFolderId($parentFolderId, $folderName);
            if (!$parentFolderId) {
                return false;
            }
        }

        return $parentFolderId;
    }

    private function getIdByFolderPath($filePath, $fileName)
    {
        $folderId = $this->getFolderIdByPath($filePath);
        if (!$folderId) {
            return false;
        }

        return $this->getIdByFolderId($folderId, $fileName);
    }

    private function getIdByFolderId($folderId, $fileName)
    {
        $response = $this->service->files->listFiles(['q' => "name = '$fileName' and '$folderId' in parents"]);
        if (count($response->files) > 0) {
            return $response->files[0]->id;
        }

        return false;
    }

    private function getFolders($filePath)
    {
        $path = "$this->basePath/$filePath";
        return preg_split('@/@', $path, -1, PREG_SPLIT_NO_EMPTY);
    }
}
