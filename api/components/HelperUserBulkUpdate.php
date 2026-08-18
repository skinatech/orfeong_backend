<?php
/**
 * Que es este módulo o Archivo
 *
 * Descripcion Larga
 *
 * @category     Gestion Documental
 * @package      Orfeo NG 
 * @subpackage   XXXX 
 * @author       Skina Technologies SAS (http://www.skinatech.com)
 * @license      Mixta <https://orfeolibre.org/inicio/licencia-de-orfeo-ng/>
 * @license      ./LICENSE.txt
 * @link         http://www.orfeolibre.org
 * @since        Archivo disponible desde la version 1.0.0
 *
 * @copyright    2023 Skina Technologies SAS
 */

namespace api\components;

use Yii;
use api\models\RadiRadicados;
use api\models\RadiResponsables;
use api\models\GdTrdDependencias;
use api\models\UserDetalles;
use common\models\User;
use api\models\CgTransaccionesRadicados;

/**
 * Helper para actualización masiva de usuarios
 */
class HelperUserBulkUpdate
{
    /**
     * Mueve todos los radicados de un usuario al jefe de su dependencia
     * 
     * @param int $idUser ID del usuario cuyos radicados se van a mover
     * @param int $idDependencia ID de la dependencia del usuario
     * @param string $motivo Motivo del movimiento (cambio de dependencia o inactivación)
     * @return array ['ok' => bool, 'message' => string, 'data' => array]
     */
    public static function moverRadicadosAJefeDependencia($idUser, $idDependencia, $motivo = 'Actualización masiva de usuarios')
    {
        $usuario = User::findOne($idUser);
        if (!$usuario) {
            return [
                'ok' => false,
                'message' => Yii::t('app', 'errorUsuarioNoEncontrado'),
                'data' => []
            ];
        }

        $userDetalles = UserDetalles::findOne(['idUser' => $idUser]);
        $nombreUsuario = $userDetalles ? $userDetalles->nombreUserDetalles . ' ' . $userDetalles->apellidoUserDetalles : $usuario->username;

        $dependencia = GdTrdDependencias::findOne($idDependencia);
        if (!$dependencia) {
            return [
                'ok' => false,
                'message' => Yii::t('app', 'errorDependenciaNoEncontrada'),
                'data' => []
            ];
        }

        // 1. Buscar usuario con nombre que contenga "GRUPO"
        $usuarioGrupo = User::find()
            ->joinWith('userDetalles')
            ->where(['user.idGdTrdDependencia' => $idDependencia])
            ->andWhere(['like', 'userDetalles.nombreUserDetalles', 'GRUPO'])
            ->andWhere('user.id <> '.$idUser)
            ->andWhere(['user.status' => Yii::$app->params['statusTodoText']['Activo']])
            ->one();

        if ($usuarioGrupo) {
            $userGrupoDetalles = $usuarioGrupo->userDetalles;
            $usuarioDestino = $usuarioGrupo;
            $nombreDestino = $userGrupoDetalles ? $userGrupoDetalles->nombreUserDetalles . ' ' . $userGrupoDetalles->apellidoUserDetalles : $usuarioGrupo->username;
        } else {
            // 2. Si no hay usuario GRUPO, buscar usuario jefe
            $usuarioJefe = User::find()
                ->where(['idGdTrdDependencia' => $idDependencia])
                ->andWhere(['idUserTipo' => Yii::$app->params['tipoUsuario']['Usuario Jefe']])
                ->andWhere(['status' => Yii::$app->params['statusTodoText']['Activo']])
                ->andWhere('id <> '.$idUser)
                ->one();

            if ($usuarioJefe) {
                $userJefeDetalles = UserDetalles::findOne(['idUser' => $usuarioJefe->id]);
                $usuarioDestino = $usuarioJefe;
                $nombreDestino = $userJefeDetalles ? $userJefeDetalles->nombreUserDetalles . ' ' . $userJefeDetalles->apellidoUserDetalles : $usuarioJefe->username;
            } else {
                // 3. Si no hay ninguno, error
                return [
                    'ok' => false,
                    'message' => Yii::t('app', 'errorDependenciaSinGrupoOJefe', [
                        'dependencia' => $dependencia->nombreGdTrdDependencia,
                        'usuario' => $nombreUsuario
                    ]),
                    'data' => []
                ];
            }
        }

        $radicados = RadiResponsables::find()
            ->where(['idUsersRadiResponsables' => $idUser])
            ->all();            

        $radicadosMovidos = 0;
        $errores = [];

        foreach ($radicados as $radicado) {
            $transaction = Yii::$app->db->beginTransaction();

            $radicado->idUsersRadiResponsables = $usuarioDestino->id;
            
            if ($radicado->save()) {
                $findRadicado = RadiRadicados::findOne(['idRadiRadicado' => $radicado->idRadiRadicado]);
                
                $observacion = Yii::t('app', 'observacionMovimientoRadicadoBulkUpdate', [
                    'motivo' => $motivo,
                    'usuarioAnterior' => $nombreUsuario,
                    'usuarioNuevo' => $nombreDestino,
                    'dependencia' => $dependencia->nombreGdTrdDependencia
                ]);

                $idUserLog = Yii::$app->user->identity ? Yii::$app->user->identity->id : Yii::$app->params['idUserLogCron'];
                $idDependenciaLog = Yii::$app->user->identity ? Yii::$app->user->identity->idGdTrdDependencia : $usuario->idGdTrdDependencia;
                $usernameLog = Yii::$app->user->identity ? Yii::$app->user->identity->username : 'sistema';
                $routeLog = Yii::$app->controller ? Yii::$app->controller->route : 'version1/user/bulk-update';
                $idTransacion = CgTransaccionesRadicados::findOne(['actionCgTransaccionRadicado' => 'schedule']);

                HelperLog::logAddFiling(
                    $idUserLog,
                    $idDependenciaLog,
                    $radicado->idRadiRadicado,
                    $idTransacion->idCgTransaccionRadicado,
                    $observacion,
                    [],
                    array()
                );
                
                $observacionLogUser = ' numeroRadicado '.$findRadicado->numeroRadiRadicado.' , usuarioAnterior ' .$nombreUsuario.' , usuarioNuevo '.$nombreDestino.' , motivo '.$motivo;

                HelperLog::logAdd(
                    false,
                    $idUserLog,
                    $usernameLog,
                    $routeLog,
                    $observacionLogUser,
                    [],
                    [],
                    []
                );

                $radicadosMovidos++;
                $transaction->commit();
            } else {
                $transaction->rollBack();
                $errores[] = "Error al mover radicado {$radicado->idRadiRadicado}: " . json_encode($radicado->getErrors());
            }
        }

        return [
            'ok' => true,
            'message' => Yii::t('app', 'successMovimientoRadicados', [
                'cantidad' => $radicadosMovidos,
                'usuario' => $nombreUsuario,
                'destino' => $nombreDestino
            ]),
            'data' => [
                'radicadosMovidos' => $radicadosMovidos,
                'totalRadicados' => count($radicados),
                'errores' => $errores,
                'idUsuarioDestino' => $usuarioDestino->id,
                'nombreDestino' => $nombreDestino
            ]
        ];
    }


