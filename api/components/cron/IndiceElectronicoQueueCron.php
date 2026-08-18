<?php

namespace api\components\cron;

use Yii;

class IndiceElectronicoQueueCron
{
    public function run()
    {
        echo " Procesando índice electrónico...\n";

        try {

            $queuePath = Yii::getAlias('@api/runtime/indice_electronico_queue');

            // cantidad de procesos ejecutandoce antes
            $jobsAntes = glob($queuePath . '/job*');

            $cantidadAntes = count($jobsAntes);

            echo " Jobs pendientes antes: {$cantidadAntes}\n";

            Yii::$app->indiceElectronicoQueue->run(false);

            // cantidad de procesos ejecutandoce después
            $jobsDespues = glob($queuePath . '/job*');

            $cantidadDespues = count($jobsDespues);

            echo " Jobs pendientes después: {$cantidadDespues}\n";

            echo " índice electrónico procesada correctamente\n";
        } catch (\Throwable $e) {

            echo " Error procesando índice electrónico\n";
            echo $e->getMessage() . "\n";
            echo $e->getTraceAsString() . "\n";
        }
    }
}