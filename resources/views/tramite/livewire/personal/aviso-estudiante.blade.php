{{-- Lo último que hizo el estudiante (su corrección o su aviso de pago), citado en "Te toca". Usa $avisoDelEstudiante. --}}
@if ($avisoDelEstudiante)
    <div class="tramite-cita">
        {{ $avisoDelEstudiante->descripcion }}
        <div class="fs-7 tramite-sub mt-2">{{ \App\Services\Tramite\Texto::titulo($avisoDelEstudiante->actor) }} · {{ $avisoDelEstudiante->created_at->format('d/m/Y H:i') }}</div>
    </div>
@endif
