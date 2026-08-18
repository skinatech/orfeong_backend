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

return [
    'adminEmail' => 'admin@example.com',
    'supportEmail' => 'support@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'OrfeoNg',
    'user.passwordResetTokenExpire' => 3600,
    'maxIntentosLogueo' => 3, //Cantidad maxima de intentos de logueo

    'pathAuth' => 'auth', // Ruta de directorio para guardar archivo de credenciales para almacenamiento
    'googleAuthName' => 'google_drive_auth_config.json', // Nombre de archivo de credenciales para Google Drive
];
