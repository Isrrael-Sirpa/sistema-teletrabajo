# Guía técnica de instalación, operación y recuperación

**Sistema de Gestión de Correspondencia y Teletrabajo**\
**Motor de base de datos documentado: MySQL**\
**Fecha de análisis: 2 de diciembre de 2026**

## Alcance y criterio de lectura

Esta guía se elaboró a partir del código, las migraciones, los ejemplos de despliegue y la documentación del repositorio. Describe MySQL como motor para el entorno institucional solicitado.

Hay una inconsistencia relevante en el repositorio: `docs/arquitectura/MODELO_DATOS.md` documenta MySQL 8.4+ e incluye detalles MySQL, pero `.env.example`, `config/database.php` y varios documentos de despliegue todavía seleccionan PostgreSQL. También existen pruebas de integración PostgreSQL. Para desplegar en MySQL hay que definir `DB_CONNECTION=mysql`, revisar las migraciones y validar la versión institucional con una base MySQL de pruebas antes de producción. No se deben copiar los parámetros PostgreSQL de los ejemplos existentes.

En cada sección, los elementos comprobables en el repositorio se describen como configuración existente; el dimensionamiento y las políticas que el código no fija se presentan como recomendaciones iniciales, pendientes de aprobación y medición institucional.

## 1. Arquitectura y entorno tecnológico

### Arquitectura de software

El sistema utiliza una arquitectura cliente-servidor con un backend monolítico modular en Laravel. El navegador accede a páginas Blade y componentes interactivos Livewire. Nginx entrega los recursos estáticos y deriva las peticiones PHP a PHP-FPM. Laravel gestiona autenticación, validación, autorización, reglas de negocio y persistencia en MySQL. Los documentos adjuntos se guardan en almacenamiento privado del servidor, fuera del directorio público.

El código separa controladores y componentes de interfaz, Form Requests, Policies y middleware, servicios de aplicación, modelos Eloquent, eventos y notificaciones. No se encontraron Docker, Kubernetes, pipeline CI/CD ni proveedor cloud configurados. Redis y almacenamiento tipo S3 aparecen como opciones futuras. La configuración de ejemplo usa cola síncrona.

### Stack tecnológico verificado

| Capa | Tecnología y evidencia |
|---|---|
| Backend | PHP `^8.3` en `composer.json`; Laravel `^13`; Livewire `^4`; Blade. |
| Interfaz | Tailwind CSS 4, Vite 7 y JavaScript. Alpine.js se incluye con Livewire. |
| Base de datos objetivo | MySQL 8.4+ con InnoDB y `utf8mb4`, según `docs/arquitectura/MODELO_DATOS.md`. Debe verificarse que la configuración efectiva use MySQL. |
| Servidor de producción de ejemplo | Linux, Nginx y PHP-FPM. El pool de ejemplo usa socket PHP 8.5. |
| Archivos | Flysystem y disco privado local; documentos bajo `storage/app/documents`. |
| Pruebas | PHPUnit 12.5; `phpunit.xml` usa SQLite en memoria. El repositorio también tiene pruebas de integración PostgreSQL; falta una validación equivalente con MySQL. |
| Servicios adicionales | No se encontró monitoreo externo, Docker, CI/CD ni cloud configurado. El correo se parametriza con variables `MAIL_*` si se habilita. |

### Hardware y red recomendados

El repositorio no contiene un dimensionamiento de capacidad medido. Como punto de partida para una instalación pequeña se recomienda un servidor Linux con **2 vCPU, 4 GB de RAM y SSD con 40 GB libres**. Para más concurrencia o crecimiento de archivos, iniciar con **4 vCPU y 8 GB de RAM**. Ajustar almacenamiento a partir del volumen actual y la proyección: adjuntos existentes + crecimiento mensual por el periodo de retención + margen operativo mínimo del 30%. Mantener respaldos en otro volumen o servidor.

