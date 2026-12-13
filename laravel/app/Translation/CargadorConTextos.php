<?php

namespace App\Translation;

use App\Support\Textos;
use Illuminate\Contracts\Translation\Loader;

/**
 * Envuelve el cargador de traducciones de Laravel y aplica encima los
 * textos editados en el administrador (tabla "textos").
 */
class CargadorConTextos implements Loader
{
    public function __construct(private Loader $base)
    {
    }

    public function load($locale, $group, $namespace = null)
    {
        $lineas = $this->base->load($locale, $group, $namespace);

        if (($namespace === null || $namespace === '*') && array_key_exists($group, Textos::GRUPOS)) {
            // Las claves son planas (ej. "inicio.ultimos"): se asignan tal cual.
            foreach (Textos::cambios($locale, $group) as $clave => $valor) {
                $lineas[$clave] = $valor;
            }
        }

        return $lineas;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->base->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->base->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->base->namespaces();
    }
}
