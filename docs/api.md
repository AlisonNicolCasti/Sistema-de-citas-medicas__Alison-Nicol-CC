# API REST del Sprint 2

Servidor local de ejemplo: http://localhost:8000. Prefijo /api. Las entradas de fecha y hora se escriben en America/Bogota.

## Consumir la API

1. Envía GET /api/session. Conserva las cookies y el valor csrf_token.
2. Envía POST /api/login con email y password. Agrega X-CSRF-TOKEN y conserva las cookies de la respuesta. Usa el csrf_token renovado para las siguientes escrituras.
3. Envía Accept: application/json en todas las peticiones y Content-Type: application/json cuando envíes un objeto JSON.
4. Envía POST /api/logout al terminar. Obtén otra sesión antes de volver a iniciar.

## Cuentas y catálogos

| Método y ruta | Rol | Entrada y resultado |
| --- | --- | --- |
| GET /session | Invitado o autenticado | Token CSRF para la sesión |
| POST /login | Invitado o autenticado | email, password. Devuelve usuario y token renovado |
| POST /logout | Autenticado | Termina la sesión |
| GET /me | Cualquier perfil activo | Identidad de la cuenta |
| PATCH /me/password | Cualquier perfil activo | current_password, password, password_confirmation. Renueva el token |
| POST /register | Invitado | name, document_type, document_number, email, phone opcional, password y password_confirmation. Si recepción ya creó el perfil, requiere identity_code |
| GET /users, GET /users/{id} | Administrador | Listado paginado o detalle |
| POST /users | Administrador | name, email, password, password_confirmation y role administrador o recepcionista |
| PATCH /users/{id} | Administrador | name, role y active opcionales en cuentas administrativas o de recepción |
| DELETE /users/{id} | Administrador | Desactivación lógica con protección del último administrador activo |
| GET /patients | Administrador y recepción | Listado paginado. El filtro document es opcional |
| POST /patients | Administrador y recepción | name, document_type, document_number, email y phone opcional |
| GET /patients/{id}, PATCH /patients/{id} | Administrador, recepción o paciente propietario | Detalle. La edición admite name y phone |
| DELETE /patients/{id} | Administrador y recepción | Desactiva el perfil si no tiene citas vigentes |
| POST /patients/{id}/identity-code | Administrador y recepción | Código simulado de un solo uso para vincular un paciente previo. Vence en 15 minutos. La API devuelve el código al personal autorizado |
| GET /specialties, GET /specialties/{id} | Cualquier perfil activo | Listado y detalle. Solo administración ve inactivas |
| POST /specialties | Administrador | name y duration_minutes en minutos |
| PATCH /specialties/{id} | Administrador | name, duration_minutes y active opcionales |
| DELETE /specialties/{id} | Administrador | Desactiva una especialidad sin citas vigentes |
| GET /professionals, GET /professionals/{id} | Cualquier perfil activo | Listado y detalle. Solo administración ve inactivos |
| POST /professionals | Administrador | name, email, password, password_confirmation, registration y specialty_ids |
| PATCH /professionals/{id} | Administrador | name, registration, active y specialty_ids opcionales |
| DELETE /professionals/{id} | Administrador | Desactiva el perfil sin citas vigentes |

## Agendas, disponibilidad y citas

| Método y ruta | Rol | Entrada y resultado |
| --- | --- | --- |
| GET /professionals/{id}/schedules | Administrador y profesional propietario | Listado paginado de franjas |
| GET /professionals/{id}/schedules/{schedule} | Administrador y profesional propietario | Detalle de franja |
| POST /professionals/{id}/schedules | Administrador y profesional propietario | starts_at y ends_at en formato YYYY-MM-DD HH:mm |
| PATCH /professionals/{id}/schedules/{schedule} | Administrador y profesional propietario | starts_at y ends_at. Rechaza cambios que invaliden citas confirmadas |
| DELETE /professionals/{id}/schedules/{schedule} | Administrador y profesional propietario | Desactivación lógica si conserva las citas confirmadas |
| GET /availability | Cualquier perfil activo | date YYYY-MM-DD, specialty_id. professional_id y patient_id opcionales según rol |
| GET /appointments | Cualquier perfil activo | Listado paginado. status opcional. El paciente ve sus citas y el profesional las asignadas a su perfil |
| GET /appointments/{id} | Cualquier perfil activo con acceso a la cita | Detalle |
| POST /appointments | Administrador, recepción y paciente | specialty_id y patient_id si actúa personal. Con professional_id y starts_at se intenta confirmar. Sin ambos se crea una solicitud pendiente |
| PATCH /appointments/{id}/assign | Administrador y recepción | professional_id y starts_at para confirmar una solicitud pendiente |
| PATCH /appointments/{id}/reschedule | Administrador, recepción y paciente propietario | professional_id y starts_at. Revalida el horario y registra el cambio |
| PATCH /appointments/{id}/cancel | Administrador, recepción y paciente propietario | Cancela una solicitud pendiente o una cita confirmada antes de su inicio |
| PATCH /appointments/{id}/close | Administrador, recepción y profesional asignado | status atendida o no_asistio. Requiere que la cita confirmada haya comenzado |
| GET /appointments/{id}/history | Cualquier perfil activo con acceso a la cita | Historial paginado de creación, asignación y transiciones |

Las rutas de actualización creadas con apiResource también admiten PUT. La edición de franjas acepta PUT o PATCH. Las transiciones de citas usan PATCH. Los listados aceptan page.

| Código | Situación |
| --- | --- |
| 200 | Consulta o modificación realizada |
| 201 | Recurso creado |
| 204 | Sesión cerrada o desactivación realizada |
| 401 | Credenciales rechazadas o sesión ausente |
| 403 | Rol sin permiso o perfil inactivo |
| 404 | Recurso inexistente o fuera del ámbito de consulta |
| 409 | Cruce de horarios, transición incompatible, duplicado detectado por la base o conflicto de agenda |
| 419 | Token CSRF ausente o vencido |
| 422 | Datos inválidos |
| 429 | Límite de solicitudes alcanzado |

## Demostración

1. Inicia sesión como administrador. Crea una especialidad de 45 minutos y un profesional asociado.
2. Crea para el profesional una franja futura entre las 08:00 y las 12:00. Registra un paciente de prueba.
3. Consulta /availability para esa fecha. Reserva a las 09:00 con la especialidad, el profesional y el paciente. La cita debe terminar a las 09:45.
4. Intenta reservar a las 09:15 para el mismo profesional. La respuesta esperada es 409.
5. Crea una solicitud pendiente sin horario. Comprueba que la disponibilidad no cambia. Asigna una hora libre y consulta su historial.
6. Intenta recortar la franja de forma que excluya una cita confirmada. La respuesta esperada es 409.
7. Reprograma o cancela antes del inicio y consulta nuevamente el historial.
