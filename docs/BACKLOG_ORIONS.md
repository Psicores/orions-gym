# Backlog de Orions

Qué sigue en `orions-gym` y cómo retomarlo desde otra computadora. Actualizado el 29/12/2026.

El plan de la plantilla está en el repo `gym-plantilla`, en su `docs/BACKLOG_PLANTILLA.md`. La copia
que hay en esta carpeta es vieja: no usarla para saber qué falta.

## Estado

| ID | Tarea | Prioridad | Días | Estado |
| --- | --- | --- | --- | --- |
| ORI-01 | Pago adelantado | P0 | — | Hecha en `feature/pago-adelantado`; falta revisar, unir a `master` y desplegar |
| ORI-02 | Anular o corregir un pago de cuota | P0 | Sin estimar | Pendiente, con decisiones por tomar |
| ORI-03 | `demo:remove` también borra el kiosco de ejemplo | P0 | 0,5 | Pendiente |
| ORI-04 | Congelar la membresía | P1 | 1–2 | Pendiente, con decisiones por tomar |
| ORI-05 | Tablero del dueño | P1 | 3–4 | Pendiente |
| ORI-06 | Rachas y desafíos | P2 | 2–3 | Idea |
| ORI-07 | Gastos y resultado del mes | P2 | 3–5 | Idea |
| ORI-08 | Reservas con cupo | — | — | Descartada el 29/12/2026: el gimnasio no tiene clases para reservar |
| ORI-09 | Cobro de la cuota con Mercado Pago | P2 | 7–10 | Idea; incluye unificar antes los cobros |
| ORI-10 | Pago de la cuota en partes, con saldo | P0 | — | Hecha en `feature/pago-en-partes`; falta revisar, unir a `master` y desplegar |

Orden sugerido: ORI-01, ORI-10, ORI-02, ORI-03, ORI-04 y ORI-05. Las cuatro primeras conviene cerrarlas antes de
arrancar con socios reales, en enero de 2027.

**Dónde se hace cada una.** Los arreglos (ORI-01 a ORI-03 y ORI-10) van en este repo y después se copian a
`gym-plantilla`. Los módulos grandes (ORI-07 y ORI-09) conviene hacerlos directamente en la plantilla,
porque Orions va a pasar a ella. Para ORI-04 a ORI-06, decidirlo al empezar. Rutinas ya está hecho en la
plantilla: no repetirlo acá.

## Retomar en otra computadora

