# Esta es la logica del archivo principal o entrada principal para
# ejecutar. crea un archivo cron.php en la raiz del proyecto api/cron.php # y pega la logica que esta en este documento.
<?php

/**
 * CRON PRINCIPAL DEL SISTEMA
 * --------------------------
 * Este archivo es ejecutado por Linux mediante CRONTAB
 * o manualmente con:
 *
 * php api/cron.php
 */

// Activar modo debug
defined('YII_DEBUG') or define('YII_DEBUG', true);

// Entorno de ejecución
defined('YII_ENV') or define('YII_ENV', 'dev');

// Cargar autoload de composer
require(__DIR__ . '/../vendor/autoload.php');

// Cargar núcleo de Yii
require(__DIR__ . '/../vendor/yiisoft/yii2/Yii.php');
Yii::setAlias('@api', __DIR__);
require(__DIR__ . '/../common/config/bootstrap.php');
// Bootstrap de la aplicación
require(__DIR__ . '/config/bootstrap.php');

// Carga configuración principal
use yii\helpers\ArrayHelper;

$config = ArrayHelper::merge(
    require(__DIR__ . '/../common/config/main.php'),
    require(__DIR__ . '/../common/config/main-local.php'),
    require(__DIR__ . '/config/main.php'),
    require(__DIR__ . '/config/main-local.php')
);


/**
 * IMPORTANTE
 * ----------
 * En algunos proyectos el errorHandler es personalizado
 * y puede causar error cuando el cron se ejecuta desde CLI.
 * Por eso lo sobreescribimos con el handler básico de Yii.
 */

$config['components']['errorHandler'] = [
    'class' => 'yii\web\ErrorHandler',
];


/**
 * Iniciar la aplicación Yii
 */
new yii\web\Application($config);

echo "=====================================\n";
echo " INICIANDO CRON DEL SISTEMA\n";
echo "Fecha: " . date('Y-m-d H:i:s') . "\n";
echo "=====================================\n";


/**
 * Ejecutar el manejador del cron
 */
try {

    $cron = new \api\components\cron\CronManager();

    // Ejecuta las tareas configuradas en la BD
    $cron->run();

} catch (\Throwable $e) {

    echo " ERROR EN CRON\n";
    echo $e->getMessage() . "\n";
}


/**
 * Fin del cron
 */
echo "=====================================\n";
echo " CRON FINALIZADO\n";
echo "Hora: " . date('Y-m-d H:i:s') . "\n";
echo "=====================================\n";