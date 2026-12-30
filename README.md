# Orions Gym

Sistema de gestión del gimnasio Orions. Tiene tres partes:

| Parte | Dirección | Quién la usa |
| --- | --- | --- |
| Sitio público (landing) | `/` | Cualquiera: planes y novedades |
| Portal del socio (app del celular) | `/mi-perfil` | Los clientes del gimnasio |
| Panel de administración | `/admin` | El personal: dueños y profes |

Todos entran por la misma pantalla, `/ingresar`: el socio va a su portal y el personal al panel.

Hay dos tipos de cuenta: **personal** y **socios**. El personal tiene dos roles: **Administrador**
(todo el panel, incluidos los precios de los planes, la página pública, las cuentas del personal y el manual) y **Profe**
(clientes, cobros, membresías, cortesías, QR de ingreso y anuncios; ve los planes, pero no los cambia). Las cuentas del
personal se crean desde el panel, en Admin del sitio → Personal.

## Índice

1. [Guía de uso para el personal](#guía-de-uso-para-el-personal)
2. [Guía de uso para el socio](#guía-de-uso-para-el-socio)
3. [Sitio público](#sitio-público)
4. [Tareas automáticas](#tareas-automáticas)
5. [Puesta en marcha en desarrollo](#puesta-en-marcha-en-desarrollo)
6. [Despliegue en Hostinger](#despliegue-en-hostinger)
7. [Seguridad en producción](#seguridad-en-producción)
8. [Referencia técnica](#referencia-técnica)

## Guía de uso para el personal

Se entra en `/ingresar` con el email y la contraseña de la cuenta (`/admin/login` redirige ahí). El menú
tiene **Escritorio**, **Clientes**, **QR de ingreso**, **Aperturas en feriado**, **Ingresos**, **Tablero** y
**Manual de uso** (Aperturas, Tablero y Manual, solo el administrador), y los grupos **Kiosco**, **Rutinas** y **Admin del sitio**.

### Escritorio

Muestra tres contadores:

- **Entrenando:** clientes con la cuota al día.
- **Deben la cuota:** clientes “En pausa” (terminaron su mes y les toca renovar).
- **Vencen en 7 días:** clientes “Entrenando” o “Activo temporal” que vencen entre hoy y los
  próximos siete días.

Debajo está **Para cobrar**: los clientes cuyo vencimiento ya pasó o cae en los próximos siete
días, y los que deben un saldo de una cuota pagada en partes. Desde cada fila se abre la ficha o se inicia el cobro.

Si algún socio cumple años, al final aparece **Cumplen años hoy**, con **Saludar** por WhatsApp para quienes
aceptaron novedades. El texto está en `config/gym.php` (`whatsapp.birthday`).

### Clientes

**Dar de alta.** Botón **Crear cliente**. La primera pestaña pide los datos (nombre, apellido,
DNI, fecha de nacimiento, celular, email) y, al final, las observaciones y dolencias. La segunda
permite subir la foto (JPG, PNG o WebP, hasta 10 MB) y el certificado de salud (PDF o foto,
hasta 2 MB). La foto se guarda en 800×800 y la del certificado en 2000 px como máximo. DNI y email no se pueden repetir, ni siquiera con clientes dados de baja.

**Buscar.** Por nombre, apellido o DNI. Las pestañas filtran por estado, y los filtros muestran los
dados de baja o la situación del certificado de salud (sin certificado, sin fecha, vigente, por vencer o
vencido). El vencimiento del certificado es opcional y solo avisa: no bloquea el ingreso.

**Ficha.** Reúne datos personales, estado, vencimiento, membresía vigente, créditos, último pago
e información de salud, con pestañas para las membresías y el historial de pagos. La foto y el
certificado se guardan en un almacenamiento privado y se abren con enlaces que vencen a los 30
minutos.

**Modificar.** Botón **Editar** de la ficha o del listado.

**Dar de baja.** Es una baja lógica: el cliente desaparece del listado y ya no puede entrar al
portal, pero se conserva su historial. Se puede restaurar desde el filtro de dados de baja.

**Acceso del socio al portal.** No hay que crearle nada: todo cliente cargado entra al portal con
su DNI como usuario y contraseña, y en el primer ingreso el sistema lo obliga a elegir una
contraseña propia (ver [Guía de uso para el socio](#guía-de-uso-para-el-socio)).

### Membresías

Una membresía une a un cliente con un plan: fecha de inicio, vencimiento, estado y créditos. Se
crean desde la ficha del cliente, pestaña **Membresías**. Al crearla, los créditos se copian del
plan y vence un mes después del inicio.

| Estado del cliente | Significado |
| --- | --- |
| Entrenando | Cuota al día |
| En pausa | Terminó su mes: le toca renovar |
| Activo temporal | Entra por cortesía hasta renovar |
| Congelado | Pausó su membresía por vacaciones o lesión |
| Inactivo | Sin actividad |

| Estado de la membresía | Puede entrar al gimnasio | Admite pagos |
| --- | --- | --- |
| Entrenando | Sí | Sí |
| En pausa | No | Sí |
| Activo flex | Sí, por cortesía | Sí |
| Congelada | No | Solo el saldo que deba |
| Vencida | No | No |

### Cobrar

**Registrar pago**, desde el Escritorio, el listado o la ficha del cliente. Se elige la membresía
(si tiene más de una), el monto y el medio: efectivo o transferencia. El monto se sugiere solo y
se puede cambiar: en efectivo es el precio en efectivo del plan (si lo tiene cargado) y con otro
medio el precio normal. Al cambiar el medio, el monto se vuelve a calcular. Queda guardado quién cobró y cuándo.

- El cobro de un mes deja al cliente en **Entrenando**.
- Si la membresía ya había terminado su ciclo (En pausa, Activo flex o con la fecha pasada), el
  pago **inicia el mes nuevo**: un mes de vigencia desde el día del pago y los créditos del plan.
  No se arrastran los créditos que sobraron ni los que quedó debiendo.
- Si la membresía todavía está en su ciclo, el cobro pregunta **¿Qué paga?**
  - **Mes en curso:** el pago no cambia fechas ni créditos.
  - **Próximo mes:** suma un mes desde el vencimiento. Los créditos se reinician cuando empieza ese
    mes, sin arrastrar el saldo.
- **Pago en partes:** si el monto es menor al precio del plan, pregunta si el resto **queda debiendo**
  (y para cuándo) o **es un descuento**. Lo que debe se guarda en `memberships.saldo_pendiente` y
  `saldo_vence`, y no le impide entrar.
- **Saldo pendiente:** el próximo cobro lo ofrece primero. Pagarlo baja la deuda, pero no renueva: se
  guarda con `payments.concepto = saldo`, que la recarga de la madrugada ignora.
- Los pagos no se editan ni se borran. En la pestaña **Pagos**, un administrador puede **Corregir** (monto
  o medio: lo reemplaza por otro con la misma fecha) o **Anular** (deshace lo que cambió en la
  membresía, si todavía se puede). El original queda tachado, con el motivo, y no suma. Ver
  `PaymentCorrectionService`; toda consulta que sume pagos tiene que usar `Payment::active()`.

### Congelar una membresía

Acción **Congelar** en la ficha del cliente o en su membresía, para vacaciones o lesiones. Solo una
membresía Entrenando y sin vencer, hasta `GYM_FREEZE_MAX_DAYS` días por vez (30 de fábrica).

- Mientras está congelada el socio no puede entrar ni se le cobra la cuota. Si debía un saldo, se le puede
  cobrar.
- Vuelve sola en la fecha prevista, o antes con **Reanudar**. El vencimiento se corre los días que
  realmente estuvo congelada y conserva sus créditos.
- Un mes pagado por adelantado también se corre: arranca cuando termina el mes en curso.

### Tablero del dueño

**Tablero** (`/admin/tablero`), solo administradores: altas, bajas, renovación y cobrado del mes contra el
anterior, ingreso esperado del mes que viene, planes más vendidos y horarios pico. Una **baja** es un socio con
30 días vencido sin pagar (`MembershipTerm::GRACE_DAYS`); los congelados no cuentan. Los meses anteriores se
reconstruyen con los pagos de cuota vigentes (`App\Services\Owner\MemberMovement`): no hay tablas nuevas.

### Dar cortesía

Acción **Dar cortesía** en la ficha del cliente o en su membresía. Pasa una membresía
**Entrenando** o **En pausa** a **Activo flex** y al cliente a **Activo temporal**: puede escanear
y entrar aunque su fecha haya terminado. No cambia la fecha ni los créditos, y no termina sola:
dura hasta que el socio paga o hasta que se le cambia el estado a mano.

### Rutinas

Menú **Rutinas**. Las puede armar y asignar cualquiera del personal; darlas de baja es solo de administradores.

- **Ejercicios.** Catálogo con grupo muscular, indicaciones, foto y enlace de YouTube. Trae 38 ejercicios.
- **Plantillas.** Rutinas modelo con días, series, repeticiones, descanso y carga. Al **Asignar** una, el
  socio recibe una copia: ajustarla no cambia la plantilla.
- **En la ficha del cliente**, pestaña **Rutina**: la activa (una sola por socio), las anteriores y el
  progreso de sus cargas.

### QR de ingreso

**QR de ingreso** lista los puntos de acceso (Recepción, otro salón...). Cada uno tiene su QR,
con la calavera en el centro, para imprimir. El QR lleva la dirección `/ingreso/{código}`: el socio
la abre con la cámara del celular, ve "Hola, {nombre}" y confirma con **Registrar ingreso**. Abrir
el enlace nunca descuenta nada (una vista previa de WhatsApp tampoco); confirmar dos veces dentro
de 10 minutos descuenta un solo crédito, y hay un límite de 10 confirmaciones por minuto por socio.
El resultado se ve a pantalla completa: verde si entró al día, ámbar si quedó debiendo o no pudo
entrar. "Escanear QR" del portal sigue funcionando como alternativa.

Apagar un punto o tocar **Cambiar código** invalida su QR impreso al instante (por ejemplo, si
alguien registra ingresos desde su casa con una foto); después se imprime el nuevo. El QR depende
de `APP_URL`: **al pasar al dominio definitivo hay que reimprimir todos los carteles**.

### Aperturas en feriado

**Aperturas en feriado** (`/admin/aperturas-en-feriado`), solo administradores: los feriados en que el gimnasio abre
solo para invitados. Hay una lista fija que viene marcada en cada apertura y se ajusta para ese día. Los invitados lo
ven en su portal, y **Avisar** abre WhatsApp con el mensaje escrito para quienes aceptaron novedades. Ese día el QR no
registra ingresos ni descuenta créditos, a nadie. El texto está en `config/gym.php` (`whatsapp.holiday_opening`).

### Manual de uso

**Manual de uso** (`/admin/manual`) es la guía paso a paso de todo el sistema. Solo la ven las cuentas
con rol de administrador (`users.role = admin`): a los profes no les aparece en el menú y la
dirección les responde 403. La cuenta de `ADMIN_EMAIL` queda como administradora al migrar y al
correr el seeder; las cuentas nuevas son de profe. El texto está en `resources/manual/manual-de-usuario.md`.

### Admin del sitio

**Planes.** El catálogo que se ofrece: nombre, precio, precio en efectivo (opcional, para dar un
descuento a quien paga en efectivo) y créditos (ingresos por mes). `999`
créditos significa pase libre. Se pueden editar, dar de baja y restaurar; un plan dado de baja
deja de ofrecerse pero se conserva en las membresías viejas. Los planes activos se muestran en el
sitio público.
**Aumentar precios** cambia varios planes juntos por porcentaje, con vista previa (solo administradores).

**Anuncios.** Avisos que ven los socios en el inicio de su portal y el público en el botón
“Novedades” del sitio. Cada anuncio lleva título (obligatorio), texto con formato, imagen (JPG,
PNG o WebP, hasta 10 MB; se guarda en 1600 px de ancho como máximo) o las dos cosas. Opciones:

- **Activo:** el interruptor lo apaga o lo enciende sin borrarlo, también desde el listado.
- **Mostrar desde / hasta:** fechas opcionales para programarlo y para que se dé de baja solo.
- La columna **Situación** resume el resultado: Visible, Programado, Finalizado o Apagado.

Cada socio puede cerrar un anuncio en su portal y no le vuelve a aparecer; a los demás sí.

**Portada, Horarios y ubicación, Comunidad y Opiniones.** Cada una tiene su pantalla y lo que se
guarda se ve en el sitio al recargar. Lo que se deja vacío no se muestra: el sitio nunca publica un
dato inventado.

- **Portada:** rótulo, título (con una parte resaltada), texto de bienvenida, video de fondo con su
  imagen fija (sin video, la imagen queda de fondo), y el título de la pestaña y la descripción que
  muestra Google.
- **Horarios y ubicación:** franjas de días y horas, dirección y mapa. Para el mapa: en Google Maps,
  Compartir → Insertar un mapa → Copiar HTML, y pegar el código entero.
- **Comunidad:** rótulo, título, texto, video con su imagen fija y la frase que va encima, y hasta dos
  fotos con su descripción.
- **Opiniones:** hasta 20, con nombre, estrellas y texto. Las escriben los socios desde su portal y un
  administrador decide cuáles se publican; también se pueden cargar a mano.

Los videos son MP4 de hasta 12 MB (conviene comprimirlos a 1280 px de ancho y sin sonido) y las
imágenes JPG, PNG o WebP, que se achican antes de subir. Se guardan en el disco público, así que
el servidor necesita el enlace `public/storage` (`php artisan storage:link`). Al reemplazar un
archivo, el anterior queda guardado en el servidor.

**Imágenes livianas.** Toda imagen que se sube desde el panel se achica dos veces: en el navegador,
antes de subirla, y en el servidor al guardarla (`App\Support\ImageOptimizer`, con GD). Si quedó más
grande que lo que se muestra o pesa más de 300 KB, el servidor la achica, la pasa a WebP y descarta
la original. Los PDF no se tocan. Las imágenes subidas antes de este cambio quedan como estaban.

## Guía de uso para el socio

### Entrar

En `/ingresar`, con el **DNI** (o el email) como usuario. La primera vez la contraseña también es
el DNI, y el portal **obliga a elegir una contraseña propia** antes de mostrar nada más: al
menos 8 caracteres, con letras y números, y distinta del DNI. Marcando “Mantener la sesión iniciada”, queda recordada en el
celular.

Si un socio olvida su contraseña, el personal la restablece desde su ficha con **Restablecer
contraseña**: vuelve a entrar con el DNI y el portal le pide que elija una nueva.

### Instalarlo como app

El portal es una PWA. En el celular, desde el navegador: **Agregar a la pantalla de inicio**
(Chrome en Android) o **Compartir → Agregar a inicio** (Safari en iPhone). Se abre a pantalla
completa, directo en el portal.

### Pantallas

- **Inicio.** Arriba, el **termómetro de ocupación**: “Tranqui”, “Movido” o “A pleno” según
  cuánta gente ingresó en los últimos 90 minutos (hasta 15, hasta 25 o más). No muestra el número
  y se actualiza solo cada 5 minutos. Después, los anuncios vigentes y la tarjeta de la membresía:
  estado, créditos disponibles (o “Pase libre”), plan, vencimiento y días que faltan. Al final,
  la tarjeta **Mi año** con los ingresos del año.
- **Rutina** (`/mi-perfil/rutina`). El día que le toca, con fotos y videos. Anota la carga de cada ejercicio y
  marca el día como hecho. En **Mi progreso** ve cómo evolucionó cada carga y su mejor marca.
- **Tu opinión** (`/mi-perfil/opinion`). Desde Mi cuenta, califica al gimnasio de 1 a 5 y cuenta su
  experiencia. Después de 8 visitas, Inicio lo invita una sola vez.
- **Mi año** (`/mi-perfil/mi-anio`). Ingresos del año, calendario de los doce meses (un
  cuadradito por día), mejor mes, día favorito, horario habitual y racha más larga de semanas
  seguidas. Se calcula al momento con los ingresos del QR, así que se llena solo. **Compartir mi
  año** arma en el celular una imagen de 1080×1920 (historia de Instagram) con el logo y el nombre
  del gimnasio (`GYM_NAME`) y la comparte; en la PC la descarga.
- **Escanear QR.** Abre la cámara para leer el QR de recepción. Si el socio puede entrar, la
  pantalla se pone verde, suena, y se le descuenta un crédito (el saldo puede quedar en
  negativo). Si vuelve a escanear dentro de los 10 minutos, no se le descuenta otro. Si la
  membresía está en pausa o vencida, avisa que pase por recepción y no registra el ingreso. La
  cámara solo funciona con el sitio en HTTPS.
- **Historial.** Dos pestañas: los últimos pagos y las últimas asistencias.
- **Mi cuenta.** Sus datos (solo lectura: los corrige el personal), el cambio de contraseña y
  cerrar sesión.

Un socio nunca ve datos de otro, y el portal no muestra sus dolencias, certificado, teléfono ni
fecha de nacimiento.

## Sitio público

La página de inicio muestra la presentación del gimnasio, el botón **Planes** (los planes activos
con su precio) y, si hay anuncios vigentes, el botón **Novedades**. El enlace **Socios** lleva a
`/ingresar`.

## Tareas automáticas

Tres comandos corren solos todas las madrugadas (hora argentina):

| Hora | Comando | Qué hace |
| --- | --- | --- |
| 00:55 | `memberships:resume-frozen` | Reanuda las membresías **Congeladas** cuya fecha de vuelta llegó: corre el vencimiento los días que estuvieron paradas. Va antes del cierre de ciclos. |
| 01:00 | `memberships:update-completed-cycles` | Pasa a **En pausa** las membresías **Entrenando** cuya fecha de vencimiento es anterior a hoy, y al cliente si ninguna otra membresía le permite entrar. No toca las que están en **Activo flex**. |
| 01:05 | `memberships:renew-credits` | Inicia los meses pagados por adelantado: reinicia los créditos cuando termina el mes en curso. Además es la red de seguridad: inicia el mes nuevo en las membresías con el ciclo terminado que tienen un pago de cuota posterior a su vencimiento y quedaron sin renovar. |

Además, `cron:signal` corre cada 5 minutos para el [aviso de fallas](#aviso-si-el-sitio-o-las-tareas-automáticas-fallan).

Se pueden correr a mano y correrlos de más no cambia nada. Para que corran solos hay que activar
el cron en el servidor (ver [Despliegue en Hostinger](#despliegue-en-hostinger)).

## Puesta en marcha en desarrollo

Requiere PHP 8.3 o superior, Composer y Node.js.

```bash
composer setup        # dependencias, .env, clave, migraciones y assets
```

Completar en `.env` `ADMIN_NAME`, `ADMIN_EMAIL` y `ADMIN_PASSWORD`, y después:

```bash
php artisan db:seed   # administrador, planes, ejercicios y (con SEED_DEMO_DATA=true) datos de ejemplo
composer run dev      # servidor en http://localhost:8000
php artisan test      # pruebas
```

Los assets compilados (`public/build`) se guardan en el repositorio: después de tocar CSS, JS o
clases de Tailwind hay que correr `npm run build` y commitear el resultado.

### Datos iniciales y de ejemplo

`php artisan db:seed` es el único comando de carga. Crea o actualiza el administrador del `.env`
y crea los planes base y los ejercicios del catálogo que falten. Se puede correr las veces que haga falta: no duplica nada y no
pisa planes, clientes ni anuncios existentes. Lo único que vuelve a escribir es el nombre y la
contraseña del administrador, con los valores del `.env`.

Con `SEED_DEMO_DATA=true` carga además 12 clientes de ejemplo (DNI `30100001` a `30100012`) con
membresías y pagos, dos plantillas de rutina, semanas de progreso para seis de ellos y 6 anuncios.
**Es solo para desarrollo**: esos DNI están en el código y cualquiera podría entrar al portal con ellos. Para borrarlos:

```bash
php artisan demo:remove
```

Borra definitivamente los clientes de ejemplo (con sus membresías, pagos y asistencias), los
anuncios de ejemplo y los productos de ejemplo del kiosco (`DemoKioskSeeder`) con su stock. Los
productos con ventas o editados desde el panel no se borran: el comando los nombra. No toca nada más. Un cliente de ejemplo al que se le cambió el email desde
el panel se considera real y no se borra.

## Despliegue en Hostinger

Los comandos se corren por SSH (hPanel → Avanzado → Acceso SSH) o en la Terminal del navegador,
parado en la carpeta del proyecto, donde está el archivo `artisan`:

```bash
cd ~/domains/tudominio.com/public_html
```

### Cada vez que se sube una versión nueva

```bash
git pull origin master                 # trae el código (los assets ya vienen compilados)
composer install --no-dev --optimize-autoloader
php artisan migrate --force            # aplica los cambios de la base
php artisan optimize:clear             # limpia cachés viejas
php artisan config:cache               # vuelve a cachear la configuración
php artisan route:cache
php artisan view:cache
```

Si el despliegue se hace con el Git de hPanel, el `git pull` lo hace hPanel; el resto se corre
igual. Si `composer` no está disponible como comando, probar con `composer2` o
`php composer.phar`.

### Solo la primera vez

1. Crear el `.env` a partir de `.env.example`, con los valores de
   [Seguridad en producción](#seguridad-en-producción), los datos de la base y `ADMIN_*`.
2. Correr:

   ```bash
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force          # administrador y planes
   php artisan storage:link             # para que se vean las imágenes de los anuncios
   ```

   Si `storage:link` falla, crear el enlace `public/storage` → `storage/app/public` desde el
   Administrador de archivos de hPanel.
3. Confirmar en hPanel que el certificado SSL del dominio está activo: el sitio redirige todo a
   HTTPS.
4. Activar el cron de las tareas automáticas: hPanel → Avanzado → **Tareas cron** → tipo
   **Personalizado**, cada minuto (`* * * * *`; si el plan no lo permite, `*/5 * * * *`):

   ```bash
   /opt/alt/php84/usr/bin/php /home/u123456789/domains/tudominio.com/public_html/artisan schedule:run >> /dev/null 2>&1
   ```

   Reemplazar `u123456789` y `tudominio.com`. Para comprobarlo: `php artisan schedule:list`.

   Tiene que ser ese PHP 8.4: en el 8.5 de Hostinger (`/usr/bin/php`) está deshabilitada la función
   `proc_open` y las tareas fallan ("The Process class relies on proc_open" en `storage/logs`).

### Copias de seguridad

Todas las noches a las 2:30 se sube a Google Drive un ZIP cifrado con la base y los archivos subidos
(fotos, certificados e imágenes del sitio). Se guardan todas las de 7 días y después una por día, por
semana y por mes, hasta unos 7 meses. Si falla o deja de correr, el Escritorio lo avisa a los
administradores. Se configura en `config/backup.php`.

**Activarlas:** completar en el `.env` del servidor `BACKUP_NAME` (la carpeta de Drive),
`BACKUP_ARCHIVE_PASSWORD` (larga y única) y las tres `GOOGLE_DRIVE_…`; después, `php artisan config:cache`.
Para probar sin esperar a la noche:

```bash
/opt/alt/php84/usr/bin/php artisan backup:run
/opt/alt/php84/usr/bin/php artisan backup:list
```

**Guardar aparte**, fuera del servidor y de ese Drive: `BACKUP_ARCHIVE_PASSWORD` (sin ella no se abre
ninguna copia) y `APP_KEY` (no va en la copia; sin ella no se leen las observaciones de salud).

**Restaurar una copia:**

1. Bajar el ZIP de Drive y abrirlo con la contraseña (en Windows, con 7-Zip: el explorador no abre AES-256).
2. Importar el `.sql` de `db-dumps/` en la base, desde phpMyAdmin.
3. Copiar `private/` y `public/` dentro de `storage/app/`.
4. Verificar que el `.env` tenga la misma `APP_KEY` de cuando se hizo la copia.

### Aviso si el sitio o las tareas automáticas fallan

`https://<dominio>/up/full` responde 200 si andan la base, el disco y las tareas automáticas, y 503 si no. No
muestra qué falló. La `/up` de Laravel solo dice si la aplicación arranca.

El cron deja una señal cada 5 minutos (`cron:signal`) y a los 15 sin señal responde 503. La señal corre como un
proceso aparte, igual que las tareas de la madrugada: también detecta un cron con el PHP equivocado
(`proc_open` bloqueada). En desarrollo, sin cron, es normal que dé 503.

**Activar el aviso** en [UptimeRobot](https://uptimerobot.com) (gratis, revisa cada 5 minutos):

1. Crear una cuenta con el mail que tiene que recibir los avisos.
2. **New monitor** → tipo **HTTP(s)** → URL `https://<dominio>/up/full`, cada 5 minutos, con aviso por mail.
3. Comprobar que figura **Up**. Al cambiar de dominio, cambiar también esta dirección.

**Si llega un aviso:**

1. Abrir el sitio. Si no carga, revisar el hosting y la base en hPanel.
2. Si carga, mirar `tail -n 50 storage/logs/laravel-AAAA-MM-DD.log`. "The Process class relies on proc_open" es el
   PHP equivocado en el cron: tiene que ser el 8.4 (ver [Solo la primera vez](#solo-la-primera-vez)).
3. Si no hay errores, revisar en hPanel que el cron exista y esté activo, y que quede espacio en disco.

Es normal que avise durante `php artisan down`.

### Comandos útiles en el servidor

| Comando | Para qué |
| --- | --- |
| `php artisan migrate:status` | Ver qué migraciones faltan aplicar |
| `php artisan demo:remove` | Borrar los clientes, rutinas, anuncios y productos de ejemplo |
| `php artisan clients:import socios.csv --plan="3_por_semana=3 días" --dry-run` | Simular la importación de socios desde un CSV (sin `--dry-run`, los guarda) |
| `php artisan staff:create-admin` | Crear una cuenta de administrador (pide nombre, email y contraseña; no carga nada más) |
| `php artisan db:seed --class=ExerciseSeeder --force` | Cargar los ejercicios del catálogo que falten, sin tocar nada más |
| `php artisan db:seed --force` | Recrear el administrador del `.env` y los planes base que falten |
| `php artisan schedule:list` | Ver las tareas automáticas y cuándo corren |
| `php artisan memberships:update-completed-cycles` | Correr a mano el cierre de ciclos |
| `php artisan memberships:renew-credits` | Correr a mano la recarga de créditos |
| `php artisan config:cache` | Aplicar un cambio hecho en el `.env` |
| `php artisan optimize:clear` | Limpiar todas las cachés si algo quedó viejo |
| `php artisan down` / `php artisan up` | Poner y sacar el sitio de mantenimiento |
| `tail -n 50 storage/logs/laravel.log` | Ver los últimos errores |

## Seguridad en producción

### Valores del `.env`

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tudominio.com
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
SEED_DEMO_DATA=false
```

`APP_DEBUG=true` en producción muestra contraseñas y datos internos ante cualquier error: tiene
que estar en `false`. Después de cambiar el `.env`, correr `php artisan config:cache`.

`GYM_CHECKIN_TOKEN` ya no se usa: la migración de puntos de acceso lo importa una sola vez como
código del punto "Recepción" (solo si era seguro), y después se puede borrar del `.env`. La
verificación en dos pasos es opcional:

- **`STAFF_TWO_FACTOR_REQUIRED`.** Sin definir, la verificación en dos pasos del personal es
  opcional: cada uno la activa desde su **Perfil** si quiere. Con `true`, el panel obliga a
  activarla.

### Qué protege el sistema

- **Ingreso.** Tras 5 intentos fallidos con el mismo usuario desde la misma IP, bloquea un
  minuto. Además, una misma IP puede intentar hasta 10 ingresos por minuto y 60 por hora, para
  que nadie pruebe un DNI tras otro.
  Un intento fallido tarda lo mismo exista o no la cuenta, así que por el tiempo de respuesta
  no se puede saber si un DNI o un email pertenece a alguien.
- **Contraseña del socio.** Mientras sea el DNI, solo puede entrar a “Mi cuenta” a cambiarla.
  Si la olvida, el personal la restablece desde la ficha: nadie más que el socio conoce la nueva.
- **Sesiones del socio.** “Mantener la sesión iniciada” es opcional al ingresar. Al cambiar o
  restablecer la contraseña, se cierran las sesiones abiertas en los demás dispositivos.
- **Verificación en dos pasos del personal.** Cada cuenta la activa desde su **Perfil** (menú de
  usuario del panel) con una app de autenticación, y guarda los códigos de recuperación. Es opcional:
  nadie está obligado (salvo `STAFF_TWO_FACTOR_REQUIRED=true`). Quien la tiene activa ingresa igual por `/ingresar`: después de la contraseña se le pide el código de la app (o
  un código de recuperación). Si alguien pierde el celular y los
  códigos: `php artisan staff:disable-two-factor su@email.com` desde el servidor.
- **Observaciones de salud cifradas.** En la base y en sus backups no se pueden leer: solo el
  sistema las descifra, con la `APP_KEY` del `.env`. **Si esa clave se pierde o se cambia, las
  observaciones no se recuperan**: guardala aparte, junto con los backups.
- **Datos entre socios.** Las pantallas del portal solo leen los datos del socio con sesión.
- **Archivos.** Foto y certificado van a un disco privado. No se aceptan SVG en ninguna subida.
- **Texto de los anuncios.** Se limpia antes de mostrarse: no puede traer código.
- **Cabeceras y HTTPS.** Todas las respuestas llevan cabeceras de seguridad y no anuncian la
  versión de PHP; en producción el sitio redirige a HTTPS y le pide al navegador que lo recuerde.
- **Política de contenido (CSP).** Ya se aplican reglas que bloquean plugins, formularios que
  envían a otro sitio y que otro sitio muestre este dentro de un marco. La política completa (todo
  tiene que venir del propio dominio) está en modo aviso: no bloquea nada, y lo que bloquearía lo
  anota en `storage/logs/laravel.log` como “Aviso de la política de contenido (CSP)”. Para verlos:
  `grep "política de contenido" storage/logs/laravel.log`. Si tras unas semanas de uso no hay
  avisos propios del sitio (los de extensiones del navegador se ignoran), se puede activar.
- **Archivos del proyecto.** El `.htaccess` de la raíz manda todo a `public/` y bloquea los
  archivos ocultos (`.env`, `.git`).

### Pendientes de seguridad

- **Roles dentro del personal** (hoy todos son administradores) y alta de profes desde el panel.
- **Segunda barrera en el servidor**: apuntar el dominio a la carpeta `public/` en vez de
  depender de la regla del `.htaccess`.
- **Revisar dependencias** con `composer audit` y `npm audit` antes de cada despliegue.

## Referencia técnica

**Stack.** PHP 8.3+, Laravel 13, Filament 5 (panel), Livewire 4 y Alpine (portal), Tailwind 4 y
Vite. SQLite por defecto. Interfaz en español y hora de `America/Argentina/Buenos_Aires`.

**Cuentas.** El personal son los `users` (guard `web`); entran al panel los que tienen el email
verificado. Los socios son los `clients` (guard `client`) e inician sesión ellos mismos: no hay
una cuenta de usuario aparte por cliente.

**Modelo de datos.**

- `clients`: datos del socio, estado, vencimiento derivado y contraseña del portal; baja lógica.
- `plans`: catálogo con precio y créditos; baja lógica.
- `memberships`: contratos con un plan, fechas, estado de acceso y créditos restantes.
- `membership_freezes`: cada vez que se congeló una membresía, con las fechas, el motivo y quién.
- `exercises`, `routines`, `routine_days` y `routine_lines`: catálogo, y rutinas (plantillas y las de cada socio).
- `routine_sessions` y `routine_session_entries`: días que el socio marcó como hechos, y sus cargas.
- `member_reviews`: la opinión de cada socio, su estado y quién la revisó.
- `payments`: cobros de una membresía, con el usuario que los registró.
- `attendances`: ingresos al gimnasio, con el cliente, la membresía usada y la fecha y hora.
- `announcements`: anuncios, y `announcement_client`: qué socio cerró cuál.
- `users`: cuentas del personal.

La base impide borrar clientes, planes o membresías que tengan historial asociado.

**Estructura.**

- `app/Filament`: recursos, páginas y widgets del panel.
- `app/Livewire` y `resources/views/livewire`: pantallas del portal del socio.
- `app/Http`: ingreso y salida, y los middlewares de seguridad.
- `app/Models` y `app/Enums`: reglas del negocio, relaciones y estados.
- `app/Console/Commands`: tareas automáticas y `demo:remove`.
- `config/gym.php`: código del QR y datos de ejemplo.
- `routes/web.php` y `routes/console.php`: rutas y programación de tareas.
- `database/seeders`: datos iniciales y de ejemplo.

## Fuera del alcance actual

No hay pasarela de pago en línea, reserva de turnos o clases, registro de salida del gimnasio, ni
gestión desde el panel de la portada, los horarios, la comunidad y las opiniones del sitio.
