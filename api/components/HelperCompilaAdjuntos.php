<?php

namespace api\components;
use Yii;
use api\components\HelperBodega;


class HelperCompilaAdjuntos
{
    /***
     * extraer documentos del storage y convertir a pdf los que se encuentren en el array
     */
    public static function mergeAttachments($radiDocumentos, $radicado)
    {
        $extensionesConvertiblesPdf = [
            // Documentos de texto y oficina
            'doc', 'docx', 'odt', 'rtf', 'txt', 'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp',
            // Imágenes
            'jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'svg',
            // HTML y web
            'html', 'htm', 'mhtml',
            // Otros formatos
            'xml', 'eml', 'msg'
        ];

        $carpeta = Yii::getAlias('@webroot/tmp_docs/');

        $filenameConsolidado = 'Consolidacion_de_PQRS_' .$radicado->numeroRadiRadicado . '.pdf';

        $filesDownloaded = [];
        
        foreach($radiDocumentos as $rd){
            
            $fileTemp = Yii::getAlias('@webroot/tmp_docs') . '/' . $rd['nombreRadiDocumento'];
            
            $status = HelperBodega::downloadToFile($rd['rutaRadiDocumento'], $rd['nombreRadiDocumento'], $fileTemp);
            
            if($status && $rd['extencionRadiDocumento'] != 'pdf'){
                $filesDownloaded[] = $fileTemp;
            }
        }

        $filesConsolidado = [];

        foreach($radiDocumentos as $rd){
            
            $nombreDoc = explode('.', $rd['nombreRadiDocumento'])[0];
            
            if($rd['extencionRadiDocumento'] !== 'pdf' && in_array($rd['extencionRadiDocumento'], $extensionesConvertiblesPdf)){
                $carpeta = Yii::getAlias('@webroot/tmp_docs/') . $nombreDoc . '.pdf';
                $fileTemp = Yii::getAlias('@webroot/tmp_docs') . '/' . $rd['nombreRadiDocumento'];
                $command = "unoconv -f pdf -o " . escapeshellarg($carpeta) . " " . escapeshellarg($fileTemp);
                exec($command, $output, $returnCode);
                $filesConsolidado[] = Yii::getAlias('@webroot/tmp_docs/') . $nombreDoc . '.pdf';
                
            }elseif($rd['extencionRadiDocumento'] == 'pdf'){
                $filesConsolidado[] = Yii::getAlias('@webroot/tmp_docs/') . $nombreDoc . '.pdf';
            }
            
        }
        
        $pdfConsolidado = Yii::getAlias('@webroot/tmp_docs/') . $filenameConsolidado;
        if(!empty($radiDocumentos[0]['rutaRadiDocumento'])){
            $moveFolder = $radiDocumentos[0]['rutaRadiDocumento'];
        }else{
            $moveFolder = '';
        }
        
        if(self::mergeAndCompressPdfs($filesConsolidado, $pdfConsolidado)) {
            try{
                array_map('unlink', $filesConsolidado);
                array_map('unlink', $filesDownloaded);
            }catch(Exception $e){
                error_log($e->getMessage());
            }
            
            if(HelperBodega::saveFile($moveFolder, $filenameConsolidado, $pdfConsolidado, true)){
                $tamanoRadiDocumento = filesize($pdfConsolidado) / 1024;
                try{
                    unlink($pdfConsolidado);
                }catch(Exception $e){
                    error_log($e->getMessage());
                }
               
                return [
                    'nombreRadiDocumento' => $filenameConsolidado,
                    'rutaRadiDocumento' => $moveFolder,
                    'extension' => 'pdf',
                    'tamanoRadiDocumento' => $tamanoRadiDocumento . ' KB',
                    'isPublicoRadiDocumento' => $radiDocumentos[0]['isPublicoRadiDocumento'],
                    'publicoPagina' => $radiDocumentos[0]['publicoPagina']

                ];
            }
        }
        return false;
    }

    
    /***
     * unir pdfs con ghostscript
     */
    public static function mergeAndCompressPdfs(array $pdfFiles, string $outputPath, string $quality = 'default'): bool {
        $validQualities = ['screen', 'ebook', 'printer', 'prepress', 'default'];
        if (!in_array($quality, $validQualities)) {
            $quality = 'prepress';
        }

        $command = sprintf(
            'gs -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite -dPDFSETTINGS=/%s -sOutputFile=%s %s',
            escapeshellarg($quality),
            escapeshellarg($outputPath),
            implode(' ', array_map('escapeshellarg', $pdfFiles))
        );

        exec($command, $output, $returnCode);
        return $returnCode === 0;
    }
}