Publicar HTTPS por TCP/443. Mantener TCP/80 solo para redirección HTTP o validación del certificado. Restringir MySQL TCP/3306 a localhost o a la red privada de la aplicación y administración; nunca publicarlo a Internet. Limitar SSH a IP administrativas, llaves y MFA cuando la plataforma lo permita. **100 Mbps** es una referencia de conectividad inicial, no un requisito medido; adjuntos grandes o mayor concurrencia pueden requerir más.

## 2. Guía de instalación y despliegue

### Aprovisionamiento desde cero

Los pasos siguientes asumen Ubuntu/Debian; adaptar los nombres de paquetes, rutas, dominio y cuentas a la política institucional.

1. Crear una VM Linux con actualizaciones de seguridad, DNS y nombre TLS definidos. Abrir únicamente SSH administrativo, HTTP de redirección y HTTPS.
2. Instalar Nginx, PHP-FPM y extensiones PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `curl`, `xml`, `intl` y `opcache`; además Composer 2 y Node.js compatible con `package-lock.json`.
3. Instalar MySQL 8.4 o la versión institucional compatible. Crear una base InnoDB en `utf8mb4` y una cuenta de aplicación sin privilegios globales.
4. Desplegar un commit revisado junto con `composer.lock` y `package-lock.json`. Mantener `.env`, `.git`, pruebas, respaldos y datos fuera de `public/`.
5. Configurar `.env` con secretos propios y conexión MySQL; preparar permisos mínimos para `storage` y `bootstrap/cache`.
6. Instalar dependencias, compilar recursos, revisar y aplicar migraciones, ejecutar seeders revisados y crear el administrador inicial.
7. Configurar TLS y cron del Scheduler, validar Nginx y PHP-FPM, revisar logs y ejecutar el checklist funcional con datos ficticios antes de abrir el servicio.

### Base y usuario MySQL

Ejemplo para una red privada. Reemplazar el host autorizado por la IP exacta del servidor PHP:

```sql
CREATE DATABASE sistema_teletrabajo
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'sistema_app'@'10.%'
  IDENTIFIED BY 'SECRETO_ENTREGADO_POR_CANAL_SEGURO';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP
  ON sistema_teletrabajo.* TO 'sistema_app'@'10.%';
FLUSH PRIVILEGES;
```

Reemplazar `10.%` por el host o segmento privado concreto. Las migraciones requieren permisos DDL; si la política separa despliegue y ejecución diaria, usar una cuenta temporal de migración y una cuenta con menos permisos para operación normal. No conceder `SUPER` ni acceso global. Activar TLS de MySQL si la conexión cruza hosts.

### Dependencias y variables de entorno

Comandos para instalar dependencias fijadas y compilar recursos:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
```

Variables críticas en `.env` (no versionar ni compartir secretos):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://dominio-institucional
APP_KEY=clave-unica-generada-para-esta-instalacion
APP_TIMEZONE=America/La_Paz

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistema_teletrabajo
DB_USERNAME=sistema_app
DB_PASSWORD=secreto-seguro
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
LOG_STACK=daily
LOG_LEVEL=warning
QUEUE_CONNECTION=sync
```

El `.env.example` actual declara `DB_CONNECTION=pgsql`, puerto `5432` y variables SSL de PostgreSQL. No copiar esos valores al entorno MySQL. `config/database.php` sí contiene una conexión MySQL y la opción `MYSQL_ATTR_SSL_CA`. No regenerar `APP_KEY` en una instalación con datos: impediría descifrar valores existentes.

### Desarrollo, pruebas y producción

El proyecto ofrece estos scripts Composer:

```bash
composer run setup
composer run dev
composer run test
```

`setup` instala dependencias, crea `.env` desde `.env.example` si falta, genera `APP_KEY`, migra, instala paquetes JS y compila recursos. Antes de usarlo, corregir las variables para MySQL cuando corresponda. `dev` inicia `php artisan serve`, `queue:listen`, `pail` y Vite; es para desarrollo, no producción. `test` corre PHPUnit con configuración aislada; el archivo `phpunit.xml` utiliza SQLite en memoria.

