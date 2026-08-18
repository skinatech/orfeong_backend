<?php

namespace api\components\storage;

use yii\web\UploadedFile;

abstract class StorageInterface
{
    abstract public function download(string $filePath, string $fileName): string|false;

    /**
     * Indica si existe un archivo.
     * @param string $filePath ruta del directorio
     * @param string $fileName nombre del archivo
     * @return bool true si existe o false si no.
     */
    abstract public function exists(string $filePath, string $fileName): bool;

    /**
     * Carga un archivo al sistema de almacenamiento.
     * Si ya existe un archivo con el mismo nombre y $overwrite es false, no sube el archivo.
     * @param string $filePath ruta del directorio a donde se va a subir el archivo
     * @param string $fileName nombre del archivo con el que se va a guardar
     * @param UploadedFile $fileUpload información del archivo a cargar
     * @param bool $overwrite indica si el archivo se debe sobreescribir si ya existe
     * @return bool true si el archivo fue guardado exitosamente, o ya existe un archivo con el nombre y la ruta dada
     */
    abstract public function saveUploadedFile(string $filePath, string $fileName, UploadedFile $fileUpload, bool $overwrite = false): bool;

    /**
     * Guarda un archivo al sistema de almacenamiento con el contenido dado.
     * Si ya existe un archivo con el mismo nombre y $overwrite es false, no sube el archivo.
     * @param string $filePath ruta del directorio a donde se va a subir el archivo
     * @param string $fileName nombre del archivo con el que se va a guardar
     * @param string $content contenido del archivo
     * @param bool $overwrite indica si el archivo se debe sobreescribir si ya existe
     * @return bool true si el archivo fue guardado exitosamente, o ya existe un archivo con el nombre y la ruta dada
     */
    abstract public function saveContent(string $filePath, string $fileName, string $content, bool $overwrite = false): bool;

    /**
     * Guarda un archivo al sistema de almacenamiento.
     * Si ya existe un archivo con el mismo nombre y $overwrite es false, no sube el archivo.
     * @param string $filePath ruta del directorio a donde se va a subir el archivo
     * @param string $fileName nombre del archivo con el que se va a guardar
     * @param string $sourceFileFullPath ruta completa del archivo a cargar
     * @param bool $overwrite indica si el archivo se debe sobreescribir si ya existe
     * @return bool true si el archivo fue guardado exitosamente, o ya existe un archivo con el nombre y la ruta dada
     */
    abstract public function saveFile(string $filePath, string $fileName, string $sourceFileFullPath, bool $overwrite = false): bool;

    abstract public function delete(string $filePath, string $fileName): bool;

    /**
     * Crea un enlace desde un directorio a un archivo en otro directorio.
     * @param string $originalPath ruta del directorio original
     * @param string $newPath ruta del directorio donde se va a crear el enlace
     * @param string $fileName nombre del archivo
     * @return bool true si el enlace se creo exitosamente o ya existía
     */
    abstract public function addLink(string $originalPath, string $newPath, string $fileName): bool;

    /**
     * Borra un enlace.
     * @param string $filepath ruta del directorio donde está el enlace
     * @param string $fileName nombre del archivo
     * @return bool true si el enlace se borró o no existía
     */
    public function deleteLink(string $filePath, string $fileName): bool
    {
        return $this->delete($filePath, $fileName);
    }

    abstract public function createDirectory(string $path): bool;

    /**
     * Obtiene los archivos contenidos en un directorio y sus subdirectorios.
     * @param string $dirPath la ruta del directorio
     * @return iterable<array<string,string>> un array donde cada elemento es un array asociativo
     * con el contenido ('content') del archivo y la ruta ('path') del archivo relativo al directorio.
     */
    abstract public function getFilesInDirectory(string $dirPath): iterable;

    /**
     * Indica si existe algún archivo o directorio en el directorio base
     * @return bool true si existe algún archivo o directorio, o false si no existe ninguno
     */
    abstract public function anyExists(): bool;
}
