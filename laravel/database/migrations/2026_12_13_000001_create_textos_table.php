<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Textos editados desde el administrador (sitio web y app) en cada idioma.
 * Se aplican encima de los archivos lang/{idioma}/{grupo}.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('textos', function (Blueprint $table) {
            $table->id();
            $table->string('grupo', 40);
            $table->string('clave', 150);
            $table->string('idioma', 5);
            $table->text('valor');
            $table->timestamps();
            $table->unique(['grupo', 'clave', 'idioma']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textos');
    }
};
