/*
 * Componente Alpine "resumenAnual": dibuja la imagen de "Mi año" para compartir (vertical, 1080×1920,
 * el tamaño de una historia de Instagram) y la comparte o la descarga.
 *
 * Lo usa la pantalla "Mi año" del portal del socio (resources/views/livewire/member-year.blade.php),
 * que le pasa los datos ya calculados (ver App\Livewire\MemberYear): nombre de pila, gimnasio, año,
 * total, días en que vino, datos destacados y la dirección del logo.
 *
 * La imagen se arma en el celular con un <canvas>: no carga al servidor y usa las mismas fuentes del
 * portal (Anton e Instrument Sans). En el celular abre el menú de compartir (Instagram, WhatsApp…);
 * donde no se puede compartir un archivo (por ejemplo, en la PC), la descarga.
 */

// Tamaño de la imagen: historia de Instagram.
const ANCHO = 1080;
const ALTO = 1920;
// Margen de los costados.
const MARGEN = 90;

// Colores del portal (los mismos tokens de resources/css/app.css).
const COLORES = {
    fondo: '#161817',
    vacio: '#2f3332',
    vino: '#598f8b',
    numero: '#7aaea9',
    texto: '#e4e7e6',
    suave: '#9ca3a1',
};

// Iniciales de los meses, de enero a diciembre.
const MESES = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];

/**
 * Escribe un texto achicando la letra hasta que entre en el ancho disponible.
 *
 * @param {CanvasRenderingContext2D} ctx Contexto del canvas.
 * @param {string} texto Texto a escribir.
 * @param {number} x Posición horizontal (izquierda).
 * @param {number} y Línea de base.
 * @param {number} tamano Tamaño de letra inicial, en píxeles.
 * @param {string} familia Familia y peso, por ejemplo "400 {tamano}px Anton".
 * @param {number} anchoMaximo Ancho que no puede superar.
 */
const escribirAjustado = (ctx, texto, x, y, tamano, familia, anchoMaximo) => {
    // Achica de a 4 px mientras no entre (con un mínimo legible).
    for (; tamano > 24; tamano -= 4) {
        // Prueba con este tamaño.
        ctx.font = familia.replace('{tamano}', tamano);
        // Si entra, listo.
        if (ctx.measureText(texto).width <= anchoMaximo) {
            break;
        }
    }

    // Escribe con el tamaño que entró.
    ctx.fillText(texto, x, y);
};

/**
 * Dibuja la imagen completa del resumen.
 *
 * @param {object} datos Datos del resumen (ver App\Livewire\MemberYear, clave "share").
 * @param {HTMLImageElement|null} logo Logo ya cargado, o null si no se pudo cargar.
 * @returns {HTMLCanvasElement} El canvas con la imagen.
 */