    /**
     * Valida que una dependencia tenga un jefe asignado
     * 
     * @param int $idDependencia ID de la dependencia
     * @param int $idUser ID del usuario
     * @return array ['ok' => bool, 'message' => string, 'data' => array]
     */
    public static function validarJefeDependencia($idDependencia, $idUser)
    {
        $dependencia = GdTrdDependencias::findOne($idDependencia);
        if (!$dependencia) {
            return [
                'ok' => false,
                'message' => Yii::t('app', 'errorDependenciaNoEncontrada'),
                'data' => []
            ];
        }

        // 1. Buscar usuario con nombre que contenga "GRUPO"
        $usuarioGrupo = User::find()
            ->joinWith('userDetalles') // relación definida en el modelo User
            ->where(['user.idGdTrdDependencia' => $idDependencia])
            ->andWhere(['like', 'userDetalles.nombreUserDetalles', 'GRUPO'])
            ->andWhere('user.id <> '.$idUser)
            ->andWhere(['user.status' => Yii::$app->params['statusTodoText']['Activo']])
            ->one();

        if ($usuarioGrupo) {
            $userGrupoDetalles = $usuarioGrupo->userDetalles;
            return [
                'ok' => true,
                'message' => 'OK',
                'data' => [
                    'idUsuarioGrupo' => $usuarioGrupo->id,
                    'nombreGrupo' => $userGrupoDetalles ? $userGrupoDetalles->nombreUserDetalles . ' ' . $userGrupoDetalles->apellidoUserDetalles : $usuarioGrupo->username,
                    'emailGrupo' => $usuarioGrupo->email
                ]
            ];
        }

        // 2. Si no hay usuario GRUPO, buscar usuario jefe
        $usuarioJefe = User::find()
            ->where(['idGdTrdDependencia' => $idDependencia])
            ->andWhere(['idUserTipo' => Yii::$app->params['tipoUsuario']['Usuario Jefe']])
            ->andWhere(['status' => Yii::$app->params['statusTodoText']['Activo']])
            ->andWhere('id <> '.$idUser)
            ->one();

        if ($usuarioJefe) {
            $userJefeDetalles = UserDetalles::findOne(['idUser' => $usuarioJefe->id]);
            return [
                'ok' => true,
                'message' => 'OK',
                'data' => [
                    'idUsuarioJefe' => $usuarioJefe->id,
                    'nombreJefe' => $userJefeDetalles ? $userJefeDetalles->nombreUserDetalles . ' ' . $userJefeDetalles->apellidoUserDetalles : $usuarioJefe->username,
                    'emailJefe' => $usuarioJefe->email
                ]
            ];
        }

        // 3. Si no hay ninguno, error
        return [
            'ok' => false,
            'message' => Yii::t('app', 'errorDependenciaSinGrupoOJefe', [
                'dependencia' => $dependencia->nombreGdTrdDependencia
            ]),
            'data' => []
        ];
    }

}
