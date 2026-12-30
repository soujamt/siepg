/*
 * Una ventana por encima de la página, para mirar algo sin salir de ella: cómo quedará un documento (aquí) y el buscador de
 * ventanilla (tramite-ventanilla.js).
 *
 *   tramiteVentana.abrir({ clase, html, alCerrar })   pone la ventana al final de la página; lo de atrás queda quieto e inerte.
 *                                                     Devuelve { raiz, cerrar(sinFoco) }
 *   tramiteVentana.abierta()                          la que está abierta, o null
 *
 * Se cierra con Escape, con un clic fuera y con [data-cerrar]; el foco vuelve al botón que la abrió.
 *
 * La vista previa llega de Livewire: dispatchBrowserEvent('tramite-vista-previa', { titulo: 'el informe de no adeudo', html }). La hoja
 * va en un marco (iframe) sin scripts, al ancho de la ventana.
 */
(() => {
    'use strict';

    let actual = null, pulsado = null;

    const q = (s, r = document) => r.querySelector(s);
    const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    // Livewire deshabilita el botón mientras responde y ahí se pierde el foco: se recuerda cuál se pulsó
    document.addEventListener('click', (e) => {
        const boton = e.target.closest ? e.target.closest('button, a[href]') : null;
        if (boton && !actual) pulsado = boton;
    }, true);

    /** Mientras está abierta, lo de atrás no se desplaza. Donde la barra ocupa sitio (Windows) se le guarda: así no salta. */
    function quieta(si) {
        const raiz = document.documentElement;
        raiz.style.scrollbarGutter = si && innerWidth > raiz.clientWidth ? 'stable' : '';
        raiz.classList.toggle('tramite-con-vent', si);
    }

    function abrir({ clase = '', html, alCerrar }) {
        if (actual) actual.cerrar(true);
        const activo = document.activeElement;
        const antes = activo && activo !== document.body ? activo : pulsado;
        const raiz = document.createElement('div');
        raiz.className = `tramite-vent ${clase}`.trim();
        raiz.innerHTML = html;

        const detras = [...document.body.children].filter((el) => !el.inert && !el.matches('script, .toastr, #toast-container'));
        const esta = {
            raiz,
            cerrar(sinFoco) {
                if (actual !== esta) return;
                actual = null;
                raiz.remove();
                detras.forEach((el) => { el.inert = false; });
                quieta(false);
                if (alCerrar) alCerrar();
                if (!sinFoco && antes && antes.isConnected) antes.focus({ preventScroll: true });
            },
        };

        detras.forEach((el) => { el.inert = true; });
        document.body.append(raiz);
        quieta(true);
        actual = esta;
        raiz.addEventListener('pointerdown', (e) => { if (e.target === raiz) { e.preventDefault(); esta.cerrar(); } });
        raiz.addEventListener('click', (e) => { if (e.target.closest('[data-cerrar]')) esta.cerrar(); });

        return esta;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && actual && !e.defaultPrevented) { e.preventDefault(); actual.cerrar(); }
    });

    // ---------- La vista previa ----------

    const HOJA = 794;   // 21 cm a 96 ppp: el ancho con que se dibuja la hoja; después se encoge al de la ventana

    window.addEventListener('tramite-vista-previa', ({ detail: { titulo, html } }) => {
        const ventana = abrir({
            clase: 'tramite-previa',
            html: `<div class="tramite-vent-caja" role="dialog" aria-modal="true" aria-labelledby="previa-titulo" aria-describedby="previa-nota">
                <div class="tramite-previa-cab"><div><h2 id="previa-titulo">Así quedará ${esc(titulo)}</h2>
                    <p id="previa-nota">Aún no se guarda ni se reserva el número.</p></div>
                    <button type="button" class="btn btn-light" data-cerrar>Cerrar</button></div>
                <div class="tramite-previa-hojas" tabindex="0" role="group" aria-label="La hoja"><figure><iframe sandbox="allow-same-origin" title="Así quedará ${esc(titulo)}"></iframe></figure></div></div>`,
            alCerrar: () => observa.disconnect(),
        });
        const figura = q('figure', ventana.raiz), marco = q('iframe', figura);
        let alto = Math.round(HOJA * 297 / 210);
        const medir = () => {
            const escala = figura.clientWidth / HOJA;
            marco.style.height = `${alto}px`;
            marco.style.transform = `scale(${escala})`;
            figura.style.height = `${Math.ceil(alto * escala)}px`;
        };
        const observa = new ResizeObserver(medir);

        marco.addEventListener('load', () => {
            const doc = marco.contentDocument;
            if (!doc || !doc.body) return;
            doc.body.classList.add('en-ventana');   // la hoja sin su propio fondo: ya lo pone la ventana
            alto = Math.max(alto, Math.ceil(doc.documentElement.scrollHeight));
            medir();
        });
        marco.srcdoc = html;
        medir();
        observa.observe(figura);
        q('[data-cerrar]', ventana.raiz).focus({ preventScroll: true });
    });

    window.tramiteVentana = { abrir, abierta: () => actual, esc };
})();
