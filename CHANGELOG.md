# Changelog
Cambios en workflow original

## v2
### Added
### Modelos
- api/models/workflow/* Cambian las clases a 4 modelos 
- WfNodo el nodo es el (estado o acción a desempeñar)
- WfWorkflow es el workflow que contiene el proceso. Es el contenedor de nodos (Comjunto de nodos para una tarea)
- WfWworkflowManager es el coordinador de las acciones de workflow, pensado para reemplazar el diseño de helper
- WfWorkflowMonitor es el log de los workflows. Para saber el estado actual se consulta esta tabla, el ultimo registro por radicado es el estado actual.

### Controladores
 - NodoController es el controlador para crud de nodos.
 - WorkFlowController es el controlador crud de workflow.
 - pensados para enviar al front y recibir solicitudes de creación de workflows y nodos
 - TestWorkflowController es un controlador de pruebas para ver el flujo en el back sin activar el front

 ### Changed
 - Remover la interfaz Artefacto simplificando el diseño para mvc y tablas
 - Reducción de cantidad de tablas
 - Ahora la estructa de decisión es un nodo
 - estructura de bases de datos, adición de ejemplo