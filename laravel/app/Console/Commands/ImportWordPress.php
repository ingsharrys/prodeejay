<?php

namespace App\Console\Commands;

use App\Models\Dj;
use App\Models\Genre;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Track;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Importa el catálogo, usuarios y pedidos desde la base de datos de
 * WordPress/WooCommerce.
 *
 * Estructura del sitio original (prodeejayremix.com):
 *  - DJ, artista y BPM viven en los atributos de taxonomía pa_dj,
 *    pa_artista y pa_bpm.
 *  - Los atributos personalizados (no taxonomía) guardan, por posición:
 *    0 = BPM alternativo, 1 = artista alternativo, 3 = URL del preview.
 *    Los enlaces del archivo de música completo también están en los
 *    atributos: se toma la primera URL que no sea el preview.
 *  - El género es la categoría principal del producto (o la secundaria
 *    cuando la principal es "1latinos" o "1videos").
 *
 * Uso:
 *   php artisan wp:import                  (todo)
 *   php artisan wp:import --solo=catalogo  (catalogo | usuarios | pedidos)
 *
 * Conexión: definir WP_DB_HOST, WP_DB_DATABASE, WP_DB_USERNAME,
 * WP_DB_PASSWORD y WP_DB_PREFIX en el .env.
 */
class ImportWordPress extends Command
{
    protected $signature = 'wp:import {--solo= : catalogo, usuarios o pedidos}';

    protected $description = 'Importa catálogo, usuarios y pedidos desde WordPress/WooCommerce';

    private string $prefix;

    public function handle(): int
    {
        $wp = config('services.wordpress');
        $this->prefix = (string) $wp['prefix'];

        config(['database.connections.wordpress' => [
            'driver'    => 'mysql',
            'host'      => $wp['host'],
            'port'      => $wp['port'],
            'database'  => $wp['database'],
            'username'  => $wp['username'],
            'password'  => $wp['password'],
            'charset'   => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ]]);

        try {
            DB::connection('wordpress')->getPdo();
        } catch (\Throwable $e) {
            $this->error('No se pudo conectar a la base de datos de WordPress: ' . $e->getMessage());
            $this->line('Configura WP_DB_HOST, WP_DB_DATABASE, WP_DB_USERNAME y WP_DB_PASSWORD en el .env');

            return self::FAILURE;
        }

        $solo = $this->option('solo');

        if (! $solo || $solo === 'catalogo') {
            $this->importarCatalogo();
        }
        if (! $solo || $solo === 'usuarios') {
            $this->importarUsuarios();
        }
        if (! $solo || $solo === 'pedidos') {
            $this->importarPedidos();
        }

        $this->info('Importación terminada.');

        return self::SUCCESS;
    }

    private function wp(string $table)
    {
        return DB::connection('wordpress')->table($this->prefix . $table);
    }

    /* -----------------------------------------------------------------
     * Catálogo: DJs, géneros y tracks
     * ---------------------------------------------------------------- */

