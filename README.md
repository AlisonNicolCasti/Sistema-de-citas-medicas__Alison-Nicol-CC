# Sistema de Citas Médicas

Miniproyecto académico de la ficha ADSO 3407799. El Sprint 1 reúne la especificación, el backlog, el modelo de datos y el prototipo. El Sprint 2 contiene el código de la API REST en Laravel 12 y su esquema para MySQL 8.4.

| Ubicación | Entregable |
| --- | --- |
| sprint-1/ | SRS de referencia, backlog del SRS, modelo relacional y prototipo navegable |
| docs/api.md | Rutas, permisos, parámetros y secuencia de demostración |
| database/migrations/ y database/esquema-mysql.sql | Migración Laravel y esquema SQL de referencia |
| app/ | Controladores, modelos, permisos por rol y reglas de agenda |
| tests/ | Pruebas de disponibilidad y pruebas de integración de la API |

## Iniciar en Laragon

1. Extrae el ZIP. Abre una terminal de Laragon en la carpeta que contiene composer.json.
2. Inicia MySQL desde Laragon. Crea una base de datos vacía llamada citas_medicas o indica en el archivo .env el nombre de otra base vacía que puedas usar.
3. Instala las dependencias y crea el archivo de configuración local. Completa DB_USERNAME y DB_PASSWORD con los datos de tu entorno.

~~~powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan citas:administrador
php artisan serve
~~~

El comando de administración solicita la cuenta inicial por consola. Los perfiles de recepción y profesionales se crean con la API. El registro de pacientes se puede hacer desde recepción o por autorregistro. Toda la demostración debe utilizar datos de prueba.

~~~powershell
php artisan route:list --path=api
php tests/booking-rules.php
composer test
~~~

Las pruebas de integración usan SQLite en memoria y requieren la extensión pdo_sqlite. La aplicación utiliza pdo_mysql con MySQL. Composer necesita acceso a sus repositorios para instalar Laravel y PHPUnit. La sesión utiliza cookies y espera que el cliente esté en el mismo origen. Activa SESSION_SECURE_COOKIE al servir mediante HTTPS.

## Reglas del incremento

- La hora de negocio es America/Bogota. Los horarios de inicio se redondean a la cuadrícula de 15 minutos y la especialidad define la duración completa.
- Una solicitud pendiente carece de hora y profesional y no ocupa la agenda. Asignar una hora válida confirma la cita.
- Se impiden cruces con el mismo profesional o con el mismo paciente. El servicio vuelve a validar la franja al reservar.
- Las escrituras de agenda y citas se coordinan dentro de transacciones con un bloqueo de fila en MySQL. El último administrador activo se protege con un bloqueo separado.
- La desactivación y los cambios de estado conservan registros. El historial de citas y la vinculación simulada quedan en auditoría.
- Las cuatro vistas del prototipo ilustran los flujos del Sprint 1 con datos de demostración. La interfaz conectada a la API y el modelo de recomendaciones corresponden a incrementos posteriores.

## Validación en esta entrega

Consulta [la verificación](docs/verificacion.md) para conocer las comprobaciones ejecutadas y las que requieren dependencias.
