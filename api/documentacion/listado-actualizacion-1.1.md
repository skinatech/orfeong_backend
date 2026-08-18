[<- Volver](README.md) \
[Ver códigos de estado de respuesta estandar](codigos_estado_respuesta.md)
[Ver códigos de estado de respuesta utilizados en el sistema](codigos_estado_respuesta_utilizados.md)

# Skinatech v1.1

## Esados
<strong>Fecha Actualización:</strong> 26-09-2023
<strong>Nombre:</strong> FR: Manejo de estados en base de datos
<strong>Descripción:</strong> Esta característica permite manejar de forma administrable los estados del sistema lo que implica modificar los archivos asociando estos estados administrables.

## Multiples responsables
<strong>Fecha Actualización:</strong> 20-09-2023
<strong>Nombre:</strong> FR: Reasignacion de un mismo radicado a varios usuarios
<strong>Descripción:</strong> Esta característica que se presenta en barios clientes la han esta solicitando "Un mismo radicado de salida puede enviarse a varios usuarios para visto bueno y aprobadores, permitir compartir los radicados de entrada a varios usuarios, de tal forma que cada usuario aporte los documentos y comentarios necesarios para emitir una sola respuesta"

## Subexpedientes
<strong>Fecha Actualización:</strong> 05-09-2023
<strong>Nombre:</strong> FR-Sub-expedientes / Volumenes
<strong>Descripción:</strong> Se requiere poder crear subexpedientes (carpetas) dentro de otro expediente, se permite hacer desde el listado inicial o desde la visualización del expediente, esta funcionalidad aplica tambien para el sistema de archivos, de esta forma se cumple el requerimiento del expediente debe reflejarse igual en el sistema de archivos.

## No requiere respuesta
<strong>Fecha Actualización:</strong> 24-08-2023
<strong>Nombre:</strong> FR-Funcionalidad no requiere respuesta (NRR)
<strong>Descripción:</strong> Cuando los documentos son informativos y no requieren respuesta se debe poder marcar de esta forma y asi diferenciarlos de los documentos que si se gestionan y tramitan con alguna respuesta, esto es una transacción que se puede asignar o no al tipo de radicado.

## Documento en mas de un expediente sin duplicidad
<strong>Fecha Actualización:</strong> 23-08-2023
<strong>Nombre:</strong> FR-Documento asociado a diferentes partes sin duplicidad
<strong>Descripción:</strong> El software debe permitir que un documento pueda estar ubicado en diferentes partes de la estructura de clasificación, sin que esto signifique la duplicación del documento, esto implica en la estructura de archivos refleje el mismo contenido del expediente.

## Exportar historico del expediente
<strong>Fecha Actualización:</strong> 31-07-2023
<strong>Nombre:</strong> FR-Exportar historia de expediente electronico [B,2]
<strong>Descripción:</strong> El software debe permitir que el historial de eventos del expediente electrónico pueda ser exportado, esto se esta aplicando tanto para la selección de un expediente como de muchos expediente.

## Modificación de reportes
<strong>Fecha Actualización:</strong> 27-07-2023
<strong>Nombre:</strong> BG-Agregar columna medio de recepción en reporte y 5000 registros
<strong>Descripción:</strong> Se debe hacer ajuste en los reportes para que permita descargar la data del reporte cuando son mas de 5000 registros en u archivo excel.... esto se debe hacer ya que al despliegar en la interfaz una cantidad mayor a este valor sale error de conexión.

## Separación del nombre completo en campos diferentes
<strong>Fecha Actualización:</strong> 25-07-2023
<strong>Nombre:</strong> TD-Separar campos de Primer Nombre y Primer Apellido
<strong>Descripción:</strong> Se esta guardando Nombres y apellidos en un solo campo y deberia ser Primer nombre y Segundo nombre .. en campos separados.

## Configuración del sistema por base de datos
<strong>Fecha Actualización:</strong> 25-07-2023
<strong>Nombre:</strong> FR-Toda configuracion a una TABLA "configs" a la base de datos [A,3]
<strong>Descripción:</strong> Poner toda la configuración del sistema en la base de datos, en una tabla con valores por defecto, esta debe tener una llave / valor con la configuración.