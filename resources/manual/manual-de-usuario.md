# Manual de uso de Orions

Esta guía explica, paso a paso, todo lo que se puede hacer con el sistema del gimnasio: qué hace cada pantalla, qué pasa cuando tocás cada botón y cómo resolver las situaciones de todos los días en recepción.

Si buscás algo puntual, usá el índice o la búsqueda del navegador (`Ctrl + F`).

[TOC]

## Cómo está organizado el sistema

Orions tiene tres partes. Todas comparten la misma pantalla de ingreso.

| Parte | Dirección | Quién la usa | Para qué |
| --- | --- | --- | --- |
| Sitio público | `/` | Cualquier persona | Ver la presentación del gimnasio, los planes y las novedades |
| Portal del socio | `/mi-perfil` | Los clientes | Ver su membresía y su rutina, escanear el QR de ingreso y consultar su historial |
| Panel de administración | `/admin` | El personal | Cargar clientes, cobrar, administrar planes y anuncios |

El menú del panel tiene estas secciones:

| Sección | Qué encontrás |
| --- | --- |
| **Escritorio** | El resumen del día: cuántos entrenan, cuántos deben y a quién hay que cobrarle |
| **Clientes** | El listado de socios y la ficha de cada uno, con sus membresías y pagos |
| **QR de ingreso** | El cartel con el código que los socios escanean al llegar |
| **Aperturas en feriado** | Los feriados en que abrís solo para invitados (solo la ve el administrador) |
| **Rutinas → Rutinas y plantillas, Ejercicios** | Las rutinas modelo, las de cada socio y el catálogo de ejercicios |
| **Manual de uso** | Esta guía (solo la ve la cuenta del administrador) |
| **Admin del sitio → Planes** | El catálogo de planes y sus precios |
| **Admin del sitio → Anuncios** | Las novedades que ven los socios y el público |
| **Admin del sitio → Portada, Horarios y ubicación, Comunidad, Opiniones** | Lo que muestra cada parte de la página pública |

## Conceptos que conviene tener claros

### Cliente, plan, membresía y pago

- **Cliente:** la persona. Tiene sus datos, su foto, su certificado de salud y un estado.
- **Plan:** lo que el gimnasio ofrece (por ejemplo "3 días"). Tiene un precio y una cantidad de créditos.
- **Membresía:** el contrato de un cliente con un plan. Tiene fecha de inicio, fecha de vencimiento, un estado y los créditos que le quedan.
- **Pago:** un cobro registrado. Siempre corresponde a una membresía.

### Estados del cliente

El estado del cliente cuenta **cómo está su cuota**.

| Estado | Qué significa | Color |
| --- | --- | --- |
| **Entrenando** | Tiene la cuota al día | Verde |
| **En pausa** | Terminó su mes y le toca renovar | Naranja |
| **Activo temporal** | Entra por cortesía hasta que renueve | Celeste |
| **Congelado** | Pausó su membresía por vacaciones o lesión. No se le cobra la cuota | Índigo |
| **Inactivo** | Sin actividad. Es el estado con el que nace todo cliente nuevo | Gris |

### Estados de la membresía

El estado de la membresía decide **si el socio puede entrar** cuando escanea el QR.

| Estado | ¿Puede entrar? | ¿Se le puede cobrar? | Qué significa |
| --- | --- | --- | --- |
| **Entrenando** | Sí | Sí | Membresía vigente |
| **En pausa** | No | Sí | Terminó su ciclo: entra cuando renueva |
| **Activo flex** | Sí | Sí | Entra por cortesía del dueño |
| **Congelada** | No | Solo el saldo que deba | En pausa por vacaciones o lesión, sin perder días. Para cobrarle la cuota, primero se reanuda |
| **Vencida** | No | No | Membresía cerrada. Si el socio vuelve, se le crea una nueva |

### Créditos

Cada plan otorga una cantidad de créditos por mes. Un crédito equivale a un ingreso al gimnasio.

- Cada vez que el socio escanea el QR se le descuenta **un crédito**.
- Si se queda sin créditos **puede entrar igual**: el saldo pasa a negativo y queda a la vista en su membresía.
- Un plan con **999 créditos** es un **pase libre**: en la ficha se muestra "Libre".
- Al renovar, los créditos vuelven a ser los del plan. No se suman los que sobraron ni se descuentan los que quedó debiendo.

### Fecha de vencimiento del cliente

No se carga a mano: el sistema la calcula sola. Es el vencimiento más lejano de las membresías abiertas del cliente (todas menos las Vencidas). Cambia cuando creás, editás, renovás o borrás una membresía.

Cuando el vencimiento está cerca o ya pasó, debajo de la fecha aparece una aclaración: "Vence en 3 días", "Vence hoy", "Venció hace 5 días". Las fechas ya vencidas se pintan en naranja.

## Entrar al panel y manejar tu cuenta

### Ingresar

1. Abrí `/ingresar`.
2. Escribí tu **email** y tu **contraseña**.
3. Si tenés activada la verificación en dos pasos, escribí el código de 6 dígitos de tu app de autenticación (o un código de recuperación).
4. El sistema te lleva directo al panel.

> Después de 5 intentos fallidos seguidos, el ingreso se bloquea durante un minuto.

### Buscar un cliente desde cualquier pantalla

1. Hacé clic en la **barra de búsqueda** de arriba.
2. Escribí el nombre, el apellido o el DNI.
3. Elegí el resultado: cada uno muestra el DNI, el estado y el vencimiento.
4. Se abre la ficha del cliente.

### Cambiar tu nombre, email o contraseña

1. Abrí el **menú de usuario** (el círculo con tu inicial).
2. Elegí **Perfil**.
3. Cambiá lo que necesites y guardá.

### Activar la verificación en dos pasos

Es opcional: la activás si querés, desde tu perfil. Agrega una segunda barrera: además de la contraseña, el panel pide un código que cambia cada 30 segundos.

1. Instalá en el celular una app de autenticación (Google Authenticator, Authy o similar).
2. En el panel, abrí el **menú de usuario → Perfil**.
3. En la sección de verificación en dos pasos, iniciá la configuración.
4. Escaneá con la app el código QR que aparece.
5. Escribí el código de 6 dígitos que te muestra la app para confirmar.
6. **Guardá los códigos de recuperación** en un lugar seguro: sirven para entrar si perdés el celular.

### Cambiar entre modo claro y oscuro

1. Abrí el **menú de usuario**.
2. En **Tema**, elegí el sol (modo claro), la luna (modo oscuro) o la pantalla (el modo que use tu dispositivo).

### Salir

1. Abrí el **menú de usuario**.
2. Elegí **Salir**.

## Escritorio

Es la primera pantalla al entrar. Sirve para saber de un vistazo cómo viene el día.

### Contadores

| Contador | Qué cuenta | Al hacer clic |
| --- | --- | --- |
| **Entrenando** | Clientes con la cuota al día | Abre el listado filtrado por Entrenando |
| **Deben la cuota** | Clientes En pausa | Abre el listado filtrado por En pausa |
| **Vencen en 7 días** | Clientes Entrenando o Activo temporal que vencen entre hoy y los próximos 7 días | No abre nada: son los de la lista de abajo |

Se actualizan solos cada minuto y cada vez que registrás un pago.

### Aviso de copias de seguridad

Todas las noches el sistema guarda una copia de los datos en Google Drive. Si una falla o deja de hacerse, el administrador ve arriba de todo el aviso **Copias de seguridad**. Si no aparece nada, están al día.

### Lista "Para cobrar"

Muestra a los clientes Entrenando, En pausa o Activo temporal cuyo vencimiento **ya pasó o cae en los próximos 7 días**, y a los que **deben un saldo** de una cuota pagada en partes. Están ordenados del más urgente al menos urgente. La columna **Saldo** dice cuánto deben y para cuándo quedaron.

