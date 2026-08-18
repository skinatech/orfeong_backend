<?php

namespace api\components\storage;

use Microsoft\Graph\Generated\Models\DriveItem;
use Microsoft\Graph\Generated\Models\Folder;
use Yii;
use yii\web\UploadedFile;

use GuzzleHttp\Psr7\Utils;
use Microsoft\Graph\GraphServiceClient;
use Microsoft\Kiota\Authentication\Oauth\ClientCredentialContext;
use Microsoft\Kiota\Abstractions\ApiException;

class OneDrive extends StorageInterface
{
    private $basePath;
    private $driveId;
    private GraphServiceClient $appClient;

    public function __construct($basePath, $userId, $tenantId, $clientID, $clientSecret)
    {
        $this->basePath = $basePath;

        $tokenRequestContext = new ClientCredentialContext($tenantId, $clientID, $clientSecret);

        $this->appClient = new GraphServiceClient(
            $tokenRequestContext,
            ['https://graph.microsoft.com/.default']
        );

        $this->driveId = $this->appClient->users()->byUserId($userId)->drive()->get()->wait()->getId();
    }

    public function download(string $filePath, string $fileName): string|false
    {
        try {
            $item = $this->getDriveItem($filePath, $fileName);
            if ($item == null) {
                return false;
            }

            $content = $this->getItemRequestBuilderById($item->getId())->content()->get()->wait()->__tostring();

            if (pathinfo($item->getName(), PATHINFO_EXTENSION) === "url") { // Si es un acceso directo
                $itemId = self::getItemIdFromLink($content);

                if (!isset($itemId)) {
                    return false;
                }

                $content = $this->getItemRequestBuilderById($itemId)->content()->get()->wait()->__tostring();
            }

            return $content;
        } catch (ApiException $ex) {
            Yii::warning("Exception downloading file from OneDrive: " . $ex->getError()->getMessage());
        }

        return false;
    }

    public function exists(string $filePath, string $fileName): bool
    {
        try {
            $item = $this->getDriveItem($filePath, $fileName);
            return $item != null;
        } catch (ApiException $ex) {
            Yii::warning("Exception checking if file exists on OneDrive: " . $ex->getError()->getMessage());
        }

        return false;
    }

    public function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, fopen($fileUpload->tempName, 'r'), $overwrite);
    }

    public function saveContent(string $filePath, string $fileName, string $content, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, $content, $overwrite);
    }

    public function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool
    {
        return $this->save($filePath, $fileName, fopen($sourceFileFullPath, 'r'), $overwrite);
    }

    private function save(string $filePath, string $fileName, mixed $resource, bool $overwrite)
    {
        try {
            if ($overwrite || $this->getDriveItem($filePath, $fileName) == null) {
                $inputStream = Utils::streamFor($resource);
                $this->getContentRequestBuilder($filePath, $fileName)->put($inputStream)->wait();
            }

            return true;
        } catch (ApiException $ex) {
            Yii::warning("Exception uploading file to OneDrive: " . $ex->getError()->getMessage());
            return false;
        }
    }

    public function delete($filePath, $fileName): bool
    {
        try {
            $this->getContentRequestBuilder($filePath, $fileName)->delete()->wait();
            return true;
        } catch (ApiException $ex) {
            Yii::warning("Exception deleting a file on OneDrive: " . $ex->getError()->getMessage());
            return false;
        }
    }

    public function addLink(string $originalPath, string $newPath, string $fileName): bool
    {
        try {
            $item = $this->getDriveItem($originalPath, $fileName);
            if ($item == null) {
                return false;
            }

            $currentItem = $this->getDriveItem($newPath, $fileName);
            if ($currentItem != null) { // Si ya existe el archivo en el destino
                if (pathinfo($item->getName(), PATHINFO_EXTENSION) === "url") { // Si es un acceso directo
                    $content = $this->getItemRequestBuilderById($item->getId())->content()->get()->wait()->__tostring();
                    $itemId = self::getItemIdFromLink($content);

                    // devuelve true si apunta al mismo archivo
                    return isset($itemId) && $itemId === $item->getId();
                } else {
                    return false;
                }
            }

            $data = Utils::streamFor("[InternetShortcut]\nURL={$item->getWebUrl()}\nID={$item->getId()}");

            $this->getContentRequestBuilder($newPath, $fileName . ".url")->put($data)->wait();
            return true;
        } catch (ApiException $ex) {
            Yii::warning("Exception adding link on OneDrive: " . $ex->getError()->getMessage());
            return false;
        }
    }

    public function createDirectory(string $path): bool
    {
        $newItem = new DriveItem();
        $newItem->setName(basename($path));
        $newItem->setFolder(new Folder());

        $parentPath = dirname($path);
        if ($parentPath == '.') {
            $parentPath = '';
        }
        $this->getItemRequestBuilderByFullPath($parentPath)->children()->post($newItem)->wait();

        return true;
    }

    public function getFilesInDirectory(string $dirPath): iterable
    {
        $dirItem = $this->getItemRequestBuilderByFullPath($dirPath)->get()->wait();

        return $this->getFilesInDirectoryInternal($dirItem->getId(), '');
    }

    private function getFilesInDirectoryInternal(string $folderId, string $path): iterable
    {
        $files = $this->getItemRequestBuilderById($folderId)->children()->get()->wait()->getValue();
        foreach ($files as $file) {
            $filePath = $path . $file->getName();
            if ($file->getFolder() !== null) {
                yield from $this->getFilesInDirectoryInternal($file->getId(), $filePath . '/');
            } else {
                yield [
                    'path' => $filePath,
                    'content' => $this->getItemRequestBuilderById($file->getId())->content()->get()->wait()->__tostring()
                ];
            }
        }
    }

    public function anyExists(): bool
    {
        return $this->getItemRequestBuilderByFullPath('')->children()->count()->get()->wait() !== 0;
    }

    private function getContentRequestBuilder(string $filePath, string $fileName)
    {
        return $this->getItemRequestBuilder($filePath, $fileName)->content();
    }

    private function getItemRequestBuilder(string $filePath, string $fileName)
    {
        $path = $this->getPathId($filePath, $fileName);

        return $this->getItemRequestBuilderById($path);
    }

    private function getItemRequestBuilderByFullPath(string $path)
    {
        $path = $this->getPathIdByFullPath($path);

        return $this->getItemRequestBuilderById($path);
    }

    private function getDriveItem($filePath, $fileName)
    {
        return $this->getItemRequestBuilder($filePath, $fileName)->get()->wait();
    }

    private function getItemRequestBuilderById(string $id)
    {
        return $this->appClient->drives()->byDriveId($this->driveId)->items()->byDriveItemId($id);
    }

    private function getPathIdByFullPath($path)
    {
        $fullPath = trim(preg_replace('@/+@', '/', "$this->basePath/$path"), '/');
        if (empty($fullPath)) {
            return "root";
        }

        return preg_replace('@/+@', '/', "root:/$fullPath") . ":";
    }

    private function getPathId(string $filePath, string $fileName)
    {
        return $this->getPathIdByFullPath("$filePath/$fileName") . ":";
    }

    private static function getItemIdFromLink($content)
    {
        foreach (explode(PHP_EOL, $content) as $line) {
            if (str_starts_with($line, 'ID=')) {
                return substr($line, 3);
            }
        }

        return null;
    }
}
