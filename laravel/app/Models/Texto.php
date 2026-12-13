<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Texto editado desde el administrador (encima de los archivos de idioma). */
class Texto extends Model
{
    protected $table = 'textos';

    protected $fillable = ['grupo', 'clave', 'idioma', 'valor'];
}
