# Modelo relacional del Sistema de Citas Médicas

El diagrama muestra las cardinalidades del esquema implementado para el Sprint 2. Complementa el modelo preliminar del Anexo G del SRS.

~~~mermaid
erDiagram
    USUARIOS |o--o| PACIENTES : vincula
    USUARIOS ||--o| PROFESIONALES : identifica
    PROFESIONALES ||--o{ PROFESIONAL_ESPECIALIDAD : habilita
    ESPECIALIDADES ||--o{ PROFESIONAL_ESPECIALIDAD : define
    PROFESIONALES ||--o{ FRANJAS : ofrece
    PACIENTES ||--o{ CITAS : solicita
    PROFESIONALES |o--o{ CITAS : atiende
    ESPECIALIDADES ||--o{ CITAS : clasifica
    USUARIOS ||--o{ CITAS : registra
    USUARIOS |o--o{ AUDITORIA : ejecuta
    PACIENTES ||--o{ VERIFICACION_IDENTIDAD : solicita
    USUARIOS ||--o{ VERIFICACION_IDENTIDAD : emite
~~~

| Entidad | Llaves y restricciones |
| --- | --- |
| Usuarios | PK id. Correo único. Rol principal y estado activo |
| Pacientes | PK id. FK user_id opcional y única. Tipo y número de documento únicos en conjunto |
| Profesionales | PK id. FK user_id obligatoria y única. Registro profesional único |
| Especialidades | PK id. Nombre único. Duración en minutos |
| Profesional–especialidad | PK compuesta por professional_id y specialty_id, ambas FK |
| Franjas | PK id. FK professional_id. Inicio, fin y estado activo |
| Citas | PK id. FK patient_id, specialty_id y created_by obligatorias. FK professional_id e intervalo se asignan al confirmar |
| Auditoría | PK id. FK actor_id opcional. El tipo y el identificador indican el registro auditado |
| Verificación de identidad | PK id. FK patient_id e issued_by obligatorias. Huella del código única, vencimiento y consumo |

La entidad de bloqueo transaccional es de soporte técnico. Las franjas históricas se conservan al desactivarse. En una cita reprogramada, la fila conserva el horario vigente y la auditoría conserva los horarios anteriores.
