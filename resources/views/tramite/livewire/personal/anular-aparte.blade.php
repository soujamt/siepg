{{-- Anular y, si es una cuenta nueva sin comprobar, cerrarla: aparte de los pasos de la ruta, al pie del historial. Usa $expediente y $formulario. --}}
@if (! in_array($formulario, ['anular', 'corregir-datos', 'cerrar-cuenta'], true) && Gate::allows('anular', $expediente))
    <div class="tramite-aparte" wire:key="anular-aparte">Si el trámite no debe continuar, puedes anularlo. Pide el motivo, que le llega por correo a quien lo solicitó.<br>
        <x-tramite.boton color="light-danger" tamano="sm" icono="ban" wire:click="abrir('anular')">Anular expediente</x-tramite.boton></div>
    @can('cerrarCuenta', $expediente)
        <div class="tramite-aparte" wire:key="cerrar-aparte">¿El récord es de otra persona? Cierra la cuenta: la solicitud se anula y el {{ \App\Services\Tramite\Identidad::nombre($expediente->persona) }} queda libre para quien le corresponde.<br>
            <x-tramite.boton color="light-danger" tamano="sm" icono="user-x" wire:click="abrir('cerrar-cuenta')">Cerrar la cuenta</x-tramite.boton></div>
    @endcan
@endif
