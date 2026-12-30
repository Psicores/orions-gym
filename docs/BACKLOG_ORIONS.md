# Backlog de Orions

Qué falta en `orions-gym` y cómo retomarlo desde otra computadora. Actualizado el 30/12/2026.

Es la lista única de Orions: todo se hace en este repo. El de la plantilla se sigue aparte, en el repo
`gym-plantilla`; la copia que hay en esta carpeta es vieja y no sirve para saber qué falta.

## Lo que falta

| Orden | ID | Tarea | Prioridad | Tamaño |
| --- | --- | --- | --- | --- |
| 1 | — | [Antes de abrir](#antes-de-abrir): probar los pagos y cargar los planes | P0 | S |
| 2 | ORI-12 | `demo:remove` deja contenido de ejemplo publicado en MySQL | P0 | S |
| 3 | ORI-04 | Congelar la membresía | P1 | L |
| 4 | ORI-13 | Rutinas e historial de pesos | P1 | L |
| 5 | ORI-14 | Opiniones de los socios | P1 | M |
| 6 | ORI-05 | Tablero del dueño | P1 | L |
| 7 | ORI-18 | Aviso si el servidor o el cron fallan | P2 | S |
| 8 | ORI-15 | Vencimiento del certificado de salud | P2 | S |
| 9 | ORI-16 | Aumento de precios en lote | P2 | S |
| 10 | ORI-17 | Cumpleaños del día | P2 | S |
| — | ORI-06, ORI-07 y ORI-09 | [Ideas](#ideas-ori-06-ori-07-y-ori-09) sin definir | — | — |

Tamaño: **S**, uno o dos archivos; **M**, modelo, pantalla y tests; **L**, varias pantallas o reglas de la
membresía. Los dos primeros van antes de arrancar con socios reales, en enero de 2027. El resto no depende
entre sí: el orden es una sugerencia.

**Ya están en `master` y en el servidor:** ORI-01, ORI-02, ORI-03, ORI-10 y ORI-11
([detalle](#hechas)). ORI-08, reservas con cupo, se descartó: el gimnasio no tiene clases para reservar.

## Cómo traer el código de la plantilla

Las ocho tareas que tienen **Receta** ya están programadas en `gym-plantilla`. Los repos no comparten
historial, así que se copia a mano, siempre desde la misma versión:

```bash
git clone git@github.com:Psicores/gym-plantilla.git ~/Documentos/gym-plantilla   # si no está
mkdir ~/plantilla-cb92bd3
git -C ~/Documentos/gym-plantilla archive cb92bd3 | tar -x -C ~/plantilla-cb92bd3
```

- **Archivos nuevos:** copiarlos de esa carpeta.
- **Archivos que ya están acá:** ver el cambio con
  `git -C ~/Documentos/gym-plantilla diff <commit>^1 <commit> -- <archivo>` y aplicarlo a mano.
- **Carpetas y namespaces:** `app/Filament/Core`, `Site` y `Routines` pasan a `app/Filament/`.
  `ClientRoutinesRelationManager` va a `app/Filament/Resources/Clients/RelationManagers/`.
- **Sacar:** `Modules::enabled()`, `#[RequiresModule]`, `Suspension::active()`, lo de `gym:export`, las marcas
  `<!-- modulo:… -->` del manual, y los tests de módulos y del panel suspendido.
- **Cambiar nombres:** `Brand::name()` por `config('gym.name')`, el scope de pagos `valid()` por `active()`, y
  las clases CSS `gym-stack-*`, `gym-modal` y `gym-sale-*` por `orions-*`.
- **Migraciones:** mantener el mismo nombre de archivo.
- **Tests:** los que figuran en una receta se copian y se commitean.
- **Estilos:** si cambian, `npm run build` y commitear `public/build`.

Todas menos ORI-12 y ORI-18 se ensayaron juntas sobre una copia de Orions: la suite pasó de 415 a 521 tests,
en verde.

## Retomar en otra computadora

```bash
git clone git@github.com:Psicores/orions-gym.git && cd orions-gym
composer install && npm install
cp .env.example .env && php artisan key:generate   # completar base de datos y ADMIN_*
php artisan migrate && php artisan db:seed
php artisan storage:link
php artisan test --compact              # 415 tests en verde el 28/12/2026
```

Si ya hay una copia del repo, alcanza con `git pull`, `composer install` y `php artisan migrate`. Para usar
una base existente con observaciones de salud hace falta su misma `APP_KEY`: están cifradas con ella.

### Convenciones

- Responder, comentar y documentar en español.
- Una rama por tarea. Los commits son locales: **no hacer `git push` sin que Fran lo pida.** Un push a
  `master` se publica solo en el servidor.
- Las funciones centrales llevan PHPDoc con precondiciones y postcondiciones, y un comentario por línea.
- Los tests que Claude escribe para verificar una tarea se borran antes del commit, salvo los que pide la
  tarea. Los existentes tienen que seguir pasando.
- No usar `migrate:fresh` sin preguntar: la base local puede tener datos cargados a mano.
- Las deudas se marcan en ámbar, nunca en rojo.
- El servidor no corre npm: si cambian CSS o JS, correr `npm run build` y commitear `public/build`.
- Al cerrar una tarea, actualizar este archivo, el manual (`resources/manual/manual-de-usuario.md`) y el
  README.

---

## Antes de abrir

- [ ] Probar a mano en el panel y en el portal: pago adelantado, pago en partes, cobro del saldo, corregir y
      anular.
- [ ] Cargar los planes con sus precios: al 29/12/2026, en producción no había ninguno.
- [ ] Hacer ORI-12 antes de borrar los datos de ejemplo en el servidor.

**En el servidor**, usar siempre `/opt/alt/php84/usr/bin/php`. El `/usr/bin/php` tiene bloqueada `proc_open`,
y con él fallan las tareas de la noche y las copias. Después de cada push: una copia de la base,
`composer install --no-dev`, `artisan migrate --force`, `optimize:clear` y `optimize`.

## ORI-12 · `demo:remove` deja contenido de ejemplo publicado en MySQL · P0

**Problema.** MySQL guarda las claves de un JSON en su propio orden. `RemoveDemoData::handle()` compara cada
sección del sitio con el ejemplo usando `===`, que en un arreglo con claves también mira el orden: en el
servidor no reconoce los horarios, y quedan publicados con la dirección de ejemplo. Las opiniones se borran
bien. Reproducido en MySQL el 30/12/2026. Los tests usan SQLite y no lo ven.

**Solución.** Ordenar las claves de los dos lados antes de comparar, en todos los niveles. Las listas
conservan su orden, que sí es parte del contenido.

**Receta** (`5c28088`): `sortKeys()` en `app/Support/DemoData.php` y su test.

**Aceptación:**

- [ ] Un test guarda una sección de ejemplo con las claves en otro orden, y `demo:remove` la borra.
- [ ] Una sección que el gimnasio ya editó se conserva.

## ORI-04 · Congelar la membresía · P1

**Problema.** Un socio que se va de vacaciones o se lesiona pierde los días que pagó.

**Qué hace.** Pausa la membresía. Al volver, el vencimiento se corre los días que estuvo congelada y los
créditos quedan como estaban.

**Reglas propuestas** (son las que ya se usan en la plantilla):

- Hasta 30 días por vez, configurable. Lo puede hacer cualquiera del personal, y queda registrado quién y por qué.
- Vuelve sola en la fecha prevista, o antes con el botón Reanudar.
- Solo se congela una membresía Entrenando, ya empezada y sin vencer.
- Congelada no deja entrar ni admite pagos de cuota.

**Decisión pendiente:** ¿se puede cobrar el saldo de una congelada? *Recomendado:* sí, porque pagar un saldo
no renueva ni cambia fechas. En ese caso, el botón Cobrar ofrece solo "Saldo pendiente" y "Para cobrar"
incluye a los congelados que deben.

**Qué tocar:**

- [ ] Tabla y modelo de congelamientos: desde, vuelta prevista, cuándo volvió, motivo y quién.
- [ ] Un estado propio en `MembershipStatusEnum` y en `ClientStatusEnum`: "En pausa" ya significa que debe renovar.
- [ ] Acciones Congelar y Reanudar en la ficha, y la vuelta automática a las 00:55, antes del cierre de ciclos.
- [ ] `hasCompletedCycle()`, `completedCycle()` y `memberships:update-completed-cycles`: no tomarla como vencida.
- [ ] Al volver, correr también `fin_ciclo_actual`, si tiene un mes adelantado.
- [ ] `memberships:renew-credits`: no iniciar el mes adelantado de una congelada. Si no, pierde las clases que
      le quedaban.
- [ ] `creditsResetNotice()`: no mostrarlo mientras está congelada, porque esa fecha se va a correr.

**Receta** (`46695be`). Trae las reglas y los estados. **No** trae lo del mes adelantado ni el cobro del
saldo, que la plantilla no tiene: esos puntos de la lista de arriba se programan acá.

- **Nuevos:** migración `2026_12_29_110000_create_membership_freezes_table`, `MembershipFreeze`,
  `FreezeMembershipAction`, `UnfreezeMembershipAction`, el comando `memberships:resume-frozen` y
  `MembershipFreezeTest`.
- **Modelos y estados:** `Membership`, `Client`, `MembershipStatusEnum` (Congelada) y `ClientStatusEnum`
  (Congelado).
- **Panel:** `ClientResource`, `ListClients`, `ViewClient`, `MembershipsRelationManager`,
  `RegisterPaymentAction`, `WhatsAppNoticeAction`, `ClientsToCollect` y `AdminPanelProvider` (color `frozen`).
- **Portal y manual:** `member-dashboard.blade.php`, `UserManual` y el manual.
- **Procesos y configuración:** `UpdateCompletedCycles`, `routes/console.php`, `config/gym.php`
  (`GYM_FREEZE_MAX_DAYS`), `.env.example`, `DemoClientSeeder` y `DatabaseSeederTest`.
- **Si se cobra el saldo de una congelada:** lo acepta `registerBalancePayment()`, no `registerPayment()`.

**Aceptación:**

- [ ] Vence en 10 días, congela 15 y vuelve: vence 10 días después de volver, con los mismos créditos.
- [ ] Con un mes adelantado, vuelve con las clases que le quedaban y el mes siguiente arranca corrido.
- [ ] Si el cron no corrió una noche, la siguiente lo corrige sin regalar ni quitar días.
- [ ] El QR dice "Tu membresía está congelada hasta el dd/mm", no "Cuota vencida".
- [ ] No cuenta en "Deben la cuota" ni en "Vencen en 7 días".

## ORI-13 · Rutinas e historial de pesos · P1

**Qué hace.**

- **Panel:** un catálogo de ejercicios con foto y video de YouTube, y plantillas de rutina con días, series,
  repeticiones, descanso y carga. Al asignarla, el socio recibe una copia que se ajusta sin tocar el original.
- **Portal, "Mi rutina":** el día que le toca, con videos. Anota la carga de cada ejercicio viendo la de la
  última vez, y marca el día como hecho.
- **Portal, "Mi progreso":** por ejercicio, la curva, el último peso, su mejor marca y todas las cargas con
  fecha. Junta todas sus rutinas, también las terminadas.
- **Ficha del socio:** pestaña Rutina, con la activa, las anteriores y el mismo progreso.

**Reglas:** una sola rutina activa por socio; asignar otra pasa la anterior al historial. Los profes arman y
asignan; dar de baja una rutina o una plantilla es solo de administradores.

**Conviene hacerla en cuatro ramas:**

- [ ] **Catálogo:** `Exercise` con grupo muscular, su pantalla en el panel y los ejercicios iniciales.
- [ ] **Rutinas:** `Routine`, `RoutineDay` y `RoutineLine`, las plantillas y la pestaña en la ficha.
- [ ] **Portal:** `/mi-perfil/rutina`, `RoutineSession` y `RoutineSessionEntry`. La barra de abajo pasa de tres a
      cinco botones, con el QR en el medio.
- [ ] **Progreso:** un solo servicio que arma el historial para la ficha y para el portal.

**Cuidados:**

- `SecurityHeaders`: sumar `https://www.youtube-nocookie.com` a `frame-src`. Sin eso los videos no cargan.
- En el servidor, cargar el catálogo solo con su seeder. No correr `db:seed` completo: vuelve a escribir el
  nombre y la contraseña del administrador.
- `demo:remove` tiene que borrar también las rutinas de ejemplo.
- Cambian los estilos: `npm run build` y commitear `public/build`.

**Receta** (`3f03a06`, `21e7c9f`, `8b97f54`, `2707b97`, `7fc4ccd`, `d4a1f49`, `5eff4ae` y `b3bbfa7`):

- **Migraciones:** `2026_12_01_120000_create_exercises_table`, `2026_12_01_130000_create_routines_tables` y
  `2026_12_01_140000_create_routine_sessions_tables`.
- **Modelos y permisos:** `Exercise`, `Routine`, `RoutineDay`, `RoutineLine`, `RoutineSession`,
  `RoutineSessionEntry`, `MuscleGroupEnum`, `ExercisePolicy`, `RoutinePolicy`, `ExerciseFactory` y
  `RoutineFactory`.
- **Historial de pesos:** `App\Services\Routines\LoadProgress`.
- **Panel:** `ExerciseResource`, `RoutineResource`, sus páginas y `ClientRoutinesRelationManager`.
- **Portal:** `App\Livewire\MemberRoutine`, `livewire/member-routine.blade.php`,
  `partials/member-load-progress.blade.php` y las dos vistas de `filament/routines/`.
- **Datos:** `ExerciseSeeder` (38 ejercicios) y `DemoRoutineSeeder`.
- **Tests:** `ExerciseTest`, `RoutineTest`, `ClientRoutineTest`, `MemberRoutineTest`, `RoutineProgressTest` y
  `RoutineModuleTest`.
- **Cambian:**
  - `Client`: `routines()`, `routineSessions()` y `activeRoutine()`.
  - `ClientResource::getRelations()`: sumar `ClientRoutinesRelationManager`.
  - `routes/web.php` (`member.routine`) y `layouts/member.blade.php` (la barra).
  - `filament/admin/styles.blade.php`: el bloque `.rutina-*`.
  - `DatabaseSeeder`: `ExerciseSeeder` siempre, y `DemoRoutineSeeder` después de `DemoClientSeeder`.
  - `RemoveDemoData`: borrar las plantillas de `DemoRoutineSeeder::TEMPLATES`.
  - `SecurityHardeningTest`: el socio de ejemplo que se conserva ahora tiene asistencias; contar las demás.
  - Manual: sección Rutinas y filas de las tablas.

**Aceptación:**

- [ ] Asigno una plantilla y ajusto la copia: la plantilla no cambia.
- [ ] El socio anota 40 kg hoy y 42,5 kg la próxima: ve la diferencia y su mejor marca, y la ficha muestra lo mismo.
- [ ] Un socio no puede ver ni cambiar la rutina de otro.
- [ ] A 360 px entran los cinco botones de la barra y no hay scroll horizontal.
- [ ] Un video se reproduce dentro del portal.

## ORI-14 · Opiniones de los socios · P1

**Qué hace.** El socio califica de 1 a 5 y escribe su experiencia desde el portal, sin pasar por Google. El
administrador decide qué se publica en la página del gimnasio.

**Reglas propuestas:**

- Una opinión por socio. Si la cambia, vuelve a revisión y deja de verse hasta que se apruebe.
- Se publica firmada con el nombre y la inicial ("Lucía F."). El formulario lo dice antes de enviarla.
- Se lo invita en Inicio después de 8 visitas. Si cierra el aviso no vuelve, pero siempre puede opinar desde
  Mi cuenta.
- La página muestra hasta 20: primero las de los socios, después las cargadas a mano.

**Qué tocar:**

- [ ] Tabla y modelo de opiniones, con estado (en revisión, publicada, oculta) y quién la publicó.
- [ ] Portal: el formulario en `/mi-perfil/opinion`, la invitación en Inicio y el enlace en Mi cuenta.
- [ ] Panel: `SiteReviews` lista las de los socios además de las cargadas a mano.
- [ ] Página pública: juntar las dos fuentes.

**Receta** (`6bb3b63`):

- **Nuevos:** migración `2026_12_29_160000_create_member_reviews_table`, `MemberReview`, `ReviewStatusEnum`,
  `App\Livewire\MemberReviewForm`, las vistas `livewire/member-review-form` y `filament/site/member-review`, y
  `MemberReviewTest`.
- **Cambian:**
  - `SiteReviews`: copiarla entera, con la vista `filament/pages/site-reviews.blade.php`.
  - `Client`: `review()`, `shouldBeInvitedToReview()` y `dismissReviewInvite()`.
  - `MemberDashboard` y su vista (la invitación), y `member-account.blade.php` (el enlace).
  - `routes/web.php`: `member.review`; las opiniones de la web salen de `MemberReview::forLanding()`.
  - Estilos `.estrellas*` en `app.css` y `.gym-opinion-*` en `filament/admin/styles.blade.php`.
  - Manual: secciones Opiniones y Portal del socio.

**Aceptación:**

- [ ] Una opinión nueva no aparece en la página hasta que un administrador la publica.
- [ ] Si el socio la cambia mientras el administrador la está leyendo, no se publica el texto nuevo sin verlo.
- [ ] Un profe no puede publicarlas.
- [ ] Las opiniones cargadas a mano siguen apareciendo.

## ORI-05 · Tablero del dueño · P1

**Problema.** El Escritorio muestra el día, pero no si el gimnasio crece o se achica.

**Alcance:** altas y bajas del mes, porcentaje de renovación, ingreso esperado del mes siguiente, horarios
pico según las asistencias, planes más vendidos y comparación con el mes anterior. Solo administradores
(`AdminOnly`).

**Antes de empezar:** definir qué cuenta como baja y como renovación. La renovación actualiza la misma
membresía y no guarda los ciclos anteriores, así que hay que calcularla con los pagos. Usar `Payment::active()`,
para no contar pagos anulados.

## ORI-18 · Aviso si el servidor o el cron fallan · P2

**Problema.** Ya pasó: con el PHP equivocado, el cron arrancaba pero sus tareas fallaban, y nada lo avisaba.
Sin ellas no se cierran los ciclos, no se recargan los créditos y no hay copias.

**Propuesta.** Una dirección `/up/full` que responde 200 si andan la base, el disco y el cron, y 503 si no. Un
servicio gratuito como UptimeRobot la mira cada cinco minutos y avisa por mail. La `/up` que ya existe solo
dice si la aplicación arranca.

**Cuidado:** el cron tiene que dejar una señal cada minuto y anotar además si `proc_open` está disponible. Una
señal hecha con `Schedule::call()` anda aunque esté bloqueada, así que sola no detecta esta falla.

**Receta** (`50b26d3`): `HealthCheckController` y la señal por minuto de `routes/console.php`. Esa señal no
detecta que `proc_open` esté bloqueada: sumar ese control acá.

**Aceptación:** con el cron detenido, o con `proc_open` bloqueada, responde 503. No muestra qué falló.

## ORI-15 · Vencimiento del certificado de salud · P2

**Qué hace.** Guarda hasta cuándo sirve el certificado, con un filtro en Clientes (vencido, por vencer, sin
fecha, sin certificado) y un aviso en ámbar en el portal. No bloquea el ingreso.

**Receta** (`6379509`):

- **Nuevos:** migración `2026_12_29_130000_add_health_certificate_expiration_to_clients_table`,
  `HealthCertificateStatusEnum` y `HealthCertificateTest`.
- **Cambian:** `Client`, `ClientResource`, `MemberDashboard` y su vista, `DemoClientSeeder` y el manual.

**Aceptación:** el día del vencimiento todavía vale, y los certificados ya cargados quedan "sin fecha", no vencidos.

## ORI-16 · Aumento de precios en lote · P2

**Qué hace.** En Planes, el administrador elige varios, pone un porcentaje y un redondeo, y ve el precio
actual y el nuevo antes de confirmar.

**Cuidados:** calcular en centavos enteros, y no dejar por el redondeo un precio igual o menor al actual. Un
plan sin precio en efectivo sigue sin tenerlo.

**Receta** (`3e24196`, con el arreglo para celular de `a2f0f66`):

- **Nuevos:** `PriceIncrease` (`app/Services/Pricing/`), `PriceTargetEnum`, `IncreasePricesBulkAction`,
  `price-increase-preview.blade.php` y `PriceIncreaseTest`.
- **Cambian:** `PlanResource`, `PlanPolicy` (`increasePrices`) y el manual.

**Aceptación:** se guarda exactamente lo que mostró la vista previa, todo o nada. Los pagos ya registrados no cambian.

## ORI-17 · Cumpleaños del día · P2

**Qué hace.** Lista en el Escritorio de quienes cumplen hoy, con un botón para saludarlos por WhatsApp, solo a
quienes aceptaron novedades. Si no cumple nadie, no ocupa lugar.

**Receta** (`3aac364`):

- **Nuevos:** `TodayBirthdays`, `BirthdayGreetingAction` y `TodayBirthdaysTest`.
- **Cambian:** `Client` (`birthdayToday()`, `canReceiveNewsByWhatsApp()` y `birthdayGreetingUrl()`),
  `config/gym.php` (texto `birthday`) y el manual.

**Aceptación:** los nacidos el 29/02 aparecen el 28/02 en los años no bisiestos.

## Ideas (ORI-06, ORI-07 y ORI-09)

Sin definición funcional: bajarlas a tareas cuando se decida hacerlas.

- **ORI-06 · Rachas y desafíos.** Logros por asistencia en el portal. `YearInReview` ya calcula la racha más
  larga de semanas.
- **ORI-07 · Gastos y resultado del mes.** Gastos por categoría, fijos que se repiten y resultado contra
  Ingresos.
- **ORI-09 · Mercado Pago.** Primero, cuotas y kiosco en una sola tabla de cobros; después, QR, link
  y webhook.

---

## Hechas

### ORI-01 · Pago adelantado · P0

**Hecho.** Al cobrar una membresía que no venció se elige **Mes en curso** o **Próximo mes**. "Próximo mes"
corre el vencimiento un mes desde la fecha en que vencía. Los créditos se reinician, sin acumular, la
madrugada en que empieza el mes nuevo (`memberships:renew-credits`).

La pregunta es necesaria: el primer pago de una membresía nueva también se cobra antes del vencimiento, y no
tiene que sumar un mes. El resto de un pago en partes tiene su propia opción (ORI-10).

**Falta:**

- [ ] Probarlo a mano en el panel y en el portal.

### ORI-10 · Pago de la cuota en partes · P0

**Hecho.** Al cobrar menos que el precio del plan se elige si el resto queda debiendo, con fecha, o es un
descuento. El saldo no bloquea el ingreso. Se ve en la ficha, en "Para cobrar", en el portal y en el aviso
de WhatsApp. Pagar un saldo no renueva: el pago lleva `concepto = saldo` y `memberships:renew-credits` lo
ignora.

**Falta:**

- [ ] Probarlo a mano en el panel y en el portal.

### ORI-02 · Anular o corregir un pago de cuota · P0

**Hecho.** Pestaña Pagos de la ficha, solo administradores, con motivo. Lo resuelve
`PaymentCorrectionService`:

- **Corregir** (monto o medio) anula el original y crea otro con la misma fecha y quien lo cobró. Ajusta el
  saldo; no toca fechas ni créditos.
- **Anular** deshace solo lo que ese pago cambió. Cada pago guarda la membresía antes y después
  (`membresia_antes`, `membresia_despues`). Si el mes ya se usó o algo cambió después, anula igual y avisa
  que la membresía se revisa a mano.
- Los pagos anteriores a esta función no tienen ese registro: siempre se revisan a mano.

**Falta:**

- [ ] Probarlo a mano en el panel.

### ORI-03 · `demo:remove` también borra el kiosco de ejemplo · P0

**Hecho.** Borra los productos `DEMO-…`, sus movimientos de stock y las categorías de ejemplo vacías. No toca
los que tienen ventas ni los que cambiaron de nombre o precio (el SKU no se ve en el panel, así que uno real
puede conservarlo): los nombra en la salida.
