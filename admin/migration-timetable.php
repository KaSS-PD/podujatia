<?php
/**
 * Migrácia z Timetable WP (Curly Themes – CPT "class") → kss_events
 *
 * Prístup:  WP Admin → KaSS → Migrácia Timetable
 * Parametre:
 *   mode=future  – iba podujatia kde date_start >= dnes  (predvolené)
 *   mode=all     – všetky podujatia
 *   force=1      – ignoruj kontrolu „už bežalo"
 */
defined( 'ABSPATH' ) || exit;

// ─── Option key kde si skript pamätá čo už prebehlo ──────────────────────────
define( 'KSS_MIG_DONE_OPT', 'kss_timetable_migration_done' );

// ─── Zistí dátumové meta kľúče z prvých vzorkových postov ──────────────────
function kss_mig_detect_keys(): array {
    $samples = get_posts( [
        'post_type'      => 'class',
        'post_status'    => 'any',
        'posts_per_page' => 10,
        'orderby'        => 'ID',
        'order'          => 'DESC',
        'fields'         => 'ids',
    ] );

    if ( empty( $samples ) ) return [ 'date' => [], 'image' => [], 'all_keys' => [] ];

    $date_hits  = [];
    $image_hits = [];
    $all_keys   = [];

    foreach ( $samples as $pid ) {
        $meta = get_post_meta( $pid );
        foreach ( $meta as $key => $vals ) {
            $val = trim( $vals[0] ?? '' );
            $all_keys[ $key ] = $val;

            // Preskočiť interné WP kľúče
            if ( in_array( $key, [ '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_page_template' ], true ) ) continue;

            // Hľadaj hodnoty vyzerajúce ako dátum/čas
            if (
                preg_match( '/\d{4}[-\/\.]\d{1,2}[-\/\.]\d{1,2}/', $val ) ||
                preg_match( '/\d{1,2}[-\/\.]\d{1,2}[-\/\.]\d{4}/', $val ) ||
                ( is_numeric( $val ) && strlen( $val ) === 10 && (int) $val > 1_000_000_000 )
            ) {
                $date_hits[ $key ] = ( $date_hits[ $key ] ?? 0 ) + 1;
            }

            // Hľadaj hodnoty vyzerajúce ako URL obrázka
            if ( preg_match( '/\.(jpe?g|png|gif|webp)(\?.*)?$/i', $val ) || strpos( $val, '/uploads/' ) !== false ) {
                $image_hits[ $key ] = ( $image_hits[ $key ] ?? 0 ) + 1;
            }
        }
    }

    arsort( $date_hits );
    arsort( $image_hits );

    return [
        'date'     => array_keys( $date_hits ),
        'image'    => array_keys( $image_hits ),
        'all_keys' => $all_keys,
    ];
}

// ─── Parsovanie dátumu/času z rôznych formátov ───────────────────────────────
function kss_mig_parse_dt( string $val ): ?array {
    $val = trim( $val );
    if ( $val === '' ) return null;

    // Unix timestamp
    if ( is_numeric( $val ) && strlen( $val ) >= 10 ) {
        $ts = (int) $val;
        return [ 'date' => gmdate( 'Y-m-d', $ts ), 'time' => gmdate( 'H:i:s', $ts ) ];
    }

    // d.m.Y H:i alebo d.m.Y H:i:s
    if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/', $val, $m ) ) {
        $date = sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
        $time = isset( $m[4] ) ? sprintf( '%02d:%02d:%02d', $m[4], $m[5], $m[6] ?? 0 ) : '00:00:00';
        return compact( 'date', 'time' );
    }

    // strtotime fallback
    $ts = strtotime( $val );
    if ( $ts && $ts > 0 ) {
        return [ 'date' => date( 'Y-m-d', $ts ), 'time' => date( 'H:i:s', $ts ) ];
    }

    return null;
}

// ─── Prvý src obrázka z HTML obsahu ─────────────────────────────────────────
function kss_mig_img_from_content( string $html ): ?string {
    if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/', $html, $m ) ) {
        return $m[1];
    }
    return null;
}

