# Verificación de los Sprints 1 y 2

| Comprobación | Resultado |
| --- | --- |
| Compilación sintáctica con PHP 8.3 | 27 archivos PHP y puntos de entrada verificados con php -l, incluidos controladores, migración y pruebas |
| Pruebas de disponibilidad independientes | 8 comprobaciones aprobadas. Incluyen cuadrícula de 15 minutos, citas contiguas, duración por especialidad, cruces, descansos y horas pasadas |
| Esquema SQL en MySQL 8.4.3 | Importado en una instancia temporal independiente. Se verificaron 10 tablas, 12 llaves foráneas y las 2 filas de bloqueo |
| Datos de prueba en MySQL | Se insertaron perfiles y una franja. Una solicitud pendiente sin hora pasó a confirmada durante 45 minutos y se registró en la auditoría. Los cambios de prueba se revirtieron |
| Prototipo HTML | El JavaScript pasó node --check |
| Backlog | 16 ítems extraídos del Anexo L del SRS, con sus prioridades originales |
| Configuración Composer | composer.json válido |
| Pruebas de integración HTTP y migración mediante Laravel | Pendientes. La sesión no pudo conectarse a repo.packagist.org para instalar las dependencias ni resolver composer.lock |

El archivo SQL se verificó directamente en MySQL. Las comprobaciones de autorización, sesiones, respuestas HTTP y migraciones a través de Laravel quedan pendientes de la instalación de dependencias. El directorio tests/Feature contiene las pruebas de integración para ejecutar con composer test.
