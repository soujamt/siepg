{{--
    Secretaría: generar una constancia que lleva un dato del récord académico (App\Services\Tramite\PlantillaConstancia::A_MANO). Al lado
    del campo, la frase tal como saldrá, que cambia mientras se escribe (tramite-expediente.js).
--}}
@php
    use App\Services\Tramite\PlantillaConstancia;
    use App\Services\Tramite\Texto;

    // «Su maestría tiene tres ciclos.» Si SIEPG no dice cuántos, se puede elegir cualquiera
    $estudia = $expediente->estudios()->programa;
    $susCiclos = $estudia?->duracion_ciclos
        ? 'Su ' . (str_starts_with(mb_strtoupper($estudia->programa), 'DOCTOR') ? 'doctorado' : 'maestría') . ' tiene ' . Texto::cuantos(count($ciclos), 'ciclo') . '.'
        : 'El que dice su récord académico.';
    // [título, por qué se pide, ayuda del campo]
    $dice = [
        'fecha_matricula' => filled($aMano['fecha_matricula'] ?? null)
            ? ['Comprueba la fecha y genera la constancia', 'Dice cuándo se matriculó. SIEPG ya la puso: compárala con el récord académico, que está en Documentos.', 'Viene de SIEPG. Cámbiala si el récord dice otra.']
            : ['Escribe la fecha de matrícula y genera la constancia', 'Dice cuándo se matriculó, y SIEPG no tiene esa fecha: tómala del récord académico, que está en Documentos.', 'La de su última matrícula, según el récord.'],
        'fecha_egreso' => ['Escribe la fecha de egreso y genera la constancia', 'Dice cuándo terminó sus estudios, y ese dato no está en SIEPG: tómalo del récord académico, que está en Documentos.', 'La del último semestre aprobado, según el récord.'],
        'ciclo' => ['Elige el ciclo y genera la constancia', 'Dice qué ciclo cursa, y ese dato no está en SIEPG: tómalo del récord académico, que está en Documentos.', $susCiclos],
    ];
    $unico = count($aManoCampos) === 1 ? $dice[$aManoCampos[0]] : ['Completa los datos y genera la constancia', 'Lleva datos que no están en SIEPG: tómalos del récord académico, que está en Documentos.'];
@endphp
<x-tramite.alerta etiqueta="form" tono="turno" icono="file-certificate" :titulo="$unico[0]" :texto="$unico[1]" wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        <div class="mb-6">@include('tramite.livewire.personal.favorables')</div>
        <div class="tramite-a-mano" data-a-mano-caja>
            <div class="d-grid gap-5 align-content-start">
                @foreach ($aManoCampos as $dato)
                    @php($error = $errors->first("aMano.{$dato}"))
                    <div data-a-mano-campo>
                        <label class="form-label fs-6 fw-semibold text-gray-900 required" for="a-mano-{{ $dato }}">{{ $dato === 'ciclo' ? 'Ciclo que cursa' : PlantillaConstancia::A_MANO[$dato][1] }}</label>
                        @if ($dato === 'ciclo')
                            <x-tramite.select id="a-mano-ciclo" wire:model.defer="aMano.ciclo" vacio="Elige el ciclo" required
                                data-a-mano="ciclo" data-a-mano-clave="ciclo" aria-describedby="a-mano-ciclo-error a-mano-ciclo-ayuda" :aria-invalid="$error ? 'true' : null">
                                @foreach ($ciclos as $ciclo)
                                    <option value="{{ $ciclo }}">{{ $ciclo }} ciclo</option>
                                @endforeach
                            </x-tramite.select>
                        @else
                            <input id="a-mano-{{ $dato }}" type="date" @class(['form-control cifra', 'is-invalid' => $error]) wire:model.defer="aMano.{{ $dato }}"
                                min="1990-01-01" max="{{ now()->toDateString() }}" required data-a-mano="fecha" data-a-mano-clave="{{ $dato }}" data-de-quien="{{ $corto }}"
                                aria-describedby="a-mano-{{ $dato }}-error a-mano-{{ $dato }}-ayuda" @if ($error) aria-invalid="true" @endif>
                        @endif
                        <div class="invalid-feedback" id="a-mano-{{ $dato }}-error" data-a-mano-error>{{ $error }}</div>
                        <div class="form-text" id="a-mano-{{ $dato }}-ayuda">{{ $dice[$dato][2] }}</div>
                    </div>
                @endforeach
            </div>
            <div class="tramite-asi-dira"><h3 class="tramite-alerta-sub">Así lo dirá la constancia</h3><p>{!! $frase !!}</p></div>
        </div>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light" icono="x" wire:click="cerrar">Cancelar</x-tramite.boton>
        <x-tramite.boton color="light-primary" icono="eye" wire:click="vistaPreviaConstancia" cargando="Armando…">Vista previa</x-tramite.boton>
        <x-tramite.boton-pregunta accion="enviar" revisa="comprobar" icono="file-certificate" cargando="Generando…" pregunta="¿Generar la constancia?"
            si="Sí, generar" data-principal>Generar constancia</x-tramite.boton-pregunta>
    </x-slot>
</x-tramite.alerta>