    private function importarCatalogo(): void
    {
        // --- DJs (términos de pa_dj) ---
        $terminosDj = $this->terminosDeTaxonomia('pa_dj');
        foreach ($terminosDj as $t) {
            Dj::updateOrCreate(
                ['wp_term_id' => $t->term_id],
                ['name' => $t->name, 'slug' => $t->slug, 'bio' => $t->description ?: null]
            );
        }
        $this->info('DJs importados: ' . count($terminosDj));

        // --- Géneros (categorías de producto) ---
        $categorias = $this->terminosDeTaxonomia('product_cat');
        foreach ($categorias as $t) {
            if (in_array($t->slug, ['1latinos', '1videos', 'uncategorized', 'sin-categorizar'], true)) {
                continue; // categorías "contenedor", no son géneros reales
            }
            Genre::updateOrCreate(
                ['wp_term_id' => $t->term_id],
                ['name' => $t->name, 'slug' => $t->slug]
            );
        }
        $this->info('Géneros importados: ' . Genre::count());

        // --- Tracks (productos) ---
        $productos = $this->wp('posts')
            ->where('post_type', 'product')
            ->where('post_status', 'publish')
            ->orderBy('ID')
            ->get(['ID', 'post_title', 'post_name', 'post_date']);

        $barra = $this->output->createProgressBar(count($productos));
        $importados = 0;
        $actualizados = 0;

        foreach ($productos as $p) {
            $meta = $this->metaDePost($p->ID);

            // Atributos de taxonomía del producto.
            $djTermId  = $this->primerTerminoDe($p->ID, 'pa_dj');
            $artista   = $this->nombreDeTermino($this->primerTerminoDe($p->ID, 'pa_artista'));
            $bpm       = $this->nombreDeTermino($this->primerTerminoDe($p->ID, 'pa_bpm'));

            // Atributos personalizados (serializados en _product_attributes).
            // Se identifican POR NOMBRE: "Preview" = url del preview,
            // cualquier otra URL = archivo completo, y BPM/Artista como
            // respaldo si no vinieron por taxonomía.
            $attrs       = $this->atributosPersonalizados($meta['_product_attributes'] ?? '');
            $previewUrl  = null;
            $fileUrl     = null;

            foreach ($attrs as $attr) {
                $nombre = Str::lower(trim((string) ($attr['name'] ?? '')));
                $valor  = trim((string) ($attr['value'] ?? ''));
                if ($valor === '') {
                    continue;
                }

                // Los videos guardan el preview como HTML <video>/<iframe>:
                // se extrae la URL real del src.
                $url = $this->extraerUrl($valor);

                if ($url && (Str::contains($nombre, 'preview') || Str::contains($nombre, 'demo'))) {
                    $previewUrl = $url;
                } elseif ($url && ! $fileUrl) {
                    $fileUrl = $url;
                } elseif (! $bpm && Str::contains($nombre, 'bpm')) {
                    $bpm = $valor;
                } elseif (! $artista && (Str::contains($nombre, 'artista') || Str::contains($nombre, 'artist'))) {
                    $artista = $valor;
                }
            }

            // Respaldo final: si solo había una URL y parece un demo, es preview.
            if (! $previewUrl && $fileUrl && Str::contains(Str::lower($fileUrl), 'demo')) {
                $previewUrl = $fileUrl;
                $fileUrl    = null;
            }

            // Respaldo: archivos descargables de WooCommerce.
            if (! $fileUrl && ! empty($meta['_downloadable_files'])) {
                $files = @unserialize($meta['_downloadable_files']);
                if (is_array($files)) {
                    $primero = reset($files);
                    if (is_array($primero) && ! empty($primero['file'])) {
                        $fileUrl = $primero['file'];
                    }
                }
            }

            // Género y tipo según las categorías.
            [$genreId, $tipo] = $this->generoYTipo($p->ID, $p->post_title);

            $dj = $djTermId ? Dj::where('wp_term_id', $djTermId)->first() : null;

            $track = Track::firstOrNew(['wp_product_id' => $p->ID]);
            $nuevo = ! $track->exists;
            $datos = [
                'title'         => $p->post_title,
                'slug'          => $this->slugUnico($p->post_name ?: $p->post_title, $p->ID),
                'type'          => $tipo,
                'dj_id'         => $dj?->id,
                'genre_id'      => $genreId,
                'artist'        => $artista ?: null,
                'bpm'           => $bpm ?: null,
                'preview_url'   => $previewUrl,
                'file_url'      => $fileUrl,
                'price'         => (float) ($meta['_price'] ?? 0),
                'released_at'   => substr($p->post_date, 0, 10),
                'wp_attributes' => $attrs,
            ];
            if (! $nuevo) {
                // Al re-sincronizar no se pierden los enlaces subidos desde
                // Laravel cuando en WordPress ese campo está vacío.
                foreach (['preview_url', 'file_url'] as $campo) {
                    if (empty($datos[$campo])) {
                        unset($datos[$campo]);
                    }
                }
            }
            $track->fill($datos);
            if ($nuevo) {
                // Solo al crear: no se reactiva lo que se desactivó en el admin.
                $track->active = true;
            }
            $track->save();

            $nuevo ? $importados++ : $actualizados++;
            $barra->advance();
        }
        $barra->finish();
        $this->newLine();
        $this->info("Tracks: {$importados} nuevos, {$actualizados} actualizados");

        // Foto de cada DJ: la imagen del producto más reciente.
        foreach (Dj::whereNull('image_url')->get() as $dj) {
            $track = $dj->tracks()->latest('released_at')->first();
            if ($track && $track->wp_product_id) {
                $thumbId = $this->metaDePost($track->wp_product_id)['_thumbnail_id'] ?? null;
                if ($thumbId) {
                    $url = $this->metaDePost((int) $thumbId)['_wp_attached_file'] ?? null;
                    if ($url) {
                        $dj->update(['image_url' => rtrim((string) config('services.wordpress.uploads_url'), '/') . '/' . $url]);
                    }
                }
            }
        }
    }