const dibujar = (datos, logo) => {
    // Lienzo del tamaño de una historia.
    const canvas = document.createElement('canvas');
    canvas.width = ANCHO;
    canvas.height = ALTO;
    // Contexto de dibujo.
    const ctx = canvas.getContext('2d');
    // Días en que vino, para buscarlos rápido.
    const vino = new Set(datos.dias);

    // Fondo oscuro.
    ctx.fillStyle = COLORES.fondo;
    ctx.fillRect(0, 0, ANCHO, ALTO);

    // Logo arriba a la derecha, con las esquinas redondeadas.
    if (logo) {
        // Guarda el estado para recortar solo el logo.
        ctx.save();
        // Recorte redondeado.
        ctx.beginPath();
        ctx.roundRect(ANCHO - MARGEN - 190, 100, 190, 190, 36);
        ctx.clip();
        // Dibuja el logo dentro del recorte.
        ctx.drawImage(logo, ANCHO - MARGEN - 190, 100, 190, 190);
        // Saca el recorte.
        ctx.restore();
    }

    // Nombre de pila, grande y en mayúsculas (deja lugar al logo).
    ctx.fillStyle = COLORES.texto;
    escribirAjustado(ctx, datos.nombre.toUpperCase(), MARGEN, 210, 120, '400 {tamano}px Anton', ANCHO - 2 * MARGEN - 230);

    // "MI 2027 EN" en gris y el nombre del gimnasio en claro, debajo del nombre.
    ctx.font = "700 34px 'Instrument Sans'";
    ctx.fillStyle = COLORES.suave;
    const prefijo = `MI ${datos.anio} EN `;
    ctx.fillText(prefijo, MARGEN, 272);
    ctx.fillStyle = COLORES.texto;
    escribirAjustado(ctx, datos.gimnasio.toUpperCase(), MARGEN + ctx.measureText(prefijo).width, 272, 34, "700 {tamano}px 'Instrument Sans'", ANCHO - 2 * MARGEN - 230 - ctx.measureText(prefijo).width);

    // Número grande de ingresos.
    ctx.font = '400 330px Anton';
    ctx.fillStyle = COLORES.numero;
    const total = String(datos.total);
    ctx.fillText(total, MARGEN - 8, 640);
    // "INGRESOS" a la derecha del número, sobre la misma línea.
    const anchoTotal = ctx.measureText(total).width;
    ctx.fillStyle = COLORES.texto;
    escribirAjustado(ctx, datos.total === 1 ? 'INGRESO' : 'INGRESOS', MARGEN + anchoTotal + 24, 640, 84, '400 {tamano}px Anton', ANCHO - 2 * MARGEN - anchoTotal - 24);

    // Grilla de meses: 3 columnas por 4 filas, un cuadradito por día.
    const celda = 26;
    const separacion = 5;
    const anchoMes = 7 * celda + 6 * separacion;
    const espacioColumnas = (ANCHO - 2 * MARGEN - 3 * anchoMes) / 2;
    const altoMes = 40 + 6 * (celda + separacion);
    const inicioGrilla = 700;

    // Recorre los doce meses.
    for (let mes = 0; mes < 12; mes++) {
        // Posición del mes en la grilla.
        const x = MARGEN + (mes % 3) * (anchoMes + espacioColumnas);
        const y = inicioGrilla + Math.floor(mes / 3) * (altoMes + 20);

        // Nombre corto del mes.
        ctx.font = "700 24px 'Instrument Sans'";
        ctx.fillStyle = COLORES.suave;
        ctx.fillText(MESES[mes], x, y + 24);

        // Primer día del mes y cuántos días tiene.
        const primero = new Date(datos.anio, mes, 1);
        const diasDelMes = new Date(datos.anio, mes + 1, 0).getDate();
        // Huecos antes del 1 (lunes = 0, domingo = 6).
        const huecos = (primero.getDay() + 6) % 7;

        // Recorre los días del mes.
        for (let dia = 1; dia <= diasDelMes; dia++) {
            // Posición del día en la grilla de 7 columnas.
            const posicion = huecos + dia - 1;
            const cx = x + (posicion % 7) * (celda + separacion);
            const cy = y + 40 + Math.floor(posicion / 7) * (celda + separacion);
            // Fecha como "aaaa-mm-dd", igual que la lista de días.
            const fecha = `${datos.anio}-${String(mes + 1).padStart(2, '0')}-${String(dia).padStart(2, '0')}`;

            // Cuadradito redondeado.
            ctx.beginPath();
            ctx.roundRect(cx, cy, celda, celda, 5);

            // Pintado si vino; gris si no; solo el borde si todavía no llegó.
            if (vino.has(fecha)) {
                ctx.fillStyle = COLORES.vino;
                ctx.fill();
            } else if (fecha > datos.hoy) {
                ctx.strokeStyle = COLORES.vacio;
                ctx.lineWidth = 2;
                ctx.stroke();
            } else {
                ctx.fillStyle = COLORES.vacio;
                ctx.fill();
            }
        }
    }

    // Datos destacados, en tres columnas.
    const destacados = [
        ['MEJOR MES', datos.mejorMes],
        ['MI DÍA', datos.diaFavorito],
        ['MI HORARIO', datos.horario],
    ];
    // Ancho de cada columna.
    const anchoDato = (ANCHO - 2 * MARGEN) / 3;
    // Línea separadora arriba de los datos.
    ctx.fillStyle = COLORES.vacio;
    ctx.fillRect(MARGEN, 1705, ANCHO - 2 * MARGEN, 2);

    // Recorre los tres datos.
    destacados.forEach(([titulo, valor], indice) => {
        // Posición de la columna.
        const x = MARGEN + indice * anchoDato;
        // Título chico.
        ctx.font = "700 24px 'Instrument Sans'";
        ctx.fillStyle = COLORES.suave;
        ctx.fillText(titulo, x, 1758);
        // Valor grande (una raya si todavía no hay datos).
        ctx.fillStyle = COLORES.texto;
        escribirAjustado(ctx, (valor ?? '—').toUpperCase(), x, 1822, 56, '400 {tamano}px Anton', anchoDato - 20);
    });

    // Pie: de dónde sale la imagen.
    ctx.font = "400 26px 'Instrument Sans'";
    ctx.fillStyle = COLORES.suave;
    ctx.fillText(`Portal de socios de ${datos.gimnasio}`, MARGEN, 1882);

    // Devuelve el lienzo listo.
    return canvas;
};

