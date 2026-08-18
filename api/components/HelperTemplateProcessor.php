<?php

namespace api\components;
use Yii;
use PhpOffice\PhpWord\Element\TextBox;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\Shared\XMLWriter;
use PhpOffice\PhpWord\TemplateProcessor as PhpWordTemplateProcessor;
use PhpOffice\PhpWord\Writer\Word2007\Element\Container;
use DOMDocument;

/**
 * HelperTemplateProcessor extiende PhpOffice\PhpWord\TemplateProcessor 
 * para añadir funcionalidades avanzadas de conversión de HTML a WordML, 
 * incluyendo el manejo de imágenes (Base64 y URL) y estructuras de bloque.
 * Esta clase es una solución robusta para insertar contenido HTML complejo 
 * en plantillas de Word, superando las limitaciones nativas de PhpWord.
 * @package api\components
 * @extends PhpWordTemplateProcessor
 */
class HelperTemplateProcessor extends PhpWordTemplateProcessor
{
    /**
     * @var array Lista de etiquetas HTML permitidas durante el saneamiento.
     */
    private static array $allowedTags = [
        'p',
        'br',
        'div',
        'strong',
        'b',
        'em',
        'i',
        'u',
        'span',
        'ul',
        'ol',
        'li',
        'table',
        'thead',
        'tbody',
        'tfoot',
        'tr',
        'td',
        'th',
        'colgroup',
        'col',
        'img',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'a',
        'blockquote',
        'code',
        'pre',
        'hr',
        'font',
        'center',
        's',
        'strike',
        'sub',
        'sup',
    ];

    /**
     * @var array Lista de atributos permitidos por cada etiqueta HTML.
     */
    private static array $allowedAttributes = [
        'a'   => ['href', 'title'],
        'img' => ['src', 'alt', 'width', 'height'],
        '*'   => ['style', 'class']
    ];

    /**
     * @var string Ruta al directorio temporal donde se almacenan las imágenes descargadas o decodificadas.
     */
    private $tempImagesDir;
    /**
     * @var array Cola de imágenes pendientes para procesar. 
     * El formato es ['token' => ['path' => 'ruta', 'width' => 100, 'height' => 100]]
     */
    private $pendingImages = []; // Cola de imágenes para procesar después del XML
    private $pendingLinks = [];
    private $linkCounter = 1;

    /**
     * @var string|null XML de la marca de agua a aplicar al guardar
     */
    private $watermarkXmlToApply = null;

    /**
     * Constructor modificado para aplicar corrección automática
     */
    public function __construct($documentTemplate)
    {
        parent::__construct($documentTemplate);

        if (property_exists($this, 'tempDocumentMainPart') && is_string($this->tempDocumentMainPart)) {
            $this->tempDocumentMainPart = $this->fixFragmentedVariables($this->tempDocumentMainPart);
        }

        if (property_exists($this, 'tempDocumentHeaders') && is_array($this->tempDocumentHeaders)) {
            foreach ($this->tempDocumentHeaders as $i => $xml) {
                $this->tempDocumentHeaders[$i] = $this->fixFragmentedVariables($xml);
            }
        }

        if (property_exists($this, 'tempDocumentFooters') && is_array($this->tempDocumentFooters)) {
            foreach ($this->tempDocumentFooters as $i => $xml) {
                $this->tempDocumentFooters[$i] = $this->fixFragmentedVariables($xml);
            }
        }

        $this->tempImagesDir = sys_get_temp_dir() . '/word_images_' . uniqid();
        if (!file_exists($this->tempImagesDir)) {
            mkdir($this->tempImagesDir, 0777, true);
        }
    }

    /**
     * Sanea una cadena HTML cargándola en un DOMDocument y eliminando etiquetas no permitidas.
     * * @param string $html Contenido HTML original.
     * @return string HTML saneado.
     */
    public static function sanitizeHtml(string $html): string
    {
        libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        foreach (iterator_to_array($dom->childNodes) as $child) {
            self::sanitizeNode($dom, $child);
        }

        libxml_clear_errors();

        return $dom->saveHTML();
    }

    /**
     * Elimina específicamente las etiquetas de párrafo de Office (<o:p>) que suelen 
     * causar problemas de espaciado o validación.
     * * @param string $html Contenido HTML.
     * @return string HTML sin etiquetas o:p.
     */
    private static function stripOfficeParagraphTags(string $html): string
    {
        // Eliminar <o:p> pero conservar el resto del HTML intacto
        $html = preg_replace('/<o:p>\s*(&nbsp;)?\s*<\/o:p>/i', '', $html);

        return $html;
    }

    /**
     * Recorre recursivamente los nodos del DOM y elimina aquellos que no están 
     * definidos en la lista blanca de etiquetas permitidas.
     * * @param DOMDocument $dom El documento DOM.
     * @param \DOMNode $node El nodo actual a evaluar.
     * @return void
     */
    private static function sanitizeNode(DOMDocument $dom, \DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            self::sanitizeNode($dom, $child);
        }

        if (!$node instanceof \DOMElement) {
            return;
        }

