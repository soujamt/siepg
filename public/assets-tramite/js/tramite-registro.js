/*
 * El registro corto y la contraseña olvidada (tramite.layouts.registro). Son páginas sin Alpine: lo que hace falta en el navegador va aquí.
 *
 * - Al cambiar de paso, la página vuelve arriba y el foco va al título, para que un lector de pantalla diga dónde está.
 * - Si algo está mal, el foco va al primer campo que hay que corregir.
 * - El código se escribe como en el correo, «482 016», aunque se pegue junto o con otros signos.
 */
(function () {
    'use strict';

    function enfocar(elemento, alInicio) {
        if (!elemento) {
            return;
        }
        if (alInicio) {
            window.scrollTo({ top: 0 });
        }
        elemento.focus({ preventScroll: !!alInicio });
    }

    // Livewire avisa antes de terminar de cambiar la página
    var despues = function (hacer) { window.setTimeout(hacer, 0); };

    window.addEventListener('registro-pagina', function () {
        despues(function () { enfocar(document.querySelector('[data-registro-titulo]'), true); });
    });
    window.addEventListener('registro-enfocar', function (evento) {
        despues(function () { enfocar(document.getElementById(evento.detail.id)); });
    });

    document.addEventListener('livewire:load', function () {
        window.Livewire.hook('message.processed', function (mensaje, componente) {
            var actuo = (mensaje.updateQueue || []).some(function (uno) { return uno.type === 'callMethod'; });
            if (!actuo) {
                return;
            }
            var mal = componente.el.querySelector('.is-invalid, [data-registro-mal]');
            if (mal) {
                enfocar(mal.matches('[data-registro-mal]') ? mal.querySelector('input') : mal);
            }
        });
    });

    // Antes que Livewire, que lee el campo al escribir
    document.addEventListener('input', function (evento) {
        var campo = evento.target;
        if (!campo.matches || !campo.matches('[data-registro-codigo]')) {
            return;
        }
        var antes = campo.value.slice(0, campo.selectionStart).replace(/\D/g, '').length;
        var numeros = campo.value.replace(/\D/g, '').slice(0, 6);
        campo.value = numeros.length > 3 ? numeros.slice(0, 3) + ' ' + numeros.slice(3) : numeros;
        var lugar = Math.min(antes, numeros.length);
        lugar += lugar > 3 ? 1 : 0;
        campo.setSelectionRange(lugar, lugar);
    }, true);
})();
