## Configuración

La configuración de una cola se hace en [common/config/main.php](../../../common/config/main.php), y se debe agregar en `components` así:

```php
        'nameQueue' => [
            'class' => \yii\queue\<driver>\Queue::class,
            // Other driver options
        ],
```

Allí se debe indicar el tipo de *driver* a utilizar y se debe añadir las opciones según el *driver*. También se debe incluir en el `bootstrap` el nombre de la cola.

Para más información: [Documentación de Yii2 Queue extension](https://www.yiiframework.com/extension/yiisoft/yii2-queue/doc/guide/2.0/en)

### Drivers
Se cuentan con diferentes *drivers* según como se maneje los datos de la cola.

#### File
Se debe añadir 'path' indicando la ruta donde se va a guardar los datos de la cola:

```php
        'nameQueue' => [
            'class' => \yii\queue\file\Queue::class,
            'path' => '@api/runtime/name_queue',
        ],
```

#### DB
Se debe añadir la información sobre la base de datos:

```php
        'nameQueue' => [
            'class' => \yii\queue\db\Queue::class,
            'db' => 'db', // DB connection component or its config 
            'tableName' => '{{%queue}}', // Table name
            'channel' => 'default', // Queue channel key
            'mutex' => \yii\mutex\MysqlMutex::class,
        ],
```



## Ejecución

Se pueden configurar *workers* para la ejecución de la cola. Aquí se presentan dos alternativas según si se requiere que los trabajos en la cola se ejecuten inmediamente en lo posible, o si se seben ejecutar cada cierto tiempo:

### Systemd
Con Systemd se puede configurar para que la cola se ejecute de manera continúa. Para eso, se debe crear un archivo de configuración con el nombre de `nameQueue.service` en `/etc/systemd/system/` y debe contener lo siguiente:

```markdown
[Unit]
Description=Yii Queue Worker for {description}
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/html
ExecStart=/usr/bin/php /var/www/html/ng_backend/yii name-queue/listen
Restart=on-failure

[Install]
WantedBy=multi-user.target
```

donde `name-queue` sería si la cola se llama `nameQueue`.

En la carpeta [systemd](systemd/) se encuentran los archivos para las colas configuradas.

### Cron
Para ejecución programada, se puede utilizar cron. Por ejemplo:

```console
* * * * * /usr/bin/php /var/www/html/ng_backend/yii name-queue/run
```

donde `name-queue` sería si la cola se llama `nameQueue`.