Secuencia de actualización en producción, tras un respaldo verificable y la revisión de migraciones:

```bash
php artisan down --retry=60
php artisan migrate --force
php artisan db:seed --force
php artisan app:create-initial-admin
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

Revisar seeders antes de ejecutarlos y confirmar que son idempotentes. Nunca usar `migrate:fresh` ni `db:wipe` en producción. `npm run build` genera `public/build`; no ejecutar el servidor de desarrollo Vite en producción.

## 3. Administración y mantenimiento

### Cuentas, permisos y certificados

Usar una cuenta de despliegue para publicar el código y el usuario de PHP-FPM solo para ejecutar la aplicación. El ejemplo de pool usa `www-data`. PHP necesita lectura del código y escritura limitada a `storage` y `bootstrap/cache`. No usar permisos `777`. Configurar como raíz web únicamente `public/`; mantener `.env` y `storage/app/documents` fuera del acceso HTTP.

La aplicación usa roles y permisos con Spatie Laravel Permission y Policies en backend. Los permisos de archivos del servidor no sustituyen la autorización de la aplicación. Usar cuentas nominativas de administración, restringir SSH, registrar cambios y custodiar credenciales de forma segura.

El ejemplo Nginx usa certificados bajo `/etc/letsencrypt`, redirección HTTP a HTTPS y protocolos TLS 1.2/1.3. Instalar renovación automática y verificarla. Activar HSTS cuando estén comprobados el certificado, su renovación y la cobertura de subdominios.

### Logs y monitoreo

| Tipo | Ubicación o estado |
|---|---|
| Laravel | `storage/logs`; configuración diaria en `config/logging.php`. `.env.example` configura retención de 14 días. |
| Nginx | `/var/log/nginx/sistema-teletrabajo.access.log` y `sistema-teletrabajo.error.log`, según el virtual host de ejemplo. |
| PHP-FPM | `/var/log/php/sistema-teletrabajo-fpm.log`, según el pool de ejemplo. |
| Auditoría funcional | Tablas `registros_auditoria` y `eventos_documentos`, separadas de los logs técnicos. |
| Rendimiento | No se encontró agente de monitoreo configurado. Se recomienda vigilar HTTPS, CPU, RAM, disco, MySQL, vencimiento TLS, errores 5xx, Scheduler y antigüedad/resultado de respaldos. |

Limitar lectura de logs al personal autorizado, rotarlos y no incluir contraseñas, tokens o contenido de documentos. Evitar registrar datos personales en logs de acceso extendidos.

### Tareas programadas y colas

El Scheduler registra `documents:process-deadlines` una vez al día a la hora configurada, **08:00 por defecto**, en `America/La_Paz` y sin solapamiento. Añadir el cron al usuario de servicio:

```cron
* * * * * cd /var/www/sistema-teletrabajo && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

La guía de despliegue del repositorio propone `QUEUE_CONNECTION=sync`; no requiere un worker persistente ni Redis para esa configuración. Si se activa una cola real, desplegar y supervisar workers, reintentos y cola de fallos.

## 4. Base de datos y respaldos

### Modelo entidad-relación resumido

La base relacional usa claves foráneas, índices y restricciones; el modelo de datos la define en MySQL 8.4+ con InnoDB. Relaciones nucleares:

```text
unidades_organizacionales 1—N usuarios
unidades_organizacionales 1—N documentos (unidad de origen)
tipos_documentos 1—N documentos
documentos 1—N destinatarios_documentos
documentos 1—N versiones_documentos 1—N archivos_documentos
documentos 1—N eventos_documentos y concesiones_acceso_documentos
usuarios N—N roles N—N permisos (tablas pivote)
actividades_unidad N—N usuarios (responsables)
actividades_unidad 1—N avances_actividades
```

### Diccionario breve de datos

