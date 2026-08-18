<?php

namespace api\components;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Yii;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class HelperExcelReaderDigitalizados
{
    public static function getExpectedColumns(): array
    {
        return [
            'numeroDocumentoCliente' => ['type' => 'number', 'required' => true],
            'nombreCliente' => ['type' => 'string', 'required' => true],
            'fechaInicial' => ['type' => 'datetime', 'required' => true, 'format' => 'Y-m-d H:i:s'],
            'notas' => ['type' => 'string', 'required' => true],
            'serie' => ['type' => 'string', 'required' => true],
            'subserie' => ['type' => 'string', 'required' => true],
            'tipoDocumental' => ['type' => 'string', 'required' => true],
            'nombreGdExpediente' => ['type' => 'string', 'required' => true],
            'rutaArchivo' => ['type' => 'string', 'required' => true],
            'nombreArchivo' => ['type' => 'string', 'required' => true],
            'extensionArchivo' => ['type' => 'string', 'required' => true],
            'creacionDocumentoDigitalizado' => ['type' => 'datetime', 'required' => true, 'format' => 'Y-m-d H:i:s'],
        ];
    }

    public static function validateExcel($filePath, $logPath)
    {
        $errores = [];
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $expected = self::getExpectedColumns();
        $headers = [];

        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $headers[] = trim(strtolower($sheet->getCell($col . '1')->getValue()));
        }

        $emptyRowCount = 0;
        $highestRow = $sheet->getHighestRow();

        for ($row = 2; $row <= $highestRow; $row++) {
            $filaVacia = true;

            foreach ($headers as $index => $field) {
                $colLetter = Coordinate::stringFromColumnIndex($index + 1);
                $cell = $sheet->getCell($colLetter . $row);
                $value = trim($cell->getFormattedValue());

                if ($value !== '') {
                    $filaVacia = false;
                    break;
                }
            }

            if ($filaVacia) {
                $emptyRowCount++;
                if ($emptyRowCount >= 2) {
                    break; // Termina la lectura
                }
                continue; // Salta fila vacía
            } else {
                $emptyRowCount = 0;
            }

            // Validación de campos
            foreach ($headers as $index => $field) {
                if (!isset($expected[$field])) continue;

                $colLetter = Coordinate::stringFromColumnIndex($index + 1);
                $cell = $sheet->getCell($colLetter . $row);
                $value = trim($cell->getFormattedValue());
                $fieldConfig = $expected[$field];

                // Required
                if ($fieldConfig['required'] && $value === '') {
                    $errores[] = "<b>Fila {$row}</b>, campo <b>'{$field}'</b> está vacío.";
                    continue;
                }

                // Type check
                if ($value !== '') {
                    switch ($fieldConfig['type']) {
                        case 'number':
                            if (!is_numeric($value)) {
                                $errores[] = "<b>Fila {$row}</b>, campo <b>'{$field}'</b> debe ser numérico.";
                            }
                            break;
                        case 'datetime':
                            $format = $fieldConfig['format'] ?? 'Y-m-d H:i:s';
                            $dt = \DateTime::createFromFormat($format, $value);
                            if (!$dt || $dt->format($format) !== $value) {
                                $errores[] = "<b>Fila {$row}</b>, campo <b>'{$field}'</b> debe tener el formato {$format}.";
                            }
                            break;
                        case 'string':
                            if (!is_string($value)) {
                                $errores[] = "<b>Fila {$row}</b>, campo <b>'{$field}'</b> debe ser texto.";
                            }
                            break;
                    }
                }
            }
        }

        // Escribir errores al archivo
        if (!empty($errores)) {
            file_put_contents($logPath, implode(PHP_EOL, $errores));
        }

        return [
            'errores' => count($errores) > 0,
            'mensaje' => count($errores) > 0 ? 'Errores encontrados. Ver log.' : 'Sin errores.'
        ];
    }

    

}
