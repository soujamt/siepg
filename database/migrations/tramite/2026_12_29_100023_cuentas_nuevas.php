<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas nuevas: quien estudió en la Escuela antes de SIEPG se registra con pocos datos, pide su constancia y Secretaría comprueba quién es
 * con el récord que adjunta. También, la contraseña que alguien olvidó.
 *
 * No cambia ninguna tabla de SIEPG. Al confirmar su correo se crean su persona y su usuario_estudiante, como los de cualquiera, pero no un
 * admitido: el programa que dice haber llevado se guarda aquí hasta que se comprueba, y así no aparece en las listas de la Escuela alguien
 * que nadie ha revisado. Por eso la solicitud pasa a apuntar a uno de los dos: su admisión en SIEPG o el programa que declaró.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_registro', function (Blueprint $table) {
            $this->enEspanol($table);

            $table->increments('id_tramite_registro');
            $table->integer('id_tipo_documento');
            $table->string('numero_documento', 20);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('')->comment('Vacío si tiene un solo apellido');
            $table->string('nombres', 100);
            $table->integer('id_genero');
            $table->integer('id_programa')->nullable();
            $table->string('programa_escrito', 200)->nullable()->comment('Lo escribió, porque no está en la lista de SIEPG');
            $table->unsignedSmallInteger('anio')->nullable()->comment('En que ingresó; nulo: antes de 2010');
            $table->string('codigo', 20)->nullable();
            $table->integer('id_codigo_estudiante')->nullable()->comment('El de la lista de la Escuela, si es a su nombre');
            $table->string('correo', 150);
            $table->string('celular', 20);
            $table->string('clave')->comment('La contraseña que eligió, cifrada');
            $table->string('verificacion', 64)->nullable()->comment('Huella del código que se le envió por correo');
            $table->timestamp('enviado_at')->nullable()->comment('Cuándo salió el último código');
            $table->unsignedTinyInteger('intentos')->default(0)->comment('Códigos equivocados desde el último envío');
            $table->timestamps();

            $table->index('correo');
            $table->index('created_at');
            $table->foreign('id_programa')->references('id_programa')->on('programa');
            $table->foreign('id_genero')->references('id_genero')->on('genero');
        });

        Schema::create('tramite_programa_declarado', function (Blueprint $table) {
            $this->enEspanol($table);

            $table->increments('id_tramite_programa_declarado');
            $table->integer('id_persona');
            $table->integer('id_programa')->nullable();
            $table->string('programa_escrito', 200)->nullable()->comment('Lo escribió, porque no está en la lista de SIEPG');
            $table->unsignedSmallInteger('anio')->nullable()->comment('En que ingresó; nulo: antes de 2010');
            $table->string('codigo', 20)->nullable();
            $table->integer('id_codigo_estudiante')->nullable()->comment('El de la lista de la Escuela, si es a su nombre');
            $table->boolean('cuenta_nueva')->default(false)->comment('1: creó su cuenta con él, y falta comprobar también quién es');
            $table->json('declarado')->nullable()->comment('Lo que escribió, si después Secretaría lo corrigió');
            $table->timestamp('corregido_at')->nullable();
            $table->integer('corregido_por')->nullable();
            $table->timestamp('comprobado_at')->nullable()->comment('Cuando Secretaría recibió su primera solicitud');
            $table->integer('comprobado_por')->nullable();
            $table->timestamp('cerrado_at')->nullable()->comment('Secretaría cerró la cuenta: los datos no eran suyos');
            $table->integer('cerrado_por')->nullable();
            $table->string('motivo_cierre', 500)->nullable();
            $table->timestamps();

            $table->index('id_persona');
            $table->foreign('id_persona')->references('id_persona')->on('persona');
            $table->foreign('id_programa')->references('id_programa')->on('programa');
            $table->foreign('corregido_por')->references('id_usuario')->on('usuario');
            $table->foreign('comprobado_por')->references('id_usuario')->on('usuario');
            $table->foreign('cerrado_por')->references('id_usuario')->on('usuario');
        });

        Schema::create('tramite_enlace_clave', function (Blueprint $table) {
            $this->enEspanol($table);

            $table->integer('id_usuario_estudiante')->primary()->comment('Uno por cuenta: el último que pidió');
            $table->string('huella', 64)->unique()->comment('Del enlace que se le envió; el enlace no se guarda');
            $table->timestamp('enviado_at')->nullable();

            $table->foreign('id_usuario_estudiante')->references('id_usuario_estudiante')->on('usuario_estudiante');
        });

        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->integer('id_admitido')->nullable()->comment('Programa del estudiante por el que pide la constancia')->change();
            $table->unsignedInteger('id_tramite_programa_declarado')->nullable()->after('id_admitido')
                ->comment('El que declaró, si no tiene admisión en SIEPG. Va uno de los dos');
            $table->foreign('id_tramite_programa_declarado')->references('id_tramite_programa_declarado')->on('tramite_programa_declarado');
        });
    }

    public function down(): void
    {
        if (DB::table('tramite_expediente')->whereNull('id_admitido')->exists()) {
            throw new RuntimeException('Hay solicitudes de cuentas nuevas, que no tienen una admisión en SIEPG: sin estas tablas se perdería de qué programa son.');
        }

        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->dropForeign(['id_tramite_programa_declarado']);
            $table->dropColumn('id_tramite_programa_declarado');
            $table->integer('id_admitido')->nullable(false)->comment('Programa del estudiante por el que pide la constancia')->change();
        });
        Schema::dropIfExists('tramite_enlace_clave');
        Schema::dropIfExists('tramite_programa_declarado');
        Schema::dropIfExists('tramite_registro');
    }

    private function enEspanol(Blueprint $table): void
    {
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_spanish_ci';
    }
};