    /* -----------------------------------------------------------------
     * Usuarios
     * ---------------------------------------------------------------- */

    private function importarUsuarios(): void
    {
        $usuarios = $this->wp('users')->orderBy('ID')->get(['ID', 'user_email', 'display_name', 'user_registered']);
        $importados = 0;
        $actualizados = 0;

        foreach ($usuarios as $u) {
            if (! filter_var($u->user_email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $nombre = $u->display_name ?: Str::before($u->user_email, '@');
            $existente = User::where('wp_user_id', $u->ID)->first();

            if ($existente) {
                // Ya importado: se actualizan nombre y correo, NUNCA la
                // contraseña ni el rol (el cliente puede haberla cambiado
                // en Laravel, o haber sido nombrado DJ/administrador).
                $cambios = ['name' => $nombre];
                if ($existente->email !== $u->user_email && ! User::where('email', $u->user_email)->exists()) {
                    $cambios['email'] = $u->user_email;
                }
                $existente->update($cambios);
                $actualizados++;
                continue;
            }
            if (User::where('email', $u->user_email)->exists()) {
                continue; // ya existe un usuario de Laravel con ese correo
            }

            User::create([
                'wp_user_id' => $u->ID,
                'name'       => $nombre,
                'email'      => $u->user_email,
                // WordPress usa otro formato de hash: cada usuario deberá
                // restablecer su contraseña con "Olvidé mi contraseña".
                'password'   => Hash::make(Str::random(40)),
                'created_at' => $u->user_registered,
            ]);
            $importados++;
        }

        $this->info("Clientes: {$importados} nuevos (deberán restablecer su contraseña), {$actualizados} actualizados");
    }

    /* -----------------------------------------------------------------
     * Pedidos (compatible con HPOS y con el almacenamiento clásico)
     * ---------------------------------------------------------------- */

    private function importarPedidos(): void
    {
        $importados = 0;
        $procesados = 0;

        if (Schema::connection('wordpress')->hasTable($this->prefix . 'wc_orders')) {
            // WooCommerce moderno (HPOS): datos del cliente y método de
            // pago vienen en wc_orders y wc_order_addresses.
            $pedidos = $this->wp('wc_orders')
                ->whereIn('status', ['wc-completed', 'wc-processing', 'wc-refunded'])
                ->get(['id', 'status', 'total_amount', 'currency', 'customer_id', 'billing_email', 'payment_method', 'payment_method_title', 'date_created_gmt']);

            foreach ($pedidos as $p) {
                $direccion = DB::connection('wordpress')
                    ->table($this->prefix . 'wc_order_addresses')
                    ->where('order_id', $p->id)
                    ->where('address_type', 'billing')
                    ->first(['first_name', 'last_name', 'phone', 'country', 'state', 'city', 'address_1', 'address_2', 'postcode', 'email']);

                $procesados++;
                $importados += $this->guardarPedido([
                    'wp_id'          => (int) $p->id,
                    'status'         => (string) $p->status,
                    'total'          => (float) $p->total_amount,
                    'currency'       => (string) ($p->currency ?: 'USD'),
                    'wp_user_id'     => (int) $p->customer_id,
                    'fecha'          => (string) $p->date_created_gmt,
                    'customer_name'  => trim(($direccion->first_name ?? '') . ' ' . ($direccion->last_name ?? '')) ?: null,
                    'customer_email' => ((string) $p->billing_email ?: ($direccion->email ?? null)) ?: null,
                    'customer_phone' => ($direccion->phone ?? null) ?: null,
                    'customer_country' => ($direccion->country ?? null) ?: null,
                    'customer_address' => $this->direccion((array) $direccion),
                    'payment_method' => (string) $p->payment_method ?: null,
                    'payment_title'  => (string) $p->payment_method_title ?: null,
                ]);
            }
        } else {
            // Almacenamiento clásico (posts + postmeta)
            $pedidos = $this->wp('posts')
                ->where('post_type', 'shop_order')
                ->whereIn('post_status', ['wc-completed', 'wc-processing', 'wc-refunded'])
                ->get(['ID', 'post_status', 'post_date_gmt']);

            foreach ($pedidos as $p) {
                $meta = $this->metaDePost($p->ID);
                $procesados++;
                $importados += $this->guardarPedido([
                    'wp_id'          => (int) $p->ID,
                    'status'         => (string) $p->post_status,
                    'total'          => (float) ($meta['_order_total'] ?? 0),
                    'currency'       => (string) ($meta['_order_currency'] ?? 'USD'),
                    'wp_user_id'     => (int) ($meta['_customer_user'] ?? 0),
                    'fecha'          => (string) $p->post_date_gmt,
                    'customer_name'  => trim(($meta['_billing_first_name'] ?? '') . ' ' . ($meta['_billing_last_name'] ?? '')) ?: null,
                    'customer_email' => ($meta['_billing_email'] ?? null) ?: null,
                    'customer_phone' => ($meta['_billing_phone'] ?? null) ?: null,
                    'customer_country' => ($meta['_billing_country'] ?? null) ?: null,
                    'customer_address' => $this->direccion([
                        'address_1' => $meta['_billing_address_1'] ?? null,
                        'address_2' => $meta['_billing_address_2'] ?? null,
                        'city' => $meta['_billing_city'] ?? null,
                        'state' => $meta['_billing_state'] ?? null,
                        'postcode' => $meta['_billing_postcode'] ?? null,
                    ]),
                    'payment_method' => ($meta['_payment_method'] ?? null) ?: null,
                    'payment_title'  => ($meta['_payment_method_title'] ?? null) ?: null,
                ]);
            }
        }

        $this->info("Pedidos: {$importados} nuevos, " . ($procesados - $importados) . ' actualizados');

        // Compras hechas como invitado (o con otro correo en mayúsculas):
        // se asignan a la cuenta que tenga ese correo.
        $vinculados = Order::vincularHuerfanos();
        if ($vinculados) {
            $this->info("Pedidos vinculados a su cliente por correo: {$vinculados}");
        }
    }

    /** "Calle 1 # 2-3, Apto 4, Bogotá, DC, 110111" */
    private function direccion(array $d): ?string
    {
        $partes = array_filter(array_map(fn ($k) => trim((string) ($d[$k] ?? '')), ['address_1', 'address_2', 'city', 'state', 'postcode']));

        return $partes ? Str::limit(implode(', ', $partes), 495, '') : null;
    }

    /** Guarda o actualiza un pedido. Devuelve 1 si es nuevo, 0 si ya existía. */
    private function guardarPedido(array $d): int
    {
        // Vincular al usuario: por su id de WordPress, o por el correo
        // de facturación (para compras hechas como invitado).
        $user = $d['wp_user_id'] ? User::where('wp_user_id', $d['wp_user_id'])->first() : null;
        if (! $user && $d['customer_email']) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($d['customer_email']))])->first();
        }

        $order = Order::updateOrCreate(
            ['wp_order_id' => $d['wp_id']],
            [
                'user_id'        => $user?->id,
                'status'         => $d['status'] === 'wc-refunded' ? 'refunded' : 'paid',
                'total'          => $d['total'],
                'currency'       => strtolower($d['currency']),
                'paid_at'        => $d['fecha'],
                'created_at'     => $d['fecha'],
                'customer_name'  => $d['customer_name'] ?? $user?->name,
                'customer_email' => $d['customer_email'] ?? $user?->email,
                'customer_phone' => $d['customer_phone'] ?? null,
                'customer_country' => $d['customer_country'] ?? null,
                'customer_address' => $d['customer_address'] ?? null,
                'payment_method' => $d['payment_method'] ?? 'wordpress',
                'payment_title'  => $d['payment_title'],
            ]
        );
        // La fecha de creación es la de la compra en WooCommerce, no la de la importación.
        if ($d['fecha'] && (string) $order->created_at !== (string) $d['fecha']) {
            $order->forceFill(['created_at' => $d['fecha']])->saveQuietly();
        }
        $wpId = $d['wp_id'];

        // Artículos del pedido
        $items = $this->wp('woocommerce_order_items')
            ->where('order_id', $wpId)
            ->where('order_item_type', 'line_item')
            ->get(['order_item_id', 'order_item_name']);

        foreach ($items as $item) {
            $itemMeta = DB::connection('wordpress')
                ->table($this->prefix . 'woocommerce_order_itemmeta')
                ->where('order_item_id', $item->order_item_id)
                ->pluck('meta_value', 'meta_key');

            $track = Track::where('wp_product_id', (int) ($itemMeta['_product_id'] ?? 0))->first();

            OrderItem::updateOrCreate(
                [
                    'order_id' => $order->id,
                    'name'     => $item->order_item_name,
                    'track_id' => $track?->id,
                ],
                [
                    'price'    => (float) ($itemMeta['_line_total'] ?? 0),
                    'quantity' => (int) ($itemMeta['_qty'] ?? 1),
                ]
            );
        }

        return $order->wasRecentlyCreated ? 1 : 0;
    }

    /* -----------------------------------------------------------------
     * Utilidades de lectura de WordPress
     * ---------------------------------------------------------------- */

    private function terminosDeTaxonomia(string $taxonomia)
    {
        return DB::connection('wordpress')
            ->table($this->prefix . 'terms as t')
            ->join($this->prefix . 'term_taxonomy as tt', 't.term_id', '=', 'tt.term_id')
            ->where('tt.taxonomy', $taxonomia)
            ->get(['t.term_id', 't.name', 't.slug', 'tt.description']);
    }

    private function metaDePost(int $postId): array
    {
        return $this->wp('postmeta')
            ->where('post_id', $postId)
            ->pluck('meta_value', 'meta_key')
            ->all();
    }

    private function primerTerminoDe(int $postId, string $taxonomia): ?int
    {
        $fila = DB::connection('wordpress')
            ->table($this->prefix . 'term_relationships as tr')
            ->join($this->prefix . 'term_taxonomy as tt', 'tr.term_taxonomy_id', '=', 'tt.term_taxonomy_id')
            ->where('tr.object_id', $postId)
            ->where('tt.taxonomy', $taxonomia)
            ->orderBy('tr.term_order')
            ->first(['tt.term_id']);

        return $fila?->term_id;
    }

    private function nombreDeTermino(?int $termId): ?string
    {
        if (! $termId) {
            return null;
        }
        $fila = $this->wp('terms')->where('term_id', $termId)->first(['name']);

        return $fila?->name;
    }

    /**
     * Extrae la URL de un valor de atributo: una URL directa, o el src
     * de un bloque HTML <video>/<source>/<iframe>.
     */
    private function extraerUrl(string $valor): ?string
    {
        if (preg_match('/src\s*=\s*["\']([^"\']+)["\']/i', $valor, $m)) {
            return trim($m[1]);
        }
        if (Str::startsWith($valor, ['http://', 'https://'])) {
            return $valor;
        }

        return null;
    }

    /**
     * Atributos personalizados (no taxonomía) en orden de posición.
     */
    private function atributosPersonalizados(string $serializado): array
    {
        if ($serializado === '') {
            return [];
        }
        $attrs = @unserialize($serializado);
        if (! is_array($attrs)) {
            return [];
        }

        $personalizados = array_values(array_filter($attrs, fn ($a) => is_array($a) && empty($a['is_taxonomy'])));
        usort($personalizados, fn ($a, $b) => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));

        return array_map(fn ($a) => [
            'name'  => $a['name'] ?? '',
            'value' => $a['value'] ?? '',
        ], $personalizados);
    }

    /**
     * Género (categoría real) y tipo del track según las categorías.
     */
    private function generoYTipo(int $postId, string $titulo): array
    {
        $categorias = DB::connection('wordpress')
            ->table($this->prefix . 'term_relationships as tr')
            ->join($this->prefix . 'term_taxonomy as tt', 'tr.term_taxonomy_id', '=', 'tt.term_taxonomy_id')
            ->join($this->prefix . 'terms as t', 'tt.term_id', '=', 't.term_id')
            ->where('tr.object_id', $postId)
            ->where('tt.taxonomy', 'product_cat')
            ->orderBy('tr.term_order')
            ->get(['t.term_id', 't.name', 't.slug']);

        $tipo = 'audio';
        $genreId = null;

        $primera = $categorias->first();
        if ($primera) {
            if ($primera->slug === 'video' || Str::contains(Str::lower($primera->name), 'video')) {
                $tipo = 'video';
            } elseif ($primera->slug === '1videos') {
                $tipo = 'set';
            }
        }
        if (Str::contains(Str::lower($titulo), 'pack')) {
            $tipo = 'pack';
        }

        // Género: primera categoría "real" (no contenedor).
        foreach ($categorias as $cat) {
            if (in_array($cat->slug, ['1latinos', '1videos', 'uncategorized', 'sin-categorizar'], true)) {
                continue;
            }
            $genre = Genre::where('wp_term_id', $cat->term_id)->first();
            if ($genre) {
                $genreId = $genre->id;
                break;
            }
        }

        return [$genreId, $tipo];
    }

    private function slugUnico(string $base, int $wpId): string
    {
        $slug = Str::slug(Str::limit($base, 180, ''));
        if ($slug === '') {
            $slug = 'track';
        }

        $existe = Track::where('slug', $slug)->where('wp_product_id', '!=', $wpId)->exists();

        return $existe ? "{$slug}-{$wpId}" : $slug;
    }
}