// ─── URL → attachment ID (s fallbackom na LIKE query) ────────────────────────
function kss_mig_url_to_id( string $url ): int {
    if ( $url === '' ) return 0;

    $id = (int) attachment_url_to_postid( $url );
    if ( $id ) return $id;

    // Skús bez query stringu
    $clean = preg_replace( '/\?.*$/', '', $url );
    if ( $clean !== $url ) {
        $id = (int) attachment_url_to_postid( $clean );
        if ( $id ) return $id;
    }

    // Skús basename LIKE query
    global $wpdb;
    $basename = basename( $clean );
    $id = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND guid LIKE %s LIMIT 1",
        '%' . $wpdb->esc_like( $basename ) . '%'
    ) );

    return $id;
}

// ─── Vytvor alebo nájdi kss_event_cat term ───────────────────────────────────
function kss_mig_ensure_cat( string $name ): int {
    $term = get_term_by( 'name', $name, 'kss_event_cat' );
    if ( $term ) return (int) $term->term_id;
    $res = wp_insert_term( $name, 'kss_event_cat' );
    return is_wp_error( $res ) ? 0 : (int) $res['term_id'];
}

// ─── Zoznam postov podľa mode ────────────────────────────────────────────────
function kss_mig_get_posts( string $mode, string $date_key ): array {
    $posts = get_posts( [
        'post_type'      => 'class',
        'post_status'    => [ 'publish', 'private', 'draft' ],
        'posts_per_page' => -1,
        'meta_key'       => $date_key,
        'orderby'        => 'meta_value',
        'order'          => 'ASC',
    ] );

    if ( $mode === 'future' ) {
        $today = date( 'Y-m-d' );
        $posts = array_values( array_filter( $posts, function ( $p ) use ( $date_key, $today ) {
            $dt = kss_mig_parse_dt( (string) get_post_meta( $p->ID, $date_key, true ) );
            return $dt && $dt['date'] >= $today;
        } ) );
    }

    return $posts;
}

