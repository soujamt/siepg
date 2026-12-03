{{-- Reportes del módulo. El contenido es el componente tramite.personal.reportes; aquí va el gráfico por mes (ApexCharts). --}}
@extends('tramite.layouts.personal')

@php
    $menuActivo = 'reportes';
    $breadcrumb = ['Inicio' => route('tramite.personal.inicio'), 'Consultas' => null];
@endphp

@section('title', 'Reportes')
@section('titulo', 'Reportes')
@section('descripcion', 'Solicitudes registradas en el periodo y cómo están hoy: por mes, por tipo de constancia y por área que evalúa.')

@section('content')
    <livewire:tramite.personal.reportes />
@endsection

@push('scripts')
    <script>
        /*
         * Gráfico de columnas apiladas: por cada mes de registro, cuántas solicitudes están entregadas, en trámite o anuladas.
         * Recibe { categorias, series: [{ nombre, datos }] } con $wire.entangle('grafico') y se vuelve a dibujar
         * al cambiar los filtros o el modo claro/oscuro. Los colores salen de .tramite-reportes en tramite.css.
         */
        document.addEventListener('alpine:init', function () {
            Alpine.data('tramiteGraficoMensual', function (datos) {
                var grafico = null;
                var observador = null;

                return {
                    datos: datos,

                    get total() {
                        return (this.datos.series || []).reduce(function (suma, serie) {
                            return suma + serie.datos.reduce(function (a, b) { return a + b; }, 0);
                        }, 0);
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

                        // Esperar a que x-show muestre el contenedor, para que ApexCharts mida su ancho.
                        // El anterior se quita recién aquí: no parpadea y, si llegan dos cambios seguidos, queda uno solo.
                        this.$nextTick(function () {
                            if (grafico) {
                                grafico.destroy();
                                grafico = null;
                            }
                            if (self.total > 0) {
                                grafico = new ApexCharts(self.$refs.grafico, self.opciones());
                                grafico.render();
                            }
                        });
                    },

                    opciones: function () {
                        var estilos = getComputedStyle(this.$el);
                        var color = function (nombre) { return estilos.getPropertyValue(nombre).trim(); };
                        var oscuro = document.documentElement.getAttribute('data-bs-theme') === 'dark';
                        var copia = JSON.parse(JSON.stringify(this.datos));
                        var meses = copia.categorias.length;
                        var anchoMes = this.$refs.grafico.clientWidth / Math.max(meses, 1);
                        // Columnas de 24px como máximo, sin llenar el espacio de cada mes
                        var ancho = Math.max(6, Math.min(24, Math.floor(anchoMes * 0.55)));
                        // Si no caben todos los nombres de mes, se muestra uno de cada tantos; el tooltip siempre dice el mes
                        var conAnio = copia.categorias.some(function (mes) { return mes.length > 3; });
                        var salto = Math.max(1, Math.ceil((conAnio ? 64 : 36) / Math.max(anchoMes, 1)));
                        var texto = color('--tramite-grafico-texto');

                        return {
                            chart: {
                                type: 'bar',
                                stacked: true,
                                height: 320,
                                fontFamily: 'inherit',
                                background: 'transparent',
                                toolbar: { show: false },
                                zoom: { enabled: false },
                                animations: { enabled: false }
                            },
                            theme: { mode: oscuro ? 'dark' : 'light' },
                            series: copia.series.map(function (serie) {
                                return { name: serie.nombre, data: serie.datos };
                            }),
                            colors: [color('--tramite-serie-1'), color('--tramite-serie-2'), color('--tramite-serie-3')],
                            fill: { opacity: 1 },
                            plotOptions: {
                                bar: {
                                    columnWidth: ancho + 'px',
                                    borderRadius: 4,
                                    borderRadiusApplication: 'end',
                                    borderRadiusWhenStacked: 'last'
                                }
                            },
                            // Separación de 2px entre los tramos, del color de la tarjeta
                            stroke: { show: true, width: 2, colors: [color('--bs-card-bg') || color('--bs-body-bg')] },
                            dataLabels: { enabled: false },
                            legend: {
                                position: 'top',
                                horizontalAlign: 'left',
                                fontSize: '13px',
                                fontWeight: 500,
                                labels: { colors: texto },
                                markers: { size: 6, shape: 'square', offsetX: -2 },
                                itemMargin: { horizontal: 12, vertical: 4 }
                            },
                            grid: {
                                borderColor: color('--tramite-grafico-rejilla'),
                                strokeDashArray: 0,
                                xaxis: { lines: { show: false } },
                                yaxis: { lines: { show: true } },
                                padding: { left: 8, right: 8 }
                            },
                            xaxis: {
                                categories: copia.categorias.map(function (mes, i) { return i % salto === 0 ? mes : ''; }),
                                axisBorder: { show: true, color: color('--tramite-grafico-eje') },
                                axisTicks: { show: false },
                                labels: { rotate: 0, hideOverlappingLabels: false, style: { colors: texto, fontSize: '12px' } },
                                tooltip: { enabled: false }
                            },
                            yaxis: {
                                forceNiceScale: true,
                                min: 0,
                                labels: {
                                    style: { colors: texto, fontSize: '12px' },
                                    formatter: function (valor) { return Math.round(valor).toLocaleString('es-PE'); }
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
                                x: {
                                    formatter: function (valor, contexto) { return copia.categorias[contexto.dataPointIndex]; }
                                },
                                y: {
                                    formatter: function (valor) {
                                        return valor === 1 ? '1 solicitud' : valor.toLocaleString('es-PE') + ' solicitudes';
                                    }
                                }
                            }
                        };
                    }
                };
            });
        });
    </script>
@endpush
