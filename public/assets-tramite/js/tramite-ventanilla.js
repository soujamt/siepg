/*
 * La ventanilla responde: alguien llega o llama y pregunta «¿cómo va lo mío?». Desde cualquier pantalla del personal, el buscador de
 * la barra (o Ctrl K) abre esta ventana: con el nombre, el DNI, el código o el número de la constancia dice en una frase quién la
 * tiene y desde cuándo, y deja escrito el mensaje para mandárselo a esa persona.
 *
 * Aquí solo se dibuja: las frases y quién puede ver qué las pone el servidor (App\Services\Tramite\Ventanilla), en la dirección
 * tramiteConfig.ventanilla. No guarda nada. La abre cualquier [data-ventanilla].
 */
(() => {
    'use strict';

    const URL_BASE = window.tramiteConfig && window.tramiteConfig.ventanilla;
    if (!URL_BASE) return;

    const { abrir: ventana, esc } = window.tramiteVentana;
    const q = (s, r = document) => r.querySelector(s);
    const qa = (s, r = document) => [...r.querySelectorAll(s)];
    const ti = (n) => `<i class="ti ti-${n}" aria-hidden="true"></i>`;
    const llano = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const mayuscula = (t) => t.charAt(0).toUpperCase() + t.slice(1);

    const ESPERA = 180;   // ms sin escribir antes de preguntar

    /** Marca lo que coincide, aunque se escriba sin tildes. */
    function resaltar(texto, buscado) {
        const plano = llano(texto);
        const p = llano(buscado).trim().split(/\s+/).filter(Boolean).sort((a, b) => b.length - a.length).find((x) => plano.includes(x));
        if (!p || plano.length !== texto.length) return esc(texto);
        const n = plano.indexOf(p);
        return `${esc(texto.slice(0, n))}<mark>${esc(texto.slice(n, n + p.length))}</mark>${esc(texto.slice(n + p.length))}`;
    }

    /** La fecha y el monto, en una sola línea. */
    const entera = (frase) => esc(frase).replace(/(el [a-záéíóú]+ \d\d\/\d\d(?:\/\d{4})?|hoy a las \d\d:\d\d|S\/ [\d,.]*\d)/, (t) => `<span class="text-nowrap">${t.replace(/ /g, '\u00a0')}</span>`);

    let abierta = null;

    function abrir() {
        if (abierta) return;

        let filas = [], titulo = null, elegido = 0, pide = null, reloj = 0, nadie = '', grupos = null;

        abierta = ventana({
            html: `<div class="tramite-vent-caja" role="dialog" aria-modal="true" aria-label="Buscar un expediente">
                <div class="tramite-vent-campo">${ti('search')}<input type="text" role="combobox" aria-expanded="false" aria-controls="vent-lista" aria-autocomplete="list"
                    aria-label="Nombre, DNI, código o número de constancia" placeholder="${matchMedia('(max-width: 575.98px)').matches ? 'Nombre, DNI o número' : 'Nombre, DNI o número de constancia'}"
                    maxlength="80" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search">
                    <button type="button" class="btn btn-sm btn-light" data-cerrar>Cerrar</button></div>
                <div class="tramite-vent-cuerpo vacio"><div class="tramite-vent-izq"></div><div class="tramite-vent-resp" aria-live="polite"></div></div></div>`,
            alCerrar: () => { abierta = null; clearTimeout(reloj); if (pide) pide.abort(); },
        });
        const { raiz } = abierta;
        const campo = q('input', raiz), izq = q('.tramite-vent-izq', raiz), der = q('.tramite-vent-resp', raiz), cuerpo = q('.tramite-vent-cuerpo', raiz);

        /** Una pregunta a la vez: si llega otra, la anterior ya no importa. */
        async function preguntar(datos) {
            if (pide) pide.abort();
            const esta = pide = new AbortController();
            cuerpo.setAttribute('aria-busy', 'true');
            try {
                const r = await fetch(`${URL_BASE}?${new URLSearchParams(datos)}`, { headers: { Accept: 'application/json' }, signal: esta.signal });
                if (!r.ok) throw Object.assign(new Error(), { estado: r.status });
                return await r.json();
            } catch (e) {
                if (e.name === 'AbortError') return null;
                fallo(e.estado);
                return null;
            } finally {
                if (pide === esta) { pide = null; cuerpo.removeAttribute('aria-busy'); }
            }
        }

        function vaciar(html) {
            filas = [];
            cuerpo.classList.add('vacio');
            campo.setAttribute('aria-expanded', 'false');
            campo.removeAttribute('aria-activedescendant');
            der.innerHTML = '';
            izq.innerHTML = html;
        }

        function fallo(estado) {
            const [que, arreglo] = estado === 401 || estado === 403 || estado === 419
                ? ['Tu sesión se cerró', `<a href="${location.href.split('#')[0]}">Vuelve a ingresar</a> para seguir buscando.`]
                : ['No se pudo buscar', 'Revisa tu conexión y vuelve a escribir.'];
            vaciar(`<div role="alert"><p class="tramite-vent-pista"><b>${que}</b></p><p class="tramite-vent-pista">${arreglo}</p></div>`);
        }

        function inicio() {
            const hay = grupos || [];
            vaciar(`<p class="tramite-vent-pista">Escribe lo que te diga la persona: su nombre, su DNI o el número de su constancia.</p>${hay.length
                ? `<p class="tramite-vent-pista suave">O busca por situación</p><div class="tramite-vent-grupos">${hay.map((g) => `<button type="button" class="btn btn-sm btn-light-primary" data-grupo="${esc(g.clave)}">${esc(g.texto)}<span class="tramite-contador">${g.cantidad}</span></button>`).join('')}</div>` : ''}`);
        }

        const opcion = (g, n) => {
            const escrito = campo.value, cifras = !titulo && /\d/.test(escrito);
            const conNumero = cifras && /^(n\s?[°º.]*\s*)?c/i.test(escrito.trim()) && g.numero;
            const cual = esc(mayuscula(g.constancia));
            const dato = cifras ? `${resaltar(conNumero ? `N° ${g.numero}` : `DNI ${g.dni}`, escrito)}\u00a0· ${cual}` : `${cual}\u00a0· ${esc(g.estado)}`;
            return `<li role="option" id="vent-${g.id}" aria-selected="${n === elegido}" data-n="${n}"><b>${titulo ? esc(g.nombre) : resaltar(g.nombre, escrito)}</b>
                <span>${dato}</span></li>`;
        };

        function detalle() {
            const g = filas[elegido];
            der.innerHTML = `<p class="tramite-vent-frase">${entera(g.frase)}</p>
                <div class="tramite-segmentos" aria-hidden="true">${g.segmentos.map((clase) => `<span class="${esc(clase)}"></span>`).join('')}</div>
                <p class="tramite-vent-paso">${esc(g.paso)}${g.tarde ? ` <span class="badge badge-light-warning fw-semibold">${ti('clock')}${esc(g.tarde)}</span>` : ''}</p>
                <figure class="tramite-vent-decir"><figcaption>Para mandárselo</figcaption><blockquote>${esc(g.mensaje)}</blockquote></figure>
                ${g.nota ? `<p class="tramite-vent-nota">${ti('lock')}${esc(g.nota)}</p>` : ''}
                <div class="tramite-vent-botones"><button type="button" class="btn btn-light-primary" data-copiar>${ti('copy')}<span>Copiar el mensaje</span></button>
                    <a href="${esc(g.url)}" class="btn btn-primary" data-entrar>${ti('arrow-right')}Abrir su expediente</a></div>`;
        }

        function pintar(nuevas, encabezado = null) {
            filas = nuevas;
            titulo = encabezado;
            elegido = 0;
            if (!filas.length) {
                const pista = nadie || 'Prueba con el DNI o con una parte del nombre.';
                vaciar(`<p class="tramite-vent-pista"><b>${titulo ? 'Ya no hay ninguno' : `No hay nadie con «${esc(campo.value.trim())}»`}</b></p><p class="tramite-vent-pista">${titulo ? 'Alguien lo atendió hace un momento.' : esc(pista)}</p>`);
                return;
            }
            cuerpo.classList.remove('vacio');
            campo.setAttribute('aria-expanded', 'true');
            izq.innerHTML = `${titulo ? `<p class="tramite-vent-grupo"><span>${esc(titulo)}</span><button type="button" class="btn btn-link btn-sm p-0 fw-semibold" data-quitar>Quitar</button></p>` : ''}
                <ul id="vent-lista" role="listbox" aria-label="Expedientes">${filas.map(opcion).join('')}</ul>`;
            izq.scrollTop = 0;
            campo.setAttribute('aria-activedescendant', `vent-${filas[0].id}`);
            detalle();
        }

        function elegir(n) {
            elegido = n;
            qa('[role=option]', izq).forEach((li, k) => {
                li.setAttribute('aria-selected', String(k === n));
                if (k === n) verEn(izq, li);
            });
            campo.setAttribute('aria-activedescendant', `vent-${filas[n].id}`);
            detalle();
        }

        async function buscar() {
            const texto = campo.value.trim();
            const r = await preguntar({ q: texto });
            if (!r || campo.value.trim() !== texto) return;
            nadie = r.nadie;
            pintar(r.filas);
        }

        async function empezar() {
            inicio();
            const r = await preguntar({});
            if (!r) return;
            grupos = r.grupos;
            if (!campo.value.trim() && !titulo) inicio();
        }

        campo.addEventListener('input', () => {
            clearTimeout(reloj);
            titulo = null;
            if (campo.value.trim()) { reloj = setTimeout(buscar, ESPERA); return; }
            if (pide) pide.abort();
            inicio();
        });
        izq.addEventListener('click', async (e) => {
            const li = e.target.closest('[role=option]'), grupo = e.target.closest('[data-grupo]');
            if (li) elegir(Number(li.dataset.n));   // un clic la muestra; Enter o el botón la abren
            if (e.target.closest('[data-quitar]')) { titulo = null; inicio(); }
            if (e.target.closest('a')) return;
            campo.focus({ preventScroll: true });
            if (!grupo) return;
            campo.value = '';
            const r = await preguntar({ grupo: grupo.dataset.grupo });
            if (r) pintar(r.filas, r.titulo);
        });
        der.addEventListener('click', (e) => {
            const boton = e.target.closest('[data-copiar]');
            if (boton) copiar(boton, filas[elegido].mensaje);
        });
        raiz.addEventListener('keydown', (e) => {
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && filas.length) {
                e.preventDefault();
                elegir((elegido + (e.key === 'ArrowDown' ? 1 : -1) + filas.length) % filas.length);
            }
            if (e.key === 'Enter' && e.target === campo && filas.length && !e.isComposing) { e.preventDefault(); q('[data-entrar]', der).click(); }
        });

        campo.focus({ preventScroll: true });
        empezar();
    }

    /** La opción elegida siempre a la vista, moviendo solo la lista. */
    function verEn(caja, el) {
        const c = caja.getBoundingClientRect(), r = el.getBoundingClientRect();
        if (r.top < c.top + 8) caja.scrollTop -= c.top + 8 - r.top;
        else if (r.bottom > c.bottom - 8) caja.scrollTop += r.bottom - c.bottom + 8;
    }

    /** Al portapapeles. Sin https el navegador no lo permite: entonces, por la vía antigua. */
    async function copiar(boton, texto) {
        let listo = false;
        try { await navigator.clipboard.writeText(texto); listo = true; } catch (e) {
            const t = document.createElement('textarea');
            t.value = texto;
            t.style.cssText = 'position:fixed;top:0;opacity:0';
            boton.after(t);
            t.select();
            try { listo = document.execCommand('copy'); } catch (e2) { /* sin permiso: se dice abajo */ }
            t.remove();
            boton.focus({ preventScroll: true });
        }
        const palabra = q('span', boton), icono = q('.ti', boton);
        clearTimeout(boton.vuelve);
        palabra.textContent = listo ? 'Copiado' : 'No se pudo copiar';
        icono.className = `ti ti-${listo ? 'check' : 'alert-circle'}`;
        boton.vuelve = setTimeout(() => { palabra.textContent = 'Copiar el mensaje'; icono.className = 'ti ti-copy'; }, 2200);
    }

    // ---------- Cómo se abre ----------

    if (/Mac|iPhone|iPad/.test(navigator.platform || '')) qa('.tramite-buscador kbd').forEach((k) => { k.textContent = '⌘ K'; });

    document.addEventListener('click', (e) => {
        const boton = e.target.closest ? e.target.closest('[data-ventanilla]') : null;
        if (!boton) return;
        e.preventDefault();
        abrir();
    });
    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey || e.key.toLowerCase() !== 'k') return;
        e.preventDefault();
        if (abierta) abierta.cerrar();
        else if (!window.tramiteVentana.abierta() && !q('.swal2-container')) abrir();   // con otra ventana abierta, primero se cierra esa
    });
})();
