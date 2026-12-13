<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Track;
use App\Support\TrackApi;
use Illuminate\Http\Request;

/**
 * "Mi música" en la app: lo que el cliente compró y lo que ya agregó con
 * su suscripción, para escucharlo completo dentro de la app.
 */
class LibraryApiController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $biblioteca = TrackApi::biblioteca($user);
        $plan = $user->currentPlan();

        // Orden: lo más reciente primero (compras y descargas por plan).
        $fechas = $user->downloads()->whereNotNull('track_id')->pluck('created_at', 'track_id')
            ->union($user->orders()->where('status', 'paid')
                ->join('order_items', 'order_items.order_id', '=', 'orders.id')
                ->whereNotNull('order_items.track_id')
                ->pluck('orders.paid_at', 'order_items.track_id'));

        $tracks = Track::with(['dj', 'genre'])->whereIn('id', $biblioteca->keys())->get()
            ->sortByDesc(fn ($t) => (string) ($fechas[$t->id] ?? ''))
            ->map(fn ($t) => TrackApi::json($t, $biblioteca) + [
                'origen' => $biblioteca[$t->id],
                'reproducible' => TrackApi::reproducible($t->file_url),
            ])->values();

        return response()->json([
            'plan' => $plan ? [
                'nombre' => $plan->name,
                'por_mes' => (int) $plan->downloads_per_month,
                'restantes' => (int) $user->downloadsRemaining(),
                'vence' => $user->plan_expires_at?->toDateString(),
            ] : null,
            'tracks' => $tracks,
        ]);
    }

    /** URL del archivo completo para escucharlo en la app (no gasta descargas). */
    public function escuchar(Request $request, Track $track)
    {
        if (! TrackApi::biblioteca($request->user())->has($track->id)) {
            return response()->json(['message' => 'Compra esta canción o agrégala con tu suscripción para escucharla completa.'], 403);
        }
        if (! $track->file_url) {
            return response()->json(['message' => 'Este archivo no está disponible.'], 404);
        }

        return response()->json([
            'url' => TrackApi::https($track->file_url),
            'tipo' => TrackApi::reproducible($track->file_url),
        ]);
    }
}
