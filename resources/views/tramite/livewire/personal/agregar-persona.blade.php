{{--
    Agregar persona (App\Http\Livewire\Tramite\Personal\AgregarPersona): a qué área, quién y qué hace; al lado, lo que podrá hacer.
    Todo lo dibuja Livewire: cambia al elegir y, con el cargo, al dejar de escribir.
--}}
<div class="tramite-editor">
    <div class="card tramite-tramos">
        <section class="card-body">
            <h2 id="tramo-area"><span aria-hidden="true">1</span>¿A qué área?</h2>
            <div class="tramite-opciones" role="group" aria-labelledby="tramo-area">
                @foreach ($areas as $area)
                    @php($cuantas = $equipos[$area->codigo]->count())
                    <button type="button" class="tramite-opcion fila" wire:key="opcion-{{ $area->codigo }}" wire:click="elegirArea('{{ $area->codigo }}')"
                        aria-pressed="{{ $area->codigo === $elegida?->codigo ? 'true' : 'false' }}">
                        <x-tramite.icon :name="$area->icono()" class="fs-2 text-gray-700" /><span><span class="nombre d-block">{{ $area->nombre }}</span><span class="detalle">{{ $cuantas }} {{ $cuantas === 1 ? 'persona' : 'personas' }}</span></span><span class="marca" aria-hidden="true"><x-tramite.icon name="check" /></span></button>
                @endforeach
            </div>
            <x-tramite.error campo="area" class="is-invalid mt-3 mb-0" tabindex="-1" />
        </section>

        <section class="card-body">
            <h2><span aria-hidden="true">2</span><label for="agregar-buscar">¿Quién?</label></h2>
            <div class="tramite-buscar w-100"><x-tramite.icon name="search" />
                <input id="agregar-buscar" type="search" @class(['form-control', 'is-invalid' => $errors->has('idUsuario')]) wire:model.debounce.350ms="buscar" placeholder="Nombre, correo o DNI" autocomplete="off"
                    aria-describedby="agregar-ayuda{{ $errors->has('idUsuario') ? ' idusuario-error' : '' }}"></div>
            <x-tramite.error campo="idUsuario" class="mt-3 mb-0" />
            @if ($resultados !== null && $resultados->isEmpty())
                <div class="tramite-nada" wire:key="nadie"><p class="titulo">Nadie coincide</p><p>Si no tiene usuario en SIEPG, primero hay que crearlo allí.</p></div>
            @elseif ($resultados !== null)
                <ul class="tramite-personas se-elige" wire:key="resultados">
                    @foreach ($resultados as $resultado)
                        <li wire:key="resultado-{{ $resultado['id'] }}">
                            <button type="button" class="tramite-persona" wire:click="elegirPersona({{ $resultado['id'] }})" aria-pressed="{{ $persona && $persona['id'] === $resultado['id'] ? 'true' : 'false' }}" @disabled($elegida && isset($resultado['en'][$elegida->codigo]))>
                                <span class="tramite-iniciales" aria-hidden="true">{{ $resultado['iniciales'] }}</span>
                                <span class="que"><span class="nombre">{{ $resultado['nombre'] }}@foreach ($resultado['en'] as $enArea)<x-tramite.badge><span><span class="d-none d-sm-inline">Ya está en </span>{{ $enArea }}</span></x-tramite.badge>@endforeach</span><span class="detalle">{{ $resultado['perfil'] }} · {{ $resultado['correo'] }}</span></span>
                                <span class="marca" aria-hidden="true"><x-tramite.icon name="check" /></span></button>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="form-text m-0 {{ $resultados === null ? 'mt-3' : '' }}" id="agregar-ayuda">@if ($mas)Y {{ $mas }} más: escribe algo más para encontrar a quien buscas. @endif Son los usuarios activos de SIEPG que tienen un trabajador asignado.</p>
            <p class="visually-hidden" role="status">{{ $resultados === null ? '' : ($resultados->isEmpty() ? 'Nadie coincide' : ($resultados->count() + $mas) . ($resultados->count() + $mas === 1 ? ' persona coincide' : ' personas coinciden')) }}</p>
        </section>

        <section class="card-body">
            <h2><span aria-hidden="true">3</span>¿Qué hace en el área?</h2>
            <x-tramite.campo label="Cargo" campo="cargo" para="agregar-cargo" opcional class="mb-0"
                :ayuda="$elegida && ! $elegida->puedeTenerResponsable() ? 'Para reconocer a la persona en la lista del área.' : 'Así figura en lo que registre. Si lo dejas vacío, figura el nombre del área.'">
                <x-tramite.input id="agregar-cargo" wire:model.debounce.500ms="cargo" maxlength="150" autocomplete="off" list="agregar-cargos" aria-describedby="agregar-cargo-ayuda" />
            </x-tramite.campo>
            <datalist id="agregar-cargos">
                @foreach ($sugeridos as $sugerido)
                    <option value="{{ $sugerido }}"></option>
                @endforeach
            </datalist>
            @if ($elegida?->puedeTenerResponsable())
                <div class="mt-3" wire:key="responsable-{{ $elegida->codigo }}">
                    <x-tramite.casilla al-borde wire:model="responsable" :dato="'Firma los informes, aunque los genere otra persona. ' . ($responsableActual ? 'Ahora firma ' . $responsableActual . '.' : 'Ahora no hay nadie.')">Es responsable del área</x-tramite.casilla>
                    @if ($responsable && $responsableActual)
                        <p class="tramite-ojo m-0 pt-3"><x-tramite.icon name="alert-triangle" /><span>{{ $responsableActual }} dejará de ser responsable, y los informes llevarán el nombre{{ $conFirma ? ' y la firma' : '' }} de {{ $persona['nombre'] ?? 'quien agregues' }}.{{ $conFirma ? '' : ' Se firman a mano hasta que cargues su firma.' }}</span></p>
                    @endif
                </div>
            @endif
        </section>
    </div>

    <div>
        <section class="card tramite-seccion tramite-fija" aria-labelledby="resumen-agregar">
            <div class="card-body">
                <h2 class="visually-hidden" id="resumen-agregar">Resumen</h2>
                <div class="tramite-persona"><span class="tramite-iniciales" aria-hidden="true">{{ $persona['iniciales'] ?? '?' }}</span>
                    <div class="que"><div class="nombre">{{ $persona['nombre'] ?? 'Falta elegir a la persona' }}</div><div class="detalle">{{ trim($cargo) !== '' ? trim($cargo) : 'Sin cargo' }}</div></div></div>
                @if ($elegida)
                    <h3 class="tramite-subtitulo-seccion mt-6">En {{ $elegida->nombre }} podrá</h3>
                    <ul class="tramite-lista">
                        @foreach ($podra as $linea)
                            <li><x-tramite.icon name="check" /><span>{{ $linea }}</span></li>
                        @endforeach
                        @if ($responsable && $elegida->puedeTenerResponsable())
                            <li><x-tramite.icon name="check" /><span>Firmar los informes del área, como responsable</span></li>
                        @endif
                    </ul>
                    <p class="tramite-nota-pie">Entra con su mismo correo y contraseña de SIEPG. {{ $tambienEn->isEmpty() ? 'No verá las bandejas de las otras áreas.' : 'Sigue también en ' . \App\Services\Tramite\Texto::enumerar($tambienEn) . ': verá lo de todas sus áreas.' }}</p>
                @else
                    <p class="tramite-nota-pie">Elige el área para ver qué podrá hacer. Entra con su mismo correo y contraseña de SIEPG.</p>
                @endif
                <div class="d-grid gap-2 mt-6">
                    <x-tramite.boton icono="user-plus" wire:click="guardar" cargando="Agregando…">Agregar persona</x-tramite.boton>
                    <x-tramite.enlace :href="route('tramite.personal.areas')">Cancelar</x-tramite.enlace>
                </div>
            </div>
        </section>
    </div>
</div>
