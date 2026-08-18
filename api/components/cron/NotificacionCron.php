<?php

namespace api\components\cron;

use Yii;
use api\modules\version1\controllers\SiteController;
use common\models\User;

class NotificacionCron
{
    /**
     * Obtiene todos los usuarios activos
     */
    private function getUsers()
    {
        return User::find()
            ->where(['status' => 10]) // activos
            ->all();
    }

    /**
     * Ejecuta acción por cada usuario
     */
private function ejecutarPorUsuarios($callback)
{
    $usuarios = $this->getUsers();

    // Reutilizamos el controller (mejor rendimiento)
    $controller = new SiteController('site', Yii::$app);

    foreach ($usuarios as $usuario) {

        try {
            // Verificar si ya hay un usuario logueado
            $yaLogueado = !Yii::$app->user->isGuest;

            // Simular login solo si no hay sesión
            if (!$yaLogueado) {
                Yii::$app->user->setIdentity($usuario);
            }

            // Ejecutar acción
            call_user_func($callback, $controller);

        } catch (\Throwable $e) {
            echo "Error usuario {$usuario->id}: " . $e->getMessage() . "\n";
        } finally {
            // Cerrar sesión solo si la abrimos nosotros
            if (!$yaLogueado) {
                Yii::$app->user->logout();
            }
        }
    }
}

    /**
     * Radicados próximos a vencer
     */
    public function nextToExpire()
    {
        echo " nextToExpire...\n";

        $this->ejecutarPorUsuarios(function ($controller) {
            $controller->actionNextToExpire();
        });
    }

    /**
     * PQRS próximos a vencer
     */
    public function pqrsNextExpire()
    {
        echo " pqrsNextExpire...\n";

        $this->ejecutarPorUsuarios(function ($controller) {
            $controller->actionPqrsNextExpire();
        });
    }

    /**
     * PQRS vencidos
     */
    public function expiredPqrs()
    {
        echo " expiredPqrs...\n";

        $this->ejecutarPorUsuarios(function ($controller) {
            $controller->actionExpiredPqrs();
        });
    }
}