// ─── Samotná migrácia ────────────────────────────────────────────────────────
function kss_mig_run( string $mode, string $date_key, string $image_key ): void {
    $posts   = kss_mig_get_posts( $mode, $date_key );
    $venues  = KSS_DB::get_venues();
    $venue_map = [];
    foreach ( $venues as $v ) {
        $venue_map[ mb_strtolower( trim( $v->name ) ) ] = (int) $v->id;
    }

    $stats = [
        'ok'          => 0,
        'failed'      => [],
        'img_meta'    => 0,
        'img_content' => 0,
        'img_none'    => 0,
    ];

    foreach ( $posts as $post ) {
        // Dátum a čas
        $raw_dt = (string) get_post_meta( $post->ID, $date_key, true );
        $dt     = kss_mig_parse_dt( $raw_dt );
        if ( ! $dt ) {
            $stats['failed'][] = [ 'title' => $post->post_title, 'reason' => 'Nepodarilo sa naparsovať dátum: "' . $raw_dt . '"' ];
            continue;
        }

        // Obrázok
        $img_source = 'none';
        $cover_id   = 0;
        if ( $image_key !== '' ) {
            $img_url = (string) get_post_meta( $post->ID, $image_key, true );
            if ( $img_url !== '' ) {
                $cover_id = kss_mig_url_to_id( $img_url );
                if ( $cover_id ) $img_source = 'meta';
            }
        }
        if ( ! $cover_id ) {
            $img_url = kss_mig_img_from_content( $post->post_content );
            if ( $img_url ) {
                $cover_id = kss_mig_url_to_id( $img_url );
                if ( $cover_id ) $img_source = 'content';
            }
        }
        $stats[ 'img_' . $img_source ]++;

        // Taxonomia miesta → location_text / venue_id
        $location_text = '';
        $venue_id      = 0;
        $miesta_terms  = wp_get_post_terms( $post->ID, 'miesta', [ 'fields' => 'names' ] );
        if ( ! is_wp_error( $miesta_terms ) && $miesta_terms ) {
            $loc_name = $miesta_terms[0];
            $venue_id = $venue_map[ mb_strtolower( trim( $loc_name ) ) ] ?? 0;
            if ( ! $venue_id ) $location_text = $loc_name;
        }

        // Status
        $status = ( $post->post_status === 'publish' ) ? 'active' : 'draft';

        // Ulož do kss_events
        $data = [
            'title'          => $post->post_title,
            'description'    => $post->post_content,
            'date_start'     => $dt['date'],
            'time_start'     => $dt['time'],
            'date_end'       => null,
            'time_end'       => null,
            'cover_image_id' => $cover_id ?: null,
            'venue_id'       => $venue_id,
            'hall_id'        => 0,
            'location_text'  => $location_text ?: null,
            'event_type'     => 'predstavenie',
            'status'         => $status,
            'is_online'      => 0,
            'show_on_pos'    => ( $status === 'active' ) ? 1 : 0,
            'is_unnumbered'  => 0,
            'total_capacity' => 0,
            'max_pos'        => 0,
            'max_online'     => 0,
            'block_from_hours'          => 0,
            'reservation_validity_days' => 3,
        ];

        $event_id = KSS_DB::save_event( $data, 0 );
        if ( ! $event_id ) {
            $stats['failed'][] = [ 'title' => $post->post_title, 'reason' => 'KSS_DB::save_event() vrátilo false' ];
            continue;
        }

        // Kategórie
        $typ_terms = wp_get_post_terms( $post->ID, 'typ-podujatia', [ 'fields' => 'names' ] );
        if ( ! is_wp_error( $typ_terms ) ) {
            $cat_ids = array_filter( array_map( 'kss_mig_ensure_cat', $typ_terms ) );
        } else {
            $cat_ids = [];
        }

        // Sync WP post (CPT kss_event)
        KSS_CPT::sync_post( array_merge( $data, [
            'kss_event_cat' => $cat_ids,
            'photo_gallery' => '',
            'event_slug'    => sanitize_title( $post->post_title ),
        ] ), $event_id );

        $stats['ok']++;
    }

    // Označiť mode ako hotový
    $done = (array) get_option( KSS_MIG_DONE_OPT, [] );
    if ( ! in_array( $mode, $done, true ) ) $done[] = $mode;
    update_option( KSS_MIG_DONE_OPT, $done );

    // ─── Výstup štatistiky ──────────────────────────────────────────────────
    $total = count( $posts );
    echo '<div class="notice notice-success"><p>✅ Migrácia dokončená.</p></div>';
    echo '<table class="widefat" style="max-width:600px;margin-top:16px"><tbody>';
    printf( '<tr><th>Celkom nájdených</th><td>%d</td></tr>',   $total );
    printf( '<tr><th>Úspešne prenesených</th><td><strong>%d</strong></td></tr>', $stats['ok'] );
    printf( '<tr><th>Zlyhalo</th><td>%d</td></tr>',            count( $stats['failed'] ) );
    printf( '<tr><th>Obrázok z meta poľa</th><td>%d</td></tr>',   $stats['img_meta'] );
    printf( '<tr><th>Obrázok z obsahu</th><td>%d</td></tr>',      $stats['img_content'] );
    printf( '<tr><th>Bez obrázka</th><td>%d</td></tr>',           $stats['img_none'] );
    echo '</tbody></table>';

    if ( $stats['failed'] ) {
        echo '<h3>Zlyhané záznamy</h3><table class="widefat" style="max-width:800px"><thead><tr><th>Titul</th><th>Dôvod</th></tr></thead><tbody>';
        foreach ( $stats['failed'] as $f ) {
            printf( '<tr><td>%s</td><td>%s</td></tr>', esc_html( $f['title'] ), esc_html( $f['reason'] ) );
        }
        echo '</tbody></table>';
    }
}