        if (!in_array($node->nodeName, self::$allowedTags, true)) {

            $parent = $node->parentNode;
            if (!$parent) {
                return;
            }

            // Subir hijos (preserva texto y orden)
            while ($node->firstChild) {
                $parent->insertBefore($node->firstChild, $node);
            }

            $parent->removeChild($node);
        }
    }

    /**
     * Normaliza las etiquetas de imagen en el HTML, ajustando anchos predeterminados 
     * dependiendo de si la imagen se encuentra dentro o fuera de una tabla.
     * * @param string $html Contenido HTML.
     * @return string HTML con imágenes normalizadas.
     */
    private static function normalizeImagesForWord(string $html): string
    {
        libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        $images = [];
        foreach ($dom->getElementsByTagName('img') as $img) {
            $images[] = $img;
        }

        /** @var DOMElement $img */
        foreach ($images as $img) {

            if (!$img->hasAttribute('src')) {
                continue;
            }

            // Detectar si está dentro de una tabla
            $inTable = false;
            $parent = $img->parentNode;
            while ($parent instanceof \DOMNode) {
                if ($parent instanceof \DOMElement && $parent->tagName === 'table') {
                    $inTable = true;
                    break;
                }
                $parent = $parent->parentNode;
            }

            // Limpiar estilos (Word ignora CSS)
            $img->removeAttribute('style');

            if ($inTable) {
                $img->setAttribute('width', '150');
            } else {
                $img->setAttribute('width', '400');
            }

            $img->removeAttribute('height');
        }

        libxml_clear_errors();

        return $dom->saveHTML();
    }

    /**
     * Destructor de la clase.
     * Se encarga de eliminar el directorio temporal de imágenes cuando el objeto
     * es destruido para limpiar recursos.
     */
    public function __destruct()
    {
        if (file_exists($this->tempImagesDir)) {
            $this->deleteDirectory($this->tempImagesDir);
        }
    }

    /**
     * Elimina recursivamente un directorio y su contenido.
     * @param string $dir Ruta del directorio a eliminar.
     */
    private function deleteDirectory($dir)
    {
        if (!file_exists($dir)) return;
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->deleteDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * Procesa y reemplaza una variable de plantilla con contenido HTML.
     * Este método convierte el HTML a WordML, inserta el XML y luego procesa 
     * las imágenes pendientes usando setImageValue de PhpWord.
     * @param string $variableName El nombre de la variable de plantilla (sin ${}).
     * @param string $htmlContent El contenido HTML a insertar.
     * @return void
     */
    public function setHtmlValue($variableName, $htmlContent)
    {
        try {
            $this->pendingImages = [];
            $this->pendingLinks = [];

            // SOLO eliminar <o:p>, nada más
            $htmlContent = self::stripOfficeParagraphTags($htmlContent);

            // AHORA sí es seguro sanear con DOM
            $htmlContent = self::sanitizeHtml($htmlContent);
            // NORMALIZAR IMÁGENES ANTES DE WORD
            //$htmlContent = self::normalizeImagesForWord($htmlContent);

            $xmlContent = $this->convertHtmlToWordML($htmlContent);

            $this->insertXmlIntoDocument($variableName, $xmlContent);

            $this->applyPendingHyperlinks();
            foreach ($this->pendingImages as $token => $imageData) {
                $this->setImageValue($token, $imageData);
            }
        } catch (\Throwable $e) {
            error_log('Error en setHtmlValue: ' . $e->getMessage());
            parent::setValue($variableName, strip_tags($htmlContent));
        }
    }

    /**
     * Realiza el preprocesamiento del HTML antes de la conversión a DOM.
     * Incluye manejo de codificación, decodificación de entidades HTML 
     * y eliminación de espacios en blanco entre etiquetas.
     * @param string $html El contenido HTML de entrada.
     * @return string El contenido HTML preprocesado.
     */
    private function preProcessHtml($html)
    {
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8');
        }
        $html = html_entity_decode($html, ENT_QUOTES | ENT_XML1, 'UTF-8');
        // Eliminar espacios en blanco entre etiquetas para evitar nodos vacíos
        $html = preg_replace('/>\s+</', '><', $html);
        return $html;
    }

    /**
     * Convierte el HTML en una cadena de WordML (XML de Word).
     * Itera sobre los nodos raíz del HTML y asegura que el contenido en línea 
     * (inline) suelto esté envuelto en etiquetas de párrafo (<w:p>) para mantener
     * una estructura válida de WordML.
     * @param string $html El contenido HTML.
     * @return string La cadena de XML de WordML resultante.
     */
    private function convertHtmlToWordML($html)
    {
        error_log("=== convertHtmlToWordML INICIO ===");
        error_log("Input HTML length: " . strlen($html));

        // Remover declaración XML si existe
        $html = preg_replace('/<\?xml[^>]*\?>/i', '', $html);

        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);

        // CAMBIO CRÍTICO: Usar loadHTML estándar sin LIBXML_HTML_NOIMPLIED
        // Envolver en UTF-8 meta tag para encoding correcto
        $dom->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>');

        $errors = libxml_get_errors();
        if (!empty($errors)) {
            error_log("Errores al parsear HTML: " . count($errors));
        }
        libxml_clear_errors();

        $xmlOutput    = '';
        $inlineBuffer = '';

        // Buscar el body de manera más robusta
        $body = null;

        // Método 1: Buscar por XPath
        $xpath = new \DOMXPath($dom);
        $bodyNodes = $xpath->query('//body');

        if ($bodyNodes->length > 0) {
            $body = $bodyNodes->item(0);
            error_log("Body encontrado vía XPath");
        } else {
            // Método 2: Buscar manualmente
            foreach ($dom->getElementsByTagName('body') as $bodyElement) {
                $body = $bodyElement;
                error_log("Body encontrado vía getElementsByTagName");
                break;
            }
        }

        if (!$body) {
            error_log("ERROR CRÍTICO: No se pudo encontrar el body");
            return '';
        }

        error_log("Body childNodes count: " . $body->childNodes->length);

        // Copiar todos los hijos del body
        $nodes = [];
        foreach ($body->childNodes as $child) {
            $nodes[] = $child;
        }

        error_log("Total nodos a procesar: " . count($nodes));

        $processedCount = 0;
        foreach ($nodes as $node) {

            // Texto suelto
            if ($node instanceof \DOMText) {
                if (trim($node->nodeValue) !== '') {
                    $inlineBuffer .= $this->processNode($node);
                    $processedCount++;
                }
                continue;
            }

            if (!$node instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($node->nodeName);

            $isBlock = in_array($tag, [
                'p',
                'div',
                'h1',
                'h2',
                'h3',
                'h4',
                'h5',
                'h6',
                'ul',
                'ol',
                'table'
            ], true);

            if ($isBlock) {
                if ($inlineBuffer !== '') {
                    $xmlOutput .= '<w:p>' . $inlineBuffer . '</w:p>';
                    $inlineBuffer = '';
                }

                $xmlOutput .= $this->processNode($node);
                $processedCount++;
            } else {
                $inlineBuffer .= $this->processNode($node);
                $processedCount++;
            }
        }

        if ($inlineBuffer !== '') {
            $xmlOutput .= '<w:p>' . $inlineBuffer . '</w:p>';
        }

        error_log("Nodos procesados: $processedCount de " . count($nodes));
        error_log("XML output final length: " . strlen($xmlOutput));
        error_log("=== convertHtmlToWordML FIN ===");

        return $xmlOutput;
    }

    /**
     * Procesa un nodo DOM específico y lo convierte a WordML.
     * Maneja diferentes tipos de etiquetas (texto, img, p, div, b, i, etc.)
     * y aplica estilos según sea necesario.
     * @param \DOMNode $node El nodo DOM a procesar.
     * @param array $styles Array de estilos a aplicar (ej: ['bold' => true, 'italic' => false]).
     * @return string La cadena de WordML (XML) del nodo procesado.
     */
    private function processNode(\DOMNode $node, $styles = [])
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $node->textContent;
            if ($text === '') {
                return '';
            }

            if (trim($text) === '') {
                // conservar espacios si forman parte del flujo
                return $this->createRunXml($text, $styles);
            }

            return $this->createRunXml($text, $styles);
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tagName = strtolower($node->nodeName);
        $output = '';
        $newStyles = $styles;

        if (in_array($tagName, ['b', 'strong'], true)) {
            $newStyles['bold'] = true;
        }

        if (in_array($tagName, ['i', 'em'], true)) {
            $newStyles['italic'] = true;
        }

        if ($tagName === 'u') {
            $newStyles['underline'] = true;
        }

        if (in_array($tagName, ['s', 'strike'], true)) {
            $newStyles['strike'] = true;
        }

        if ($tagName === 'sub') {
            $newStyles['sub'] = true;
        }

        if ($tagName === 'sup') {
            $newStyles['sup'] = true;
        }

        if ($node instanceof \DOMElement && $node->hasAttribute('style')) {
            $inlineStyles = $this->parseStyleAttribute($node->getAttribute('style'));

            if (!empty($inlineStyles['font-weight'])) {
                $fontWeight = strtolower(trim($inlineStyles['font-weight']));
                if ($fontWeight === 'bold' || (is_numeric($fontWeight) && (int)$fontWeight >= 600)) {
                    $newStyles['bold'] = true;
                }
            }

            if (!empty($inlineStyles['font-style']) && strtolower(trim($inlineStyles['font-style'])) === 'italic') {
                $newStyles['italic'] = true;
            }

            if (!empty($inlineStyles['text-decoration'])) {
                $decoration = strtolower($inlineStyles['text-decoration']);

                if (strpos($decoration, 'underline') !== false) {
                    $newStyles['underline'] = true;
                }

                if (strpos($decoration, 'line-through') !== false) {
                    $newStyles['strike'] = true;
                }
            }

            if (!empty($inlineStyles['vertical-align'])) {
                $vAlign = strtolower(trim($inlineStyles['vertical-align']));
                if ($vAlign === 'sub') {
                    $newStyles['sub'] = true;
                } elseif ($vAlign === 'super' || $vAlign === 'sup') {
                    $newStyles['sup'] = true;
                }
            }

            if (!empty($inlineStyles['color'])) {
                $color = $this->normalizeColor($inlineStyles['color']);
                if ($color) {
                    $newStyles['color'] = $color;
                }
            }

            if (!empty($inlineStyles['background-color'])) {
                $bgColor = $this->normalizeColor($inlineStyles['background-color']);
                if ($bgColor) {
                    $newStyles['bgColor'] = $bgColor;
                }
            }
            if (!empty($inlineStyles['font-size'])) {
                $fontSize = $this->cssFontSizeToHalfPoints($inlineStyles['font-size']);
                if ($fontSize) {
                    $newStyles['fontSize'] = $fontSize;
                }
            }

            if (!empty($inlineStyles['font-family'])) {
                $fontFamily = trim(explode(',', $inlineStyles['font-family'])[0], " '\"");
                if ($fontFamily !== '') {
                    $newStyles['fontFamily'] = $fontFamily;
                }
            }
        }

        switch ($tagName) {
            case 'p':
            case 'div':
            case 'blockquote':
            case 'center':
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $paragraphXml = '';
                foreach ($node->childNodes as $child) {
                    $paragraphXml .= $this->processNode($child, $newStyles);
                }

                if (trim(strip_tags($paragraphXml)) === '' && strpos($paragraphXml, '<w:r') === false) {
                    return '<w:p>' . $this->processParagraphStyle($node) . '</w:p>';
                }

                return '<w:p>' . $this->processParagraphStyle($node) . $paragraphXml . '</w:p>';

            case 'span':
            case 'font':
            case 'code':
            case 'pre':
                foreach ($node->childNodes as $child) {
                    $output .= $this->processNode($child, $newStyles);
                }
                return $output;

            case 'sub':
            case 'sup':
            case 'strong':
            case 'b':
            case 'em':
            case 'i':
            case 'u':
            case 's':
            case 'strike':
                foreach ($node->childNodes as $child) {
                    $output .= $this->processNode($child, $newStyles);
                }
                return $output;

            case 'br':
                return '<w:r><w:br/></w:r>';

            case 'hr':
                return '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="auto"/></w:pBdr></w:pPr></w:p>';

            case 'ul':
            case 'ol':
                foreach ($node->childNodes as $child) {
                    if ($child instanceof \DOMElement && strtolower($child->nodeName) === 'li') {
                        $output .= $this->processListItem($child, $tagName === 'ol');
                    }
                }
                return $output;

            case 'li':
                return $this->processListItem($node, false);
            case 'a':
                $href = '';
                if ($node instanceof \DOMElement && $node->hasAttribute('href')) {
                    $href = trim($node->getAttribute('href'));
                }

                foreach ($node->childNodes as $child) {
                    $output .= $this->processNode($child, array_merge($newStyles, [
                        'underline' => true,
                        'color' => '0563C1',
                    ]));
                }

                if ($href !== '' && $output !== '') {
                    return $this->createHyperlinkXml($href, $output);
                }

                return $output;

            case 'table':
                return $this->processTable($node);

            case 'thead':
            case 'tbody':
            case 'tfoot':
            case 'tr':
            case 'td':
            case 'th':
                // estos los maneja processTable / processTableRow
                return '';

            case 'img':
                $src = $node->getAttribute('src');
                if ($src) {
                    $savedPath = $this->saveImageToTemp($src);
                    if ($savedPath) {
                        $token = 'img_token_' . uniqid();
                        $width = $node->getAttribute('width') ?: null;
                        $height = $node->getAttribute('height') ?: null;

                        if ((!$width || !$height) && file_exists($savedPath)) {
                            $imageInfo = @getimagesize($savedPath);
                            if ($imageInfo) {
                                $width = $width ?: $imageInfo[0];
                                $height = $height ?: $imageInfo[1];
                            }
                        }

                        $inTable = false;
                        $curr = $node->parentNode;
                        while ($curr instanceof \DOMNode) {
                            if ($curr instanceof \DOMElement && in_array(strtolower($curr->tagName), ['td', 'th'], true)) {
                                $inTable = true;
                                break;
                            }
                            $curr = $curr->parentNode;
                        }

                        $maxAllowedWidth = $inTable ? 120 : 550;

                        if ($width && $width > $maxAllowedWidth) {
                            $ratio = $maxAllowedWidth / $width;
                            $width = $maxAllowedWidth;
                            $height = $height ? round($height * $ratio) : null;
                        }

                        $this->pendingImages[$token] = [
                            'path' => $savedPath,
                            'width' => $width,
                            'height' => $height
                        ];

                        return '<w:r><w:t>${' . $token . '}</w:t></w:r>';
                    }
                }
                return '';

            default:
                foreach ($node->childNodes as $child) {
                    $output .= $this->processNode($child, $newStyles);
                }
                return $output;
        }
    }

    /**
     * Guarda imágenes (Base64 o URL) en disco temporal.
     * @param string $src Fuente de la imagen (URL, ruta local o Base64 Data URI).
     * @return string|bool Ruta completa del archivo temporal o false si falla.
     */
    private function saveImageToTemp($src)
    {
        $content = null;
        $extension = 'jpg';

        // Caso 1: Base64
        if (preg_match('/^data:image\/(\w+);base64,/', $src, $matches)) {
            $extension = $matches[1];
            $base64_string = substr($src, strpos($src, ',') + 1);
            $content = base64_decode($base64_string);
        }
        // Caso 2: URL o Ruta local (opcional, cuidado con timeouts)
        elseif (filter_var($src, FILTER_VALIDATE_URL) || file_exists($src)) {
            $content = @file_get_contents($src);
            $ext = pathinfo($src, PATHINFO_EXTENSION);
            if ($ext) $extension = $ext;
        }

        if ($content === false || $content === null) {
            return false;
        }

        $filename = 'img_' . uniqid() . '.' . $extension;
        $fullpath = $this->tempImagesDir . '/' . $filename;
        file_put_contents($fullpath, $content);

        return $fullpath;
    }

    /**
     * Genera el XML para un 'Run' (<w:r>) con texto y estilos.
     * @param string $text El texto a insertar.
     * @param array $styles Array de estilos a aplicar (bold, italic, underline).
     * @return string XML del Run.
     */
    private function createRunXml($text, $styles)
    {
        if ($text === '') {
            return '';
        }

        $xml = '<w:r>';

        if (!empty($styles)) {
            $xml .= '<w:rPr>';

            if (!empty($styles['bold'])) {
                $xml .= '<w:b/>';
            }

            if (!empty($styles['italic'])) {
                $xml .= '<w:i/>';
            }

            if (!empty($styles['underline'])) {
                $xml .= '<w:u w:val="single"/>';
            }

            if (!empty($styles['strike'])) {
                $xml .= '<w:strike/>';
            }

            if (!empty($styles['sub'])) {
                $xml .= '<w:vertAlign w:val="subscript"/>';
            }

            if (!empty($styles['sup'])) {
                $xml .= '<w:vertAlign w:val="superscript"/>';
            }

            if (!empty($styles['color'])) {
                $xml .= '<w:color w:val="' . $styles['color'] . '"/>';
            }

            if (!empty($styles['bgColor'])) {
                $xml .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $styles['bgColor'] . '"/>';
            }
            if (!empty($styles['fontSize'])) {
                $xml .= '<w:sz w:val="' . (int)$styles['fontSize'] . '"/>';
                $xml .= '<w:szCs w:val="' . (int)$styles['fontSize'] . '"/>';
            }

            if (!empty($styles['fontFamily'])) {
                $font = htmlspecialchars($styles['fontFamily'], ENT_XML1, 'UTF-8');
                $xml .= '<w:rFonts w:ascii="' . $font . '" w:hAnsi="' . $font . '" w:cs="' . $font . '"/>';
            }

            $xml .= '</w:rPr>';
        }

        $xml .= '<w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1, 'UTF-8') . '</w:t>';
        $xml .= '</w:r>';

        return $xml;
    }

    /**
     * Procesa los estilos de párrafo (alineación y estilo de encabezado) de un nodo DOM.
     * @param \DOMNode $node El nodo DOM (usualmente <p>, <div> o <h1>-<h7>).
     * @return string XML de las propiedades de párrafo (<w:pPr>) o cadena vacía.
     */
    private function processParagraphStyle(\DOMNode $node)
    {
        if (!$node instanceof \DOMElement) {
            return '';
        }

        $pPrXml = '';
        $tagName = strtolower($node->nodeName);

        $headingStyles = [
            'h1' => 'Heading1',
            'h2' => 'Heading2',
            'h3' => 'Heading3',
            'h4' => 'Heading4',
            'h5' => 'Heading5',
            'h6' => 'Heading6',
        ];

        if (isset($headingStyles[$tagName])) {
            $pPrXml .= '<w:pStyle w:val="' . $headingStyles[$tagName] . '"/>';
        }

        $align = '';
        $styleMap = [];

        if ($node->hasAttribute('style')) {
            $styleMap = $this->parseStyleAttribute($node->getAttribute('style'));
        }

        if ($node->hasAttribute('align')) {
            $align = strtolower(trim($node->getAttribute('align')));
        } elseif (!empty($styleMap['text-align'])) {
            $align = strtolower(trim($styleMap['text-align']));
        } elseif ($tagName === 'center') {
            $align = 'center';
        }

        if ($align !== '') {
            // Word no usa justify, usa both
            if ($align === 'justify') {
                $align = 'both';
            }

            if (in_array($align, ['left', 'right', 'center', 'both'], true)) {
                $pPrXml .= '<w:jc w:val="' . $align . '"/>';
            }
        }

        if (!empty($styleMap['margin-left'])) {
            $leftTwips = $this->cssSizeToTwip($styleMap['margin-left']);
            if ($leftTwips > 0) {
                $pPrXml .= '<w:ind w:left="' . $leftTwips . '"/>';
            }
        }

        if (!empty($styleMap['line-height'])) {
            $lineData = $this->cssLineHeightToWord($styleMap['line-height']);
            if (!empty($lineData['line'])) {
                $pPrXml .= '<w:spacing w:line="' . $lineData['line'] . '" w:lineRule="' . $lineData['rule'] . '"/>';
            }
        }

        return $pPrXml ? '<w:pPr>' . $pPrXml . '</w:pPr>' : '';
    }

    /**
     * Procesa un elemento de lista (<li>) y genera el WordML.
     * Nota: Implementación básica de viñetas/numeración.
     * @param \DOMNode $liNode El nodo <li>.
     * @param bool $isOrdered True si es una lista ordenada (<ol>), false si es no ordenada (<ul>).
     * @return string XML del párrafo de la lista.
     */
    private function processListItem(\DOMNode $liNode, $isOrdered)
    {
        $content = '';
        $align = 'left';

        if ($liNode instanceof \DOMElement && $liNode->hasAttribute('style')) {
            $styleMap = $this->parseStyleAttribute($liNode->getAttribute('style'));
            if (!empty($styleMap['text-align'])) {
                $align = strtolower(trim($styleMap['text-align']));
            }
        }

        foreach ($liNode->childNodes as $child) {
            if ($child instanceof \DOMElement && strtolower($child->nodeName) === 'p') {

                // Si el <p> dentro del <li> tiene style="text-align:justify"
                if ($child->hasAttribute('style')) {
                    $styleMap = $this->parseStyleAttribute($child->getAttribute('style'));
                    if (!empty($styleMap['text-align'])) {
                        $align = strtolower(trim($styleMap['text-align']));
                    }
                }

                foreach ($child->childNodes as $pChild) {
                    $content .= $this->processNode($pChild);
                }
            } else {
                $content .= $this->processNode($child);
            }
        }

        if ($align === 'justify') {
            $align = 'both';
        }

        if (!in_array($align, ['left', 'right', 'center', 'both'], true)) {
            $align = 'left';
        }

        $bullet = $isOrdered ? '1. ' : '• ';

        $xml  = '<w:p>';
        $xml .= '<w:pPr>';
        $xml .= '<w:ind w:left="720" w:hanging="360"/>';
        $xml .= '<w:spacing w:after="0"/>';
        $xml .= '<w:jc w:val="' . $align . '"/>';
        $xml .= '</w:pPr>';
        $xml .= '<w:r><w:t xml:space="preserve">' . $bullet . '</w:t></w:r>';
        $xml .= $content;
        $xml .= '</w:p>';

        return $xml;
    }

    /**
     * Procesa la tabla (<table>) y genera el WordML.
     * @param \DOMNode $tableNode El nodo <table>.
     * @return string XML de la tabla (<w:tbl>).
     */
    private function processTable(\DOMNode $tableNode)
    {
        $tblPr = '';
        $styleMap = [];

        if ($tableNode instanceof \DOMElement && $tableNode->hasAttribute('style')) {
            $styleMap = $this->parseStyleAttribute($tableNode->getAttribute('style'));
        }

        $htmlBorder = null;
        if ($tableNode instanceof \DOMElement && $tableNode->hasAttribute('border')) {
            $htmlBorder = $tableNode->getAttribute('border');
        }

        // ancho
        if (!empty($styleMap['width'])) {
            if (strpos($styleMap['width'], '%') !== false) {
                $percent = (float) str_replace('%', '', $styleMap['width']);
                $pct = (int) round($percent * 50); // Word pct = porcentaje * 50
                $tblPr .= '<w:tblW w:w="' . $pct . '" w:type="pct"/>';
            } else {
                $widthTwip = $this->cssSizeToTwip($styleMap['width']);
                $tblPr .= $widthTwip > 0
                    ? '<w:tblW w:w="' . $widthTwip . '" w:type="dxa"/>'
                    : '<w:tblW w:w="5000" w:type="pct"/>';
            }
        } else {
            $tblPr .= '<w:tblW w:w="5000" w:type="pct"/>';
        }

        $tblPr .= '<w:tblLayout w:val="fixed"/>';

        // shading de tabla
        $tblPr .= $this->buildTableShadingXml($styleMap);

        // borde tabla
        $tableBorder = $this->resolveCssBorder($styleMap, $htmlBorder);

        if ($tableBorder) {
            $tblPr .= '<w:tblBorders>'
                . '<w:top w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '<w:left w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '<w:bottom w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '<w:right w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '<w:insideH w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '<w:insideV w:val="' . $tableBorder['val'] . '" w:sz="' . $tableBorder['sz'] . '" w:color="' . $tableBorder['color'] . '"/>'
                . '</w:tblBorders>';
        } else {
            $tblPr .= '<w:tblBorders>
                <w:top w:val="single" w:sz="4" w:color="000000"/>
                <w:left w:val="single" w:sz="4" w:color="000000"/>
                <w:bottom w:val="single" w:sz="4" w:color="000000"/>
                <w:right w:val="single" w:sz="4" w:color="000000"/>
                <w:insideH w:val="single" w:sz="4" w:color="000000"/>
                <w:insideV w:val="single" w:sz="4" w:color="000000"/>
            </w:tblBorders>';
        }

        $xml = '<w:tbl><w:tblPr>' . $tblPr . '</w:tblPr>';

        foreach ($tableNode->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if ($tag === 'tr') {
                $xml .= $this->processTableRow($child, $styleMap, $tableBorder);
            } elseif (in_array($tag, ['thead', 'tbody', 'tfoot'], true)) {
                foreach ($child->childNodes as $row) {
                    if ($row instanceof \DOMElement && strtolower($row->nodeName) === 'tr') {
                        $xml .= $this->processTableRow($row, $styleMap, $tableBorder);
                    }
                }
            }
        }

        $xml .= '</w:tbl>';

        return $xml;
    }

    /**
     * Procesa una fila de tabla (<tr>) y genera el WordML.
     * @param \DOMNode $tr El nodo <tr>.
     * @return string XML de la fila (<w:tr>).
     */
    private function processTableRow(\DOMNode $tr, array $tableStyles = [], ?array $tableBorder = null)
    {
        $xml = '<w:tr>';

        foreach ($tr->childNodes as $td) {
            if (!$td instanceof \DOMElement) {
                continue;
            }

            $cellTag = strtolower($td->nodeName);
            if (!in_array($cellTag, ['td', 'th'], true)) {
                continue;
            }

            $styles = [];
            if ($td->hasAttribute('style')) {
                $styles = $this->parseStyleAttribute($td->getAttribute('style'));
            }

            // heredar fondo desde la tabla si la celda no tiene
            if (empty($styles['background-color']) && !empty($tableStyles['background-color'])) {
                $styles['background-color'] = $tableStyles['background-color'];
            }

            $tcPr = '<w:tcW w:w="0" w:type="auto"/>';

            // fondo celda
            if (!empty($styles['background-color'])) {
                $bgColor = $this->normalizeColor($styles['background-color']);
                if ($bgColor) {
                    $tcPr .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $bgColor . '"/>';
                }
            }

            // ancho
            if (!empty($styles['width'])) {
                if (strpos($styles['width'], '%') !== false) {
                    $percent = (float) str_replace('%', '', $styles['width']);
                    $pct = (int) round($percent * 50);
                    $tcPr = '<w:tcW w:w="' . $pct . '" w:type="pct"/>' . substr($tcPr, strlen('<w:tcW w:w="0" w:type="auto"/>'));
                } else {
                    $widthTwip = $this->cssSizeToTwip($styles['width']);
                    if ($widthTwip > 0) {
                        $tcPr = '<w:tcW w:w="' . $widthTwip . '" w:type="dxa"/>' . substr($tcPr, strlen('<w:tcW w:w="0" w:type="auto"/>'));
                    }
                }
            }

            // bordes
            $tcPr .= $this->buildCellBordersXml($styles, $tableBorder);

            // alineación vertical
            if (!empty($styles['vertical-align'])) {
                $vAlign = strtolower(trim($styles['vertical-align']));
                $map = [
                    'top' => 'top',
                    'middle' => 'center',
                    'center' => 'center',
                    'bottom' => 'bottom',
                ];
                if (isset($map[$vAlign])) {
                    $tcPr .= '<w:vAlign w:val="' . $map[$vAlign] . '"/>';
                }
            }

            $xml .= '<w:tc><w:tcPr>' . $tcPr . '</w:tcPr>';

            $cellContent = '';
            $hasParagraph = false;
            $hasImage = false;
            $cellAlign = '';

            if (!empty($styles['text-align'])) {
                $cellAlign = strtolower(trim($styles['text-align']));
                if ($cellAlign === 'justify') {
                    $cellAlign = 'both';
                }
                if (!in_array($cellAlign, ['left', 'right', 'center', 'both'], true)) {
                    $cellAlign = '';
                }
            }

            foreach ($td->childNodes as $child) {
                if ($child instanceof \DOMElement && strtolower($child->nodeName) === 'img') {
                    $hasImage = true;
                }

                $processed = $this->processNode($child);

                if (strpos($processed, '<w:p') !== false) {
                    $hasParagraph = true;
                }

                $cellContent .= $processed;
            }

            $trimmedContent = trim($cellContent);

            if ($trimmedContent === '') {
                $xml .= '<w:p/>';
            } elseif ($hasParagraph) {
                $xml .= $trimmedContent;
            } else {
                $alignment = '';
                if ($cellAlign !== '') {
                    $alignment = '<w:jc w:val="' . $cellAlign . '"/>';
                } elseif ($hasImage) {
                    $alignment = '<w:jc w:val="center"/>';
                }

                $xml .= '<w:p><w:pPr>' . $alignment . '</w:pPr>' . $trimmedContent . '</w:p>';
            }

            $xml .= '</w:tc>';
        }

        $xml .= '</w:tr>';

        return $xml;
    }

    /**
     * Inserta el XML convertido en la parte principal del documento.
     * @param string $variableName Nombre de la variable de plantilla.
     * @param string $xmlContent Contenido WordML a insertar.
     * @return void
     */
    private function insertXmlIntoDocument($variableName, $xmlContent)
    {
        $search = '${' . $variableName . '}';

        // MAIN
        if (property_exists($this, 'tempDocumentMainPart') && is_string($this->tempDocumentMainPart)) {
            $this->tempDocumentMainPart = $this->replaceVariableInPart(
                $this->tempDocumentMainPart,
                $search,
                $xmlContent
            );
        }

        // HEADERS
        if (property_exists($this, 'tempDocumentHeaders') && is_array($this->tempDocumentHeaders)) {
            foreach ($this->tempDocumentHeaders as $index => $headerXml) {
                $this->tempDocumentHeaders[$index] = $this->replaceVariableInPart(
                    $headerXml,
                    $search,
                    $xmlContent
                );
            }
        }

        // FOOTERS
        if (property_exists($this, 'tempDocumentFooters') && is_array($this->tempDocumentFooters)) {
            foreach ($this->tempDocumentFooters as $index => $footerXml) {
                $this->tempDocumentFooters[$index] = $this->replaceVariableInPart(
                    $footerXml,
                    $search,
                    $xmlContent
                );
            }
        }
    }

    /**
     * Reemplaza la variable de plantilla con el contenido XML.
     * Utiliza la técnica de 'romper' el párrafo existente para insertar 
     * contenido de bloque, evitando la truncación del texto circundante.
     * @param string $content Contenido XML del documento (document.xml).
     * @param string $search Variable de búsqueda completa (ej: ${variable}).
     * @param string $replaceXml Contenido WordML para reemplazar la variable.
     * @return string Contenido actualizado.
     */
    private function replaceVariableInPart($content, $search, $replaceXml)
    {
        return str_replace($search, '</w:t></w:r></w:p>' . $replaceXml . '<w:p><w:r><w:t>', $content);
    }

    /**
     * Reemplaza un bloque de macro con el marcado HTML dado.
     *
     * @deprecated Esta función utiliza el método antiguo de `Html::addHtml` y no maneja las imágenes de manera nativa. 
     * Se recomienda usar `setHtmlValue`.
     * @param string $search El nombre de la macro (variable).
     * @param string $markup El marcado HTML como una cadena.
     * @return void
     */
    public function setHtmlBlockValue($search, $markup)
    {
        // Create a dummy container element for the content.
        $wrapper = new TextBox();

        // Parse the given HTML markup and add it as child elements
        // to the container.
        Html::addHtml($wrapper, $markup);

        // Render the child elements of the container.
        $xmlWriter = new XMLWriter();
        $containerWriter = new Container($xmlWriter, $wrapper, false);
        $containerWriter->write();

        // Replace the macro parent block with the rendered contents.
        $this->replaceXmlBlock($search, $xmlWriter->getData(), 'w:p');
    }

    public function debugSetHtmlValue($variableName, $htmlContent)
    {
        try {
            error_log("=== DEBUG setHtmlValue ===");
            error_log("Variable solicitada: $variableName");
            error_log("HTML length: " . strlen($htmlContent));

            // ANÁLISIS DEL DOCUMENTO
            if (property_exists($this, 'tempDocumentMainPart')) {
                error_log("--- ANÁLISIS DEL DOCUMENTO ---");

                // Buscar variables en formato ${...}
                preg_match_all('/\$\{([^}]+)\}/', $this->tempDocumentMainPart, $matches);
                if (!empty($matches[1])) {
                    error_log("Variables encontradas en el documento:");
                    foreach ($matches[1] as $var) {
                        // IMPORTANTE: Escapar el $ con comillas simples o concatenación
                        error_log("  - \${" . $var . "}");
                    }
                } else {
                    error_log("NO SE ENCONTRARON VARIABLES EN EL DOCUMENTO");
                }

                // Verificar si la variable específica existe
                $search = '${' . $variableName . '}';
                $found = strpos($this->tempDocumentMainPart, $search) !== false;
                error_log("Variable \${" . $variableName . "} encontrada: " . ($found ? 'SI' : 'NO'));

                // Buscar variantes de la variable (espacios, fragmentación)
                $variants = [
                    '${ ' . $variableName . ' }',
                    '${ ' . $variableName . '}',
                    '${' . $variableName . ' }',
                ];

                foreach ($variants as $variant) {
                    if (strpos($this->tempDocumentMainPart, $variant) !== false) {
                        error_log("ENCONTRADA VARIANTE: $variant");
                    }
                }

                // Buscar fragmentación de la variable
                $pattern = preg_quote($variableName, '/');
                if (preg_match('/<w:t[^>]*>[^<]*\$[^<]*<\/w:t>/', $this->tempDocumentMainPart, $fragmentMatches)) {
                    error_log("POSIBLE FRAGMENTACIÓN DETECTADA:");
                    error_log("  " . $fragmentMatches[0]);
                }
            } else {
                error_log("ERROR CRÍTICO: tempDocumentMainPart no existe");
                return;
            }

            $this->pendingImages = [];

            // ANÁLISIS DEL HTML
            error_log("=== ANÁLISIS DEL HTML ===");
            error_log("HTML original length: " . strlen($htmlContent));
            error_log("HTML original (primeros 1000 chars): " . substr($htmlContent, 0, 1000));

            // Contar etiquetas en el HTML original
            $tagCounts = [];
            preg_match_all('/<(\w+)/', $htmlContent, $tagMatches);
            if (!empty($tagMatches[1])) {
                foreach ($tagMatches[1] as $tag) {
                    $tagCounts[$tag] = ($tagCounts[$tag] ?? 0) + 1;
                }
                arsort($tagCounts);
                error_log("Etiquetas más frecuentes en HTML original:");
                $count = 0;
                foreach ($tagCounts as $tag => $freq) {
                    if ($count++ >= 10) break;
                    error_log("  $tag: $freq veces");
                }
            }

            $htmlContent = self::stripOfficeParagraphTags($htmlContent);
            error_log("HTML después de stripOfficeParagraphTags length: " . strlen($htmlContent));

            $htmlContent = self::sanitizeHtml($htmlContent);
            error_log("HTML saneado length: " . strlen($htmlContent));
            error_log("HTML saneado (primeros 1000 chars): " . substr($htmlContent, 0, 1000));

            // CONVERSIÓN A XML
            $xmlContent = $this->convertHtmlToWordML($htmlContent);
            error_log("=== ANÁLISIS DEL XML ===");
            error_log("XML generado length: " . strlen($xmlContent));
            error_log("XML preview (primeros 1000 chars): " . substr($xmlContent, 0, 1000));

            // Contar párrafos generados
            $pCount = substr_count($xmlContent, '<w:p>');
            $rCount = substr_count($xmlContent, '<w:r>');
            $tblCount = substr_count($xmlContent, '<w:tbl>');
            error_log("Elementos generados: $pCount párrafos, $rCount runs, $tblCount tablas");

            $this->insertXmlIntoDocument($variableName, $xmlContent);

            error_log("Imágenes pendientes: " . count($this->pendingImages));

            foreach ($this->pendingImages as $token => $imageData) {
                error_log("Procesando imagen: $token");
                $this->setImageValue($token, $imageData);
            }

            error_log("=== FIN DEBUG ===");
        } catch (\Throwable $e) {
            error_log('ERROR en setHtmlValue: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            parent::setValue($variableName, strip_tags($htmlContent));
        }
    }

    /**
     * Lista todas las variables disponibles en el documento
     * @return array Array de nombres de variables encontradas
     */
    public function getAvailableVariables()
    {
        $variables = [];

        if (property_exists($this, 'tempDocumentMainPart')) {
            preg_match_all('/\$\{([^}]+)\}/', $this->tempDocumentMainPart, $matches);
            if (!empty($matches[1])) {
                $variables = $matches[1];
            }
        }

        return $variables;
    }

    /**
     * Método auxiliar para corregir fragmentación de variables antes de procesar
     */
    private function fixFragmentedVariables($content)
    {
        // Patrón para encontrar ${...} que puede estar fragmentado entre múltiples <w:t>
        $pattern = '/(<w:r[^>]*>(?:<w:rPr[^>]*>.*?<\/w:rPr>)?<w:t[^>]*>)([^<]*\$\{)([^}]*?)(\}[^<]*)(<\/w:t><\/w:r>)/s';

        // Buscar fragmentación más compleja
        $content = preg_replace_callback(
            '/<w:t[^>]*>([^<]*\$[^<]*)<\/w:t>(<w:r[^>]*><w:t[^>]*>[^<]*<\/w:t><\/w:r>)*<w:r[^>]*><w:t[^>]*>([^<]*\}[^<]*)<\/w:t>/s',
            function ($matches) {
                // Extraer todo el texto
                $fullText = strip_tags($matches[0]);
                // Reconstruir con un solo <w:t>
                return '<w:t>' . htmlspecialchars($fullText, ENT_XML1) . '</w:t>';
            },
            $content
        );

        return $content;
    }

    public function testTemplate()
    {
        error_log("=== TEST DE PLANTILLA ===");

        $variables = $this->getAvailableVariables();

        if (empty($variables)) {
            error_log("NO SE ENCONTRARON VARIABLES EN LA PLANTILLA");
            error_log("Verifica que tu archivo Word contiene variables en formato \${nombre}");
        } else {
            error_log("Variables encontradas: " . count($variables));
            foreach ($variables as $var) {
                error_log("  - \${" . $var . "}");  // ← Escapar el $
            }
        }

        error_log("=== FIN TEST ===");

        return $variables;
    }

    /**
     * Método principal: Aplica la marca de agua INMEDIATAMENTE
     * No requiere override de save/saveAs
     */
    public function setWatermark($text = "CONFIDENCIAL", $color = "d0021b", $opacity = 0.2, $fontSize = 72)
    {
        error_log("=== APLICANDO MARCA DE AGUA ===");
        error_log("Texto: $text | Color: #$color | Opacidad: $opacity | Fuente: {$fontSize}pt");

        try {
            // Generar XML
            $watermarkXml = $this->generateWatermarkXmlFinal($text, $color, $opacity, $fontSize);

            // Aplicar en document.xml (siempre funciona)
            $result1 = $this->applyWatermarkToDocument($watermarkXml);
            error_log("Document.xml: " . ($result1 ? "Si" : "No"));

            // Intentar aplicar en header (puede fallar si hay problemas de ZIP)
            $result2 = $this->applyWatermarkToHeaderImmediate($watermarkXml);
            error_log("Header.xml: " . ($result2 ? "Si" : "No"));

            error_log("=== MARCA DE AGUA APLICADA ===");

            return $result1 || $result2;
        } catch (\Throwable $e) {
            error_log("Error al aplicar marca: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Genera el XML de la marca de agua optimizado
     */
    private function generateWatermarkXmlFinal($text, $color, $opacity, $fontSize)
    {
        $repeatedText = htmlspecialchars(
            str_repeat($text . "   ", 5),
            ENT_XML1,
            'UTF-8'
        );

        $wordOpacity = round($opacity * 65536);

        return <<<XML
        <w:p>
            <w:pPr>
                <w:pStyle w:val="Header"/>
            </w:pPr>
            <w:r>
                <w:rPr>
                    <w:noProof/>
                </w:rPr>
                <w:pict>
                    <v:shapetype id="_x0000_t136" coordsize="21600,21600" o:spt="136" adj="10800" path="m@7,l@8,m@5,21600l@6,21600e">
                        <v:f eqn="sum #0 0 10800"/>
                        <v:f eqn="prod #0 2 1"/>
                        <v:f eqn="sum 21600 0 @1"/>
                        <v:f eqn="sum 0 0 @2"/>
                        <v:f eqn="sum 21600 0 @3"/>
                        <v:f eqn="if @0 @3 0"/>
                        <v:f eqn="if @0 21600 @1"/>
                        <v:f eqn="if @0 0 @2"/>
                        <v:f eqn="if @0 @4 21600"/>
                        <v:f eqn="mid @5 @6"/>
                        <v:f eqn="mid @8 @5"/>
                        <v:f eqn="mid @7 @8"/>
                        <v:f eqn="mid @6 @7"/>
                        <v:f eqn="sum @6 0 @5"/>
                        <v:path textpathok="t" o:connecttype="custom" o:connectlocs="@9,0;@10,10800;@11,21600;@12,10800" o:connectangles="270,180,90,0"/>
                        <v:textpath on="t" fitshape="t"/>
                        <v:handles>
                            <v:h position="#0,bottomRight" xrange="6629,14971"/>
                        </v:handles>
                        <o:lock v:ext="edit" text="t" shapetype="t"/>
                    </v:shapetype>
                    <v:shape 
                        id="PowerPlusWaterMarkObject" 
                        o:spid="_x0000_s2050" 
                        type="#_x0000_t136" 
                        style="position:absolute;
                            width:800pt;
                            height:600pt;
                            rotation:315;
                            z-index:-251654144;
                            mso-position-horizontal:center;
                            mso-position-horizontal-relative:page;
                            mso-position-vertical:center;
                            mso-position-vertical-relative:page;
                            mso-wrap-style:none"  
                        o:allowincell="f"
                        o:allowoverlap="t"
                        fillcolor="#{$color}" 
                        strokecolor="#{$color}"
                        stroked="f">
                        <v:fill opacity="{$wordOpacity}f" color="#{$color}"/>
                        <v:textpath style="font-family:'Arial';font-size:{$fontSize}pt;font-weight:bold;v-text-kern:t" string="{$repeatedText}"/>
                        <w10:wrap type="none"/>
                        <w10:anchorlock/>
                    </v:shape>
                </w:pict>
            </w:r>
        </w:p>

        XML;
    }

    /**
     * Aplica marca de agua directamente al document.xml
     */
    private function applyWatermarkToDocument($watermarkXml)
    {
        if (!property_exists($this, 'tempDocumentMainPart')) {
            error_log("No hay acceso a tempDocumentMainPart");
            return false;
        }

        // Limpiar marcas anteriores
        $this->tempDocumentMainPart = preg_replace(
            '/<w:p>\s*<w:pPr>.*?<\/w:pPr>\s*<w:r>.*?PowerPlusWaterMarkObject.*?<\/w:r>\s*<\/w:p>/s',
            '',
            $this->tempDocumentMainPart
        );

        // Insertar nueva marca DESPUÉS de <w:body>
        $pattern = '/(<w:body[^>]*>)(\s*)(<w:p)/';
        $replacement = '$1$2' . $watermarkXml . '$3';

        $this->tempDocumentMainPart = preg_replace(
            $pattern,
            $replacement,
            $this->tempDocumentMainPart,
            1
        );

        // Verificar que se insertó
        $hasWatermark = strpos($this->tempDocumentMainPart, 'PowerPlusWaterMarkObject') !== false;

        if ($hasWatermark) {
            error_log("Marca insertada en document.xml");
        } else {
            error_log("No se pudo insertar marca en document.xml");
        }

        return $hasWatermark;
    }

    /**
     * Aplica marca de agua directamente al header (inmediato)
     */
    private function applyWatermarkToHeaderImmediate($watermarkXml)
    {
        if (!property_exists($this, 'zipClass')) {
            error_log("No hay acceso a zipClass");
            return false;
        }

        try {
            $zip = $this->zipClass;
            $headerFile = 'word/header1.xml';
            $headerContent = $zip->getFromName($headerFile);

            if ($headerContent === false) {
                error_log("No se pudo leer header1.xml");
                return false;
            }

            // Limpiar marcas anteriores
            $headerContent = preg_replace(
                '/<w:p>\s*<w:pPr>.*?<\/w:pPr>\s*<w:r>.*?PowerPlusWaterMarkObject.*?<\/w:r>\s*<\/w:p>/s',
                '',
                $headerContent
            );

            // Insertar nueva marca DESPUÉS de <w:hdr>
            $pattern = '/(<w:hdr[^>]*>)/';
            $replacement = '$1' . PHP_EOL . $watermarkXml;
            $headerContent = preg_replace($pattern, $replacement, $headerContent, 1);

            // Verificar que se insertó
            if (strpos($headerContent, 'PowerPlusWaterMarkObject') === false) {
                error_log("No se pudo insertar marca en header");
                return false;
            }

            // Guardar en ZIP
            $zip->deleteName($headerFile);
            $result = $zip->addFromString($headerFile, $headerContent);

            if ($result) {
                error_log("Marca guardada en header1.xml");
            } else {
                error_log("Error al guardar header en ZIP");
            }

            return $result;
        } catch (\Throwable $e) {
            error_log("Error en header: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Método alternativo: Aplicar marca directamente al document.xml
     * (no requiere header)
     */
    public function setWatermarkInDocument($text = "CONFIDENCIAL", $color = "d0021b", $opacity = 0.2, $fontSize = 72)
    {
        error_log("=== MARCA EN DOCUMENTO ===");

        $watermarkXml = $this->generateWatermarkXmlFinal($text, $color, $opacity, $fontSize);
        $result = $this->applyWatermarkToDocument($watermarkXml);

        error_log("Resultado: " . ($result ? "OK marca de agua" : "FALLO marca de agua"));

        return $result;
    }

    /**
     * Método combinado: Intenta ambos métodos
     */
    public function setWatermarkComplete($text = "CONFIDENCIAL", $color = "d0021b", $opacity = 0.2, $fontSize = 72)
    {
        // Simplemente llama al método principal que ya aplica en ambos lugares
        return $this->setWatermark($text, $color, $opacity, $fontSize);
    }

    /**
     * Verifica si hay marca de agua configurada
     */
    public function verifyWatermark()
    {
        error_log("=== VERIFICACIÓN DE MARCA ===");

        $found = false;

        // Verificar en document.xml
        if (property_exists($this, 'tempDocumentMainPart')) {
            $inDoc = strpos($this->tempDocumentMainPart, 'PowerPlusWaterMarkObject') !== false;
            error_log("En document.xml: " . ($inDoc ? "SÍ" : "NO"));
            $found = $found || $inDoc;
        }

        // Verificar en header
        if (property_exists($this, 'zipClass')) {
            $zip = $this->zipClass;
            $headerContent = $zip->getFromName('word/header1.xml');

            if ($headerContent !== false) {
                $inHeader = strpos($headerContent, 'PowerPlusWaterMarkObject') !== false;
                error_log("En header1.xml: " . ($inHeader ? "SÍ" : "NO"));
                $found = $found || $inHeader;
            }
        }

        error_log("=== RESULTADO: " . ($found ? "MARCA PRESENTE" : "SIN MARCA") . " ===");

        return $found;
    }

    private function parseStyleAttribute(string $style): array
    {
        $styles = [];

        foreach (explode(';', $style) as $rule) {

            if (strpos($rule, ':') === false) {
                continue;
            }

            [$property, $value] = explode(':', $rule, 2);

            $property = strtolower(trim($property));
            $value = trim($value);

            if ($property !== '') {
                $styles[$property] = $value;
            }
        }

        return $styles;
    }

    private function normalizeColor(?string $color): ?string
    {
        if (!$color) {
            return null;
        }

        $color = trim($color);

        if (preg_match('/^#([0-9a-fA-F]{6})$/', $color, $m)) {
            return strtoupper($m[1]);
        }

        if (preg_match('/^#([0-9a-fA-F]{3})$/', $color, $m)) {
            $hex = strtoupper($m[1]);
            return $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/rgb\s*\(\s*(\d+),\s*(\d+),\s*(\d+)\)/', $color, $m)) {
            return sprintf('%02X%02X%02X', $m[1], $m[2], $m[3]);
        }

        return null;
    }

    private function cssSizeToTwip(string $value): int
    {
        $value = trim(strtolower($value));

        if (preg_match('/^([\d.]+)px$/', $value, $m)) {
            return (int) round($m[1] * 15);
        }

        if (preg_match('/^([\d.]+)pt$/', $value, $m)) {
            return (int) round($m[1] * 20);
        }

        if (preg_match('/^([\d.]+)cm$/', $value, $m)) {
            return (int) round($m[1] * 567);
        }

        if (preg_match('/^([\d.]+)mm$/', $value, $m)) {
            return (int) round($m[1] * 56.7);
        }

        if (preg_match('/^([\d.]+)in$/', $value, $m)) {
            return (int) round($m[1] * 1440);
        }

        return 0;
    }

    private function cssLineHeightToTwip(string $value): int
    {
        $value = trim(strtolower($value));

        if (preg_match('/^([\d.]+)$/', $value, $m)) {
            return (int) round(((float) $m[1]) * 240);
        }

        if (preg_match('/^([\d.]+)px$/', $value, $m)) {
            return (int) round($m[1] * 15);
        }

        if (preg_match('/^([\d.]+)pt$/', $value, $m)) {
            return (int) round($m[1] * 20);
        }

        return 0;
    }

    private function cssBorderToWord(?string $borderValue): ?array
    {
        if (!$borderValue) {
            return null;
        }

        $borderValue = trim(strtolower($borderValue));

        // ejemplos:
        // 1px solid #000
        // 2px dashed rgb(200,0,0)
        if (!preg_match('/(\d+)px\s+(solid|dashed|dotted|double)\s+(.+)/i', $borderValue, $m)) {
            return null;
        }

        $px = (int)$m[1];
        $style = strtolower($m[2]);
        $color = $this->normalizeColor(trim($m[3])) ?: '000000';

        $wordStyleMap = [
            'solid'  => 'single',
            'dashed' => 'dashed',
            'dotted' => 'dotted',
            'double' => 'double',
        ];

        return [
            'val' => $wordStyleMap[$style] ?? 'single',
            'sz' => max(2, $px * 4), // Word usa octavos de punto aprox.
            'color' => $color,
        ];
    }

    private function buildWordBorderXml(array $border): string
    {
        return '<w:top w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>'
            . '<w:left w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>'
            . '<w:bottom w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>'
            . '<w:right w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
    }

    private function buildCellBordersXml(array $styles, ?array $fallbackBorder = null): string
    {
        $xml = '';
        $hasAny = false;

        $sides = [
            'top' => ['border-top', 'border-top-width', 'border-top-style', 'border-top-color'],
            'left' => ['border-left', 'border-left-width', 'border-left-style', 'border-left-color'],
            'bottom' => ['border-bottom', 'border-bottom-width', 'border-bottom-style', 'border-bottom-color'],
            'right' => ['border-right', 'border-right-width', 'border-right-style', 'border-right-color'],
        ];

        foreach ($sides as $wordSide => $keys) {
            [$fullKey, $widthKey, $styleKey, $colorKey] = $keys;

            $border = null;

            if (!empty($styles[$fullKey])) {
                $border = $this->cssBorderToWord($styles[$fullKey]);
            }

            if (!$border) {
                $tmp = [];
                if (!empty($styles[$widthKey])) {
                    $tmp['border-width'] = $styles[$widthKey];
                }
                if (!empty($styles[$styleKey])) {
                    $tmp['border-style'] = $styles[$styleKey];
                }
                if (!empty($styles[$colorKey])) {
                    $tmp['border-color'] = $styles[$colorKey];
                }

                $border = $this->resolveCssBorder($tmp);
            }

            if ($border) {
                $xml .= '<w:' . $wordSide . ' w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
                $hasAny = true;
            }
        }

        // borde general de la celda
        if (!$hasAny) {
            $border = $this->resolveCssBorder($styles);
            if (!$border && $fallbackBorder) {
                $border = $fallbackBorder;
            }

            if ($border) {
                $xml .= '<w:top w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
                $xml .= '<w:left w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
                $xml .= '<w:bottom w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
                $xml .= '<w:right w:val="' . $border['val'] . '" w:sz="' . $border['sz'] . '" w:color="' . $border['color'] . '"/>';
                $hasAny = true;
            }
        }

        return $hasAny ? '<w:tcBorders>' . $xml . '</w:tcBorders>' : '';
    }

    private function resolveCssBorder(array $styles, ?string $htmlBorder = null): ?array
    {
        $widthPx = null;
        $style = null;
        $color = null;

        // Caso shorthand: border: 1px solid #000
        if (!empty($styles['border'])) {
            $parsed = $this->cssBorderToWord($styles['border']);
            if ($parsed) {
                return $parsed;
            }
        }

        // width separado
        if (!empty($styles['border-width']) && preg_match('/(\d+)\s*px/i', $styles['border-width'], $m)) {
            $widthPx = (int)$m[1];
        }

        // style separado
        if (!empty($styles['border-style'])) {
            $style = strtolower(trim($styles['border-style']));
        }

        // color separado
        if (!empty($styles['border-color'])) {
            $color = $this->normalizeColor($styles['border-color']);
        }

        // atributo HTML border="1"
        if (($widthPx === null || $widthPx <= 0) && $htmlBorder !== null && is_numeric($htmlBorder)) {
            $widthPx = (int)$htmlBorder;
        }

        if ($widthPx === null || $widthPx <= 0) {
            return null;
        }

        if (!$style) {
            $style = 'solid';
        }

        if (!$color) {
            $color = '000000';
        }

        $wordStyleMap = [
            'solid'  => 'single',
            'dashed' => 'dashed',
            'dotted' => 'dotted',
            'double' => 'double',
        ];

        return [
            'val' => $wordStyleMap[$style] ?? 'single',
            'sz' => max(2, $widthPx * 4),
            'color' => $color,
        ];
    }

    private function buildTableShadingXml(array $styles): string
    {
        if (!empty($styles['background-color'])) {
            $bg = $this->normalizeColor($styles['background-color']);
            if ($bg) {
                return '<w:shd w:val="clear" w:color="auto" w:fill="' . $bg . '"/>';
            }
        }

        return '';
    }

    private function createHyperlinkXml(string $href, string $innerRuns): string
    {
        $relId = 'rIdHyperlink' . $this->linkCounter++;
        $this->pendingLinks[$relId] = $href;

        return '<w:hyperlink r:id="' . $relId . '" w:history="1">' . $innerRuns . '</w:hyperlink>';
    }

    private function applyPendingHyperlinks(): void
    {
        if (empty($this->pendingLinks)) {
            return;
        }

        if (!property_exists($this, 'zipClass')) {
            error_log('No hay acceso a zipClass para registrar hyperlinks');
            return;
        }

        try {
            $relsPath = 'word/_rels/document.xml.rels';
            $relsXml = $this->zipClass->getFromName($relsPath);

            if ($relsXml === false) {
                error_log('No se pudo leer document.xml.rels');
                return;
            }

            $dom = new \DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = false;
            $dom->loadXML($relsXml);

            $relationships = $dom->documentElement;
            if (!$relationships) {
                error_log('document.xml.rels inválido');
                return;
            }

            foreach ($this->pendingLinks as $relId => $href) {

                $alreadyExists = false;
                foreach ($relationships->getElementsByTagName('Relationship') as $rel) {
                    if ($rel->getAttribute('Id') === $relId) {
                        $alreadyExists = true;
                        break;
                    }
                }

                if ($alreadyExists) {
                    continue;
                }

                $rel = $dom->createElement('Relationship');
                $rel->setAttribute('Id', $relId);
                $rel->setAttribute(
                    'Type',
                    'http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink'
                );
                $rel->setAttribute('Target', $href);
                $rel->setAttribute('TargetMode', 'External');

                $relationships->appendChild($rel);
            }

            $this->zipClass->deleteName($relsPath);
            $this->zipClass->addFromString($relsPath, $dom->saveXML());
        } catch (\Throwable $e) {
            error_log('Error applyPendingHyperlinks: ' . $e->getMessage());
        }
    }

    private function cssFontSizeToHalfPoints(?string $value): ?int
    {
        if (!$value) {
            return null;
        }

        $value = trim(strtolower($value));

        if (preg_match('/^([\d.]+)pt$/', $value, $m)) {
            return (int) round(((float) $m[1]) * 2);
        }

        if (preg_match('/^([\d.]+)px$/', $value, $m)) {
            // 1px ~= 0.75pt
            $pt = ((float) $m[1]) * 0.75;
            return (int) round($pt * 2);
        }

        if (preg_match('/^([\d.]+)em$/', $value, $m)) {
            // base 12pt
            $pt = ((float) $m[1]) * 12;
            return (int) round($pt * 2);
        }

        if (preg_match('/^([\d.]+)rem$/', $value, $m)) {
            $pt = ((float) $m[1]) * 12;
            return (int) round($pt * 2);
        }

        if (preg_match('/^([\d.]+)%$/', $value, $m)) {
            $pt = (((float) $m[1]) / 100) * 12;
            return (int) round($pt * 2);
        }

        return null;
    }

    public function setHtmlInlineValue($variableName, $htmlContent)
    {
        try {
            $this->pendingImages = [];
            $this->pendingLinks = [];

            $htmlContent = self::stripOfficeParagraphTags($htmlContent);
            $htmlContent = self::sanitizeHtml($htmlContent);

            // quitar bloques para dejarlo inline
            $htmlContent = preg_replace('/<\/(p|div|h1|h2|h3|h4|h5|h6)>/i', ' ', $htmlContent);
            $htmlContent = preg_replace('/<(p|div|h1|h2|h3|h4|h5|h6)[^>]*>/i', '', $htmlContent);
            $htmlContent = preg_replace('/\s+/u', ' ', $htmlContent);
            $htmlContent = trim($htmlContent);

            $inlineXml = $this->convertHtmlToInlineWordML($htmlContent);

            \Yii::error('HTML INLINE ORIGINAL: ' . $htmlContent, 'asunto');
            \Yii::error('INLINE XML GENERADO: ' . $inlineXml, 'asunto');

            if (trim($inlineXml) === '') {
                parent::setValue($variableName, strip_tags($htmlContent));
                return;
            }

            $this->insertInlineXmlIntoDocument($variableName, $inlineXml);
            $this->applyPendingHyperlinks();

            foreach ($this->pendingImages as $token => $imageData) {
                $this->setImageValue($token, $imageData);
            }
        } catch (\Throwable $e) {
            \Yii::error('Error en setHtmlInlineValue: ' . $e->getMessage(), 'asunto');
            parent::setValue($variableName, strip_tags($htmlContent));
        }
    }

    private function convertHtmlToInlineWordML(string $html): string
    {
        $html = preg_replace('/<\?xml[^>]*\?>/i', '', $html);

        $dom = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);

        $ok = $dom->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>'
        );

        libxml_clear_errors();

        if (!$ok) {
            return '';
        }

        $bodies = $dom->getElementsByTagName('body');
        if ($bodies->length === 0) {
            return '';
        }

        $body = $bodies->item(0);
        $xmlOutput = '';

        foreach ($body->childNodes as $node) {
            $xmlOutput .= $this->processInlineNode($node);
        }

        return $xmlOutput;
    }
    
    //para las lineas que llevan texto antes ej: Asunto: ${asunto}
    private function insertInlineXmlIntoDocument($variableName, $xmlContent)
    {
        $search = '${' . $variableName . '}';

        if (property_exists($this, 'tempDocumentMainPart') && is_string($this->tempDocumentMainPart)) {
            $this->tempDocumentMainPart = $this->replaceInlineVariableInPart(
                $this->tempDocumentMainPart,
                $search,
                $xmlContent
            );
        }

        if (property_exists($this, 'tempDocumentHeaders') && is_array($this->tempDocumentHeaders)) {
            foreach ($this->tempDocumentHeaders as $index => $headerXml) {
                $this->tempDocumentHeaders[$index] = $this->replaceInlineVariableInPart(
                    $headerXml,
                    $search,
                    $xmlContent
                );
            }
        }

        if (property_exists($this, 'tempDocumentFooters') && is_array($this->tempDocumentFooters)) {
            foreach ($this->tempDocumentFooters as $index => $footerXml) {
                $this->tempDocumentFooters[$index] = $this->replaceInlineVariableInPart(
                    $footerXml,
                    $search,
                    $xmlContent
                );
            }
        }
    }

    private function flattenParagraphsToSingleLine(string $html): string
    {
        libxml_use_internal_errors(true);

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        $xpath = new \DOMXPath($dom);
        $root = $xpath->query('//*[@id="root"]')->item(0);

        if (!$root) {
            libxml_clear_errors();
            return $html;
        }

        $parts = [];
        $finalStyle = '';

        foreach (iterator_to_array($root->childNodes) as $child) {
            if ($child instanceof \DOMElement && strtolower($child->nodeName) === 'p') {
                if ($finalStyle === '' && $child->hasAttribute('style')) {
                    $finalStyle = $child->getAttribute('style');
                }

                $inner = '';
                foreach (iterator_to_array($child->childNodes) as $innerChild) {
                    $inner .= $dom->saveHTML($innerChild);
                }

                $inner = trim($inner);
                if ($inner !== '' && $inner !== '&nbsp;') {
                    $parts[] = $inner;
                }
            }
        }

        libxml_clear_errors();

        if (empty($parts)) {
            return $html;
        }

        return '<p' . ($finalStyle !== '' ? ' style="' . htmlspecialchars($finalStyle, ENT_QUOTES, 'UTF-8') . '"' : '') . '>'
            . implode(' ', $parts)
            . '</p>';
    }

    private function replaceInlineVariableInPart(string $content, string $search, string $replaceXml): string
    {
        $escapedSearch = preg_quote($search, '/');

        // Caso ideal: la variable está sola dentro de un w:t
        $pattern = '/<w:r\b[^>]*>\s*<w:t[^>]*>' . $escapedSearch . '<\/w:t>\s*<\/w:r>/s';
        $newContent = preg_replace($pattern, $replaceXml, $content, 1);

        if ($newContent !== null && $newContent !== $content) {
            return $newContent;
        }

        // Caso más flexible: reemplazar solo dentro del w:t rompiendo el run
        $pattern = '/(<w:t[^>]*>)' . $escapedSearch . '(<\/w:t>)/s';
        $replacement = '$1</w:t></w:r>' . $replaceXml . '<w:r><w:t>$2';

        $newContent = preg_replace($pattern, $replacement, $content, 1);

        return $newContent !== null ? $newContent : $content;
    }

    private function processInlineNode(\DOMNode $node, array $styles = []): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $node->textContent;
            if ($text === '') {
                return '';
            }
            return $this->createRunXml($text, $styles);
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tagName = strtolower($node->nodeName);
        $newStyles = $styles;
        $output = '';

        if (in_array($tagName, ['b', 'strong'], true)) {
            $newStyles['bold'] = true;
        }

        if (in_array($tagName, ['i', 'em'], true)) {
            $newStyles['italic'] = true;
        }

        if ($tagName === 'u') {
            $newStyles['underline'] = true;
        }

        if (in_array($tagName, ['s', 'strike'], true)) {
            $newStyles['strike'] = true;
        }

        if ($tagName === 'sub') {
            $newStyles['sub'] = true;
        }

        if ($tagName === 'sup') {
            $newStyles['sup'] = true;
        }

        if ($node instanceof \DOMElement && $node->hasAttribute('style')) {
            $inlineStyles = $this->parseStyleAttribute($node->getAttribute('style'));

            if (!empty($inlineStyles['font-weight'])) {
                $fontWeight = strtolower(trim($inlineStyles['font-weight']));
                if ($fontWeight === 'bold' || (is_numeric($fontWeight) && (int)$fontWeight >= 600)) {
                    $newStyles['bold'] = true;
                }
            }

            if (!empty($inlineStyles['font-style']) && strtolower(trim($inlineStyles['font-style'])) === 'italic') {
                $newStyles['italic'] = true;
            }

            if (!empty($inlineStyles['text-decoration'])) {
                $decoration = strtolower($inlineStyles['text-decoration']);
                if (strpos($decoration, 'underline') !== false) {
                    $newStyles['underline'] = true;
                }
                if (strpos($decoration, 'line-through') !== false) {
                    $newStyles['strike'] = true;
                }
            }

            if (!empty($inlineStyles['vertical-align'])) {
                $vAlign = strtolower(trim($inlineStyles['vertical-align']));
                if ($vAlign === 'sub') {
                    $newStyles['sub'] = true;
                } elseif ($vAlign === 'super' || $vAlign === 'sup') {
                    $newStyles['sup'] = true;
                }
            }

            if (!empty($inlineStyles['color'])) {
                $color = $this->normalizeColor($inlineStyles['color']);
                if ($color) {
                    $newStyles['color'] = $color;
                }
            }

            if (!empty($inlineStyles['background-color'])) {
                $bgColor = $this->normalizeColor($inlineStyles['background-color']);
                if ($bgColor) {
                    $newStyles['bgColor'] = $bgColor;
                }
            }

            if (!empty($inlineStyles['font-size'])) {
                $fontSize = $this->cssFontSizeToHalfPoints($inlineStyles['font-size']);
                if ($fontSize) {
                    $newStyles['fontSize'] = $fontSize;
                }
            }

            if (!empty($inlineStyles['font-family'])) {
                $fontFamily = trim(explode(',', $inlineStyles['font-family'])[0], " '\"");
                if ($fontFamily !== '') {
                    $newStyles['fontFamily'] = $fontFamily;
                }
            }
        }

        switch ($tagName) {
            case 'br':
                return '<w:r><w:br/></w:r>';

            case 'a':
                $href = '';
                if ($node instanceof \DOMElement && $node->hasAttribute('href')) {
                    $href = trim($node->getAttribute('href'));
                }

                foreach ($node->childNodes as $child) {
                    $output .= $this->processInlineNode($child, array_merge($newStyles, [
                        'underline' => true,
                        'color' => '0563C1',
                    ]));
                }

                if ($href !== '' && $output !== '') {
                    return $this->createHyperlinkXml($href, $output);
                }

                return $output;

            default:
                foreach ($node->childNodes as $child) {
                    $output .= $this->processInlineNode($child, $newStyles);
                }
                return $output;
        }
    }
    
    private function cssLineHeightToWord(string $value): array
    {
        $value = trim(strtolower($value));

        // line-height: 1 / 1.5 / 2
        if (preg_match('/^([\d.]+)$/', $value, $m)) {
            return [
                'line' => (int) round(((float) $m[1]) * 240),
                'rule' => 'auto',
            ];
        }

        // line-height: 150%
        if (preg_match('/^([\d.]+)%$/', $value, $m)) {
            $multiplier = ((float) $m[1]) / 100;
            return [
                'line' => (int) round($multiplier * 240),
                'rule' => 'auto',
            ];
        }

        // line-height: 20px
        if (preg_match('/^([\d.]+)px$/', $value, $m)) {
            return [
                'line' => (int) round(((float) $m[1]) * 15),
                'rule' => 'exact',
            ];
        }

        // line-height: 18pt
        if (preg_match('/^([\d.]+)pt$/', $value, $m)) {
            return [
                'line' => (int) round(((float) $m[1]) * 20),
                'rule' => 'exact',
            ];
        }

        return [
            'line' => 0,
            'rule' => 'auto',
        ];
    }
}