| Tabla | Propósito y relaciones principales |
|---|---|
| `unidades_organizacionales` | Jerarquía de Facultad, carreras y Kardex; se referencia desde usuarios y documentos. |
| `usuarios` | Cuentas, correo, estado y unidad asociada; contraseña con hash. |
| `roles`, `permisos`, `modelo_tiene_roles`, `modelo_tiene_permisos`, `rol_tiene_permisos` | Control RBAC y asignación de permisos mediante Spatie. |
| `tipos_documentos` | Catálogo de tipos institucionales. |
| `contadores_documentos` | Secuencia por unidad de origen y año para correlativos. |
| `documentos` | Expediente: código, tipo, unidad origen, creador, asunto, estado, prioridad, confidencialidad y fechas. |
| `destinatarios_documentos` | Destino por unidad/persona, estado, responsable y decisión individual. |
| `versiones_documentos`, `archivos_documentos` | Historial de entregas y metadatos del adjunto: ruta privada, nombre, MIME, tamaño y SHA-256. |
| `tareas_revision_documentos`, `observaciones_documentos` | Asignaciones de revisión y comentarios internos. |
| `concesiones_acceso_documentos` | Acceso explícito y temporal a documentos restringidos. |
| `eventos_documentos`, `registros_auditoria` | Historial documental y auditoría transversal de seguridad. |
| `actividades_unidad`, `responsables_actividades`, `avances_actividades`, `archivos_actividades` | Trabajo asignado, responsables, progreso y archivos. |
| `delegaciones_temporales`, `permisos_delegaciones_temporales` | Delegación acotada por fecha y permisos. |
| `notificaciones`, `sesiones`, `cache`, `jobs` | Avisos y tablas de soporte de Laravel. `jobs` se usa si se habilita cola en base de datos. |
| `solicitudes_estudiantes` | Solicitudes de atención estudiantil y su flujo. |

El diccionario con campos principales está en `docs/arquitectura/MODELO_DATOS.md`; las relaciones físicas y su evolución están en `database/migrations`. Contrastar con `SHOW TABLES` y `SHOW CREATE TABLE` en el servidor real: el diseño escrito no demuestra por sí solo qué migraciones ya fueron aplicadas.

### Política inicial de respaldos recomendada

El repositorio no configura respaldos automáticos ni define una política vigente. Propuesta para aprobación institucional:

- Respaldo lógico completo diario de MySQL con `mysqldump --single-transaction` para InnoDB.
- Habilitar binary logs con rotación si se requiere recuperación a un punto en el tiempo.
- Copiar diariamente `storage/app/documents` junto con la base de datos.
- Mantener una copia cifrada fuera del servidor y de su volumen/cuenta operativa.
- Retención inicial sugerida: 14 diarios, 8 semanales y 12 mensuales.
- Validar código de salida, tamaño y SHA-256; hacer restauración aislada trimestral y antes de actualizaciones importantes.

Ejemplo, ejecutado con una cuenta de backup y secretos fuera de la línea de comandos:

```bash
mysqldump --single-transaction --routines --triggers --events --hex-blob \
  --default-character-set=utf8mb4 sistema_teletrabajo > database.sql
tar -czf documents.tar.gz \
  -C /var/www/sistema-teletrabajo/storage/app documents
sha256sum database.sql documents.tar.gz > SHA256SUMS
```

No escribir la contraseña en el comando, historial o repositorio. Inyectarla desde un gestor de secretos o archivo de opciones con permisos `0600`. Cifrar el conjunto antes de transferirlo; custodiar la clave separada de las copias.

### Restauración en entorno aislado

