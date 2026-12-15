<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Palabras clave SEO por página (la primera es la palabra clave principal). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            if (! Schema::hasColumn('pages', 'seo_keywords_es')) {
                $table->string('seo_keywords_es', 255)->nullable()->after('seo_description_en');
            }
            if (! Schema::hasColumn('pages', 'seo_keywords_en')) {
                $table->string('seo_keywords_en', 255)->nullable()->after('seo_keywords_es');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['seo_keywords_es', 'seo_keywords_en']);
        });
    }
};
