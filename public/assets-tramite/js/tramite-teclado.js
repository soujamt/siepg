/*
 * Teclado y lector de pantalla del módulo de trámite documentario.
 *
 * Se carga después de scripts.bundle.js de Metronic y no lo toca: añade lo que le falta.
 *
 *   «Saltar al contenido»   es lo primero que recibe el foco: evita pasar por todo el menú en cada página.
 *   Desplegables            (campanita, tema, cuenta) dicen si están abiertos, se cierran con Escape o cuando el foco sale
 *                           de ellos, y con Escape el foco vuelve a su botón.
 *   Menú del celular        al abrirse recibe el foco y lo de atrás queda quieto; al cerrarse, el foco vuelve a su botón.
 *   Pestañas                se recorren con las flechas, Inicio y Fin; se abren con Enter o Espacio.
 *   Ver todos (los pasos)   en el celular, abre y cierra la lista completa de la ruta.
 *   tramiteTeclado.enfocar  lleva la vista y el lector de pantalla a lo que acaba de cambiar.
 *
 * Todo va por delegación y con un observador: sirve igual cuando Livewire cambia la pantalla.
 */
(function () {
    'use strict';

    const q = (s, r = document) => r.querySelector(s);

    // ---------- Lo que acaba de cambiar ----------

    // «arriba»: es otra página, aunque la dirección no cambie, y se ve desde el principio
    function enfocar(el, arriba = false) {
        if (!el) return;
        if (!el.matches('a[href], button, input, select, textarea, [tabindex]')) el.setAttribute('tabindex', '-1');
        el.focus({ preventScroll: true });
        if (arriba) {
            window.scrollTo(0, 0);
            return;
        }
        // Si quedó fuera de la vista, se desplaza la ventana (scrollIntoView movería también la página que la contiene)
        const caja = el.getBoundingClientRect();
        const pie = parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom) || 0;
        if (caja.top < 90 || caja.bottom > innerHeight - pie - 16) {
            window.scrollTo({ top: Math.max(0, scrollY + caja.top - 130),
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    }

    // ---------- Saltar al contenido ----------

    document.addEventListener('click', (e) => {
        if (!e.target.closest || !e.target.closest('.tramite-saltar')) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const contenido = q('#kt_app_content');
        if (!contenido) return;
        contenido.setAttribute('tabindex', '-1');
        contenido.focus({ preventScroll: true });
        window.scrollTo(0, Math.max(0, scrollY + contenido.getBoundingClientRect().top - 110));
    }, true);

    // ---------- La ruta en el celular ----------

    document.addEventListener('click', (e) => {
        const boton = e.target.closest ? e.target.closest('[data-ver-pasos]') : null;
        if (!boton) return;
        const ruta = boton.closest('[data-ruta]'), si = ruta.classList.toggle('abierta');
        ruta.querySelector('.tramite-pasos').classList.remove('avanza');   // ya se vio avanzar: al cerrar la lista no se repite
        boton.setAttribute('aria-expanded', String(si));
        const texto = boton.querySelector('span');
        boton.dataset.texto = boton.dataset.texto || texto.textContent;
        texto.textContent = si ? 'Ocultar' : boton.dataset.texto;
    });

    // ---------- Desplegables ----------

    const abierto = () => q('.menu-sub-dropdown.show');
    const botonDe = (panel) => (panel.previousElementSibling && panel.previousElementSibling.matches('[data-kt-menu-trigger]')
        ? panel.previousElementSibling : null);

    document.addEventListener('focusin', (e) => {
        const panel = abierto();
        if (!panel || !window.KTMenu) return;
        const boton = botonDe(panel);
        if (!panel.contains(e.target) && !(boton && boton.contains(e.target))) KTMenu.hideDropdowns();
    });

    // ---------- Menú del celular ----------

    let menuAbierto = null;
    function menuMovil(menu) {
        const si = menu.classList.contains('drawer') && menu.classList.contains('drawer-on');
        if ((menuAbierto === menu) === si) return;
        menuAbierto = si ? menu : null;
        document.querySelectorAll('#kt_app_header, #kt_app_main').forEach((el) => { el.inert = si; });
        const boton = q('#kt_app_sidebar_mobile_toggle');
        if (boton) boton.setAttribute('aria-expanded', String(si));
        const destino = si ? q('.tramite-sb-cerrar', menu) : boton;
        if (destino) destino.focus({ preventScroll: true });
    }

    // ---------- Lo que Metronic cambia con clases, dicho también con atributos ----------

    const menuLateral = () => {
        const boton = q('#kt_app_sidebar_toggle');
        if (boton) boton.setAttribute('aria-expanded', String(document.body.getAttribute('data-kt-app-sidebar-minimize') !== 'on'));
    };
    menuLateral();   // pudo quedar contraído desde la página anterior

    new MutationObserver((cambios) => cambios.forEach(({ target }) => {
        if (target === document.body) {
            menuLateral();
        } else if (target.id === 'kt_app_sidebar') {
            menuMovil(target);
        } else if (target.matches('.menu-sub-dropdown')) {
            const boton = botonDe(target);
            if (boton) boton.setAttribute('aria-expanded', String(target.classList.contains('show')));
        } else if (target.matches('[role=tab]')) {
            // Una sola pestaña en el orden del Tab: la activa. A las demás se llega con las flechas
            const suya = target.getAttribute('aria-selected') === 'true' ? 0 : -1;
            if (target.tabIndex !== suya) target.tabIndex = suya;
        }
    })).observe(document.documentElement, { subtree: true, attributes: true,
        attributeFilter: ['class', 'aria-selected', 'data-kt-app-sidebar-minimize'] });

    // ---------- Teclas ----------

    document.addEventListener('keydown', (e) => {
        if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey) return;

        if (e.key === 'Escape' && abierto() && window.KTMenu) {
            const boton = botonDe(abierto());
            KTMenu.hideDropdowns();
            if (boton) boton.focus();
            return;
        }

        const pestana = e.target.closest ? e.target.closest('[role=tab]') : null;
        if (!pestana) return;
        const lista = [...pestana.closest('[role=tablist]').querySelectorAll('[role=tab]')];
        const n = lista.indexOf(pestana);
        const destino = { ArrowRight: n + 1, ArrowLeft: n - 1, Home: 0, End: lista.length - 1 }[e.key];
        if (destino !== undefined) {
            e.preventDefault();
            lista[(destino + lista.length) % lista.length].focus();
        } else if (e.key === ' ') {
            e.preventDefault();
            pestana.click();
        }
    });

    window.tramiteTeclado = { enfocar };
})();
