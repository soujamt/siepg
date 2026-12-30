/*
 * Menú lateral y campanita del módulo de trámite documentario.
 *
 *   Colas       lo marcado en el menú es la pestaña que se está viendo: al cambiar de pestaña, el menú la sigue.
 *   Pendientes  cuando un paso de Livewire cambia lo que espera, sus números cambian sin recargar la página.
 *   Contraído   al pasar el mouse o con Tab, un globo dice el nombre de la opción y, en la bandeja, cuánto hay en cada cola.
 *
 * Todo va por delegación y con un observador: sirve igual cuando Livewire cambia la pantalla.
 */
(function () {
    'use strict';

    const q = (s, r = document) => r.querySelector(s);
    const qa = (s, r = document) => [...r.querySelectorAll(s)];

    // ---------- La cola abierta ----------

    function marcar(clave) {
        const bandeja = q('[data-menu-bandeja=aqui]');
        if (!bandeja) return;
        let alguna = false;
        qa('[data-cola-menu]', bandeja).forEach((a) => {
            const es = a.dataset.colaMenu === clave;
            alguna = alguna || es;
            a.classList.toggle('active', es);
            if (es) a.setAttribute('aria-current', 'page');
            else a.removeAttribute('aria-current');
        });
        // «Atendidos» o «En revisión» solo son pestañas: entonces se marca la bandeja
        const padre = q('.menu-link', bandeja);
        padre.classList.toggle('active', !alguna);
        padre.classList.toggle('aqui', alguna);
        if (alguna) padre.removeAttribute('aria-current');
        else padre.setAttribute('aria-current', 'page');
    }

    new MutationObserver((cambios) => cambios.forEach(({ target }) => {
        if (target.matches('.tramite-pestanas [data-cola][aria-selected=true]')) marcar(target.dataset.cola);
    })).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['aria-selected'] });

    // En el celular el menú tapa la página: al elegir una cola de la bandeja abierta la página no cambia, así que se cierra él
    document.addEventListener('click', (e) => {
        if (!e.target.closest || !e.target.closest('.app-sidebar.drawer-on [data-cola-menu]')) return;
        const cajon = window.KTDrawer && KTDrawer.getInstance(q('.app-sidebar'));
        if (cajon) cajon.hide();
    }, true);

    // ---------- Lo que espera ----------
    // Evento «tramite-pendientes» (App\Services\Tramite\Pendientes::evento). Llega ya dibujado, así el texto y el reloj los pone
    // solo el servidor: { bandejas: { recepcion: 2 }, colas: { recibir: '<span class="menu-badge">…' }, total: 2, avisos: '<div …' }

    function cuentaDe(enlace, html) {
        const insignia = q('.menu-badge', enlace);
        if (insignia) insignia.remove();
        q('.menu-title', enlace).insertAdjacentHTML('afterend', html);
    }

    window.addEventListener('tramite-pendientes', (e) => {
        const { bandejas = {}, colas = {}, total, avisos } = e.detail || {};

        Object.entries(colas).forEach(([clave, html]) => qa(`.app-sidebar [data-cola-menu="${clave}"]`).forEach((a) => cuentaDe(a, html)));

        Object.entries(bandejas).forEach(([seccion, n]) => {
            const suma = q(`[data-menu-seccion="${seccion}"] [data-menu-total]`);
            if (!suma) return;
            suma.textContent = n > 99 ? '99+' : n;
            suma.title = `${n} ${n === 1 ? 'espera' : 'esperan'} tu atención`;
            suma.parentElement.classList.toggle('mas', n > 99);
            suma.parentElement.hidden = !n;
        });

        const numero = q('[data-avisos-numero]'), boton = q('[data-avisos-boton]'), panel = q('[data-avisos]');
        if (numero && typeof total === 'number') {
            numero.textContent = total;
            numero.hidden = !total;
            boton.setAttribute('aria-label', `Avisos: ${total ? `${total} ${total === 1 ? 'pendiente' : 'pendientes'}` : 'nada pendiente'}`);
        }
        if (panel && avisos) {
            const nuevo = document.createElement('template');
            nuevo.innerHTML = avisos;
            panel.replaceChildren(...nuevo.content.firstElementChild.childNodes);
        }
    });

    // ---------- El globo del menú contraído ----------

    let globo = null;
    const contraido = () => document.body.getAttribute('data-kt-app-sidebar-minimize') === 'on' && matchMedia('(min-width: 992px)').matches;
    const quitar = () => { if (globo) { globo.remove(); globo = null; } };

    function poner(el) {
        quitar();
        const caja = document.createElement('div');
        caja.className = 'tramite-globo';
        caja.setAttribute('aria-hidden', 'true');   // el lector ya dice el nombre de la opción: esto es solo para la vista
        const bandeja = el.closest('[data-menu-bandeja]');
        const nombre = document.createElement('div');
        nombre.textContent = el.dataset.globo || q('.menu-title', el).textContent;
        caja.append(nombre);
        if (el.dataset.globoDetalle) {
            const detalle = document.createElement('small');
            detalle.textContent = el.dataset.globoDetalle;
            caja.append(detalle);
        }
        const colas = bandeja ? qa('[data-cola-menu]', bandeja).filter((a) => q('.menu-badge', a)) : [];
        if (colas.length) {
            const ul = document.createElement('ul');
            colas.forEach((a) => {
                const li = document.createElement('li');
                li.innerHTML = '<span></span><span></span>';
                li.firstChild.textContent = q('.menu-title', a).textContent;
                const reloj = q('.tramite-sb-tarde', a);
                if (reloj) li.lastChild.append(reloj.cloneNode(true));
                li.lastChild.append(q('.tramite-contador', a).textContent);
                ul.append(li);
            });
            caja.append(ul);
        } else if (bandeja) {
            const nada = document.createElement('small');
            nada.textContent = 'Nada pendiente';
            caja.append(nada);
        }
        document.body.append(caja);
        const r = el.getBoundingClientRect();
        // El centro de la primera línea, a la altura del ícono; sin salirse de la ventana
        const arriba = Math.min(r.top + r.height / 2 - (colas.length ? 20 : caja.offsetHeight / 2), innerHeight - caja.offsetHeight - 8);
        caja.style.left = `${Math.round(q('.app-sidebar').getBoundingClientRect().right + 8)}px`;
        caja.style.top = `${Math.round(Math.max(8, arriba))}px`;
        globo = caja;
    }

    const opcion = (e) => (e.target.closest ? e.target.closest('.app-sidebar .menu-link, .app-sidebar [data-globo]') : null);
    const mostrar = (e) => {
        const el = opcion(e);
        if (!el || !contraido() || el.closest('.menu-sub-dropdown') || el.getAttribute('aria-expanded') === 'true') { quitar(); return; }
        poner(el);
    };
    document.addEventListener('pointerover', (e) => { if (e.pointerType !== 'touch') mostrar(e); });
    document.addEventListener('focusin', (e) => { if (e.target.matches && e.target.matches(':focus-visible')) mostrar(e); else quitar(); });
    document.addEventListener('click', quitar, true);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') quitar(); });
    window.addEventListener('scroll', quitar, { passive: true });

    window.tramiteMenu = { marcar };
})();
