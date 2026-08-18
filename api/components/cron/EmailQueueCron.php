<?php

namespace api\components\cron;

use Yii;

class EmailQueueCron
{
    /**
     * Procesa la cola de correos
     */
    public function run()
    {
        echo " Procesando cola de correos...\n";

        try {

            Yii::$app->emailQueue->run(false);

            echo " Cola de correos procesada correctamente\n";

        } catch (\Throwable $e) {

            echo " Error procesando cola de correos\n";
            echo $e->getMessage() . "\n";
        }
    }
}