/**
 * Carga el logo para dibujarlo; si falla, la imagen se arma igual sin logo.
 *
 * @param {string} url Dirección del logo (del mismo sitio, para poder exportar el canvas).
 * @returns {Promise<HTMLImageElement|null>} El logo cargado o null.
 */
const cargarLogo = async (url) => {
    // Imagen nueva con el logo.
    const imagen = new Image();
    imagen.src = url;

    // Espera a que esté lista para dibujar.
    try {
        await imagen.decode();

        return imagen;
    } catch {
        // Sin logo se dibuja igual.
        return null;
    }
};

const registrarResumenAnual = () => {
    window.Alpine.data('resumenAnual', (datos) => ({
        // true mientras se arma la imagen.
        preparando: false,
        // Mensaje si algo falla.
        error: null,

        // Arma la imagen y la comparte (o la descarga si no se puede compartir un archivo).
        async compartir() {
            // Evita dos toques seguidos.
            if (this.preparando) {
                return;
            }

            this.preparando = true;
            this.error = null;

            try {
                // Espera las fuentes del portal, así la imagen no sale con una letra genérica.
                await Promise.all([
                    document.fonts.load('400 120px Anton'),
                    document.fonts.load("700 34px 'Instrument Sans'"),
                    document.fonts.load("400 26px 'Instrument Sans'"),
                ]).catch(() => null);

                // Dibuja con el logo (si se pudo cargar).
                const canvas = dibujar(datos, await cargarLogo(datos.logo));
                // Pasa el dibujo a un PNG.
                const png = await new Promise((resolver) => canvas.toBlob(resolver, 'image/png'));
                // Nombre del archivo, por ejemplo "mi-2027.png".
                const archivo = new File([png], `mi-${datos.anio}.png`, { type: 'image/png' });

                // En el celular: menú de compartir con el archivo.
                if (navigator.canShare && navigator.canShare({ files: [archivo] })) {
                    await navigator.share({ files: [archivo], title: `Mi ${datos.anio} en ${datos.gimnasio}` });
                } else {
                    // En la PC (o si el navegador no comparte archivos): descarga.
                    const enlace = document.createElement('a');
                    enlace.href = URL.createObjectURL(png);
                    enlace.download = archivo.name;
                    enlace.click();
                    // Libera la memoria del archivo después de la descarga.
                    setTimeout(() => URL.revokeObjectURL(enlace.href), 10000);
                }
            } catch (falla) {
                // Cerrar el menú de compartir no es un error.
                if (falla?.name !== 'AbortError') {
                    this.error = 'No se pudo armar la imagen. Probá de nuevo.';
                }
            } finally {
                this.preparando = false;
            }
        },
    }));
};

// Si Alpine ya está cargado se registra en el momento; si no, cuando arranque.
if (window.Alpine) {
    registrarResumenAnual();
} else {
    document.addEventListener('alpine:init', registrarResumenAnual);
}
