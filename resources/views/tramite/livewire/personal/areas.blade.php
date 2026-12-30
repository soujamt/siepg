{{--
    Personal por área (App\Http\Livewire\Tramite\Personal\Areas): una tarjeta por área con lo que hace, con qué número sigue y su gente;
    antes de Administración, la de Dirección. Lo que se cambia se abre en su mismo sitio ($editando), sin una ventana encima. Agregar a
    alguien y cargar la firma del responsable son otras páginas.
--}}
@php
    use App\Models\Tramite\Area;
    use App\Services\Tramite\Equipo;

    $hace = [
        Area::SECRETARIA => 'Recibe las solicitudes, genera las constancias, las lleva a firmar y las entrega.',
        Area::COORDINACION => 'Hace la revisión académica y, después de Contabilidad, el informe para Dirección.',
        Area::CONTABILIDAD => 'Revisa los pagos: sin deuda, sigue al informe; con deuda, espera a que el estudiante pague.',
        Area::ADMINISTRACION => 'Configura las constancias y el personal, carga las firmas y ve los reportes. No atiende expedientes.',
    ];
    // Dirección va después de las áreas que atienden
    $ultima = $areas->last(fn (Area $area) => $area->codigo !== Area::ADMINISTRACION)?->id_tramite_area;
@endphp
<div class="d-grid gap-6 gap-xl-8">
    @foreach ($areas as $area)
        @php
            $id = $area->id_tramite_area;
            $personas = $equipos[$id];
            $numeracion = $numeraciones[$id] ?? null;
            $actual = $personas->firstWhere('responsable', true);
            $areaSiepg = $area->areaAdministrativo ? Equipo::areaDeSiepg($area->areaAdministrativo->area_administrativo) : null;
        @endphp
        <section class="card tramite-area" aria-labelledby="area-{{ $area->codigo }}" wire:key="area-{{ $id }}">
            <div class="card-body">
                <div class="de-que">
                    <h2 id="area-{{ $area->codigo }}">{{ $area->nombre }}</h2>
                    <p>{{ $hace[$area->codigo] ?? '' }}</p>
                    @if ($numeracion)
                        @php($que = $area->codigo === Area::SECRETARIA ? 'Próxima constancia' : 'Próximo informe')
                        <div class="tramite-numero">
                            @if ($editando === 'numero' && $idArea === $id)
                                <form class="tramite-en-sitio" wire:submit.prevent="guardarNumeracion" wire:key="numero-{{ $id }}-edita" novalidate>
                                    <x-tramite.campo :label="$que" campo="siguienteNumero" :para="'numero-' . $id" requerido class="mb-0" ayuda="Para continuar la que llevaban en Word. Después sigue sola, de uno en uno.">
                                        <div class="input-group">
                                            <x-tramite.input :id="'numero-' . $id" class="cifra" wire:model.defer="siguienteNumero" inputmode="numeric" autocomplete="off" :maxlength="$area->codigo === Area::SECRETARIA ? 5 : 4" :aria-describedby="'numero-' . $id . '-ayuda'" />
                                            @if ($numeracion['resto'] !== '')
                                                <span class="input-group-text">{{ $numeracion['resto'] }}</span>
                                            @endif
                                        </div>
                                    </x-tramite.campo>
                                    <div class="tramite-acciones">
                                        <x-tramite.boton color="light" tamano="sm" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
                                        <x-tramite.boton type="submit" tamano="sm" icono="check" target="guardarNumeracion" cargando="Guardando…">Guardar</x-tramite.boton>
                                    </div>
                                </form>
                            @else
                                <div data-lee wire:key="numero-{{ $id }}-lee">
                                    <span>{{ $que }}</span><b>N° {{ $numeracion['numero'] }}{{ $numeracion['resto'] }}</b>
                                    @if ($numeracion['nota'])
                                        <small>{{ $numeracion['nota'] }}</small>
                                    @endif
                                    <x-tramite.boton color="light" tamano="sm" icono="pencil" :id="'cambiar-numero-' . $id" wire:click="editarNumeracion({{ $id }})" cargando="Un momento…"
                                        :aria-label="'Cambiar: ' . mb_strtolower($que) . ' de ' . $area->nombre">Cambiar</x-tramite.boton>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="quienes">
                    <div class="cuantas"><span><b>{{ $personas->count() }} {{ $personas->count() === 1 ? 'persona' : 'personas' }}</b></span>
                        <x-tramite.enlace :id="'agregar-' . $id" :href="route('tramite.personal.areas.agregar', ['area' => $area->codigo])" color="light-primary" tamano="sm" icono="user-plus" :aria-label="'Agregar persona a ' . $area->nombre">Agregar persona</x-tramite.enlace></div>
                    @if ($personas->isEmpty())
                        <div class="tramite-nada sin-nadie"><p class="titulo">Aún no hay nadie en esta área</p>
                            @if ($area->codigo !== Area::ADMINISTRACION)
                                <p>Las solicitudes quedarían esperando en su etapa.</p>
                            @endif
                        </div>
                    @else
                        <ul class="tramite-personas">
                            @foreach ($personas as $persona)
                                @include('tramite.livewire.personal.areas-persona')
                            @endforeach
                        </ul>
                        @if ($area->puedeTenerResponsable() && ! $actual)
                            <p class="tramite-ojo sin-responsable"><x-tramite.icon name="alert-triangle" /><span><b>Falta el responsable.</b> Es quien firma los informes del área: edita a una persona y márcala como responsable.</span></p>
                        @endif
                    @endif
                    <p class="nota">
                        @if ($areaSiepg)
                            Quienes trabajan en {{ str_starts_with($areaSiepg, 'Área') ? 'el ' : '' }}{{ $areaSiepg }} según SIEPG entran sin agregarlos: eso se cambia en Gestión de trabajadores.
                        @else
                            Solo pertenecen quienes agregues aquí.
                        @endif
                    </p>
                </div>
            </div>
        </section>
        @if ($id === $ultima)
            @include('tramite.livewire.personal.areas-direccion')
        @endif
    @endforeach
</div>