1. Seleccionar dump, archivos y versión de código de la misma ventana; recuperar la clave de cifrado desde custodia institucional.
2. Verificar SHA-256 y descifrar en un host aislado. Bloquear correo y notificaciones externas.
3. Crear base MySQL vacía y usuario temporal; confirmar versión, `utf8mb4` y permisos.
4. Importar el dump con `mysql`; restaurar los adjuntos bajo `storage/app/documents` manteniendo permisos privados.
5. Desplegar el mismo commit y dependencias fijadas. Crear `.env` de recuperación con credenciales aisladas y `APP_KEY` compatible respaldada.
6. Ejecutar `php artisan migrate:status`; nunca `migrate:fresh`. Comparar conteos, auditoría, documentos y hashes SHA-256 de una muestra de archivos.
7. Probar login controlado, acceso autorizado, reportes y Scheduler sin enviar correos; registrar diferencias y duración.
8. Para recuperar producción, poner la aplicación en mantenimiento, detener escrituras, conservar copia del estado dañado, restaurar base y archivos como unidad, validar y habilitar tráfico.

## 5. Recuperación ante desastres y seguridad

### Protocolo ante una caída crítica

1. Registrar hora, alcance, última operación conocida y alertas; asignar responsable técnico y canal de coordinación.
2. Comprobar DNS/TLS y HTTPS. Revisar logs Nginx, PHP-FPM y Laravel, espacio disponible, memoria y procesos.
3. Verificar MySQL: servicio, conectividad privada, espacio, conexiones, errores y consulta de salud. No exponer 3306 para diagnosticar.
4. Revisar permisos de `storage` y `bootstrap/cache`, último backup, Scheduler y cambios de despliegue recientes.
5. Aplicar reversión de código o recuperación de datos según evidencia. Acordar el punto de recuperación y la pérdida potencial de transacciones antes de restaurar.
6. Validar autenticación, archivos privados, consulta/creación documental, consistencia entre base y adjuntos, logs y tareas; retirar mantenimiento.
7. Registrar causa, impacto, duración, punto de recuperación, acciones y pendientes, evitando copiar datos personales innecesarios.

El repositorio no define SLA, RTO ni RPO. Como punto de partida para aprobación: **RPO máximo de 24 horas** con backup diario y **RTO objetivo de 8 horas** con recuperación manual. Los binary logs y una copia fuera del sitio pueden reducir RPO, pero requieren configuración y pruebas específicas.

### Seguridad y actualizaciones

- **Firewall:** público 443; puerto 80 solo para redirección; MySQL 3306 privado; SSH restringido. Deshabilitar autoindex y bloquear archivos ocultos, `.env`, logs y dumps.
- **Cifrado en tránsito:** TLS 1.2/1.3 para web, HTTPS obligatorio y cookies Secure, HttpOnly y SameSite=Lax. Habilitar HSTS tras validar certificado y renovación. Configurar TLS MySQL entre hosts.
- **Cifrado en reposo:** adjuntos en disco privado; cifrar volúmenes y respaldos con claves bajo custodia institucional. El repositorio no demuestra cifrado del volumen.
- **Secretos:** `.env` con permisos restrictivos y fuera de Git; `APP_DEBUG=false`; custodiar APP_KEY y claves TLS; rotar credenciales mediante cambio controlado.
- **Parches:** aplicar actualizaciones de seguridad del sistema operativo, PHP, Laravel y MySQL en preproducción; revisar `composer.lock` y `package-lock.json`; validar pruebas y restauración antes de publicar. Evitar actualizaciones forzadas de dependencias en producción.

## Referencias del repositorio

- `composer.json`, `package.json` y archivos lock: dependencias y comandos.
- `config/database.php`, `config/logging.php`, `config/session.php`, `config/queue.php`: configuración efectiva disponible.
- `database/migrations/`: esquema implementado y evolución de tablas.
- `docs/arquitectura/MODELO_DATOS.md`: diseño de entidades y campos MySQL.
- `docs/DESPLIEGUE_PRODUCCION.md`, `docs/BACKUP_RESTORE.md` y `deploy/`: ejemplos operativos existentes; sus comandos de base todavía son PostgreSQL y deben sustituirse por MySQL antes de reutilizarlos.
- `.env.example` y `phpunit.xml`: entorno de ejemplo y base aislada de pruebas.
