{{--
    Los datos de una cuenta nueva como están en su récord. Lo que escribió la persona se ve debajo de cada uno en cuanto se cambia.
    De quien ya tenía sus datos en SIEPG solo se corrige el programa que agregó.
--}}
@php
    use App\Services\Tramite\Identidad;
    use App\Services\Tramite\ProgramasDeLaEscuela;

    $nueva = $cuentaNueva->esNueva();
    $escribio = $cuentaNueva->escribio();
    $ingresos = ProgramasDeLaEscuela::ingresos();
@endphp
<x-tramite.alerta etiqueta="form" tono="turno" icono="edit" :titulo="'Corrige ' . ($nueva ? 'los datos' : 'el programa') . ' de ' . $corto"
    :texto="$nueva ? 'Escríbelos como están en su récord académico.' : 'Escríbelo como está en su récord académico.'" wire:key="{{ $clave }}" wire:submit.prevent="enviar">
    <x-slot name="cuerpo">
        <div class="tramite-alerta-columnas con-lado">
            <div><div class="row g-5">
                @if ($nueva)
                    <x-tramite.cuenta.dato class="col-sm-6" id="paterno" etiqueta="Apellido paterno" :ahora="$cuenta['paterno'] ?? ''" :escribio="$escribio['paterno']" maxlength="100" />
                    <x-tramite.cuenta.dato class="col-sm-6" id="materno" etiqueta="Apellido materno" :ahora="$cuenta['materno'] ?? ''" :escribio="$escribio['materno']" maxlength="100"
                        :ayuda="$escribio['materno'] === '' ? 'Dijo que tiene un solo apellido.' : null" />
                    <x-tramite.cuenta.dato class="col-sm-6" id="nombres" etiqueta="Nombres" :ahora="$cuenta['nombres'] ?? ''" :escribio="$escribio['nombres']" maxlength="100" />
                    <x-tramite.cuenta.dato class="col-sm-6" id="numero" :etiqueta="Identidad::tipo($expediente->persona)" :ahora="$cuenta['numero'] ?? ''" :escribio="$escribio['numero']" maxlength="15" inputmode="numeric" />
                @endif
                <x-tramite.cuenta.dato class="col-sm-8" id="programa" etiqueta="Programa" :ahora="$cuenta['programa'] ?? ''" :escribio="$escribio['programa']" :decia="$escribio['programa_nombre']"
                    :ayuda="$escribio['programa'] === '' ? 'Escribió «' . $escribio['programa_nombre'] . '». Si no está en la lista, Administración lo agrega en SIEPG.' : null">
                    @if (($cuenta['programa'] ?? '') === '')
                        <option value="">Elígelo de la lista</option>
                    @endif
                    @foreach (ProgramasDeLaEscuela::nombres() as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </x-tramite.cuenta.dato>
                <x-tramite.cuenta.dato class="col-sm-4" id="ingreso" etiqueta="Ingresó en" :ahora="$cuenta['ingreso'] ?? ''" :escribio="$escribio['ingreso']" :decia="$ingresos[$escribio['ingreso']] ?? $escribio['ingreso']">
                    @foreach ($ingresos as $valor => $ingreso)
                        <option value="{{ $valor }}">{{ $ingreso }}</option>
                    @endforeach
                </x-tramite.cuenta.dato>
                <x-tramite.cuenta.dato class="col-sm-6" id="codigo" etiqueta="Código" :ahora="$cuenta['codigo'] ?? ''" :escribio="$escribio['codigo']" maxlength="15" />
            </div></div>
            <div>
                @include('tramite.livewire.personal.su-record', ['encabezado' => 'Copia los datos de aquí'])
                <h3 class="tramite-alerta-sub mt-7">Qué pasa al guardar</h3>
                <ul class="tramite-lista">
                    <li><x-tramite.icon name="certificate" /><span>Con estos datos salen su constancia y sus informes.</span></li>
                    <li><x-tramite.icon name="history" /><span>El historial guarda lo que decía antes y quién lo cambió.</span></li>
                    <li><x-tramite.icon name="circle-check" /><span>Después recibes la solicitud, como siempre.</span></li>
                </ul>
            </div>
        </div>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton type="submit" icono="device-floppy" target="enviar" cargando="Guardando…">Guardar los datos</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
