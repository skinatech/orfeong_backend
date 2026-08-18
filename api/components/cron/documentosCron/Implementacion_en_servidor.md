# Implementación del sistema de Cronjobs en el servidor

## 1. Configurar el crontab

Abre el crontab del servidor:

```bash
crontab -e
```

Agrega esta línea al final:

```bash
* * * * * cd /var/www/html/pruebas/ng_backend && /usr/bin/php api/cron.php >> /tmp/cron.log 2>&1
```

> Ajusta la ruta `/var/www/html/pruebas/ng_backend` según donde esté desplegado el proyecto.

Guarda y verifica que quedó:

```bash
crontab -l
```

---

## 2. Archivo de log

Toda ejecución queda registrada en `/tmp/cron.log`. Para revisarlo:

```bash
# Ver en tiempo real
tail -f /tmp/cron.log

# Ver el historial completo
cat /tmp/cron.log

# Buscar errores
grep -i "error" /tmp/cron.log

# Buscar ejecuciones de una tarea específica
grep "Nombre de la tarea" /tmp/cron.log

# Ver cuántas veces se ha ejecutado el cron
grep "INICIANDO CRON" /tmp/cron.log | wc -l
```

---

## 3. Verificar que se está ejecutando

Espera 2 minutos después de configurar el crontab y revisa:

```bash
tail -20 /tmp/cron.log
```

Debes ver una salida como esta:

```
=====================================
 INICIANDO CRON DEL SISTEMA
Fecha: 2026-05-22 08:00:00
=====================================
 Consultando tareas...
 Ejecutando: Procesar Cola Correos
=====================================
 CRON FINALIZADO
Hora: 2026-05-22 08:00:03
=====================================
```

Si el archivo está vacío o no se creó, el cron no está corriendo. Verifica con:

```bash
sudo systemctl status cron      # Ubuntu/Debian
sudo systemctl status crond     # CentOS/RHEL
```

---

## 4. Bitácoras en la aplicación

Adicional al log del servidor, cada ejecución manual queda registrada en la BD
a través del `HelperLog`. Puedes consultarlas desde la DB, donde verás quién ejecutó cada tarea, cuándo y con qué resultado.
