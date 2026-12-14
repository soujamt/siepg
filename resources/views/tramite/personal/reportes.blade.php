{{-- Reportes del módulo. El contenido es el componente tramite.personal.reportes; aquí va el gráfico de constancias emitidas (ApexCharts). --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'reportes';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Consultas' => null];
@endphp

@section('title', 'Reportes')
@section('titulo', 'Reportes')
@section('descripcion', 'Las constancias emitidas cada mes y las solicitudes del periodo: cómo están hoy, por tipo de constancia y por área que evalúa.')

@section('content')
    <livewire:tramite.personal.reportes />
@endsection

@push('scripts')
    <script>
        /*
         * Gráfico de columnas apiladas: constancias emitidas cada mes, una serie por tipo de constancia.
         * Recibe { meses, series: [{ id, nombre, corto, tono, datos }] } con $wire.entangle('grafico') y se vuelve a
         * dibujar al cambiar los filtros o el modo claro/oscuro. Cada serie lleva el color de su constancia
         * (--t-solido de su .tono-*): al filtrar, la que queda conserva el suyo. Solo se escriben dos totales, el del
         * mes con más constancias y el del último mes; el resto está en el tooltip y en la tabla.
         */
        document.addEventListener('alpine:init', function () {
            var MESES = {
                Ene: 'Enero', Feb: 'Febrero', Mar: 'Marzo', Abr: 'Abril', May: 'Mayo', Jun: 'Junio',
                Jul: 'Julio', Ago: 'Agosto', Set: 'Setiembre', Oct: 'Octubre', Nov: 'Noviembre', Dic: 'Diciembre'
            };
            var suma = function (lista) { return lista.reduce(function (a, b) { return a + b; }, 0); };
            var cifra = function (n) { return Math.round(n).toLocaleString('es-PE'); };
            var escapar = function (texto) {
                return String(texto).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            };
            // "Ene 2031" → "Enero 2031"
            var mesLargo = function (mes) {
                var partes = mes.split(' ');
                return (MESES[partes[0]] || partes[0]) + (partes[1] ? ' ' + partes[1] : '');
            };
            // Paso "redondo" del eje (1, 2, 5, 10, 20, 50...) para unas cinco líneas
            var pasoEje = function (maximo) {
                var aproximado = Math.max(maximo, 1) / 5;
                var magnitud = Math.pow(10, Math.floor(Math.log10(aproximado)));
                var resto = aproximado / magnitud;
                var redondo = resto <= 1 ? 1 : resto <= 2 ? 2 : resto <= 5 ? 5 : 10;
                return Math.max(1, redondo * magnitud);
            };

            Alpine.data('tramiteGraficoEmitidas', function (datos) {
                var grafico = null;
                var observador = null;

                return {
                    datos: datos,

                    get total() {
                        return (this.datos.series || []).reduce(function (total, serie) { return total + suma(serie.datos); }, 0);
                    },

                    etiqueta: function () {
                        var series = this.datos.series || [];
                        var que = series.length === 1
                            ? ', solo la ' + series[0].nombre.toLowerCase()
                            : ', por tipo de constancia: ' + series.map(function (serie) { return serie.corto; }).join(', ');
                        return 'Gráfico de columnas apiladas: constancias emitidas por mes' + que + '. Los mismos datos están en la tabla de abajo.';
                    },

                    init: function () {
                        var self = this;

                        this.dibujar();
                        this.$watch('datos', function () { self.dibujar(); });

                        observador = new MutationObserver(function () { self.dibujar(); });
                        observador.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
                    },

                    destroy: function () {
                        observador && observador.disconnect();
                        grafico && grafico.destroy();
                    },

                    dibujar: function () {
                        var self = this;

                        // Esperar a que x-show muestre el contenedor, para que ApexCharts mida su ancho. El anterior se
                        // quita recién aquí, para que no parpadee. Cada gráfico va en un lienzo nuevo: ApexCharts dibuja
                        // sin esperar, y si llegan dos cambios seguidos el dibujo que aún no termina queda fuera de la página.
                        this.$nextTick(function () {
                            if (grafico) {
                                try { grafico.destroy(); } catch (e) { /* aún no terminaba de dibujarse */ }
                                grafico = null;
                            }
                            var lienzo = document.createElement('div');
                            self.$refs.grafico.replaceChildren(lienzo);
                            if (self.total > 0 && window.ApexCharts) {
                                grafico = new ApexCharts(lienzo, self.opciones());
                                grafico.render();
                            }
                        });
                    },

                    // El --t-solido de un .tono-*, leído de una muestra dentro del gráfico (cambia con el modo oscuro)
                    color: function (tono) {
                        var muestra = document.createElement('span');
                        muestra.className = tono;
                        this.$el.appendChild(muestra);
                        var valor = getComputedStyle(muestra).getPropertyValue('--t-solido').trim();
                        muestra.remove();
                        return valor || '#99A1B7';
                    },

                    // Una fila por constancia: la cifra, luego el nombre; la clave de color es una rayita
                    tooltip: function (i, series, colores, meses) {
                        var filas = series.map(function (serie, k) {
                            return '<div class="tramite-tip-fila"><span class="tramite-tip-clave" style="background-color:' + colores[k] + '"></span>' +
                                '<strong>' + cifra(serie.datos[i]) + '</strong><span>' + escapar(serie.corto) + '</span></div>';
                        }).join('');
                        var total = series.length > 1
                            ? '<div class="tramite-tip-total"><span class="tramite-tip-clave"></span><strong>' +
                                cifra(suma(series.map(function (serie) { return serie.datos[i]; }))) + '</strong><span>en total</span></div>'
                            : '';
                        return '<div class="tramite-tip"><div class="tramite-tip-mes">' + escapar(mesLargo(meses[i])) + '</div>' + filas + total + '</div>';
                    },

                    opciones: function () {
                        var self = this;
                        var estilos = getComputedStyle(this.$el);
                        var css = function (nombre) { return estilos.getPropertyValue(nombre).trim(); };
                        var oscuro = document.documentElement.getAttribute('data-bs-theme') === 'dark';
                        var copia = JSON.parse(JSON.stringify(this.datos));
                        var meses = copia.meses;
                        var series = copia.series;
                        var colores = series.map(function (serie) { return self.color(serie.tono); });
                        var texto = css('--tramite-grafico-texto');
                        var anchoMes = Math.max(this.$refs.grafico.clientWidth - 56, 120) / Math.max(meses.length, 1);
                        // Columnas de 24px como máximo, sin llenar el espacio de cada mes
                        var columna = Math.max(6, Math.min(24, Math.floor(anchoMes * 0.55)));
                        // Si no caben todos los nombres de mes, se muestra uno de cada tantos; el tooltip siempre dice el mes
                        var conAnio = meses.some(function (mes) { return mes.length > 3; });
                        var salto = Math.max(1, Math.ceil((conAnio ? 64 : 32) / anchoMes));
                        var totales = meses.map(function (mes, i) { return suma(series.map(function (serie) { return serie.datos[i]; })); });
                        var maximo = Math.max.apply(null, totales);
                        var pico = totales.indexOf(maximo);
                        var ultimo = totales.length - 1;
                        // Escala limpia, con aire arriba para el total del mes más alto
                        var paso = pasoEje(maximo * 1.15);
                        var tope = Math.ceil(maximo * 1.15 / paso) * paso;

                        return {
                            chart: {
                                type: 'bar',
                                stacked: true,
                                height: 340,
                                fontFamily: 'inherit',
                                background: 'transparent',
                                toolbar: { show: false },
                                zoom: { enabled: false },
                                animations: { enabled: false }
                            },
                            theme: { mode: oscuro ? 'dark' : 'light' },
                            series: series.map(function (serie) { return { name: serie.corto, data: serie.datos }; }),
                            colors: colores,
                            fill: { opacity: 1 },
                            plotOptions: {
                                bar: {
                                    columnWidth: columna + 'px',
                                    borderRadius: 4,
                                    borderRadiusApplication: 'end',
                                    borderRadiusWhenStacked: 'last',
                                    dataLabels: {
                                        total: {
                                            enabled: true,
                                            offsetY: -2,
                                            style: { color: css('--tramite-grafico-texto-fuerte'), fontSize: '12px', fontWeight: 700 },
                                            formatter: function (valor, contexto) {
                                                var i = contexto && contexto.dataPointIndex;
                                                return i === pico || i === ultimo ? cifra(valor) : '';
                                            }
                                        }
                                    }
                                }
                            },
                            // Separación de 2px entre los tramos, del color de la tarjeta
                            stroke: { show: true, width: 2, colors: [css('--bs-card-bg') || css('--bs-body-bg')] },
                            dataLabels: { enabled: false },
                            legend: {
                                show: series.length > 1,
                                showForSingleSeries: false,
                                position: 'top',
                                horizontalAlign: 'left',
                                fontSize: '13px',
                                fontWeight: 600,
                                labels: { colors: texto },
                                markers: { size: 6, shape: 'square', offsetX: -2 },
                                itemMargin: { horizontal: 12, vertical: 4 }
                            },
                            grid: {
                                borderColor: css('--tramite-grafico-rejilla'),
                                strokeDashArray: 0,
                                xaxis: { lines: { show: false } },
                                yaxis: { lines: { show: true } },
                                padding: { left: 8, right: 8 }
                            },
                            xaxis: {
                                categories: meses.map(function (mes, i) { return i % salto === 0 ? mes : ''; }),
                                axisBorder: { show: true, color: css('--tramite-grafico-eje') },
                                axisTicks: { show: false },
                                labels: { rotate: 0, hideOverlappingLabels: false, style: { colors: texto, fontSize: '12px' } },
                                tooltip: { enabled: false }
                            },
                            yaxis: {
                                min: 0,
                                max: tope,
                                tickAmount: Math.round(tope / paso),
                                forceNiceScale: false,
                                labels: {
                                    style: { colors: texto, fontSize: '12px' },
                                    formatter: function (valor) { return cifra(valor); }
                                }
                            },
                            states: {
                                hover: { filter: { type: 'lighten', value: 0.08 } },
                                active: { filter: { type: 'none' } }
                            },
                            tooltip: {
                                shared: true,
                                intersect: false,
                                theme: oscuro ? 'dark' : 'light',
                                custom: function (o) { return self.tooltip(o.dataPointIndex, series, colores, meses); }
                            }
                        };
                    }
                };
            });
        });
    </script>
@endpush
