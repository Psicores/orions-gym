<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Código del QR de ingreso
    |--------------------------------------------------------------------------
    |
    | Ya no se usa para el ingreso: cada punto de acceso tiene su propio código y
    | se maneja desde el panel (QR de ingreso). Solo lo lee una vez la migración
    | create_access_points_table, para que el primer punto ("Recepción") conserve
    | el código del QR ya impreso si era seguro (16 caracteres o más y no el de
    | desarrollo). Después de migrar se puede borrar del .env.
    |
    */

    'checkin_token' => env('GYM_CHECKIN_TOKEN', 'orions-ingreso-sede-1'),

    /*
    |--------------------------------------------------------------------------
    | Datos de ejemplo
    |--------------------------------------------------------------------------
    |
    | Con true, "php artisan db:seed" carga también los clientes y anuncios de
    | ejemplo, en cualquier entorno. Sirve para probar el sistema. Viene
    | apagado: los clientes de ejemplo tienen DNI conocidos (están en el
    | código) y cualquiera podría entrar al portal con ellos. Para borrar los
    | que ya estén cargados: "php artisan demo:remove".
    |
    */

    'seed_demo_data' => (bool) env('SEED_DEMO_DATA', false),

    /*
    |--------------------------------------------------------------------------
    | Kiosco
    |--------------------------------------------------------------------------
    |
    | member_discount_percent: descuento (en %) sobre el precio de lista cuando la
    | venta se vincula a un socio al día (estado Entrenando). No se suma al precio en efectivo: se cobra el
    | más barato de los dos (ver Product::priceFor()). 0 = sin descuento.
    |
    | stock_mode: qué pasa al vender un producto sin stock suficiente.
    | "warn" (de fábrica): se vende igual, con un aviso en ámbar, y el stock queda
    | en negativo hasta la próxima entrada. "strict": no deja vender.
    |
    */

    'kiosk' => [
        'member_discount_percent' => (int) env('KIOSK_MEMBER_DISCOUNT_PERCENT', 15),
        'stock_mode' => env('KIOSK_STOCK_MODE', 'warn'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Congelar la membresía
    |--------------------------------------------------------------------------
    |
    | Cuántos días, como mucho, se puede congelar una membresía por vez (por
    | vacaciones o lesión). El vencimiento se corre los días que estuvo parada.
    |
    */

    'freeze_max_days' => (int) env('GYM_FREEZE_MAX_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Nombre del gimnasio
    |--------------------------------------------------------------------------
    |
    | Cómo se presenta el gimnasio en los mensajes a los socios (por ejemplo, los
    | avisos por WhatsApp). Sin GYM_NAME en el .env dice "el gimnasio".
    |
    */

    'name' => env('GYM_NAME', 'el gimnasio'),

    /*
    |--------------------------------------------------------------------------
    | Estado de las copias de seguridad
    |--------------------------------------------------------------------------
    |
    | Archivo donde se anota cuándo salió bien o falló la última copia (ver
    | App\Support\BackupStatus). Las copias se configuran en config/backup.php.
    |
    */

    'backup_status_path' => storage_path('app/backup-status.json'),

    /*
    |--------------------------------------------------------------------------
    | Señal del cron
    |--------------------------------------------------------------------------
    |
    | Archivo donde se anota cuándo corrió por última vez una tarea automática
    | (ver App\Support\CronSignal). Lo mira /up/full para el monitoreo externo.
    |
    */

    'cron_signal_path' => storage_path('app/cron-signal'),

    /*
    |--------------------------------------------------------------------------
    | Avisos por WhatsApp
    |--------------------------------------------------------------------------
    |
    | Textos del botón "Avisar por WhatsApp" (ficha del cliente y lista "Para
    | cobrar"). El botón abre WhatsApp con el mensaje ya escrito y la persona lo
    | envía desde su propio WhatsApp: no usa la API oficial. Solo aparece para
    | los socios que aceptaron avisos y tienen un celular válido.
    |
    | Reemplazos: :nombre (nombre del socio), :gimnasio (gym.name), :fecha
    | (vencimiento, dd/mm/aaaa), :saldo (lo que debe, en pesos) y :vence_saldo
    | (fecha en la que quedó en pagarlo).
    |
    | expiring: el vencimiento es hoy o más adelante.
    | expired: el vencimiento ya pasó.
    | balance: no venció, pero pagó una parte y debe el resto.
    | general: el socio no tiene vencimiento.
    | birthday: saludo de cumpleaños (solo :nombre y :gimnasio), del botón
    | "Saludar" del Escritorio. Solo para quienes aceptaron novedades.
    | holiday_opening: invitación a una apertura en feriado (:nombre, :gimnasio,
    | :dia, :desde, :hasta y :nota). Solo para quienes aceptaron novedades.
    |
    */

    'whatsapp' => [
        'expiring' => '¡Hola :nombre! Te escribimos de :gimnasio para recordarte que tu cuota vence el :fecha. Podés renovarla en recepción o por transferencia. ¡Gracias!',
        'expired' => '¡Hola :nombre! Te escribimos de :gimnasio: tu cuota venció el :fecha. Cuando puedas, pasá por recepción para renovarla. ¡Te esperamos!',
        'balance' => '¡Hola :nombre! Te escribimos de :gimnasio para recordarte que te queda un saldo de :saldo de tu cuota (quedamos para el :vence_saldo). Podés pagarlo en recepción o por transferencia. ¡Gracias!',
        'general' => '¡Hola :nombre! Te escribimos de :gimnasio.',
        'birthday' => '¡Feliz cumpleaños, :nombre! Que tengas un gran día. Un abrazo de todo el equipo de :gimnasio.',
        'holiday_opening' => '¡Hola :nombre! El :dia es feriado, pero :gimnasio abre de :desde a :hasta solo para invitados, y estás en la lista.:nota ¡Te esperamos!',
    ],

];
