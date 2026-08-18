<?php


namespace api\components\cron;

use Yii;
use yii\db\Query;
use api\components\HelperLog;

class CronManager
{
    public function run()
    {
        echo " Consultando tareas...\n";

        $tiempoInicio = time(); //CLAVE ya que la idea es que al ejecutar cada cron se mantenga el tiempo de inicio del cron con el fin de que todas las tareas que esten pendientes se ejecuten en ese cron iniciado.

        $tareas = (new Query())
            ->from('cronjob')
            ->where(['activa' => 1])
            ->all();

        foreach ($tareas as $tarea) {
            if ($this->debeEjecutarse($tarea, $tiempoInicio)) {

                echo " Ejecutando: {$tarea['nombre']}\n";

                $this->ejecutar($tarea);
            }
        }
    }

    private function debeEjecutarse($tarea, $tiempoReferencia)
    {
        if (!$tarea['activa']) {
            return false;
        }

        $minuto = date('i', $tiempoReferencia);
        $hora = date('H', $tiempoReferencia);
        $dia = date('d', $tiempoReferencia);
        $mes = date('m', $tiempoReferencia);
        $diasem = date('w', $tiempoReferencia);

        if (
            !$this->matchCron($tarea['min'], $minuto) ||
            !$this->matchCron($tarea['hora'], $hora) ||
            !$this->matchCron($tarea['dia'], $dia) ||
            !$this->matchCron($tarea['mes'], $mes) ||
            !$this->matchCron($tarea['diasem'], $diasem)
        ) {
            return false;
        }

        if (empty($tarea['ultima_ejecucion'])) {
            return true;
        }

        $ultimaEjecucion = strtotime($tarea['ultima_ejecucion']);

        /**
         * ==========================
         * MODO RECURRENT
         * ==========================
         *
         * Permite ejecución continua
         * pero evita duplicado exacto
         * en el mismo minuto.
         */
        if ($tarea['modo_ejecucion'] === 'recurrent') {

            if (
                date('Y-m-d H:i', $ultimaEjecucion) ===
                date('Y-m-d H:i', $tiempoReferencia)
            ) {
                return false;
            }

            return true;
        }

        if ($tarea['modo_ejecucion'] === 'single') {

            if (
                date('Y-m-d', $ultimaEjecucion) ===
                date('Y-m-d', $tiempoReferencia)
            ) {
                return false;
            }

            return true;
        }

        return false;
    }

    /**
     * Helper para evaluar campo cron
     */
    private function matchCron($pattern, $value)
    {
        $values = explode(',', $pattern);
        foreach ($values as $val) {
            if ($val === '*') return true;
            if (strpos($val, '-') !== false) { // rango
                [$start, $end] = explode('-', $val);
                if ($value >= $start && $value <= $end) return true;
            } elseif (strpos($val, '/') !== false) { // paso
                [$base, $step] = explode('/', $val);
                $base = $base === '*' ? 0 : (int)$base;
                if (($value - $base) % (int)$step === 0) return true;
            } elseif ((int)$val == $value) {
                return true;
            }
        }
        return false;
    }

    private function ejecutar($tarea)
    {
        $fechaEjecucion = date('Y-m-d H:i:s');

        $clase = "\\api\\components\\cron\\" . $tarea['clase'];
        $metodo = $tarea['metodo'];

        $ejecutadoPor = 'CRON AUTOMATICO';

        // Validar clase
        if (!class_exists($clase)) {

            $detalle = "Clase no existe: $clase";

            Yii::$app->db->createCommand()->update('cronjob', [
                'ultima_ejecucion'            => $fechaEjecucion,
                'ultima_ejecucion_resultado'  => 'fallida',
                'ultima_ejecucion_detalle'    => mb_substr($detalle, 0, 5000),
            ], ['id' => $tarea['id']])->execute();

            echo $detalle . "\n";

            return;
        }

        $obj = new $clase();

        // Validar método
        if (!method_exists($obj, $metodo)) {

            $detalle = "Método no existe: $metodo";

            Yii::$app->db->createCommand()->update('cronjob', [
                'ultima_ejecucion'            => $fechaEjecucion,
                'ultima_ejecucion_resultado'  => 'fallida',
                'ultima_ejecucion_detalle'    => mb_substr($detalle, 0, 5000),
            ], ['id' => $tarea['id']])->execute();

            echo $detalle . "\n";

            return;
        }

        try {

            ob_start();

            $obj->$metodo();

            $output = ob_get_clean() ?: '';

            // Detectar errores
            $hayError = preg_match('/(^|\s)(error|exception|failed|fallo|falló)(\s|:|$)/i', $output);

            $resultado = $hayError ? 'fallida' : 'exitosa';

            // Guardar resultado
            Yii::$app->db->createCommand()->update('cronjob', [
                'ultima_ejecucion'            => $fechaEjecucion,
                'ultima_ejecucion_resultado'  => $resultado,
                'ultima_ejecucion_detalle'    => mb_substr($output, 0, 5000),
            ], ['id' => $tarea['id']])->execute();

            // Crear log
            HelperLog::logAdd(
                true,
                0,
                $ejecutadoPor,
                'cron/automatico',
                '[CRON ' . strtoupper($resultado) . '] Tarea: "' . $tarea['nombre'] . '" | Ejecutado automáticamente | Fecha: ' . $fechaEjecucion,
                '',
                $output,
                []
            );

            echo $output . "\n";
        } catch (\Throwable $e) {

            $errorMsg = $e->getMessage() . "\n" . $e->getTraceAsString();

            Yii::$app->db->createCommand()->update('cronjob', [
                'ultima_ejecucion'            => $fechaEjecucion,
                'ultima_ejecucion_resultado'  => 'fallida',
                'ultima_ejecucion_detalle'    => mb_substr($errorMsg, 0, 5000),
            ], ['id' => $tarea['id']])->execute();

            HelperLog::logAdd(
                true,
                0,
                $ejecutadoPor,
                'cron/automatico',
                '[CRON FALLIDO] Tarea: "' . $tarea['nombre'] . '" | Ejecutado automáticamente | Fecha: ' . $fechaEjecucion,
                '',
                $errorMsg,
                []
            );

            echo $errorMsg . "\n";
        }
    }
}
