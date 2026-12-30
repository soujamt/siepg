/*
 * Un archivo que se sube: los PDF que adjunta el estudiante (x-tramite.archivo) y la firma del responsable (subir-firma). Mientras sube,
 * todo pasa aquí, en el navegador. Si sirve o no, y por qué, lo dice el servidor (Estudiante\AdjuntaPdf y Personal\SubirFirma).
 *
 *   tramiteArchivo(campo, nombres)   una fila: elegir, arrastrar el archivo encima, el avance, «Cancelar» y a dónde vuelve el foco.
 *   $store.subidas                   lo que está subiendo en la página, para la cuenta de lo que falta y el botón «Continuar».
 *
 * Livewire 2 no sabe cancelar una subida ni se entera de que se cortó la conexión: la fila se quedaría «Subiendo» para siempre. Por
 * eso el archivo lo envía esta versión de su makeRequest, que hace lo mismo y además guarda la petición y escucha sus errores.
 *
 * Se carga antes de Alpine.
 */
(() => {
    'use strict';

    const enviando = new Map();     // componente y campo => la petición que lo está subiendo; null cuando ya llegó al servidor
    const cancelados = new Set();   // los que se cancelaron antes de que empezaran a subir
    const cortados = new Set();     // los que no llegaron al servidor
    const clave = (componente, campo) => `${componente.id}:${campo}`;

    // ---------- El envío ----------

    /** Termina la subida sin archivo; Livewire se lo dice a la fila con «livewire-upload-error». */
    function abandona(componente, campo) {
        enviando.delete(clave(componente, campo));
        if (componente.uploadManager.uploadBag.first(campo)) componente.uploadManager.markUploadErrored(campo);
    }

    function corta(componente, campo) {
        cortados.add(clave(componente, campo));
        abandona(componente, campo);
    }

    function prepara(componente) {
        const subidas = componente.uploadManager;
        if (subidas.delTramite) return;
        subidas.delTramite = true;

        subidas.makeRequest = (campo, datos, metodo, url, cabeceras, rutas) => {
            const cual = clave(componente, campo);
            if (cancelados.delete(cual)) return abandona(componente, campo);

            const peticion = new XMLHttpRequest();
            peticion.open(metodo, url);
            Object.entries(cabeceras).forEach(([nombre, valor]) => peticion.setRequestHeader(nombre, valor));
            peticion.upload.addEventListener('progress', (e) => {
                const subida = subidas.uploadBag.first(campo);
                if (subida) subida.progressCallback(e);
            });
            peticion.addEventListener('load', () => {
                enviando.set(cual, null);
                const { multiple } = subidas.uploadBag.first(campo);
                if (Math.floor(peticion.status / 100) === 2) {
                    componente.call('finishUpload', campo, rutas(peticion.response && JSON.parse(peticion.response)), multiple);
                } else {
                    componente.call('uploadErrored', campo, peticion.status === 422 ? peticion.response : null, multiple);
                }
            });
            peticion.addEventListener('error', () => corta(componente, campo));
            peticion.addEventListener('abort', () => abandona(componente, campo));
            enviando.set(cual, peticion);
            peticion.send(datos);
        };
    }

    function cancela(componente, campo) {
        const cual = clave(componente, campo);
        if (!enviando.has(cual)) cancelados.add(cual); else if (enviando.get(cual)) enviando.get(cual).abort();
    }

    // Sin conexión, tampoco llega el aviso de que se va a subir o de que terminó de subir
    document.addEventListener('livewire:load', () => {
        window.Livewire.hook('message.failed', (mensaje, componente) => {
            const { bag } = componente.uploadManager.uploadBag;
            Object.keys(bag).forEach((campo) => { if (bag[campo].length && !enviando.get(clave(componente, campo))) corta(componente, campo); });
        });
    });

    // ---------- Un archivo que se suelta fuera de su fila ----------

    // El navegador lo abriría en lugar de la solicitud
    ['dragover', 'drop'].forEach((evento) => document.addEventListener(evento, (e) => {
        if (document.querySelector('[data-adjunto]') && e.dataTransfer && [...e.dataTransfer.types].includes('Files')) e.preventDefault();
    }));

    // ---------- La fila ----------

    const enumera = (cosas) => (cosas.length > 1 ? `${cosas.slice(0, -1).join(', ')} y ${cosas[cosas.length - 1]}` : cosas[0] || '');

    document.addEventListener('alpine:init', () => {
        const { Alpine } = window;

        Alpine.store('subidas', {
            lista: {},   // campo => { el: 'el récord académico', tu: 'tu récord académico' }
            get hay() { return Object.keys(this.lista).length > 0; },
            get cuenta() {
                const nombres = Object.values(this.lista).map((n) => n.el);
                return `${enumera(nombres)} ${nombres.length > 1 ? 'están' : 'está'} subiendo`;
            },
            get espera() {
                const nombres = Object.values(this.lista).map((n) => n.tu);
                return `Espera a que ${nombres.length > 1 ? 'terminen' : 'termine'} de subir ${enumera(nombres)}.`;
            },
            agrega(campo, nombres) { this.lista[campo] = nombres; },
            quita(campo) { delete this.lista[campo]; },
        });

        Alpine.data('tramiteArchivo', (campo, nombres) => {
            let componente = null;   // el de Livewire; al usarse por primera vez, porque Alpine empieza antes

            return {
                subiendo: false,
                progreso: 0,
                archivo: '',
                cancelando: false,
                fallo: false,

                // Los botones los dibuja el servidor y no llevan Alpine: por eso se escucha aquí
                elegir(e) {
                    if (e.target.closest('[data-elegir]')) this.$refs.entrada.click();
                },
                arrastra(encima) {
                    const fila = this.$root.querySelector('.tramite-doc.falta:not(.sube)');
                    if (fila) fila.classList.toggle('arrastrando', encima);
                },
                suelta(e) {
                    this.arrastra(false);
                    if (this.subiendo || !e.dataTransfer.files.length) return;
                    this.$refs.entrada.files = e.dataTransfer.files;
                    this.$refs.entrada.dispatchEvent(new Event('change', { bubbles: true }));
                },

                empieza() {
                    componente = window.Livewire.components.findComponent(this.$root.closest('[wire\\:id]').getAttribute('wire:id'));
                    prepara(componente);
                    enviando.delete(clave(componente, campo));
                    cancelados.delete(clave(componente, campo));
                    this.archivo = this.$refs.entrada.files[0].name;
                    this.progreso = 0;
                    this.fallo = false;
                    this.subiendo = true;
                    Alpine.store('subidas').agrega(campo, nombres);
                },
                avanza(progreso) {
                    this.progreso = progreso;
                },
                termina(sinArchivo = false) {
                    this.fallo = sinArchivo && cortados.delete(clave(componente, campo));
                    this.subiendo = false;
                    this.cancelando = false;
                    Alpine.store('subidas').quita(campo);
                    // El botón que tenía el foco ya no se ve: vuelve a la fila, salvo que la persona ya esté en otra cosa
                    this.$nextTick(() => requestAnimationFrame(() => {
                        const boton = this.$root && this.$root.querySelector('button[data-elegir]');
                        if (boton && (!document.activeElement || document.activeElement === document.body)) boton.focus({ preventScroll: true });
                    }));
                },
                cancelar() {
                    this.cancelando = true;
                    cancela(componente, campo);
                },

                // Se fue a otro paso con el archivo a medias: no termina de subir a escondidas
                destroy() {
                    if (!this.subiendo) return;
                    Alpine.store('subidas').quita(campo);
                    cancela(componente, campo);
                },
            };
        });
    });
})();
