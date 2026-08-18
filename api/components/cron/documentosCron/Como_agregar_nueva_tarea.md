# Cómo agregar nuevas tareas al sistema de Cronjobs
## Configuración previa obligatoria antes de usar el módulo

Antes de poder utilizar el módulo de **Tareas Recurrentes**, es necesario realizar los siguientes pasos de configuración en la base de datos y en el sistema. Si estos pasos ya fueron ejecutados en el ambiente, puedes omitirlos.

---

### 1. Verificar e insertar los endpoints en `rolesoperaciones`

Confirmar que los siguientes endpoints existan en la tabla `rolesoperaciones`. Si no están, ejecutar el INSERT:

```sql
INSERT INTO `rolesoperaciones` 
(`idRolOperacion`, `nombreRolOperacion`, `aliasRolOperacion`, `moduloRolOperacion`, `estadoRolOperacion`, `creacionRolOperacion`, `idRolModuloOperacion`) 
VALUES
(1070, 'version1%configuracionApp%cronjob%view',          'Detalle de Tareas Recurrentes', 'Tareas Recurrentes', '10', current_timestamp(), 3),
(1071, 'version1%configuracionApp%cronjob%index-one',     'Consulta Tareas Recurrentes',   'Tareas Recurrentes', '10', current_timestamp(), 3),
(1072, 'version1%configuracionApp%cronjob%update',        'Editar Tareas Recurrentes',     'Tareas Recurrentes', '10', current_timestamp(), 3),
(1073, 'version1%configuracionApp%cronjob%change-status', 'Status Tareas Recurrentes',     'Tareas Recurrentes', '10', current_timestamp(), 3),
(1074, 'version1%configuracionApp%cronjob%delete',        'Eliminar Tareas Recurrentes',   'Tareas Recurrentes', '10', current_timestamp(), 3),
(1075, 'version1%configuracionApp%cronjob%run',           'Ejecutar Tareas Recurrentes',   'Tareas Recurrentes', '10', current_timestamp(), 3),
(1076, 'version1%configuracionApp%cronjob%create',        'Crear Tareas Recurrentes',      'Tareas Recurrentes', '10', current_timestamp(), 3),
(1077, 'version1%configuracionApp%cronjob%index',         'Tareas Recurrentes',            'Tareas Recurrentes', '10', current_timestamp(), 3);
```

---

### 2. Asignar los endpoints al perfil

Con los endpoints ya registrados, asignarlos al perfil que requiere acceso al módulo:

1. Ingresar con un usuario administrador.
2. Ir a **Gestión de Perfiles / Roles**.
3. Seleccionar el perfil correspondiente y agregar todos los endpoints del módulo **Tareas Recurrentes**.
4. Guardar los cambios.

> **Importante:** Luego de asignar los endpoints al perfil, se debe **cerrar sesión y volver a ingresar** para que los permisos queden activos.

---

### 3. Crear la tabla `cronjob` e insertar los datos iniciales

Una vez configurados los permisos, crear la tabla y cargar los registros base.

#### 3.1 Estructura de la tabla

```sql
CREATE TABLE `cronjob` (
  `id`               int(11)     NOT NULL AUTO_INCREMENT,
  `activa`           tinyint(1)  NOT NULL DEFAULT 1,
  `min`              varchar(10) DEFAULT NULL,
  `hora`             varchar(10) DEFAULT NULL,
  `dia`              varchar(10) DEFAULT NULL,
  `mes`              varchar(10) DEFAULT NULL,
  `diasem`           varchar(10) DEFAULT NULL,
  `nombre`           varchar(70) NOT NULL,
  `clase`            varchar(70) NOT NULL,
  `metodo`           varchar(70) NOT NULL,
  `modo_ejecucion`   varchar(20) NOT NULL DEFAULT 'single',
  `ultima_ejecucion` datetime    DEFAULT NULL,
  `created_at`       datetime    DEFAULT current_timestamp(),
  `updated_at`       datetime    DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
```

#### 3.2 Columnas adicionales

```sql
ALTER TABLE cronjob 
  ADD COLUMN `ultima_ejecucion_resultado` ENUM('exitosa', 'fallida') NULL DEFAULT NULL AFTER `ultima_ejecucion`,
  ADD COLUMN `ultima_ejecucion_detalle`   TEXT                       NULL DEFAULT NULL AFTER `ultima_ejecucion_resultado`;
```

#### 3.3 Datos mínimos iniciales

```sql
INSERT INTO `cronjob` 
(`id`, `activa`, `min`, `hora`, `dia`, `mes`, `diasem`, `nombre`, `clase`, `metodo`, `modo_ejecucion`, `ultima_ejecucion`, `ultima_ejecucion_resultado`, `ultima_ejecucion_detalle`, `created_at`, `updated_at`) 
VALUES
(1, 1, '00', '8', '*', '*', '1,2,3,4,5', 'PQRS vencidos',                   'NotificacionCron',           'expiredPqrs',    'single',    '2026-03-27 10:21:03', 'exitosa', 'Notificaciones enviadas correctamente.', '2026-03-25 09:56:13', '2026-03-27 10:25:19'),
(2, 1, '00', '8', '*', '*', '1,2,3,4,5', 'Radicados próximos a vencer',     'NotificacionCron',           'pqrsNextExpire', 'single',    '2026-03-27 07:00:20', 'exitosa', 'Notificaciones enviadas correctamente.', '2026-03-25 09:56:13', '2026-03-27 07:00:20'),
(3, 1, '*',  '*', '*', '*', '*',         'Procesar Cola Correos',            'EmailQueueCron',             'run',            'recurrent', NULL,                  'exitosa', 'Notificaciones enviadas correctamente.', NOW(), NOW()),
(4, 1, '*',  '*', '*', '*', '*',         'Procesar Cola Indice Electronico', 'IndiceElectronicoQueueCron', 'run',            'recurrent', NULL,                  'exitosa', 'Notificaciones enviadas correctamente.', NOW(), NOW());
```

