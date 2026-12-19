<?php

namespace App\Console\Commands;

use App\Models\Dj;
use App\Models\Genre;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Track;
use App\Models\User;
use App\Support\WpCatalogo;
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
 *  - Artista y BPM viven en los atributos de taxonomía pa_artista y pa_bpm
 *    (o en atributos personalizados con esos nombres).
 *  - El DJ puede estar en el atributo pa_dj, como CATEGORÍA del producto,
 *    en un atributo de texto "DJ" o en la carpeta del archivo (/dj/<dj>/).
 *    Las reglas están en App\Support\WpCatalogo (ver wp:analizar).
 *  - Los atributos personalizados "Preview"/"Demo" son el preview; la
 *    primera otra URL es el archivo completo.
 *  - El género es la primera categoría que no es contenedor ("1latinos",
 *    "1videos") ni un DJ.
 *
 * Uso:
 *   php artisan wp:import                  (todo)
 *   php artisan wp:import --solo=catalogo  (catalogo | usuarios | pedidos)
 *   php artisan wp:analizar                (revisa el catálogo antes/después)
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
        $catalogo = WpCatalogo::conectar();
        $indice = WpCatalogo::indiceDjs();

        // --- DJs del atributo "DJ" (pa_dj) ---
        // Si ya existe un DJ con ese nombre (p. ej. creado desde una categoría)
        // se reutiliza en vez de duplicarlo.
        $terminosDj = $catalogo->terminos('pa_dj');
        foreach ($terminosDj as $t) {
            $dj = Dj::where('wp_term_id', $t->term_id)->first() ?? ($indice[WpCatalogo::normalizar($t->name)] ?? null);
            if ($dj) {
                $dj->update(['name' => $t->name, 'bio' => $dj->bio ?: (trim((string) $t->description) ?: null)]);
            } else {
                $dj = Dj::create([
                    'name'       => $t->name,
                    'slug'       => WpCatalogo::slugLibre($t->slug ?: $t->name),
                    'bio'        => trim((string) $t->description) ?: null,
                    'wp_term_id' => $t->term_id,
                    'active'     => true,
                ]);
            }
            $indice[WpCatalogo::normalizar($dj->name)] = $dj;
        }

        // --- DJs que estaban como CATEGORÍA del producto ---
        [$mapaCategorias, $nuevosDj] = $catalogo->djsDeCategorias($indice);
        $this->info('DJs: ' . count($terminosDj) . ' del atributo "DJ", ' . count($mapaCategorias) . ' desde categorías (' . count($nuevosDj) . ' nuevos)');

        // --- Géneros: categorías que no son contenedores ni DJs ---
        $categoriasDj = $catalogo->categoriasDj();
        foreach ($catalogo->terminos('product_cat') as $t) {
            if (in_array($t->slug, WpCatalogo::CONTENEDORES, true) || isset($categoriasDj[$t->term_id]) || $catalogo->esGrupoDjs($t->term_id)) {
                continue;
            }
            $genero = Genre::where('wp_term_id', $t->term_id)->first();
            if ($genero) {
                $genero->update(['name' => $t->name]);
            } else {
                $slug = Str::slug($t->slug ?: $t->name) ?: 'genero';
                for ($base = $slug, $n = 2; Genre::where('slug', $slug)->exists(); $n++) {
                    $slug = $base . '-' . $n;
                }
                Genre::create(['name' => $t->name, 'slug' => $slug, 'wp_term_id' => $t->term_id]);
            }
        }
        $this->info('Géneros: ' . Genre::count());

        // --- Tracks (productos) ---
        $productos = $catalogo->productos();
        $metas = $catalogo->metaProductos(['_price', '_product_attributes', '_downloadable_files']);
        $archivos = $catalogo->archivos();
        $generoPorTerm = Genre::whereNotNull('wp_term_id')->pluck('id', 'wp_term_id')->all();
        $mapaPaDj = $catalogo->mapaPaDj($indice);

        $barra = $this->output->createProgressBar(count($productos));
        $importados = 0;
        $actualizados = 0;
        $conDj = 0;

        foreach ($productos as $p) {
            $meta = $metas[$p->ID] ?? [];
            $datosAttr = $archivos[$p->ID] ?? WpCatalogo::datosDeAtributos([]);

            // Artista y BPM: atributos de taxonomía; si no, los personalizados.
            $artista = $this->nombreDeTermino($this->primerTerminoDe($p->ID, 'pa_artista')) ?: $datosAttr['artista'];
            $bpm = $this->nombreDeTermino($this->primerTerminoDe($p->ID, 'pa_bpm')) ?: $datosAttr['bpm'];

            // DJ: atributo "DJ", categoría de DJ, atributo de texto o carpeta /dj/ del archivo.
            $djId = WpCatalogo::djPara($catalogo->origenDj($p->ID), $mapaCategorias, $indice, true, $mapaPaDj);
            $djId = is_numeric($djId) ? (int) $djId : null;

            // Género (primera categoría que no es contenedor ni DJ) y tipo.
            $categoriaGenero = $catalogo->categoriaGenero($p->ID);
            $genreId = $categoriaGenero ? ($generoPorTerm[$categoriaGenero] ?? null) : null;
            $tipo = $this->tipo($p->ID, $p->post_title);

            $track = Track::firstOrNew(['wp_product_id' => $p->ID]);
            $nuevo = ! $track->exists;
            $datos = [
                'title'         => $p->post_title,
                'slug'          => $this->slugUnico($p->post_name ?: $p->post_title, $p->ID),
                'type'          => $tipo,
                'dj_id'         => $djId,
                'genre_id'      => $genreId,
                'artist'        => $artista ?: null,
                'bpm'           => $bpm ?: null,
                'preview_url'   => $datosAttr['preview'],
                'file_url'      => $datosAttr['archivo'],
                'price'         => (float) ($meta['_price'] ?? 0),
                'released_at'   => substr($p->post_date, 0, 10),
                'wp_attributes' => $datosAttr['atributos'],
            ];
            if (! $nuevo) {
                // Al re-sincronizar no se pierde lo que WordPress no trae: enlaces
                // subidos desde Laravel, ni el DJ o el género puestos a mano.
                foreach (['preview_url', 'file_url', 'dj_id', 'genre_id'] as $campo) {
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
            if ($track->dj_id) {
                $conDj++;
            }

            $nuevo ? $importados++ : $actualizados++;
            $barra->advance();
        }
        $barra->finish();
        $this->newLine();
        $this->info("Tracks: {$importados} nuevos, {$actualizados} actualizados · con DJ: {$conDj} de " . count($productos));

        // Géneros que en realidad eran DJs o la categoría que los agrupa
        // (de importaciones anteriores): se quitan.
        $grupos = $catalogo->terminos('product_cat')->keys()->filter(fn ($id) => $catalogo->esGrupoDjs($id))->all();
        $generosDj = Genre::whereIn('wp_term_id', array_merge(array_keys($categoriasDj), $grupos))->pluck('id');
        if ($generosDj->isNotEmpty()) {
            Track::whereIn('genre_id', $generosDj)->update(['genre_id' => null]);
            Genre::whereIn('id', $generosDj)->delete();
            $this->info("Géneros que eran DJs y se quitaron: {$generosDj->count()}");
        }

        // Foto de cada DJ que no tenga: la imagen del producto más reciente.
        foreach (Dj::whereNull('image_url')->get() as $dj) {
            $track = $dj->tracks()->whereNotNull('wp_product_id')->latest('released_at')->first();
            if ($track) {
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

    /** Tipo del track según la primera categoría y el título. */
    private function tipo(int $postId, string $titulo): string
    {
        $primera = DB::connection('wordpress')
            ->table($this->prefix . 'term_relationships as tr')
            ->join($this->prefix . 'term_taxonomy as tt', 'tr.term_taxonomy_id', '=', 'tt.term_taxonomy_id')
            ->join($this->prefix . 'terms as t', 'tt.term_id', '=', 't.term_id')
            ->where('tr.object_id', $postId)
            ->where('tt.taxonomy', 'product_cat')
            ->orderBy('tr.term_order')
            ->first(['t.name', 't.slug']);

        $tipo = 'audio';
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

        return $tipo;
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
