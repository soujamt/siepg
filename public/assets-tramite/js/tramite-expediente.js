/*
 * El expediente (livewire/personal y livewire/estudiante): lo que cambia mientras se escribe, sin ir al servidor.
 *
 *   tramite-enfocar          después de dar un paso o de abrir un formulario, el foco va a la alerta que acaba de cambiar: la del
 *                            expediente o, en Mis trámites, donde puede haber varias, la que dice «id». En la solicitud nueva, el
 *                            título del paso, con la página desde arriba.
 *
 *   data-a-mano-caja         el dato que se copia del récord académico (PlantillaConstancia::A_MANO) y la frase con que saldrá:
 *     data-a-mano="fecha|ciclo"       el campo, con su clave en data-a-mano-clave
 *     data-a-mano-error               dónde se dice qué le falta, dentro de [data-a-mano-campo]
 *     data-frase-dato="fecha_egreso"  el mismo dato, en la frase
 *
 *   data-anular              por qué se anula: el motivo que se elige escribe el texto que leerá el estudiante.
 *     data-motivo="…"        cada opción, con el texto que escribe («Otro motivo» lo deja en blanco)
 *     data-motivo-texto      el cuadro de texto
 *     data-motivo-cuenta     «47 de 500»
 *
 *   data-escribio="Nunez"    los datos de una cuenta nueva que se corrigen con el récord (x-tramite.cuenta.dato): en cuanto el campo dice
 *                            otra cosa, debajo se ve lo que la persona había escrito.
 *
 *   data-principal           el botón de un formulario que pregunta antes de hacerlo (x-tramite.boton-pregunta): Enter es lo mismo que pulsarlo.
 *
 * Todo va por delegación: sirve igual cuando Livewire cambia la pantalla. Los campos son wire:model.defer, así que lo que se escribe
 * aquí por programa avisa con «input».
 */
(() => {
    'use strict';

    const q = (s, r = document) => r.querySelector(s);

    // Cuando Livewire ya pintó la respuesta
    window.addEventListener('tramite-enfocar', (e) => requestAnimationFrame(() => {
        const { id, arriba } = e.detail || {}, donde = id ? document.getElementById(id) : q('.tramite-te-toca');
        if (donde) window.tramiteTeclado.enfocar(q('.tramite-alerta-titulo', donde) || donde, arriba);
    }));

    // ---------- Enter, en un formulario que pregunta ----------

    document.addEventListener('submit', (e) => {
        const boton = q('[data-principal]', e.target);
        if (!boton) return;
        e.preventDefault();   // no tiene a dónde enviarse: lo hace Livewire al responder la pregunta
        if (!boton.disabled) boton.click();
    });

    // ---------- El dato que se escribe a mano ----------

    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const enLetras = (iso) => { const [a, m, d] = iso.split('-'); return `${d} de ${MESES[m - 1]} del ${a}`; };

    /** Qué le falta al dato; vacío, si está bien. Lo vuelve a revisar el servidor (PlantillaConstancia::revisarAMano). */
    function revisar(campo) {
        const { value: valor, min, max } = campo;
        if (campo.dataset.aMano === 'ciclo') return valor ? '' : 'Elige el ciclo que cursa, según el récord académico.';
        if (!valor) return campo.validity.badInput ? 'Completa la fecha: día, mes y año.' : 'Escríbela para generar la constancia: está en el récord académico.';
        if (max && valor > max) return 'No puede ser posterior a hoy.';
        return min && valor < min ? `Revisa el año: debe ser desde ${min.slice(0, 4)}.` : '';
    }

    function senalar(campo) {
        const error = revisar(campo);
        campo.classList.toggle('is-invalid', Boolean(error));
        if (error) campo.setAttribute('aria-invalid', 'true'); else campo.removeAttribute('aria-invalid');
        const donde = q('[data-a-mano-error]', campo.closest('[data-a-mano-campo]'));
        if (error) donde.textContent = error;
    }

    const dato = (e) => (e.target.matches && e.target.matches('[data-a-mano]') ? e.target : null);

    document.addEventListener('input', (e) => {
        const campo = dato(e);
        if (!campo) return;
        const bien = !revisar(campo), ciclo = campo.dataset.aMano === 'ciclo';
        campo.closest('[data-a-mano-caja]').querySelectorAll(`[data-frase-dato="${campo.dataset.aManoClave}"]`).forEach((donde) => {
            donde.classList.toggle('falta', !bien);
            donde.textContent = bien ? (ciclo ? campo.value : enLetras(campo.value)) : (ciclo ? 'falta el ciclo' : 'falta la fecha');
        });
        if (bien) senalar(campo);   // mientras se escribe solo se quita el error; se pone al salir
    });
    document.addEventListener('focusout', (e) => { const campo = dato(e); if (campo && campo.isConnected) senalar(campo); });

    // ---------- Los datos de una cuenta nueva ----------

    document.addEventListener('input', (e) => {
        if (!e.target.matches || !e.target.matches('[data-escribio]')) return;
        const ayuda = document.getElementById(`${e.target.id}-ayuda`);
        if (ayuda) ayuda.hidden = e.target.value.trim() === e.target.dataset.escribio;
    });

    // ---------- Por qué se anula ----------

    const anular = (el) => (el.closest ? el.closest('[data-anular]') : null);
    const contar = (form) => {
        const campo = q('[data-motivo-texto]', form);
        q('[data-motivo-cuenta]', form).textContent = `${campo.value.length} de ${campo.maxLength}`;
    };

    document.addEventListener('change', (e) => {
        const form = anular(e.target);
        if (!form || !e.target.matches('[data-motivo]')) return;
        const campo = q('[data-motivo-texto]', form);
        // Lo que la persona escribió no se pisa: solo cambia un texto que puso el sistema
        const propuestos = [...form.querySelectorAll('[data-motivo]')].map((o) => o.dataset.motivo);
        if (!campo.value.trim() || propuestos.includes(campo.value)) {
            campo.value = e.target.dataset.motivo;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }
        contar(form);
    });
    document.addEventListener('input', (e) => {
        const form = anular(e.target);
        if (form && e.target.matches('[data-motivo-texto]')) contar(form);
    });
})();