> Con estos tres pasos completados el módulo de **Tareas Recurrentes** estará disponible.


## Visión general

El sistema de cronjobs de Orfeo NG permite programar y ejecutar tareas automáticas
de forma recurrente o única. Cada tarea es una clase PHP ubicada en
`api/components/cron/` y se registra en la base de datos a través del módulo
de Configuración.

---

## Paso 1 — Crear la clase PHP de la tarea

Ubica el archivo en: `api/components/cron/`

**Convención de nombre:** `NombreTareaCron.php`

```php
<?php

namespace api\components\cron;

use Yii;

class MiNuevaTareaCron
{
    public function run()
    {
        echo " Iniciando Mi Nueva Tarea...\n";

        try {

            // =============================================
            // ESCRIBE AQUÍ LA LÓGICA DE TU TAREA
            // =============================================

            // Ejemplo: limpiar registros viejos
            $eliminados = Yii::$app->db->createCommand(
                "DELETE FROM mi_tabla WHERE created_at < :fecha",
                [':fecha' => date('Y-m-d', strtotime('-30 days'))]
            )->execute();

            echo " Registros eliminados: {$eliminados}\n";
            echo " Tarea completada correctamente\n";

        } catch (\Throwable $e) {

            // IMPORTANTE: usa echo para que el sistema detecte el error
            echo " Error en Mi Nueva Tarea\n";
            echo $e->getMessage() . "\n";
        }
    }
}
```

### Reglas importantes para la clase

| Regla | Detalle |
|---|---|
| Namespace | Siempre `api\components\cron` |
| Método principal | Debe llamarse `run` (o el nombre que registres en BD como `metodo`) |
| Errores | Usa `echo "Error..."` dentro del catch — el sistema los detecta automáticamente |
| Sin exit/die | Nunca uses `exit()` ni `die()` — cortaría la ejecución del proceso |

---

## Paso 2 — Registrar la tarea en la base de datos

Ve a: **Configuración → Tareas Recurrente → Boton dinamico → agregar**

Completa los campos:

| Campo | Descripción | Ejemplo |
|---|---|---|
| **Nombre** | Nombre descriptivo visible en la tabla | `Limpiar registros temporales` |
| **Clase** | Nombre exacto de la clase PHP (sin namespace) | `MiNuevaTareaCron` |
| **Método** | Nombre del método a ejecutar | `run` |
| **Modo ejecución** | `single` = una vez por día / `recurrent` = cada vez que coincida el schedule | `recurrent` |
| **Minuto** | Minuto de ejecución (00-59) o `*` para todos | `00` |
| **Hora** | Hora de ejecución (0-23) o `*` para todas | `8` |
| **Día del mes** | Día (1-31) o `*` para todos | `*` |
| **Mes** | Mes (1-12) o `*` para todos | `*` |
| **Día semana** | Días separados por coma (0=dom, 1=lun...6=sáb) o `*` | `1,2,3,4,5` |
| **Estado** | Activo / Inactivo | `Activo` |

### Ejemplos de schedules comunes

| Descripción | min | hora | dia | mes | diasem |
|---|---|---|---|---|---|
| Cada día a las 8:00 am | `0` | `8` | `*` | `*` | `*` |
| Lunes a viernes a las 7:00 am | `0` | `7` | `*` | `*` | `1,2,3,4,5` |
| Cada hora | `0` | `*` | `*` | `*` | `*` |
| Cada 30 minutos | `*/30` | `*` | `*` | `*` | `*` |
| Primer día de cada mes | `0` | `0` | `1` | `*` | `*` |

---

## Paso 3 — Probar la tarea manualmente

Sin esperar a que el schedule la dispare, puedes ejecutarla inmediatamente:

1. Ve a **Configuración → Tareas Recurrente →**
2. En la sección **"Ejecutar tarea manualmente"** (parte inferior de la pantalla)
3. Selecciona tu tarea en el desplegable
4. Haz clic en **Ejecutar**
5. Verás el resultado: ✅ Ejecución exitosa o ❌ Ejecución fallida con el detalle

---

## Paso 4 — Verificar en bitácoras

Cada ejecución (manual o automática) queda registrada en el log del sistema con:
- Quién ejecutó la tarea
- Fecha y hora exacta
- Si fue exitosa o fallida
- El output completo de la ejecución

También puedes ver el resultado de la última ejecución directamente en la tabla
de cronjobs (columna **Última ejecución** y **Estado**) o en el detalle (Ver) de
cada tarea.

---

## Clases disponibles actualmente

| Clase | Método | Descripción |
|---|---|---|
| `CronManager` | `run` | Gestor principal — ejecuta todas las tareas activas según schedule |
| `EmailQueueCron` | `run` | Procesa la cola de correos electrónicos pendientes |
| `IndiceElectronicoQueueCron` | `run` | Procesa la cola del índice electrónico |
| `NotificacionCron` | `run` | Envía notificaciones pendientes de pqrs |
