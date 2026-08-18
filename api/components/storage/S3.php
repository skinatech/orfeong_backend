<?php

namespace api\components\storage;

use Yii;
use yii\helpers\FileHelper;
use yii\web\UploadedFile;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;

class S3 extends StorageInterface
{
    private $basePath;
    private string $bucketName;
    private S3Client $s3Client;

    public function __construct($basePath, $region, $key, $secret, $bucketName)
    {
        $this->basePath = $basePath;

        $this->s3Client = new S3Client([
            'region' => $region,
            'version' => 'latest',
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
        ]);

        $this->bucketName = $bucketName;
    }

    public function download(string $filePath, string $fileName): string|false
    {
        $fullPath = $this->getFullPath($filePath, $fileName);

        try {
            return $this->getContent($fullPath);
        } catch (AwsException $e) {
            Yii::warning('Exception downloading file from S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    private function getContent($fullPath): string
    {
        $result = $this->s3Client->getObject([
            'Bucket' => $this->bucketName,
            'Key' => $fullPath,
        ]);

        if (isset($result['WebsiteRedirectLocation']) && str_starts_with($result['WebsiteRedirectLocation'], '/')) {
            $result = $this->s3Client->getObject([
                'Bucket' => $this->bucketName,
                'Key' => $result['WebsiteRedirectLocation']
            ]);
        }

        return $result['Body'];
    }

    public function exists(string $filePath, string $fileName): bool
    {
        $fullPath = $this->getFullPath($filePath, $fileName);

        try {
            return $this->s3Client->doesObjectExistV2($this->bucketName, $fullPath);
        } catch (AwsException $e) {
            Yii::warning('Exception checking if file exists on S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    public function saveContent(string $filePath, string $fileName, string $content, bool $overwrite = false): bool
    {
        $fullPath = $this->getFullPath($filePath, $fileName);

        try {
            if ($overwrite || !$this->s3Client->doesObjectExistV2($this->bucketName, $fullPath)) {
                $this->s3Client->putObject([
                    'Bucket' => $this->bucketName,
                    'Key' => $fullPath,
                    'Body' => $content,
                ]);
            }

            return true;
        } catch (AwsException $e) {
            Yii::warning('Exception saving file to S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    public function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool
    {
        return $this->saveFile($filePath, $fileName, $fileUpload->tempName, $overwrite);
    }

    public function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool
    {
        $fullPath = $this->getFullPath($filePath, $fileName);

        try {
            if ($overwrite || !$this->s3Client->doesObjectExistV2($this->bucketName, $fullPath)) {
                $this->s3Client->putObject([
                    'Bucket' => $this->bucketName,
                    'Key' => $fullPath,
                    'SourceFile' => $sourceFileFullPath,
                    'ContentType' => mime_content_type($sourceFileFullPath),
                ]);
            }

            return true;
        } catch (AwsException $e) {
            Yii::warning('Exception saving uploaded file to S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    public function delete($filePath, $fileName): bool
    {
        $fullPath = $this->getFullPath($filePath, $fileName);

        try {
            $this->s3Client->deleteObject([
                'Bucket' => $this->bucketName,
                'Key' => $fullPath,
            ]);

            return true;
        } catch (AwsException $e) {
            Yii::warning('Exception deleting file from S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    public function addLink(string $originalPath, string $newPath, string $fileName): bool
    {
        $originalFullPath = $this->getFullPath($originalPath, $fileName);
        $newFullPath = $this->getFullPath($newPath, $fileName);

        try {
            if($this->s3Client->doesObjectExistV2($this->bucketName, $newFullPath)){
                $result = $this->s3Client->headObject([
                    'Bucket' => $this->bucketName,
                    'Key' => $newFullPath,
                ]);

                return isset($result['WebsiteRedirectLocation']) && $result['WebsiteRedirectLocation'] === $originalFullPath;
            }

            $this->s3Client->putObject([
                'Bucket' => $this->bucketName,
                'Key' => $newFullPath,
                'WebsiteRedirectLocation' => $originalFullPath,
            ]);

            return true;
        } catch (AwsException $e) {
            Yii::warning('Exception adding link on S3: ' . $e->getAwsErrorMessage());
            return false;
        }
    }

    public function createDirectory(string $path): bool
    {
        return true; // S3 no maneja directorios como tal, por lo que no se puede crear un directorio vacío
    }

    public function getFilesInDirectory(string $dirPath): array
    {
        $prefix = $this->getDirPath($dirPath);
        $response = $this->s3Client->listObjectsV2([
            'Bucket' => $this->bucketName,
            'Prefix' => $prefix
        ]);

        $files = $response->getPath('Contents');
        $result = [];
        foreach ($files as $file) {
            $fullPath = $file['Key'];
            array_push($result, [
                'path' => substr($fullPath, strlen($prefix)),
                'content' => $this->getContent($fullPath)
            ]);
        }

        return $result;
    }

    public function anyExists(): bool{
        $prefix = $this->getDirPath('');
        $response = $this->s3Client->listObjectsV2([
            'Bucket' => $this->bucketName,
            'Prefix' => $prefix
        ]);

        return !empty($response->getPath('Contents'));
    }

    private function getFullPath($filePath, $fileName)
    {
        return $this->getDirPath($filePath) . $fileName;
    }

    private function getDirPath($filePath)
    {
        return preg_replace('@/+@', '/', "/$this->basePath/$filePath/");
    }
}
