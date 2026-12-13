<?php

namespace App\Support;

use App\Models\Track;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Formato de un track para la app móvil y la biblioteca del cliente. */
class TrackApi
{
    /**
     * Tracks que el usuario ya tiene: [track_id => 'compra'|'suscripcion'].
     * "suscripcion" = los que ya descargó (agregó) usando su plan.
     */
    public static function biblioteca(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        $porPlan = $user->downloads()->whereNotNull('track_id')->pluck('track_id')
            ->mapWithKeys(fn ($id) => [$id => 'suscripcion']);
        $compradas = $user->orders()->where('status', 'paid')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->whereNotNull('order_items.track_id')
            ->pluck('order_items.track_id')
            ->mapWithKeys(fn ($id) => [$id => 'compra']);

        // union conserva las claves (ids) y da prioridad a la compra.
        return $compradas->union($porPlan->all());
    }

    public static function json(Track $t, Collection $biblioteca): array
    {
        $preview = self::https($t->preview_url);
        $esVideo = $t->type === 'video'
            || (bool) preg_match('/\.(mp4|m4v|mov|webm)(\?|$)/i', (string) $preview)
            || (bool) preg_match('/youtu\.?be|vimeo\.com/i', (string) $preview);

        return [
            'id' => $t->id,
            'titulo' => $t->title,
            'artista' => $t->artist ?: $t->dj?->name,
            'dj' => $t->dj ? ['id' => $t->dj->id, 'nombre' => $t->dj->name] : null,
            'genero' => $t->genre?->name,
            'bpm' => $t->bpm,
            'tipo' => $t->type,
            'precio' => (float) $t->price,
            'preview' => $preview,
            'es_video' => $esVideo,
            'comprado' => ($biblioteca[$t->id] ?? null) === 'compra',
            'en_biblioteca' => $biblioteca->has($t->id),
        ];
    }

    /** Los enlaces del propio dominio en http:// se sirven por https (iOS bloquea http). */
    public static function https(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return preg_replace('#^http://((www\.)?prodeejayremix\.com)/#i', 'https://$1/', $url);
    }

    /** ¿Se puede reproducir en la app (audio o video) o es un archivo para descargar (zip)? */
    public static function reproducible(?string $url): ?string
    {
        $ruta = Str::lower((string) parse_url((string) $url, PHP_URL_PATH));

        return match (true) {
            (bool) preg_match('/\.(mp3|m4a|aac|wav|ogg|flac|aiff?)$/', $ruta) => 'audio',
            (bool) preg_match('/\.(mp4|m4v|mov|webm)$/', $ruta) => 'video',
            default => null,
        };
    }
}