- **Buscar:** por nombre, apellido o DNI.
- **Clic en la fila:** abre la ficha del cliente.
- **Cobrar:** abre el cobro sin salir del Escritorio.
- **WhatsApp:** abre WhatsApp con el aviso de la cuota ya escrito. Solo aparece en los socios que aceptaron avisos y tienen un celular válido (ver [Avisar a un socio por WhatsApp](#avisar-a-un-socio-por-whatsapp)).

Los clientes Inactivos y los que no tienen vencimiento no aparecen. Un Congelado aparece solo si debe un saldo.

### Lista "Cumplen años hoy"

Aparece al final del Escritorio solo los días en que cumple años algún socio que no esté Inactivo. Los nacidos un 29 de febrero figuran el 28 cuando el año no es bisiesto.

**Saludar** abre WhatsApp con el saludo ya escrito, y lo enviás vos. Solo aparece en los socios que aceptaron recibir **novedades** y tienen un celular válido: el permiso de avisos es para temas de su cuenta.

## Clientes

### Dar de alta un cliente nuevo (con su membresía y su primer pago)

Es el caso más común en recepción. Se hace en dos pasos seguidos.

**Paso 1: los datos**

1. Entrá a **Clientes**.
2. Hacé clic en **Crear cliente**.
3. En la pestaña **Datos del cliente**, completá nombre, apellido, DNI, fecha de nacimiento y email, que son obligatorios. El **celular** es opcional: escribilo como venga ("280 15 412-3456", "02804123456"…) y el sistema lo guarda en el formato de WhatsApp. Si no lo tenés, el socio lo completa desde su portal.
4. En **Avisos**, marcá solo lo que el socio aceptó: avisos de su cuenta por WhatsApp y novedades del gimnasio. Después lo puede cambiar desde su portal.
5. Dejá el **Estado** como viene (Inactivo): cambia solo cuando registres el pago.
6. Si corresponde, anotá lesiones o dolencias en **Observaciones / dolencias** (opcional).
7. Si ya tenés la foto o el certificado, cargalos en la pestaña **Foto y certificado** (opcional: se pueden subir después; las fotos sacadas con el celular se achican solas).
8. Hacé clic en **Crear**.

**Paso 2: la membresía y el cobro**

Apenas guardás, se abre sola la ventana **Membresía de…**

1. Elegí el **Plan**. El monto se completa solo con el precio del plan.
2. Revisá las fechas: vienen cargadas de hoy a dentro de un mes.
3. Elegí el **Medio de pago**: Efectivo o Transferencia. Si el plan tiene precio en efectivo, el monto se ajusta al cambiar el medio.
4. Corregí el **Monto** si cobraste otro importe.
5. Hacé clic en **Crear membresía**.

Resultado: la membresía queda **Entrenando** con los créditos del plan, el pago queda registrado a tu nombre, el cliente pasa a **Entrenando** y se abre su ficha.

> Si todavía no va a pagar, tocá **Ahora no**. El cliente queda creado, sin membresía y sin pago. Después podés crearle la membresía desde su ficha.

**A tener en cuenta**

- El DNI se guarda sin puntos: si lo escribís con puntos, el sistema los saca solo.
- El DNI y el email no se pueden repetir, ni siquiera con un cliente dado de baja.
- La foto acepta JPG, PNG o WebP. El certificado acepta PDF, JPG, PNG o WebP. Cada archivo puede pesar hasta 2 MB.
- No hace falta crearle un usuario al socio: desde este momento puede entrar al portal con su DNI (ver [Portal del socio](#portal-del-socio)).

### Buscar y filtrar clientes

1. Entrá a **Clientes**.
2. Usá las **pestañas** para filtrar por estado: Todos, Entrenando, En pausa, Activo temporal, Congelado, Inactivo. Cada una muestra cuántos hay.
3. Escribí en el **buscador** el nombre, el apellido o el DNI. Podés combinar, por ejemplo "juan perez".
4. Hacé clic en el encabezado de una columna para ordenar por nombre, apellido o vencimiento.
5. El **filtro** (el embudo) muestra los dados de baja o busca por la situación del [certificado de salud](#saber-a-quién-pedirle-el-certificado-de-salud).

### Ver la ficha de un cliente

Hacé clic en la fila del cliente. La ficha es la pantalla de trabajo de recepción y tiene cuatro pestañas.

| Pestaña | Qué muestra |
| --- | --- |
| **Ficha** | Foto, nombre, DNI, estado y vencimiento; la membresía vigente con sus créditos y sus congelamientos; el último pago; contacto, certificado con su vencimiento y observaciones de salud |
| **Membresías** | Todas las membresías del cliente, la más nueva primero |
| **Pagos** | El historial de pagos, con el total al pie y un filtro por medio de pago |
| **Rutina** | La rutina activa y las anteriores, y su progreso (ver [Rutinas](#rutinas)) |

Arriba a la derecha están los botones de la ficha:

| Botón | Qué hace | Cuándo aparece |
| --- | --- | --- |
| **Registrar pago** | Abre el cobro | Siempre. Queda deshabilitado si no hay una membresía a la que cobrarle |
| **Dar cortesía** | Deja entrar al socio aunque su fecha haya terminado | Solo si la membresía vigente está Entrenando o En pausa |
| **Congelar** | Pausa la membresía por vacaciones o lesión | Solo si la membresía vigente está Entrenando y no venció |
| **Reanudar** | Vuelve a poner en marcha una membresía congelada | Solo si la membresía vigente está Congelada |
| **Avisar por WhatsApp** | Abre WhatsApp con el aviso de la cuota ya escrito | Siempre. Queda deshabilitado si el socio no aceptó avisos, no tiene un celular válido o está Congelado |
| **Restablecer contraseña** | Devuelve la contraseña del portal al DNI | Solo si el socio ya eligió una contraseña propia |
| **Editar** | Abre el formulario de datos | Siempre |

Desde la ficha también podés tocar el **celular** para llamar, el **email** para escribirle y **Ver certificado** para abrir el certificado de salud.

### Modificar los datos de un cliente

1. Abrí la ficha del cliente y hacé clic en **Editar** (o tocá **Editar** en su fila del listado).
2. Cambiá lo que necesites en cualquiera de las dos pestañas.
3. Hacé clic en **Guardar cambios**. Volvés a la ficha.

La **Fecha de vencimiento** aparece en gris porque no se edita: la calcula el sistema a partir de las membresías.

### Cargar o cambiar la foto y el certificado de salud

1. Abrí la ficha y hacé clic en **Editar**.
2. Pasá a la pestaña **Foto y certificado**.
3. Arrastrá el archivo o hacé clic para elegirlo. Para reemplazar uno, quitá el anterior con la cruz y subí el nuevo.
4. Si el certificado tiene fecha, cargala en **Vencimiento del certificado**. Es opcional, y también sirve si lo guardás en papel. Cuando subas uno nuevo, acordate de actualizarla.
5. Hacé clic en **Guardar cambios**.

Estos archivos se guardan en un espacio privado: solo se ven desde el panel, con enlaces que dejan de funcionar a los 30 minutos.

### Saber a quién pedirle el certificado de salud

En **Clientes**, abrí el **filtro** y elegí una opción en **Certificado de salud**:

| Opción | Quiénes son |
| --- | --- |
| **Sin certificado** | No tienen archivo ni fecha |
| **Sin fecha** | Tienen el archivo, pero nadie cargó hasta cuándo sirve |
| **Vigente** | Vence dentro de más de 30 días |
| **Por vencer** | Vence en los próximos 30 días. El día del vencimiento todavía vale |
| **Vencido** | Venció antes de hoy |

El socio ve un aviso en su portal cuando está por vencer o vencido. **Nunca impide el ingreso:** solo avisa.

### Cambiar el estado de un cliente a mano

Normalmente no hace falta: el estado cambia solo al cobrar, al dar cortesía y cuando termina el mes. Usalo para casos puntuales, por ejemplo marcar como **Inactivo** a alguien que avisó que deja de venir.

1. Abrí la ficha y hacé clic en **Editar**.
2. Elegí el nuevo valor en **Estado**.
3. Hacé clic en **Guardar cambios**.

> Cambiar el estado del cliente **no** cambia el estado de su membresía. Si querés que deje de poder entrar, editá también la membresía (ver [Modificar una membresía](#modificar-una-membresía)).

### Dar de baja un cliente

Es una baja lógica: el cliente desaparece del listado y **ya no puede entrar al portal**, pero se conservan sus membresías, pagos y asistencias.

1. Abrí la ficha y hacé clic en **Editar**.
2. Hacé clic en **Borrar** y confirmá.

Para dar de baja a varios juntos: en el listado, tildá las casillas de cada fila, abrí las acciones masivas y elegí **Borrar seleccionados**.

### Restaurar un cliente dado de baja

1. Entrá a **Clientes** y abrí el **filtro** (el ícono del embudo).
2. Elegí ver solo los registros eliminados.
3. Abrí el cliente, hacé clic en **Editar** y después en **Restaurar**.

Vuelve al listado con todo su historial y puede entrar otra vez al portal.

### Restablecer la contraseña del portal de un socio

Para cuando el socio se olvidó su contraseña.

1. Abrí la ficha del socio.
2. Hacé clic en **Restablecer contraseña** y confirmá.
3. Avisale que entre con su **DNI como usuario y como contraseña**. El portal le va a pedir que elija una nueva.

La contraseña anterior deja de servir y se cierran las sesiones que tenía abiertas en otros dispositivos. Nadie del personal ve ni elige la contraseña nueva.

> Si el botón no aparece, es porque el socio nunca cambió su contraseña: sigue entrando con el DNI.

## Membresías

Se administran desde la ficha del cliente, pestaña **Membresías**.

### Crear una membresía a un cliente que ya existe

Para quien se dio de alta sin membresía, o para quien vuelve después de tener la anterior Vencida.

1. Abrí la ficha del cliente y pasá a la pestaña **Membresías**.
2. Hacé clic en **Crear membresía**.
3. Elegí el **Plan**. Solo se ofrecen los planes activos.
4. Revisá la **Fecha de inicio** y la **Fecha de vencimiento** (vienen de hoy a dentro de un mes).
5. Dejá el **Estado** en Entrenando, salvo que quieras otra cosa.
6. Hacé clic en **Crear**.

La membresía toma los créditos del plan y el vencimiento del cliente se recalcula.

> Esta ventana **no registra el pago ni cambia el estado del cliente**. Para dejarlo al día, tocá **Cobrar** en la fila de la membresía recién creada.

### Modificar una membresía

Sirve para corregir una fecha, ajustar créditos o cambiar el estado a mano.

1. En la pestaña **Membresías**, abrí el menú de los **tres puntos** de la fila.
2. Elegí **Editar**.
3. Cambiá el plan, las fechas, el estado o los **Créditos disponibles**.
4. Hacé clic en **Guardar cambios**.

| Quiero… | Qué cambiar |
| --- | --- |
| Regalar o devolver ingresos | Subí **Créditos disponibles** |
| Extender el mes unos días | Corré la **Fecha de vencimiento**. Si es por vacaciones o lesión, mejor [congelala](#congelar-una-membresía) |
| Que deje de poder entrar ya | Pasá el **Estado** a En pausa |
| Cerrar la membresía de alguien que se fue | Pasá el **Estado** a Vencida |

Cambiar el plan de una membresía existente **no** vuelve a cargar los créditos: ajustalos a mano si hace falta.

### Congelar una membresía

Para el socio que se va de vacaciones o se lesiona: la membresía queda en pausa y **no pierde días ni clases**.

1. Abrí la ficha del socio y tocá **Congelar**. También está en la pestaña **Membresías → tres puntos → Congelar**.
2. Elegí en **Vuelve el** el día en que vuelve a entrenar. Como mucho, dentro de {dias-congelamiento} días.
3. Si querés, anotá el **Motivo**.
4. Tocá **Congelar**.

Mientras está congelada:

- El socio **no puede entrar**. Si escanea el QR, ve "Tu membresía está congelada hasta el…".
- **No se le cobra la cuota** y no aparece en "Deben la cuota".
- Si debía un **saldo** de una cuota pagada en partes, se le puede cobrar: aparece en "Para cobrar" y el botón **Cobrar** ofrece solo ese saldo. Pagarlo no la reanuda.
- Si ya había pagado el **próximo mes**, ese mes espera: arranca cuando termine el actual, con los días corridos.
- En su portal ve qué día vuelve.

**Cuándo vuelve:** ese día se reanuda sola, de madrugada, y ya puede entrar. Si vuelve antes, tocá **Reanudar** en su ficha. En los dos casos el vencimiento se corre los días que **realmente** estuvo congelada: si le quedaban 10 días, al volver le quedan 10 días.

En la ficha quedan todos sus **Congelamientos**, con las fechas, el motivo y quién lo hizo.

> Solo se congela una membresía que está Entrenando y no venció. Si ya venció, primero se renueva. Para cambiarle algo a una congelada (el plan, los créditos), primero reanudala.

### Cambiar a un socio de plan

Hay dos formas. Elegí según el caso.

- **En la renovación (recomendado):** editá la membresía, elegí el plan nuevo y guardá. Cuando cobres la renovación, el mes nuevo arranca con los créditos del plan nuevo.
- **A mitad de mes:** editá la membresía, elegí el plan nuevo y corregí a mano los **Créditos disponibles**.

### Borrar una membresía

Solo para membresías cargadas por error.

1. En la pestaña **Membresías**, abrí el menú de los **tres puntos** de la fila.
2. Elegí **Borrar** y confirmá.

Una membresía que **ya tiene pagos no se puede borrar** (la opción no aparece), para no perder el historial. En ese caso, pasala a **Vencida**.

## Cobros

### Registrar un pago

Podés cobrar desde cuatro lugares; la ventana es la misma.

| Desde | Botón |
| --- | --- |
| Escritorio, lista "Para cobrar" | **Cobrar** en la fila |
| Listado de clientes | **Cobrar** en la fila |
| Ficha del cliente | **Registrar pago** |
| Ficha → pestaña Membresías | **Cobrar** en la fila de la membresía |

1. Hacé clic en **Cobrar** o **Registrar pago**.
2. Revisá la **Membresía**. Si el cliente tiene una sola, se muestra como dato. Si tiene varias, elegí a cuál corresponde el pago.
3. Elegí el **Medio de pago**: Efectivo o Transferencia.
4. Revisá el **Monto**. Viene sugerido y lo podés cambiar. Si escribís menos, te pregunta qué pasa con el resto (ver [Cobrar en partes](#cobrar-en-partes)).
5. Hacé clic en **Registrar**.

Queda guardado cuánto se cobró, con qué medio, la fecha y hora, y **quién lo cobró** (la cuenta con la que estás en el panel).

### Cómo se sugiere el monto

| Medio de pago | Monto sugerido |
| --- | --- |
| Efectivo | El **precio en efectivo** del plan. Si el plan no lo tiene cargado, el precio normal |
| Transferencia | El **precio** normal del plan |

Al cambiar el medio de pago, el monto se vuelve a calcular. Si habías escrito un monto a mano, revisalo después de cambiar el medio.

### Qué pasa cuando registrás un pago

Al cobrar un mes, el cliente pasa a **Entrenando**. Lo que pasa con la membresía depende de cómo estaba.

| Situación de la membresía al cobrar | Qué hace el pago |
| --- | --- |
| **Terminó su ciclo:** está En pausa, en Activo flex o su fecha ya pasó | **Inicia el mes nuevo:** queda Entrenando, con un mes de vigencia desde hoy y los créditos completos del plan |
| **Sigue en su ciclo:** está Entrenando y todavía no venció | Depende del mes que paga. Ver [Cobrar por adelantado](#cobrar-por-adelantado) |

Si lo que paga es un **saldo pendiente**, no cambia nada de esto: solo baja lo que debía.

### Cobrar en partes

El socio puede pagar una parte de la cuota hoy y el resto otro día.

1. Al cobrar, escribí en **Monto** lo que paga hoy y salí del campo.
2. Aparece cuánto falta para el precio del plan. Elegí:
   - **Queda debiendo:** el resto se guarda como saldo. Poné **¿Cuándo paga el resto?** (viene cargada la semana que viene).
   - **Es un descuento:** no queda debiendo nada.
3. Hacé clic en **Registrar**.

El socio tiene el mes completo y **puede entrenar igual** aunque deba una parte. El saldo se ve en su ficha, en la pestaña Membresías, en **Para cobrar** y en el portal del socio.

**Cuando trae el resto**, tocá **Cobrar**: viene marcado **Saldo pendiente** con lo que debe. Si trae solo una parte, escribila y poné la fecha nueva.

- El resto se calcula con el precio del medio de pago de la **primera parte**. Si pagó la primera en efectivo, el saldo es sobre el precio en efectivo, aunque después transfiera.
- Pagar un saldo **no renueva** el mes. Si además paga el mes siguiente, registrá dos pagos.
- Si renueva sin haber pagado el saldo, la deuda se conserva y se suma a la nueva.
- Un administrador puede corregir o perdonar el saldo desde **Editar** en la membresía.
- Si pasás la membresía a **Vencida**, su saldo se da por perdido y deja de aparecer.

### Cobrar por adelantado

Si la membresía todavía no venció, al cobrar aparece **¿Qué paga?**:

| Opción | Cuándo usarla | Qué hace |
| --- | --- | --- |
| **Próximo mes** | El socio paga la cuota que viene antes de vencer | Corre el vencimiento **un mes desde la fecha en que vencía**, así no pierde días |
| **Mes en curso** | Es el primer pago de una membresía que creaste recién | Solo registra el pago. No cambia fechas ni créditos |

El sistema deja marcada la opción más probable y debajo muestra qué va a pasar con el vencimiento. **Revisala antes de confirmar.** Si el socio debe un saldo, en lugar de Mes en curso aparece **Saldo pendiente**.

Con **Próximo mes**, el socio sigue usando los créditos que tiene hasta que termine su mes. Al empezar el nuevo se reinician solos a los del plan: no se suman los que sobraron ni se descuentan los que quedó debiendo. La ficha y el portal del socio muestran la fecha del reinicio.

### Consultar los pagos de un cliente

1. Abrí la ficha del cliente.
2. Pasá a la pestaña **Pagos**.
3. Para ver solo efectivo o solo transferencias, usá el **filtro** de medio de pago. El **Total** al pie suma lo que estás viendo.

### Avisar a un socio por WhatsApp

Sirve para recordarle a un socio que su cuota vence o avisarle que ya venció. El sistema no manda el mensaje solo: abre WhatsApp con el número y el texto ya escritos, y lo enviás vos desde el WhatsApp del celular o la computadora que estés usando.

1. Abrí la ficha del socio y tocá **Avisar por WhatsApp**, o tocá **WhatsApp** en su fila de la lista **Para cobrar** del Escritorio.
2. Se abre WhatsApp (la app o WhatsApp Web) en otra pestaña, con el chat del socio y el mensaje cargado.
3. Si querés, cambiá el texto antes de mandarlo.
4. Tocá **Enviar**.

El mensaje se elige solo según el vencimiento:

| Situación | Mensaje |
| --- | --- |
| Vence hoy o más adelante | "¡Hola Ana! Te escribimos de Orions para recordarte que tu cuota vence el 30/11/2026…" |
| No venció, pero debe un saldo | "¡Hola Ana! Te escribimos de Orions para recordarte que te queda un saldo de $ 20.000,00 de tu cuota (quedamos para el 05/01/2027)…" |
| Ya venció | "¡Hola Ana! Te escribimos de Orions: tu cuota venció el 06/11/2026. Cuando puedas, pasá por recepción…" |
| No tiene vencimiento | "¡Hola Ana! Te escribimos de Orions." |

**Solo para quien lo aceptó.** El botón funciona si el socio marcó **Acepta avisos de su cuenta por WhatsApp** y tiene un celular válido. En la ficha, si falta algo, el botón aparece gris y al pasar por encima dice qué falta. En la lista **Para cobrar** directamente no aparece.

- **No aceptó avisos:** se marca en **Editar → Avisos**, solo si el socio está de acuerdo. También lo puede cambiar él desde **Mi cuenta** en su portal.
- **Celular no válido:** corregilo en **Editar**.

### Si un pago se cargó mal

Lo arregla un **administrador** desde la ficha del cliente, pestaña **Pagos**. Un profe no ve estos botones: tiene que avisarle. Los pagos nunca se borran: el equivocado queda tachado, con quién lo cambió, cuándo y por qué.

| Qué pasó | Botón | Qué hace |
| --- | --- | --- |
| El monto o el medio están mal | **Corregir** | Reemplaza el pago por uno con los datos correctos, la misma fecha y quien lo cobró. Ajusta el saldo. No cambia el vencimiento ni los créditos |
| El pago era de otro socio, o se cobró dos veces | **Anular** | El pago deja de sumar y la membresía vuelve a como estaba antes de cobrarlo |

Los dos piden un **motivo** y no se pueden deshacer. **Ingresos** se corrige en el día del cobro, así que puede cambiar una caja que ya rendiste.

**Si era de otro socio:** anulalo y después registrá el pago en la ficha del socio correcto. Ese pago nuevo queda con la fecha en que lo cargás.

**Cuando la membresía no puede volver atrás.** El pago se anula igual, pero la ventana te avisa antes de confirmar que tenés que revisar a mano el vencimiento, los créditos, el estado y el saldo. Pasa si:

- El pago renovó el mes y el socio ya entró.
- La membresía cambió después: otro pago, una edición o el cierre de la madrugada. Si hay varios pagos mal cargados, anulá primero el último.
- El socio ya pagó parte del saldo que había dejado ese pago.
- Es un pago cargado antes de que existiera esta función.

Si la membresía se creó junto con el pago, al anularlo queda habilitada y sin pagos. Si no corresponde, pasala a **Vencida**.

## Ingresos

**Ingresos**, en el menú, junta todo lo cobrado: cuotas y kiosco. Sirve para rendir la caja al final del turno o del día.

- **Período:** arranca en hoy. Usá **Hoy**, **Ayer**, **Esta semana** o **Este mes**, o elegí las fechas a mano.
- **Totales:** el total del período y cuánto entró en efectivo y cuánto por transferencia.
- **Cuotas y kiosco:** los mismos totales separados por origen.
- **Por persona:** lo que cobró cada uno, para saber cuánto efectivo tiene que entregar. Solo la ven los administradores.
- **Por día:** aparece cuando elegís más de un día.
- **Detalle:** cada cobro con su hora, a quién (socio o número de venta), el medio y quién cobró.

Un administrador ve lo de todos y puede elegir una persona. Un profe ve solo lo que cobró él. Las ventas anuladas no suman.

## Tablero del dueño

**Tablero**, en el menú, dice si el gimnasio crece o se achica. Solo lo ven los administradores. Se calcula al momento con los pagos y las entradas: no hay que cargar nada.

Con las flechas pasás de un mes a otro. El mes en curso se compara con los mismos días del mes anterior, para que la comparación sea justa; un mes terminado, con el anterior entero.

| Dato | Qué cuenta |
| --- | --- |
| **Altas** | Socios que pagaron su primera cuota, más los que eran baja y volvieron |
| **Bajas** | Socios que cumplieron 30 días vencidos sin pagar. Cuentan en el mes en que se cumplen esos 30 días, no en el que vencieron |
| **Renovación** | De los socios que vencían en el mes, cuántos pagaron otra cuota antes de los 30 días. Mientras quede gente a tiempo, el porcentaje puede subir |
| **Cobrado** | Cuotas y kiosco, igual que en **Ingresos** |
| **Ingreso esperado** | Lo que se cobraría de cuotas el mes que viene si renuevan todos, con los precios de hoy, y cuánto sería si renuevan como en el último mes ya cerrado. Suma los saldos que quedaron para ese mes. No cuenta el kiosco ni los socios nuevos |
| **Planes más vendidos** | Cuántos meses se cobraron de cada plan |
| **Horarios pico** | Cuánta gente entra en promedio en cada hora de cada día, según el QR. Cuanto más intenso el color, más gente |

**Quiénes son las bajas** los lista con su teléfono, para llamarlos. Un clic en el nombre abre la ficha. **Ya volvió** marca al que pagó después, y **Entra por cortesía** al que no paga pero sigue habilitado: cuenta como baja igual.

- **Un congelado** no cuenta como baja ni como vencido.
- **Un socio importado** no cuenta como alta: ya era socio.
- **Un socio nuevo que todavía no pagó** cuenta como alta el día que paga.
- **Un pago anulado** deja de contar, así que un mes anterior puede cambiar.

## Cortesía

### Dar cortesía a un socio

Usala cuando el socio todavía no renovó pero querés dejarlo entrar igual.

1. Abrí la ficha del cliente.
2. Hacé clic en **Dar cortesía**. También está en la pestaña **Membresías → tres puntos → Dar cortesía**.
3. Leé la confirmación y hacé clic en **Dar cortesía**.

Resultado: la membresía pasa a **Activo flex** y el cliente a **Activo temporal**. Puede escanear el QR y entrar.

- No cambia la fecha de vencimiento ni los créditos.
- **No termina sola.** Dura hasta que el socio paga (ahí arranca su mes nuevo) o hasta que le cambies el estado a mano.
- El socio sigue apareciendo en "Para cobrar", para que no te olvides.

### Quitar una cortesía

1. En la pestaña **Membresías**, abrí los **tres puntos → Editar**.
2. Pasá el **Estado** a En pausa y guardá.
3. Si querés, editá también el cliente y pasá su estado a En pausa.

## QR de ingreso

**QR de ingreso** lista los **puntos de acceso** del gimnasio (por ejemplo Recepción). Cada punto tiene su propio QR. Podés crear más con **Nuevo punto de acceso**, cambiarles el nombre, apagarlos (el QR deja de servir) y ver cuántos ingresos hubo hoy por cada uno.

### Imprimir el cartel

1. Entrá a **QR de ingreso**.
2. En el punto que quieras, tocá **Imprimir QR** y después **Imprimir**. Sale solo el cartel, sin el menú ni los botones.
3. Pegalo en el mostrador, a la altura de la vista.

El código no cambia solo: se imprime una sola vez. **Hay que reimprimirlo cuando el sitio pase al dominio definitivo.**

### Qué pasa cuando un socio lo escanea

El socio apunta la **cámara del celular** al cartel y toca el enlace (también puede usar **Escanear QR** desde su portal). Si no tenía la sesión abierta, ingresa y vuelve solo a la pantalla de ingreso. Ahí ve "Hola, {nombre}" y toca **Registrar ingreso**: abrir el enlace solo no descuenta nada.

| Situación del socio | Resultado en su celular |
| --- | --- |
| Membresía Entrenando o Activo flex | Pantalla verde, grande, con su nombre, la hora y los créditos. Se registra el ingreso y se descuenta un crédito |
| Quedó con créditos en negativo | Igual entra, pero la pantalla sale en ámbar: "Quedaste debiendo créditos" |
| Volvió a confirmar dentro de los 10 minutos | Avisa que ya estaba adentro. No descuenta otro crédito |
| Membresía En pausa | En ámbar: "Cuota vencida. Pasá por recepción." No registra el ingreso |
| Membresía Congelada | En ámbar: "Tu membresía está congelada hasta el…". No registra el ingreso |
| Sin membresía vigente | En ámbar, con el motivo. No registra el ingreso |
| QR de un punto apagado, viejo o de otro lado | "Este QR no está habilitado". No registra nada |
| Es un feriado con apertura cargada | "Hoy no se registra". No registra ni descuenta nada, a nadie |

### Invalidar un QR

Si sospechás que alguien registra ingresos desde su casa con una foto del cartel, tocá **Cambiar código** en ese punto. El QR impreso deja de servir al instante; imprimí el nuevo.

## Aperturas en feriado

Para los feriados en que el gimnasio está cerrado pero abrís para algunas personas. Solo la ve el administrador.

### Armar la lista fija

1. Entrá a **Aperturas en feriado** y tocá **Lista fija**.
2. Buscá a cada socio por apellido, nombre o DNI y guardá.

Nadie entra solo a la lista: los socios nuevos se agregan a mano. Cambiarla no modifica las aperturas ya cargadas.

### Cargar una apertura

1. Tocá **Nueva apertura**.
2. Elegí el feriado, a qué hora abre y a qué hora cierra. La nota es opcional.
3. En **Invitados** ya está la lista fija. Podés sacar o sumar gente solo para ese día.
4. Tocá **Crear**. Se abre la lista de invitados, para avisarles.

Los invitados lo ven en el **Inicio** de su portal desde que la cargás hasta la hora de cierre. El resto de los socios no ve nada: si querés avisarles que está cerrado, publicá un anuncio.

**Ese día no se registran ingresos:** el QR no anota a nadie ni descuenta créditos.

### Avisar a los invitados

**Avisar** abre WhatsApp con el mensaje ya escrito, y lo enviás vos. La persona queda como avisada apenas tocás el botón: si al final no lo mandaste, tocá **Quitar marca**.

El botón no aparece si el socio no aceptó **novedades** o no tiene un celular válido. Avisale en persona y tocá **Marcar avisado**.

El estado de la cuota se muestra, pero no saca a nadie de la lista.

### Cambiar o suspender una apertura

- **Editar:** si cambiás la fecha, el horario o la nota, todos vuelven a quedar sin avisar. Cambiar solo los invitados no toca los avisos.
- **Borrar:** deja de verse en el portal y el QR vuelve a registrar. A quienes ya les escribiste, avisales vos que se suspende.

## Planes

Están en **Admin del sitio → Planes**. Los planes activos son los que se ofrecen al crear una membresía y los que se muestran en el sitio público. Los profes los ven con sus precios; solo un administrador puede crearlos, cambiarlos, darlos de baja o restaurarlos.

### Crear un plan

1. Entrá a **Planes** y hacé clic en **Crear plan**.
2. Escribí el **Nombre**, por ejemplo "3 veces por semana".
3. Cargá el **Precio**.
4. Si hacés descuento por pago en efectivo, cargá el **Precio en efectivo**. Si lo dejás vacío, en efectivo se cobra el precio normal.
5. Cargá los **Créditos**: cuántos ingresos por mes habilita. Usá **999** para un pase libre.
6. Hacé clic en **Crear**.

### Cambiar el precio u otros datos de un plan

1. En el listado, hacé clic en **Editar** en la fila del plan.
2. Cambiá lo que necesites y guardá.

El precio nuevo se sugiere en los próximos cobros. **Las membresías ya vendidas no cambian:** conservan sus fechas y sus créditos hasta la próxima renovación.

### Aumentar los precios de varios planes juntos

1. En **Planes**, marcá los planes con la casilla de la izquierda.
2. Abrí las **acciones** que aparecen arriba de la lista y elegí **Aumentar precios**.
3. Escribí el **Aumento** en porcentaje, por ejemplo 15.
4. Elegí el **Redondeo** (sin redondeo, a $ 100, a $ 500 o a $ 1.000) y si **se aplica** al precio de lista, al de efectivo o a los dos.
5. Mirá la **vista previa**: muestra el precio actual tachado y el nuevo de cada plan.
6. Tocá **Guardar**.

Se guarda exactamente lo que muestra la vista previa, en todos los planes o en ninguno. El redondeo va al valor más cercano, pero nunca deja un precio igual o más bajo. Un plan sin precio en efectivo sigue sin tenerlo.

**Los precios nuevos se ven enseguida en la página pública** y se sugieren en los próximos cobros. Los pagos y los saldos que ya están cargados no cambian. No hay un botón para deshacerlo: si te equivocaste, corregí cada plan con **Editar**.

### Dar de baja un plan

1. En el listado, hacé clic en **Borrar** en la fila del plan y confirmá.

El plan deja de ofrecerse y desaparece del sitio público. Los socios que ya lo tienen lo conservan y se les sigue pudiendo cobrar.

### Restaurar un plan

1. Abrí el **filtro** del listado y elegí ver los registros eliminados.
2. Hacé clic en **Restaurar** en la fila del plan.

## Kiosco

Está en el grupo **Kiosco** del menú. Los profes ven los productos con sus precios y su stock. Solo los administradores pueden crearlos, cambiarlos, darlos de baja y manejar las categorías.

### Vender

Abrí la pantalla de venta con el botón **Kiosco** de la barra de arriba, desde cualquier pantalla, o desde **Kiosco → Vender**. Funciona en la PC y en una tablet.

1. **Agregá los productos.** Tocá cada producto en la grilla: cada toque suma una unidad.
   - Los destacados aparecen primero, y después los más vendidos del último mes.
   - Los botones de arriba filtran por categoría.
   - En el buscador podés escribir el nombre. Si queda un solo producto, Enter lo agrega.
   - Con un lector de códigos USB, escaneá el envase y el producto se suma solo: el buscador siempre está listo para recibir el código.
2. **Ajustá las cantidades** con **−** y **+** en la venta de la derecha. En la tablet, si la venta queda abajo, usá la barra **Ver venta**.
3. **Socio (opcional).** Escribí el DNI o el apellido y elegilo de la lista. Si está al día, se le aplica el descuento y los precios se actualizan solos. Si no, la venta queda a su nombre pero a precio normal.
4. **Cómo paga:**
   - **Efectivo:** se usa el precio en efectivo si el producto lo tiene. Si cargás **Paga con**, el sistema te muestra el vuelto.
   - **Transferencia:** precio normal.
   - **Mixto:** cargás cuánto paga en efectivo y el resto va por transferencia. Se cobra el precio normal.
5. Tocá **Cobrar**. La venta se guarda, se descuenta el stock y la pantalla queda lista para la siguiente.

Si un producto no tiene stock suficiente, aparece un aviso en ámbar en la venta. Con la configuración de fábrica se vende igual. Con **Vaciar** se descarta la venta en curso sin guardar nada.

### Consultar las ventas

**Kiosco → Ventas** lista todas las ventas, de la más nueva a la más vieja: socio (o "Mostrador"), productos, total, medio de pago, quién vendió y estado. Podés filtrar por fechas, estado, medio de pago y quién vendió, y buscar por número de venta o por nombre o DNI del socio. Al pie, **Cobrado** suma lo que muestra la lista, sin contar las anuladas. **Detalle** abre la venta completa con sus precios y cobros.

### Anular una venta

Si una venta se cobró mal o el cliente devolvió el producto, un administrador hace clic en **Anular** en la fila de la venta y escribe el motivo. Al anularla:

- Los productos vuelven al stock.
- Los cobros quedan como **reintegrados**: devolvele la plata al cliente.
- La venta queda en la lista como **Anulada**, tachada, con quién la anuló y por qué, y no suma en el total.

No se puede deshacer. Si la anulaste por error, volvé a hacer la venta desde **Kiosco**.

### Cargar un producto

1. Entrá a **Kiosco → Productos** y hacé clic en **Crear producto**.
2. Completá el **nombre** y el **precio**, que son obligatorios.
3. Si querés, completá también:
   - La **categoría**. Con el botón **+** creás una nueva sin salir.
   - El **precio en efectivo** y el **costo**.
   - El **código de barras**: escaneá el envase con el lector o escribí los números.
   - El **stock mínimo**: el stock se muestra en ámbar cuando quedan esas unidades o menos.
   - La **foto**: se guarda achicada y liviana.
4. Prendé **Destacado** si querés que aparezca primero al vender. Con **Activo** apagado, el producto no se ofrece para vender.

El stock no se carga en este formulario, sino con los botones de stock.

### Cargar mercadería que llegó

En la fila del producto, hacé clic en **Cargar**, escribí cuántas unidades llegaron y, si querés, una nota (el proveedor o el remito). Lo puede hacer cualquiera del personal, y queda registrado quién fue.

También se puede hacer desde la lista **Para reponer** del escritorio. Esa lista aparece sola cuando hay productos sin stock o en su stock mínimo.

### Ajustar el stock después de contar

Si contaste y no coincide (algo se rompió, venció o se perdió), abrí el menú **⋮** de la fila y elegí **Ajustar stock**. Escribí cuántas unidades contaste y el motivo: el sistema registra la diferencia. Solo lo pueden hacer los administradores.

### Ver los movimientos

**Kiosco → Movimientos de stock** muestra cada entrada, venta, ajuste y anulación, con quién la hizo y cuánto quedó. Desde el menú **⋮** de un producto, **Movimientos** abre la lista filtrada por ese producto. Los movimientos no se pueden editar ni borrar.

### Vender sin stock

De fábrica, el kiosco vende igual aunque el sistema diga que no hay stock: avisa en ámbar y el stock queda en negativo hasta la próxima carga. Si preferís que no deje vender, hay que cambiar `KIOSK_STOCK_MODE=strict` en la configuración del servidor.

### Precio para socios

Cuando la venta se hace a un socio al día (en estado **Entrenando**), se le descuenta un 15 % del precio de lista. A un socio en pausa, activo temporal o inactivo se le puede vincular la venta igual, pero paga el precio normal. Si además paga en efectivo y el producto tiene precio en efectivo, se cobra el más barato de los dos: los descuentos no se suman.

### Categorías

En **Kiosco → Categorías** se crean los botones para filtrar productos en la pantalla de venta. El **orden** define cuáles aparecen primero. Si borrás una categoría, sus productos quedan sin categoría; no se borran.

## Rutinas

Los profes arman **plantillas** (rutinas modelo, como "Principiante 3 días") y se las **asignan** a cada socio, que recibe una copia para ajustar sin tocar la plantilla. El socio ve su rutina en el celular, en la pantalla **Rutina** del portal. Todo está en el menú **Rutinas**.

### Cargar ejercicios

En **Rutinas → Ejercicios** está el catálogo: viene con unos cuarenta ejercicios comunes, sin fotos ni videos. Para sumar uno, tocá **Crear ejercicio**: nombre y grupo muscular son obligatorios; las indicaciones, la foto y el video son opcionales.

- **Foto:** se achica sola al subirla, así no pesa.
- **Video:** pegá el enlace de YouTube (sirve cualquier forma: el de compartir, el de Shorts o el de la barra del navegador). Los videos no se suben al sistema.
- **Dar de baja:** un ejercicio dado de baja no se ofrece en las rutinas nuevas, pero las que ya lo tienen lo siguen mostrando. Con el filtro de bajas lo podés restaurar.

### Armar una plantilla

1. En **Rutinas → Rutinas y plantillas**, tocá **Nueva plantilla**.
2. Poné el nombre y, si querés, el objetivo y unas notas (entrada en calor, frecuencia).
3. Cada **día** tiene un nombre libre ("Día A · Piernas"). Con **Agregar día** sumás otro; con el ícono de copiar, duplicás uno parecido.
4. En cada día, **Agregar ejercicio**: elegí el ejercicio (podés escribir para buscarlo) y completá lo que haga falta: series, repeticiones o tiempo ("10-12", "30 s"), descanso, carga y una nota.
5. Los días y los ejercicios se reordenan arrastrándolos. Tocá **Crear**.

Desde el listado, **Duplicar** hace otra plantilla igual para armar una parecida.

### Asignar una rutina a un socio

- **Desde la plantilla:** en el listado, **Asignar** y elegí el socio (buscá por apellido, nombre o DNI). Se abre la copia para ajustarla.
- **Desde la ficha del socio:** pestaña **Rutina → Asignar rutina**. Elegí una plantilla, o dejala en blanco para armarla de cero.

Un socio tiene **una sola rutina activa**: al asignarle otra, la anterior pasa a su historial con la fecha de hoy. **Finalizar** la pasa al historial sin darle otra.

### Ver y ajustar la rutina de un socio

En la pestaña **Rutina** de la ficha, **Ver** muestra la rutina completa y **Editar** abre el editor. Las rutinas de todos los socios también están en **Rutinas y plantillas → De socios**.

### Progreso

En el portal, el socio abre **Rutina** y aparece el día que le toca (el siguiente al último que hizo). En cada ejercicio puede anotar la **carga de hoy** en kg (ve la de la última vez) y al terminar toca **Marcar día como hecho**.

En la ficha, **Rutina → Progreso** muestra cuántos días hizo en los últimos 30 y, por cada ejercicio, una línea con la evolución de sus cargas, la primera, la última y la diferencia.

El socio ve lo suyo en su portal, en **Rutina → Mi progreso**: por cada ejercicio, el último peso, cuánto cambió y, al tocarlo, todas sus cargas con la fecha y su mejor marca. Junta todas sus rutinas, también las que ya terminaron.

## Anuncios

Están en **Admin del sitio → Anuncios**. Un anuncio se muestra en dos lugares: en el inicio del portal de cada socio y en el botón **Novedades** del sitio público.

### Publicar un anuncio

1. Entrá a **Anuncios** y hacé clic en **Crear anuncio**.
2. Escribí el **Título** (obligatorio).
3. Escribí el **Contenido**, cargá una **Imagen**, o las dos cosas. La imagen acepta JPG, PNG o WebP de hasta 2 MB.
4. Dejá **Activo** encendido.
5. Hacé clic en **Crear**. Se empieza a mostrar en el momento.

### Programar un anuncio

1. Creá el anuncio como en el caso anterior.
2. En **Mostrar desde**, elegí cuándo tiene que empezar a verse. Vacío: desde ahora.
3. En **Mostrar hasta**, elegí cuándo tiene que dejar de verse. Vacío: hasta que lo apagues.
4. Hacé clic en **Crear**.

Ejemplo: para un feriado, cargá el aviso una semana antes con "Mostrar hasta" el día del feriado a la noche. Se da de baja solo.

### Apagar un anuncio sin borrarlo

1. En el listado, apagá el interruptor de la columna **Activo**. El cambio es inmediato.

Para volver a mostrarlo, encendelo.

### Saber si un anuncio se está viendo

Mirá la columna **Situación**.

| Situación | Qué significa |
| --- | --- |
| **Visible** | Se está mostrando ahora |
| **Programado** | Está encendido, pero todavía no llegó su fecha de inicio |
| **Finalizado** | Ya pasó su fecha de fin |
| **Apagado** | El interruptor Activo está apagado |

### Modificar o borrar un anuncio

- **Modificar:** hacé clic en **Editar** en la fila, cambiá lo que necesites y guardá.
- **Borrar:** hacé clic en **Borrar** y confirmá. A diferencia de clientes y planes, el borrado de un anuncio es **definitivo**.

> Cada socio puede cerrar un anuncio en su portal. A ese socio no le vuelve a aparecer; los demás lo siguen viendo.

## Secciones del sitio

En **Admin del sitio** hay una pantalla por cada parte de la página pública: **Portada**, **Horarios y ubicación**, **Comunidad** y **Opiniones**. Todas funcionan igual:

1. Cambiá lo que necesites.
2. Tocá **Guardar** (o Ctrl+S). Aparece el aviso "Cambios guardados".
3. Tocá **Ver en el sitio** para ver cómo quedó.

Lo que dejás vacío no se muestra en el sitio. Si vaciás una sección entera, desaparece de la página.

### Portada

Lo primero que se ve al entrar: el rótulo chico, el título (la segunda parte sale en verde), el texto de bienvenida y el fondo. El fondo puede ser un video, con una imagen que se ve mientras carga; si no subís video, la imagen queda de fondo. Abajo están el **título de la página** (el que aparece en la pestaña del navegador y en Google) y la **descripción** que muestra Google debajo del título.

### Horarios y ubicación

- **Horarios:** tocá **Agregar franja horaria** y escribí los días ("Lunes a viernes") y el horario ("07:00 a 22:00" o "Cerrado"). Las franjas se reordenan arrastrándolas.
- **Dirección:** tal como querés que se lea.
- **Mapa:** en Google Maps buscá el gimnasio, tocá **Compartir → Insertar un mapa → Copiar HTML** y pegá el código entero en el campo. Si pegás otra cosa, el sistema lo rechaza.

### Comunidad

Rótulo, título y texto; un video con su imagen fija y la frase que aparece encima (con una parte en verde); y hasta dos fotos. Cada foto necesita una descripción corta de lo que se ve. Con dos fotos, la primera sale más ancha.

### Opiniones

**Las que escriben los socios.** Cada socio puede dejar una opinión desde su portal, en **Mi cuenta → Dejar mi opinión**. Después de 8 visitas, además, el **Inicio** del portal lo invita con una tarjeta; si la cierra, no vuelve a aparecer.

1. Cuando hay opiniones nuevas, **Opiniones** muestra la cantidad en el menú y las lista en **Para revisar**.
2. Tocá **Publicar** para que salga en el sitio, firmada con el nombre y la inicial del apellido ("Lucía F."), o **No publicar** para dejarla solo en el panel.
3. Podés cambiar de idea: más abajo están las publicadas (**Sacar del sitio**) y las no publicadas (**Publicar**).

No se puede editar lo que escribió un socio. Si él la cambia, deja de verse en el sitio y vuelve a **Para revisar**. Si lo das de baja, su opinión no se muestra más.

**Las cargadas a mano.** Tocá **Agregar opinión** y cargá el nombre, las estrellas (de 1 a 5) y el texto. Se muestran en el orden de la lista; arrastralas para cambiarlo.

El sitio muestra hasta 20: primero las de los socios, de la última publicada a la primera, y después las cargadas a mano.

### Videos e imágenes

- **Videos:** MP4 de hasta 12 MB. Para que la página cargue rápido, conviene comprimirlos antes (1280 px de ancho, sin sonido).
- **Imágenes:** JPG, PNG o WebP. Se achican solas antes de subir.

## Portal del socio

Esta sección cuenta lo que ve el socio, para que puedas ayudarlo cuando consulte en recepción.

### Cómo entra el socio por primera vez

1. Abre `/ingresar` en su celular (o toca **Socios** en el sitio público).
2. Escribe su **DNI** como usuario (también puede usar su email) y su **DNI** como contraseña.
3. El portal le pide elegir una **contraseña propia**: al menos 8 caracteres, con letras y números, y distinta de su DNI.
4. Recién después puede usar el resto del portal.

Si marca **Mantener la sesión iniciada**, no tiene que volver a ingresar en ese celular.

### Instalar el portal como una app

- **Android (Chrome):** menú del navegador → **Agregar a la pantalla de inicio**.
- **iPhone (Safari):** botón **Compartir → Agregar a inicio**.

Queda un ícono en el celular que abre el portal a pantalla completa.

### Qué pantallas tiene

| Pantalla | Qué muestra |
| --- | --- |
| **Inicio** | El termómetro de ocupación, los anuncios vigentes, los feriados en que está invitado a venir, su membresía (estado, créditos o "Pase libre", plan, vencimiento y días que faltan) y la tarjeta **Mi año** con sus ingresos del año |
| **Mi año** | Sus ingresos del año, un calendario de los doce meses con los días en que vino, su mejor mes, su día favorito, su horario habitual y su racha más larga de semanas seguidas. Con **Compartir mi año** arma una imagen para historias de Instagram o WhatsApp |
| **Rutina** | Su rutina activa, día por día, con fotos y videos; ahí anota sus cargas y marca el día como hecho. En **Mi progreso** ve cómo evolucionaron |
| **Escanear QR** | La cámara para registrar el ingreso |
| **Historial** | Sus últimos pagos y sus últimas asistencias |
| **Mi cuenta** | Sus datos (no los puede cambiar), el cambio de contraseña y el botón para salir |
| **Tu opinión** | Desde Mi cuenta: califica al gimnasio de 1 a 5 y cuenta su experiencia. La puede cambiar o borrar (ver [Opiniones](#opiniones)) |

El **termómetro de ocupación** dice "Tranqui", "Movido" o "A pleno" según cuánta gente ingresó en los últimos 90 minutos: hasta 15, hasta 25 o más. No muestra el número y se actualiza cada 5 minutos.

**Mi año** se llena solo con cada ingreso que el socio registra con el QR: no hay que cargar nada. Arranca el 1 de enero y, si el socio tiene ingresos de años anteriores, puede elegir el año. La imagen para compartir lleva el logo y el nombre del gimnasio, el nombre de pila del socio y sus ingresos; nada de DNI ni datos de contacto. Se arma en el celular del socio: en el celular abre el menú de compartir y en la computadora se descarga.

Un socio nunca ve datos de otro. El portal tampoco le muestra sus observaciones de salud, el archivo de su certificado, su teléfono ni su fecha de nacimiento. Del certificado solo le avisa si venció o está por vencer.

### Problemas frecuentes del socio

| El socio dice… | Qué hacer |
| --- | --- |
| "Me olvidé la contraseña" | [Restablecé su contraseña](#restablecer-la-contraseña-del-portal-de-un-socio) y avisale que entre con el DNI |
| "Me dice cuota vencida" | Su membresía está En pausa. Cobrale la renovación o dale cortesía |
| "Me dice que está congelada" | Volvió antes de lo previsto: tocá **Reanudar** en su ficha |
| "No me abre la cámara" | Tiene que darle permiso de cámara al navegador. El sitio debe abrirse con `https://` |
| "Escaneé dos veces" | Dentro de los 10 minutos no se le descuenta otro crédito |
| "Mis datos están mal" | Los corregís vos desde **Editar** en su ficha |
| "No puedo entrar al portal" | Revisá que no esté dado de baja y que escriba bien el DNI |

## Lo que el sistema hace solo

Todas las madrugadas, en hora argentina, el sistema ordena las membresías sin que nadie tenga que hacer nada.

| Hora | Qué hace |
| --- | --- |
| **00:55** | **Reanuda las congeladas.** Las membresías congeladas cuya fecha de vuelta llegó pasan a Entrenando, con el vencimiento corrido |
| **01:00** | **Cierra los meses terminados.** Las membresías Entrenando cuya fecha de vencimiento ya pasó quedan En pausa. El cliente también pasa a En pausa, salvo que tenga otra membresía que lo deje entrar |
| **01:05** | **Inicia los meses pagados por adelantado.** Cuando termina el mes en curso, reinicia los créditos a los del plan. También es la **red de seguridad de renovaciones:** si una membresía con el ciclo terminado tiene un pago posterior a su vencimiento y no quedó renovada, le inicia el mes nuevo |

Detalles que conviene saber:

- Una membresía que vence hoy sigue Entrenando hasta mañana.
- Las membresías en **Activo flex** (cortesía) no se tocan.
- "En pausa" aparece en naranja, nunca en rojo: avisa que toca renovar, sin alarmar.

## Preguntas frecuentes

### ¿Por qué un cliente que pagó sigue en "Para cobrar"?

Mirá la columna **Saldo**: si tiene un monto, pagó una parte y debe el resto. Si no, al cobrarle quedó marcado **Mes en curso** y el vencimiento no se movió. Si en realidad pagó el mes que viene, editá la membresía y corré la **Fecha de vencimiento** un mes. Ver [Cobrar por adelantado](#cobrar-por-adelantado).

### ¿Por qué el botón "Registrar pago" está gris?

El cliente no tiene ninguna membresía a la que cobrarle: o no tiene ninguna, o todas están Vencidas (creale una desde la pestaña **Membresías**), o la tiene Congelada y no debe un saldo (para cobrarle la cuota, reanudala primero).

### ¿Por qué no aparece "Dar cortesía"?

Solo aparece si la membresía vigente está Entrenando o En pausa. No aparece si ya tiene cortesía (Activo flex), si está Vencida o si el cliente no tiene membresía.

### ¿Por qué no puedo borrar una membresía?

Porque ya tiene pagos registrados. Pasala a **Vencida**.

### ¿Por qué no me deja guardar un cliente?

Lo más común: el DNI o el email ya los tiene otro cliente (también cuenta uno dado de baja), falta un dato obligatorio o un archivo pesa más de 2 MB.

### ¿Un socio con créditos en negativo puede entrar?

Sí. Los créditos no bloquean el ingreso: solo lo bloquea el estado de la membresía (En pausa, Congelada o Vencida).

### ¿Qué diferencia hay entre "En pausa" y "Vencida"?

**En pausa** es transitorio (y no es lo mismo que **Congelada**, que es una pausa que pidió el socio y no le hace perder días): terminó el mes y se espera que renueve; se le puede cobrar. **Vencida** es definitiva: la membresía se cerró, no admite pagos y no vuelve a activarse.

### ¿Puede un cliente tener dos membresías?

Sí. Al cobrar, el sistema te pide elegir a cuál corresponde el pago. La ficha muestra como "vigente" la abierta que empezó más recientemente.

## Mantenimiento

Esta sección es solo para quien administra el sistema. Las tareas se hacen en el servidor, no desde el panel.

### Quién puede ver este manual

Solo las cuentas con rol de **Administrador**. Para los profes, el enlace no aparece en el menú y la dirección responde "Prohibido".

La cuenta de `ADMIN_EMAIL` del archivo `.env` queda como administradora. Las cuentas nuevas del personal se crean como **Profe**. Cambiar el email desde **Perfil** ya no te hace perder el acceso: lo que cuenta es el rol.

### Cuentas del personal

Las cuentas del personal se manejan desde **Admin del sitio → Personal**, que solo ven los administradores. La primera cuenta del administrador se crea desde el servidor con `php artisan staff:create-admin`: pide nombre, email y contraseña (sin mostrarla) y no carga nada más. También se puede crear con los datos `ADMIN_*` del `.env` y `php artisan db:seed --force`, que además carga los planes base.

- **Crear una cuenta:** tocá **Nueva cuenta del personal**, cargá nombre, email, rol y una contraseña inicial, y pasásela a la persona. Entra enseguida por `/ingresar` con su email y esa contraseña.
- **Cambiar la contraseña de alguien:** editá su cuenta y escribí una nueva. Si dejás el campo vacío, no cambia.
- **Dar de baja:** desde ese momento no puede entrar, pero sigue figurando en los pagos que cobró. Con el filtro de bajas la podés ver y restaurar.
- **Tu propia cuenta:** no podés cambiarte el rol ni darte de baja, así el panel nunca se queda sin administrador.

**Qué ve cada rol:**

| Parte del panel | Profe | Administrador |
| --- | --- | --- |
| Inicio, clientes, cobros, membresías y cortesías | Sí | Sí |
| Corregir y anular pagos, y corregir un saldo | No | Sí |
| Tablero del dueño | No | Sí |
| Aperturas en feriado | No | Sí |
| QR de ingreso | Sí | Sí |
| Ver los planes y sus precios | Sí | Sí |
| Crear, cambiar o dar de baja planes | No | Sí |
| Anuncios | Sí | Sí |
| Secciones de la página pública (Portada, Comunidad, Horarios, Opiniones) y publicar opiniones de socios | No | Sí |
| Rutinas, plantillas y ejercicios | Sí | Sí |
| Dar de baja rutinas y plantillas | No | Sí |
| Personal y este manual | No | Sí |

Lo que un profe no puede usar no le aparece en el menú, y si abre la dirección a mano ve "Prohibido".

### Tareas habituales

| Necesito… | Qué hacer |
| --- | --- |
| Cambiar el código de un QR de ingreso | En **QR de ingreso**, tocar **Cambiar código** en ese punto y reimprimir el cartel |
| Pasar al dominio definitivo | Cambiar `APP_URL` en el `.env`, correr `php artisan config:cache` y reimprimir todos los QR de ingreso |
| Crear una cuenta de administrador desde el servidor | `php artisan staff:create-admin` (pide nombre, email y contraseña) |
| Destrabar a alguien del personal que perdió su celular | `php artisan staff:disable-two-factor su@email.com` |
| Obligar al personal a usar verificación en dos pasos | Hoy es opcional. Para obligarla: `STAFF_TWO_FACTOR_REQUIRED=true` en el `.env` y `php artisan config:cache` |
| Cambiar cómo se presenta el gimnasio en los avisos por WhatsApp | `GYM_NAME=...` en el `.env` y `php artisan config:cache`. Los textos están en `config/gym.php` (`whatsapp`) |
| Borrar los clientes, rutinas, anuncios y productos de ejemplo | `php artisan demo:remove` |
| Correr a mano el cierre de meses | `php artisan memberships:update-completed-cycles` |
| Correr a mano la red de seguridad de renovaciones | `php artisan memberships:renew-credits` |
| Comprobar que las tareas automáticas están programadas | `php artisan schedule:list` |
| Ver los últimos errores | `tail -n 50 storage/logs/laravel.log` |

Las tareas automáticas de la madrugada solo corren si el servidor tiene activado el cron que ejecuta `php artisan schedule:run`.

### Aviso si el sistema falla

La dirección `/up/full` del sitio dice si andan la base, el disco y las tareas automáticas. Un servicio externo y gratuito, como UptimeRobot, la revisa cada 5 minutos y manda un mail si algo falla. Hay que activarlo una sola vez: los pasos, y qué mirar cuando llega un aviso, están en el `README.md`.

Sin las tareas automáticas no se cierran los meses, no se reinician los créditos y no se hacen las copias. Si llega un aviso, conviene resolverlo ese mismo día.

### Qué hay que resguardar

- **La `APP_KEY` del `.env`.** Las observaciones de salud se guardan cifradas con esa clave. Si se pierde o se cambia, **no se pueden recuperar**. Guardala aparte, junto con los backups.
- **La base de datos.** Contiene clientes, membresías, pagos y asistencias.
- **La carpeta `storage/app`.** Contiene las fotos, los certificados y las imágenes de los anuncios.

### Lo que el sistema todavía no hace

- Cobrar en línea con una pasarela de pago.
- Reservar turnos o clases.
- Registrar la salida del gimnasio.
- Mandar los avisos por WhatsApp de forma automática: hoy el botón abre WhatsApp con el mensaje escrito y lo envía una persona del gimnasio.

El detalle técnico (instalación, despliegue y seguridad) está en el archivo `README.md` del proyecto.
