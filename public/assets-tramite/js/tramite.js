/*
 * Módulo de trámite documentario: utilidades comunes del frontend.
 * Se carga después de plugins.bundle.js y scripts.bundle.js de Metronic 8.3.3, y antes de Alpine.
 *
 *   tramite.toast('success', 'Mensaje')        toast de Metronic (toastr)
 *   tramite.confirmar({ titulo, texto, icono })  SweetAlert2 con la forma del módulo; devuelve una promesa con true/false
 *   tramite.modal('id', 'abrir' | 'cerrar')     modales de Bootstrap
 *
 * Desde Livewire 2:
 *   $this->dispatchBrowserEvent('toast', ['tipo' => 'success', 'mensaje' => '...']);
 *   $this->dispatchBrowserEvent('modal', ['id' => 'modalX', 'accion' => 'cerrar']);
 *
 * Desde Alpine:
 *   x-on:click="$confirmar({ texto: '¿Recibir?' }).then(ok => ok && $wire.recibir())"
 *
 * Reglas para mezclar Livewire 2 y Alpine 3 sin errores visuales:
 *   1. Lo que dibuja Alpine (x-for, x-text, x-bind:class, x-model en inputs de filtro) va dentro de un bloque wire:ignore
 *      y recibe los datos con $wire.entangle(...). Livewire nunca lo toca y Alpine lo actualiza al instante.
 *   2. Fuera de wire:ignore, usar solo x-on y x-show sobre elementos cuyos atributos no cambian desde el servidor.
 *      Livewire no actualiza los atributos de un elemento con x-show mientras está visible.
 *   3. No usar x-cloak dentro de componentes Livewire: Livewire lo vuelve a poner y el elemento queda oculto para siempre.
 *      Para empezar oculto, usar style="display: none".
 *   4. Un elemento que Livewire agrega después de una petición no ve el x-data de sus padres: si necesita estado
 *      de Alpine, debe estar siempre en el DOM (ocultarlo con una clase en un contenedor) o tener su propio x-data.
 *   5. Poner wire:key a los bloques que aparecen o cambian según los datos, para que Livewire no los mezcle.
 *   6. No poner x-data en un contenedor (un modal, una tarjeta) de bloques que Livewire agrega o quita. Livewire copia
 *      ese x-data al HTML nuevo y Alpine da por iniciado lo que agrega: un x-tramite.select que aparece con un @if
 *      se quedaba como select normal, sin select2. Si hace falta escuchar un evento, ponerlo en un elemento aparte.
 */
