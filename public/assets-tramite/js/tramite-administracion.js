/*
 * Lo que hacen las pantallas de Administración sin ir al servidor.
 *
 *   data-insertar="[PROGRAMA]"     pone ese dato en el texto de la constancia, donde está el cursor
 *     data-insertar-en="tipo-texto"  el campo
 *   data-ver-sobre="papel"         sobre qué se ve la firma: papel o cuadros
 *
 * Va por delegación: sirve igual cuando Livewire cambia la pantalla.
 */
(() => {
    'use strict';

    // ---------- Insertar un dato en el texto de la constancia ----------

    // Hasta que se toca el texto, el navegador deja el cursor al comienzo: ahí el dato va al final
    const tocados = new WeakSet();
    document.addEventListener('focusin', (e) => { if (e.target.matches?.('textarea')) tocados.add(e.target); });

    document.addEventListener('click', (e) => {
        const boton = e.target.closest?.('[data-insertar]');
        const campo = boton && document.getElementById(boton.dataset.insertarEn);
        if (!campo) return;

        const fin = campo.value.length, { insertar } = boton.dataset;
        const [desde, hasta, dato] = tocados.has(campo) ? [campo.selectionStart, campo.selectionEnd, insertar] : [fin, fin, `${/\S$/.test(campo.value) ? ' ' : ''}${insertar}`];
        campo.setRangeText(dato, desde, hasta, 'end');
        campo.dispatchEvent(new Event('input', { bubbles: true }));   // lo escucha wire:model
        tocados.add(campo);   // el siguiente va a continuación de este
        if (window.KTMenu) KTMenu.hideDropdowns();
        campo.focus();
    });

    // ---------- Sobre qué se ve la firma del responsable ----------

    document.addEventListener('click', (e) => {
        const boton = e.target.closest?.('[data-ver-sobre]');
        if (!boton) return;
        boton.closest('.tramite-muestra').dataset.fondo = boton.dataset.verSobre;
        boton.parentElement.querySelectorAll('button').forEach((otro) => otro.setAttribute('aria-pressed', String(otro === boton)));
    });
})();
