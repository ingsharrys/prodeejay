<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Previews automáticos: cuándo se intentó generar el preview de cada track
 * y con qué resultado (para no reintentar en bucle los que no se pueden).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            if (! Schema::hasColumn('tracks', 'preview_auto_at')) {
                $table->timestamp('preview_auto_at')->nullable()->after('file_url');
            }
            if (! Schema::hasColumn('tracks', 'preview_auto_info')) {
                $table->string('preview_auto_info', 255)->nullable()->after('preview_auto_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropColumn(['preview_auto_at', 'preview_auto_info']);
        });
    }
};