(function () {
    'use strict';

    var config = window.tramiteConfig || {};

    // ---------- Toasts ----------

    toastr.options = {
        closeButton: true,
        progressBar: true,
        newestOnTop: true,
        preventDuplicates: true,
        positionClass: 'toastr-top-right',
        timeOut: 4500,
        extendedTimeOut: 1500,
        showDuration: 200,
        hideDuration: 200,
        escapeHtml: true
    };

    var titulos = { success: 'Listo', error: 'Error', warning: 'Atención', info: 'Información' };

    function toast(tipo, mensaje, titulo) {
        tipo = toastr[tipo] ? tipo : 'info';
        toastr[tipo](mensaje, titulo === undefined ? titulos[tipo] : titulo);
    }

    // ---------- Confirmaciones ----------

    // El signo de anular es el mismo de las alertas y de la ruta (x-tramite.signo)
    var ANULAR = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="7.8"/><path d="M6.5 6.5l11 11"/></svg>';

    /**
     * titulo     qué se va a hacer, en pregunta: «¿Recibir la solicitud?»
     * texto      qué pasa después
     * icono      el de lo que se va a hacer (Tabler), el mismo de su botón o de su alerta; «ban» es el signo de anular
     * confirmar  el texto del botón, con el verbo de la acción
     * peligro    true si no se puede deshacer: la pregunta va en rojo
     */
    function confirmar(opciones) {
        if (typeof opciones === 'string') {
            opciones = { texto: opciones };
        }
        opciones = opciones || {};
        var icono = opciones.icono || 'circle-check';
        var peligro = !!opciones.peligro;

        return Swal.fire({
            title: opciones.titulo || '¿Continuar?',
            text: opciones.texto || '',
            icon: 'question',
            iconHtml: icono === 'ban' ? ANULAR : '<i class="ti ti-' + icono + '" aria-hidden="true"></i>',
            showClass: { icon: '' },
            showCancelButton: true,
            buttonsStyling: false,
            reverseButtons: true,
            focusCancel: true,
            confirmButtonText: opciones.confirmar || 'Sí, continuar',
            cancelButtonText: opciones.cancelar || 'Cancelar',
            customClass: {
                popup: 'tramite-confirmar' + (peligro ? ' peligro' : ''),
                confirmButton: 'btn btn-' + (peligro ? 'danger' : 'primary'),
                cancelButton: 'btn btn-light'
            }
        }).then(function (r) {
            return r.isConfirmed;
        });
    }

    // ---------- Modales ----------

    function modal(id, accion) {
        var el = document.getElementById(id);
        if (!el) {
            return;
        }
        var instancia = bootstrap.Modal.getOrCreateInstance(el);
        if (accion === 'cerrar') {
            instancia.hide();
        } else {
            instancia.show();
        }
    }

    // ---------- Barra de carga superior ----------

    var barra = null;
    var pendientes = 0;
    var retraso = null;
    var seguridad = null;

    function obtenerBarra() {
        if (!barra) {
            barra = document.getElementById('tramite-progreso');
        }
        return barra;
    }

    function iniciarCarga() {
        var b = obtenerBarra();
        pendientes++;
        if (!b || pendientes > 1) {
            return;
        }
        clearTimeout(retraso);
        // Solo se muestra si la petición tarda: las rápidas no parpadean
        retraso = setTimeout(function () {
            b.classList.add('activo');
            b.style.width = '35%';
            setTimeout(function () {
                if (pendientes > 0) {
                    b.style.width = '75%';
                }
            }, 250);
        }, 120);
    }

    function terminarCarga() {
        var b = obtenerBarra();
        pendientes = Math.max(0, pendientes - 1);
        if (!b || pendientes > 0) {
            return;
        }
        clearTimeout(retraso);
        if (!b.classList.contains('activo')) {
            return;
        }
        b.style.width = '100%';
        setTimeout(function () {
            b.classList.remove('activo');
            b.style.width = '0';
        }, 300);
    }

    // Navegación entre páginas
    window.addEventListener('beforeunload', function () {
        var b = obtenerBarra();
        if (!b) {
            return;
        }
        b.classList.add('activo');
        b.style.width = '60%';
        // Una descarga no cambia de página: no dejar la barra pegada
        clearTimeout(seguridad);
        seguridad = setTimeout(function () {
            pendientes = 0;
            b.classList.remove('activo');
            b.style.width = '0';
        }, 5000);
    });

    // Enlaces con forma de botón (<a class="btn">): al hacer clic quedan deshabilitados hasta que cargue la otra página,
    // así no se pide dos veces. Se omiten los que abren otra pestaña, los que no cambian de página (#, modales, menús)
    // y los clics con Ctrl/Cmd/Shift o con la rueda, que abren otra pestaña.
    document.addEventListener('click', function (evento) {
        var enlace = evento.target.closest ? evento.target.closest('a.btn[href]') : null;
        if (!enlace || evento.defaultPrevented || evento.button !== 0
            || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
            return;
        }
        var href = enlace.getAttribute('href') || '';
        if (href === '' || href.charAt(0) === '#' || href.indexOf('javascript:') === 0
            || (enlace.target && enlace.target !== '_self') || enlace.hasAttribute('download')
            || enlace.hasAttribute('data-bs-toggle') || enlace.hasAttribute('data-kt-menu-trigger')) {
            return;
        }
        enlace.classList.add('tramite-navegando');
        enlace.setAttribute('aria-disabled', 'true');
        // Si el enlace era una descarga, la página no cambia: devolverlo a la normalidad
        setTimeout(function () {
            enlace.classList.remove('tramite-navegando');
            enlace.removeAttribute('aria-disabled');
        }, 8000);
    });

    window.addEventListener('pageshow', function () {
        var b = obtenerBarra();
        if (b) {
            b.classList.remove('activo');
            b.style.width = '0';
        }
        // Al volver con el botón Atrás, la página puede venir de la caché con los enlaces aún deshabilitados
        document.querySelectorAll('.btn.tramite-navegando').forEach(function (enlace) {
            enlace.classList.remove('tramite-navegando');
            enlace.removeAttribute('aria-disabled');
        });
    });

    // ---------- Select2 ----------

    var idiomaSelect2 = {
        noResults: function () { return 'No se encontraron resultados'; },
        searching: function () { return 'Buscando…'; },
        loadingMore: function () { return 'Cargando más resultados…'; },
        removeAllItems: function () { return 'Quitar todo'; },
        errorLoading: function () { return 'No se pudieron cargar los resultados'; }
    };

    function iguales(a, b) {
        return JSON.stringify(a === undefined ? null : a) === JSON.stringify(b === undefined ? null : b);
    }

    // ---------- Flatpickr ----------

    var idiomaFlatpickr = {
        weekdays: {
            shorthand: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
            longhand: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
        },
        months: {
            shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'],
            longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Setiembre', 'Octubre', 'Noviembre', 'Diciembre']
        },
        firstDayOfWeek: 1,
        rangeSeparator: ' – ',
        ordinal: function () { return 'º'; },
        time_24hr: true,
        monthAriaLabel: 'Mes',
        yearAriaLabel: 'Año'
    };

    // ---------- Alpine ----------

    document.addEventListener('alpine:init', function () {
        Alpine.magic('confirmar', function () {
            return confirmar;
        });

        Alpine.magic('toast', function () {
            return toast;
        });

        // Para comparar su respuesta con la página, Livewire le pide a Alpine que prepare el HTML nuevo. Si una pieza con wire:key se
        // muda de bloque, ese HTML pasa por la página y se descarta: al limpiarlo, Alpine quería detener efectos que no había creado,
        // fallaba, y todo lo demás que llegó en esa respuesta se quedaba sin arrancar
        var prepara = Alpine.clone;
        Alpine.clone = function (viejo, nuevo) {
            prepara(viejo, nuevo);
            Alpine.walk(nuevo, function (pieza) {
                delete pieza._x_effects;
                delete pieza._x_cleanups;
                delete pieza._x_attributeCleanups;
            });
        };

        // Select2 sincronizado con Livewire ($wire.entangle) o con Alpine (x-model)
        Alpine.data('tramiteSelect', function (opciones) {
            opciones = opciones || {};

            return {
                valor: opciones.valor === undefined ? null : opciones.valor,

                init: function () {
                    var self = this;
                    var $select = $(this.$refs.select);
                    var $modal = $select.closest('.modal');

                    $select.select2({
                        placeholder: opciones.placeholder || 'Selecciona una opción',
                        allowClear: !!opciones.limpiar,
                        minimumResultsForSearch: opciones.buscar ? 0 : Infinity,
                        dropdownParent: $modal.length ? $modal : $(document.body),
                        language: idiomaSelect2
                    });

                    if (self.valor !== null && self.valor !== '') {
                        $select.val(self.valor).trigger('change.select2');
                    }

                    // Al quitar la selección con la "x", select2 abre la lista con el mismo clic y, si se despliega
                    // hacia arriba, el mouseup elige la opción que quedó debajo del cursor. Se evita esa apertura.
                    $select.on('select2:unselecting', function () {
                        $select.data('tramite-limpiando', true);
                    }).on('select2:opening', function (evento) {
                        if ($select.data('tramite-limpiando')) {
                            $select.removeData('tramite-limpiando');
                            evento.preventDefault();
                        }
                    });

                    $select.on('change', function () {
                        var actual = $select.val();
                        if (actual === '') {
                            actual = null;
                        }
                        if (!iguales(actual, self.valor)) {
                            self.valor = actual;
                        }
                        // Para reaccionar al instante en Alpine: x-on:seleccion="costo = $event.detail"
                        self.$dispatch('seleccion', actual);
                    });

                    this.$watch('valor', function (nuevo) {
                        var actual = $select.val() === '' ? null : $select.val();
                        if (!iguales(actual, nuevo === '' ? null : nuevo)) {
                            $select.val(nuevo).trigger('change.select2');
                        }
                    });
                },

                destroy: function () {
                    var $select = $(this.$refs.select);
                    if ($select.data('select2')) {
                        $select.select2('destroy');
                    }
                }
            };
        });

        // Filtro de tablas en el navegador: responde al instante, sin peticiones al servidor.
        //   x-data="tramiteFiltro({ filas: $wire.entangle('expedientes'), campos: ['codigo', 'nombre'], filtros: { estado: null } })"
        //   <div wire:ignore> <input x-model="texto"> <x-tramite.select x-model="filtros.estado">
        //     <template x-for="fila in filtradas" :key="fila.codigo"> ... </template> </div>
        Alpine.data('tramiteFiltro', function (opciones) {
            opciones = opciones || {};

            var normalizar = function (texto) {
                return (texto === null || texto === undefined ? '' : String(texto))
                    .normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
            };

            return {
                texto: '',
                filtros: opciones.filtros || {},
                filas: opciones.filas || [],
                campos: opciones.campos || [],
                catalogos: opciones.catalogos || {},

                coincide: function (fila) {
                    var self = this;
                    var buscado = normalizar(this.texto);
                    var pasaTexto = !buscado || this.campos.some(function (campo) {
                        return normalizar(fila[campo]).indexOf(buscado) !== -1;
                    });
                    var pasaFiltros = Object.keys(this.filtros).every(function (campo) {
                        var valor = self.filtros[campo];
                        return valor === null || valor === '' || String(fila[campo]) === String(valor);
                    });
                    return pasaTexto && pasaFiltros;
                },

                get filtradas() {
                    var self = this;
                    return (this.filas || []).filter(function (fila) {
                        return self.coincide(fila);
                    });
                },

                contar: function (campo, valor) {
                    return (this.filas || []).filter(function (fila) {
                        return String(fila[campo]) === String(valor);
                    }).length;
                },

                get hayFiltros() {
                    var self = this;
                    return !!this.texto || Object.keys(this.filtros).some(function (campo) {
                        return self.filtros[campo] !== null && self.filtros[campo] !== '';
                    });
                },

                alternar: function (campo, valor) {
                    this.filtros[campo] = this.filtros[campo] === valor ? null : valor;
                },

                limpiar: function () {
                    var self = this;
                    this.texto = '';
                    Object.keys(this.filtros).forEach(function (campo) {
                        self.filtros[campo] = null;
                    });
                }
            };
        });

        // Cuadro de deuda (personal/cuadro-deuda): suma los saldos mientras se escriben, sin ir al servidor. Los campos
        // son wire:model.defer y Livewire los envía al pulsar un botón; el servidor vuelve a pintar el total entonces.
        // Lee los montos como CuadroDeuda::monto: "1,068.00", "450,5" o "S/ 450"; uno mal escrito no suma.
        //   <div x-data="tramiteCuadro" x-on:input="sumar"> ... <input data-saldo> ... <strong x-ref="total"> </div>
        Alpine.data('tramiteCuadro', function () {
            var monto = function (valor) {
                var texto = String(valor || '').trim().replace(/^S\/\s*/i, '').replace(/\s+/g, '');
                if (texto === '') {
                    return 0;
                }
                texto = texto.indexOf('.') !== -1 ? texto.replace(/,/g, '') : texto.replace(/,/g, '.');
                return /^\d{1,6}(\.\d{1,2})?$/.test(texto) ? Math.round(parseFloat(texto) * 100) : 0;
            };

            return {
                sumar: function () {
                    var centimos = 0;
                    this.$root.querySelectorAll('[data-saldo]').forEach(function (campo) {
                        centimos += monto(campo.value);
                    });
                    this.$refs.total.textContent = 'S/ ' + (centimos / 100).toLocaleString('en-US', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                }
            };
        });

        // Formulario normal (sin Livewire): deshabilita el botón de envío y muestra la carga
        Alpine.data('tramiteFormulario', function () {
            return {
                enviando: false,
                enviar: function (evento) {
                    if (this.enviando) {
                        evento.preventDefault();
                        return;
                    }
                    this.enviando = true;
                }
            };
        });

        // Rango de fechas con flatpickr. Muestra el rango que tiene Livewire y, al elegir otro, llama a una acción
        // con las dos fechas en Y-m-d. Si el servidor no lo acepta, el campo se queda con lo elegido y el error, debajo.
        //   <div class="tramite-buscar fechas {con-error}">
        //       <div wire:ignore x-data="tramiteRangoFechas({ desde: $wire.entangle('desde'), hasta: $wire.entangle('hasta'), accion: 'elegirRango' })">
        //           <input id="…" x-ref="input" type="text" class="form-control" readonly>
        //       </div>
        //   </div>
        // Para abrirlo desde el servidor: $this->dispatchBrowserEvent('tramite-rango-abrir');
        Alpine.data('tramiteRangoFechas', function (opciones) {
            var dia = function (texto) {
                var partes = String(texto).split('-').map(Number);
                return new Date(partes[0], partes[1] - 1, partes[2]);
            };

            return {
                desde: opciones.desde,
                hasta: opciones.hasta,
                calendario: null,

                init: function () {
                    var self = this;
                    var campo = this.$el.closest('.tramite-buscar');

                    this.calendario = flatpickr(this.$refs.input, {
                        mode: 'range',
                        dateFormat: 'd/m/Y',
                        disableMobile: true,
                        locale: idiomaFlatpickr,
                        defaultDate: [dia(this.desde), dia(this.hasta)],
                        onClose: function (fechas, texto, instancia) {
                            // Eligió solo una: queda como estaba
                            if (fechas.length !== 2) {
                                self.sincronizar();
                                return;
                            }
                            var desde = instancia.formatDate(fechas[0], 'Y-m-d');
                            var hasta = instancia.formatDate(fechas[1], 'Y-m-d');
                            // Volver al rango de antes también quita el error del que no sirvió
                            if (desde === self.desde && hasta === self.hasta && !(campo && campo.classList.contains('con-error'))) {
                                return;
                            }
                            self.$wire.call(opciones.accion, desde, hasta);
                        }
                    });

                    this.$watch('desde', function () { self.sincronizar(); });
                    this.$watch('hasta', function () { self.sincronizar(); });

                    this.abrir = function () { self.calendario.open(); };
                    window.addEventListener('tramite-rango-abrir', this.abrir);
                },

                sincronizar: function () {
                    this.calendario.setDate([dia(this.desde), dia(this.hasta)], false);
                },

                destroy: function () {
                    window.removeEventListener('tramite-rango-abrir', this.abrir);
                    if (this.calendario) {
                        this.calendario.destroy();
                    }
                }
            };
        });
    });

    // ---------- Livewire 2 ----------

    document.addEventListener('livewire:load', function () {
        Livewire.hook('message.sent', function () {
            iniciarCarga();
        });

        Livewire.hook('message.failed', function () {
            terminarCarga();
        });

        Livewire.hook('message.processed', function (message, component) {
            terminarCarga();

            // Metronic: menús y tooltips nuevos que haya traído la respuesta
            KTMenu.createInstances();
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                bootstrap.Tooltip.getOrCreateInstance(el);
            });

            // Si una acción terminó con errores de validación: aviso y foco en el primer campo
            var llamoAccion = (message.updateQueue || []).some(function (u) {
                return u.type === 'callMethod' && u.payload.method.charAt(0) !== '$';
            });
            var errores = message.response && message.response.serverMemo && message.response.serverMemo.errors;
            if (llamoAccion && errores && Object.keys(errores).length) {
                toast('warning', 'Revisa los campos marcados en rojo.');
                var campo = component.el.querySelector('.is-invalid, .es-invalido .select2-selection');
                if (campo) {
                    campo.focus({ preventScroll: true });
                    campo.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });

        if (typeof Livewire.onError === 'function') {
            Livewire.onError(function (mensaje, estado) {
                terminarCarga();
                if (estado === 419) {
                    toast('warning', 'Tu sesión expiró. Recarga la página para continuar.');
                    return false;
                }
                if (!config.debug) {
                    toast('error', 'Ocurrió un problema al procesar la solicitud. Intenta nuevamente.');
                    return false;
                }
            });
        }
    });

    window.addEventListener('toast', function (e) {
        toast(e.detail.tipo, e.detail.mensaje, e.detail.titulo);
    });

    window.addEventListener('modal', function (e) {
        modal(e.detail.id, e.detail.accion);
    });

    // Toast que viene de la sesión (redirecciones)
    document.addEventListener('DOMContentLoaded', function () {
        if (config.toast) {
            toast(config.toast.tipo, config.toast.mensaje, config.toast.titulo);
        }
    });

    window.tramite = {
        toast: toast,
        confirmar: confirmar,
        modal: modal
    };
})();