```bash
git clone git@github.com:Psicores/orions-gym.git && cd orions-gym
git switch feature/pago-en-partes       # incluye pago adelantado; hasta que esté en master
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
- Los tests que Claude escribe para verificar una tarea se borran antes del commit. Los existentes tienen
  que seguir pasando.
- No usar `migrate:fresh` sin preguntar: la base local puede tener datos cargados a mano.
- Las deudas se marcan en ámbar, nunca en rojo.
- El servidor no corre npm: si cambian CSS o JS, correr `npm run build` y commitear `public/build`.
- Al cerrar una tarea, actualizar este archivo, el manual (`resources/manual/manual-de-usuario.md`) y el
  README.

---

## ORI-01 · Pago adelantado · P0

**Hecho.** Al cobrar una membresía que no venció se elige **Mes en curso** o **Próximo mes**. "Próximo mes"
corre el vencimiento un mes desde la fecha en que vencía. Los créditos se reinician, sin acumular, la
madrugada en que empieza el mes nuevo (`memberships:renew-credits`).

La pregunta es necesaria: el primer pago de una membresía nueva también se cobra antes del vencimiento, y no
tiene que sumar un mes. El resto de un pago en partes tiene su propia opción (ORI-10).

**Falta:**

- [ ] Probarlo a mano en el panel y en el portal.
- [ ] Unir a `master` y subir.
- [ ] En el servidor, correr `php artisan migrate --force` **apenas se publique**. Hasta que exista la
      columna `memberships.fin_ciclo_actual`, fallan los cobros que renuevan o adelantan un mes.
- [ ] Verificar si las dos migraciones del 27/12 (email y nacimiento opcionales, DNI sin puntos) ya
      corrieron en el servidor: `php artisan migrate:status`.
- [ ] Copiarlo a `gym-plantilla`.

## ORI-10 · Pago de la cuota en partes · P0

**Hecho.** Al cobrar menos que el precio del plan se elige si el resto queda debiendo, con fecha, o es un
descuento. El saldo no bloquea el ingreso. Se ve en la ficha, en "Para cobrar", en el portal y en el aviso
de WhatsApp. Pagar un saldo no renueva: el pago lleva `concepto = saldo` y `memberships:renew-credits` lo
ignora.

**Falta:**

- [ ] Probarlo a mano en el panel y en el portal.
- [ ] Unir a `master` y subir, junto con ORI-01.
- [ ] En el servidor, correr `php artisan migrate --force` **apenas se publique**: hasta que existan las
      columnas nuevas, fallan el Escritorio, la ficha del cliente y los cobros.
- [ ] Copiarlo a `gym-plantilla`.

## ORI-02 · Anular o corregir un pago de cuota · P0

**Problema.** Un pago mal cargado (monto, medio o socio) no se puede corregir desde el panel y queda sumado
en Ingresos.

**Propuesta.** Copiar el criterio del kiosco (`SaleService::void()` y `SalePolicy`): el pago no se borra, se
anula con motivo, quién y cuándo. Corregir es anular y cobrar de nuevo.

**Decisiones por tomar:**

1. ¿Al anular se deshace lo que hizo el pago (vencimiento, créditos y estado)? Recomendado: sí. Hoy el pago
   no guarda qué cambió, así que habría que registrar cómo estaba la membresía antes.
2. ¿Qué pasa con los pagos viejos, sin ese registro, o si hubo cambios después? Recomendado: anular el pago
   y avisar que las fechas se corrigen a mano.
3. ¿Quién puede anular? Recomendado: solo administradores, como en el kiosco.

**Archivos:**

- Migración nueva en `payments`: `anulado_at`, `anulado_por_user_id`, `motivo_anulacion` y el estado previo
  de la membresía.
- `app/Models/Payment.php`, `app/Models/Client.php` (junto a `registerPayment()`) y una política de pagos.
- `PaymentsRelationManager`: botón Anular, y los anulados fuera del total.

**Con el pago en partes (ORI-10):** anular un pago de saldo tiene que devolver ese monto a
`saldo_pendiente`, y anular el que dejó un saldo tiene que quitarlo.

**Tienen que ignorar los pagos anulados:** `IncomeReport::entries()`, `Client::latestPayment()`,
`Membership::suggestsPrepayment()`, `RenewMonthlyCredits` (el filtro y el último pago) y el historial del
portal (`MemberHistory`). El bloqueo para borrar membresías con pagos tiene que seguir contándolos.

**Aceptación:**

- Un pago anulado no suma en Ingresos y se ve como anulado en la ficha.
- Anular una renovación recién cobrada deja la membresía y al cliente como estaban.
- Un pago anulado no vuelve a renovar la membresía de madrugada.
- No se puede anular dos veces ni sin motivo, y un profe no puede anular.

## ORI-03 · `demo:remove` también borra el kiosco de ejemplo · P0

**Problema.** El comando borra clientes, anuncios y contenido de ejemplo, pero deja los productos del kiosco.

**Archivos:** `app/Console/Commands/RemoveDemoData.php` y `database/seeders/DemoKioskSeeder.php` (usar
`SKU_PREFIX`).

**Aceptación:**

- No queda ningún producto `DEMO-…` sin ventas, ni sus movimientos de stock. Contar también los dados de baja.
- Un producto de ejemplo con ventas no se toca y se avisa en la salida.
- Las categorías de ejemplo se borran solo si quedan vacías.

## ORI-04 · Congelar la membresía · P1

**Problema.** Un socio que se va de vacaciones o se lesiona pierde los días que pagó.

**Propuesta.** Acción "Congelar" en la membresía, con motivo. Al reactivarla, el vencimiento se corre los
días que estuvo congelada y los créditos quedan como estaban.

**Decisiones por tomar:** ¿hay un máximo de días o de veces por año? ¿Se reactiva sola en una fecha o a mano?

**Cuidados:**

- "En pausa" ya significa "terminó su mes y debe renovar". Congelada tiene que ser un estado aparte en
  `MembershipStatusEnum`, y también verse distinto en el cliente.
- Si hay un mes adelantado, correr también `fin_ciclo_actual`.
- `hasCompletedCycle()` y `memberships:update-completed-cycles` no tienen que tomarla como vencida.
- Un socio congelado no puede entrar ni aparecer en "Para cobrar".

**Aceptación:** congelar 10 días y reactivar deja 10 días más de vencimiento y los mismos créditos.

## ORI-05 · Tablero del dueño · P1

**Problema.** El Escritorio muestra el día, pero no si el gimnasio crece o se achica.

**Alcance:** altas y bajas del mes, porcentaje de renovación, ingreso esperado del mes siguiente, horarios
pico según las asistencias, planes más vendidos y comparación con el mes anterior. Solo administradores
(`AdminOnly`).

**Antes de empezar:** definir qué cuenta como baja y como renovación. La renovación actualiza la misma
membresía y no guarda los ciclos anteriores, así que hay que calcularla con los pagos. Conviene hacer antes
ORI-02, para no contar pagos anulados.

## Ideas (ORI-06, ORI-07 y ORI-09)

Sin definición funcional: bajarlas a tareas cuando se decida hacerlas.

- **ORI-06 · Rachas y desafíos.** Logros por asistencia en el portal. `YearInReview` ya calcula la racha más
  larga de semanas.
- **ORI-07 · Gastos y resultado del mes.** Gastos por categoría, fijos que se repiten y resultado contra
  Ingresos.
- **ORI-09 · Mercado Pago.** Primero, cuotas y kiosco en una sola tabla de cobros (COM-02); después, QR, link
  y webhook (COM-03).