// ─── Preview strana (pred migráciou) ─────────────────────────────────────────
function kss_mig_show_preview( string $mode ): void {
    $detected = kss_mig_detect_keys();
    $has_class = ! empty( get_posts( [ 'post_type' => 'class', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ] ) );

    if ( ! $has_class ) {
        echo '<div class="notice notice-error"><p>❌ Nenašli sa žiadne posty s post_type = <code>class</code>. Je Timetable plugin aktívny?</p></div>';
        return;
    }

    echo '<h2>Diagnostika</h2>';

    // Všetky meta kľúče prvého postu
    $sample_id = get_posts( [ 'post_type' => 'class', 'post_status' => 'any', 'posts_per_page' => 1, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids' ] )[0] ?? 0;
    if ( $sample_id ) {
        echo '<details style="margin-bottom:16px"><summary style="cursor:pointer;font-weight:600">Meta kľúče vzorového postu (ID ' . (int) $sample_id . ')</summary>';
        echo '<table class="widefat" style="max-width:900px;margin-top:8px"><thead><tr><th>Meta kľúč</th><th>Hodnota (skrátená)</th></tr></thead><tbody>';
        foreach ( $detected['all_keys'] as $k => $v ) {
            printf( '<tr><td><code>%s</code></td><td>%s</td></tr>', esc_html( $k ), esc_html( substr( (string) $v, 0, 120 ) ) );
        }
        echo '</tbody></table></details>';
    }

    // Forma na výber dátumového meta kľúča
    $date_opts  = $detected['date'];
    $image_opts = $detected['image'];

    $default_date  = $date_opts[0]  ?? '';
    $default_image = $image_opts[0] ?? '';

    echo '<h2>Nastavenia migrácie</h2>';
    echo '<form method="post">';
    wp_nonce_field( 'kss_mig_run_' . $mode, 'kss_mig_nonce' );
    echo '<input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';

    echo '<table class="form-table"><tbody>';

    // Dátumový meta kľúč
    echo '<tr><th>Meta kľúč pre dátum/čas začiatku</th><td>';
    if ( $date_opts ) {
        echo '<select name="date_key" style="width:300px">';
        foreach ( $date_opts as $k ) {
            $val = esc_html( (string) ( $detected['all_keys'][ $k ] ?? '' ) );
            printf( '<option value="%s">%s &nbsp;→ &nbsp;%s</option>', esc_attr( $k ), esc_html( $k ), esc_attr( substr( $val, 0, 60 ) ) );
        }
        echo '</select>';
    } else {
        echo '<input type="text" name="date_key" value="" style="width:300px" placeholder="napr. _ct_event_date">';
        echo '<p class="description">⚠️ Automaticky sa nenašiel žiadny dátumový kľúč. Zadaj manuálne.</p>';
    }
    echo '</td></tr>';

    // Obrázok meta kľúč
    echo '<tr><th>Meta kľúč pre obrázok podujatia</th><td>';
    if ( $image_opts ) {
        echo '<select name="image_key" style="width:300px"><option value="">(žiadny / použiť len obsah)</option>';
        foreach ( $image_opts as $k ) {
            $val = esc_html( (string) ( $detected['all_keys'][ $k ] ?? '' ) );
            printf( '<option value="%s">%s &nbsp;→ &nbsp;%s</option>', esc_attr( $k ), esc_html( $k ), esc_attr( substr( $val, 0, 60 ) ) );
        }
        echo '</select>';
    } else {
        echo '<input type="text" name="image_key" value="" style="width:300px" placeholder="napr. _event_image">';
    }
    echo '</td></tr>';
    echo '</tbody></table>';

    // Počet podujatí
    if ( $default_date ) {
        $preview_posts = kss_mig_get_posts( $mode, $default_date );
        $count = count( $preview_posts );

        echo '<div class="notice notice-info" style="display:inline-block;padding:10px 16px;margin:16px 0">';
        if ( $mode === 'future' ) {
            printf( '<p>📅 Nájdených <strong>%d podujatí</strong> s dátumom ≥ dnes (<code>%s</code>), ktoré budú prenesené.</p>', $count, date( 'Y-m-d' ) );
        } else {
            printf( '<p>📅 Nájdených <strong>%d podujatí</strong> celkovo, ktoré budú prenesené.</p>', $count );
        }

        if ( $count > 0 ) {
            echo '<details style="margin-top:8px"><summary style="cursor:pointer">Zobraziť zoznam</summary>';
            echo '<table class="widefat" style="margin-top:8px"><thead><tr><th>Titul</th><th>Dátum (raw)</th><th>Dátum (parsovaný)</th><th>Status</th></tr></thead><tbody>';
            foreach ( $preview_posts as $p ) {
                $raw = (string) get_post_meta( $p->ID, $default_date, true );
                $dt  = kss_mig_parse_dt( $raw );
                printf(
                    '<tr><td>%s</td><td><code>%s</code></td><td>%s</td><td>%s</td></tr>',
                    esc_html( $p->post_title ),
                    esc_html( substr( $raw, 0, 40 ) ),
                    $dt ? esc_html( $dt['date'] . ' ' . $dt['time'] ) : '<span style="color:red">CHYBA</span>',
                    esc_html( $p->post_status )
                );
            }
            echo '</tbody></table></details>';
        }
        echo '</div>';
    } else {
        echo '<div class="notice notice-warning"><p>⚠️ Zadaj meta kľúč pre dátum aby sa zobrazil počet podujatí.</p></div>';
    }

    echo '<p>';
    echo '<button type="submit" class="button button-primary" style="font-size:15px;height:38px;padding:0 20px">';
    echo '▶ Spustiť migráciu (mode=' . esc_html( $mode ) . ')';
    echo '</button>';
    echo ' &nbsp; <a href="' . esc_url( admin_url( 'admin.php?page=kss-ticketing' ) ) . '" class="button">Zrušiť</a>';
    echo '</p>';
    echo '</form>';
}

// ─── Hlavný render ────────────────────────────────────────────────────────────
function kss_mig_page(): void {
    $mode  = sanitize_key( $_REQUEST['mode'] ?? 'future' );
    if ( ! in_array( $mode, [ 'future', 'all' ], true ) ) $mode = 'future';
    $force = ! empty( $_GET['force'] );

    echo '<div class="wrap">';
    echo '<h1>🚀 Migrácia Timetable WP → KaSS podujatia</h1>';

    // Mode prepínač
    echo '<p>';
    echo '<a href="' . esc_url( add_query_arg( [ 'page' => 'kss-mig-timetable', 'mode' => 'future' ] , admin_url('admin.php') ) ) . '" class="button' . ( $mode === 'future' ? ' button-primary' : '' ) . '">Iba budúce (mode=future)</a> ';
    echo '<a href="' . esc_url( add_query_arg( [ 'page' => 'kss-mig-timetable', 'mode' => 'all' ] , admin_url('admin.php') ) ) . '" class="button' . ( $mode === 'all' ? ' button-primary' : '' ) . '">Všetky (mode=all)</a>';
    echo '</p>';

    $done_modes = (array) get_option( KSS_MIG_DONE_OPT, [] );

    if ( in_array( $mode, $done_modes, true ) && ! $force ) {
        echo '<div class="notice notice-warning"><p>';
        printf( '⚠️ Migrácia pre <strong>mode=%s</strong> už prebehla. Ak chceš spustiť znovu, klikni sem: ', esc_html( $mode ) );
        echo '<a href="' . esc_url( add_query_arg( [ 'page' => 'kss-mig-timetable', 'mode' => $mode, 'force' => 1 ], admin_url( 'admin.php' ) ) ) . '">Spustiť znovu (force=1)</a>';
        echo '</p></div></div>';
        return;
    }

    // POST → spusti
    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        ! empty( $_POST['kss_mig_nonce'] ) &&
        wp_verify_nonce( $_POST['kss_mig_nonce'], 'kss_mig_run_' . $mode )
    ) {
        $date_key  = sanitize_key( $_POST['date_key']  ?? '' );
        $image_key = sanitize_text_field( $_POST['image_key'] ?? '' );
        if ( $date_key === '' ) {
            echo '<div class="notice notice-error"><p>❌ Meta kľúč pre dátum nesmie byť prázdny.</p></div>';
        } else {
            kss_mig_run( $mode, $date_key, $image_key );
        }
        echo '</div>';
        return;
    }

    // GET → preview
    kss_mig_show_preview( $mode );
    echo '</div>';
}
