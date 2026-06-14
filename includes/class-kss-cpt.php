<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom Post Type, taxonomy, OG tags, and frontend shortcodes for KSS events.
 */
class KSS_CPT {

    public static function init(): void {
        add_action( 'init',              [ __CLASS__, 'register_cpt' ], 0 );
        add_action( 'init',              [ __CLASS__, 'register_taxonomy' ], 0 );
        add_action( 'init',              [ __CLASS__, 'ensure_terms' ], 1 );
        add_action( 'wp_head',           [ __CLASS__, 'og_tags' ] );
        add_filter( 'the_content',       [ __CLASS__, 'inject_event_content' ] );
        add_filter( 'template_include',  [ __CLASS__, 'event_template' ] );
        add_action( 'wp_enqueue_scripts',[ __CLASS__, 'enqueue' ] );
        add_action( 'wp_head',           [ __CLASS__, 'hide_avada_banner' ], 999 );
        add_shortcode( 'kss_program',    [ __CLASS__, 'shortcode_program' ] );
        add_shortcode( 'kss_archiv',     [ __CLASS__, 'shortcode_archiv' ] );
        add_shortcode( 'kss_galeria',    [ __CLASS__, 'shortcode_galeria' ] );
        add_shortcode( 'kss_fotoreporty',[ __CLASS__, 'shortcode_fotoreporty' ] );
    }

    public static function hide_avada_banner(): void {
        if ( ! is_singular( 'kss_event' ) ) return;
        echo '<style>
        .fusion-page-title-bar,.fusion-page-title-row,.fusion-page-title-wrapper{display:none!important}
        .kss-event-sidebar{flex:0 0 380px!important;width:380px!important;display:flex!important;flex-direction:column!important;gap:10px!important;background:transparent!important;}
        .kss-event-sidebar-poster-box{background:#2d2f35!important;border-radius:8px!important;overflow:hidden!important;}
        .kss-event-sidebar-info-box{background:#2d2f35!important;border-radius:8px!important;overflow:hidden!important;}
        .kss-event-sidebar-cover{width:100%!important;height:auto!important;display:block!important;object-fit:unset!important;aspect-ratio:unset!important;max-width:100%!important;}
        .kss-event-sidebar-meta{padding:16px 18px!important;display:flex!important;flex-direction:column!important;gap:10px!important;}
        .kss-event-meta-row{display:flex!important;align-items:flex-start!important;gap:10px!important;font-size:.9rem!important;color:#ddd!important;}
        </style>';
    }

    public static function event_template( string $template ): string {
        if ( is_singular( 'kss_event' ) ) {
            $custom = KSS_PLUGIN_DIR . 'public/views/single-kss-event.php';
            if ( file_exists( $custom ) ) return $custom;
        }
        return $template;
    }

    // =========================================================================
    // CPT + Taxonomy
    // =========================================================================

    public static function register_cpt(): void {
        register_post_type( 'kss_event', [
            'labels' => [
                'name'          => 'Podujatia',
                'singular_name' => 'Podujatie',
            ],
            'public'             => true,
            'has_archive'        => false,
            'rewrite'            => [ 'slug' => 'podujatia', 'with_front' => false ],
            'show_ui'            => false,
            'show_in_menu'       => false,
            'show_in_nav_menus'  => true,
            'show_in_rest'       => true,
            'supports'           => [ 'title', 'editor', 'thumbnail', 'custom-fields' ],
            'taxonomies'         => [ 'kss_event_cat' ],
        ] );
    }

    public static function register_taxonomy(): void {
        register_taxonomy( 'kss_event_cat', 'kss_event', [
            'labels' => [
                'name'          => 'Kategórie podujatí',
                'singular_name' => 'Kategória',
                'add_new_item'  => 'Pridať kategóriu',
                'edit_item'     => 'Upraviť kategóriu',
                'search_items'  => 'Hľadať kategórie',
                'all_items'     => 'Všetky kategórie',
                'menu_name'     => 'Kategórie',
            ],
            'hierarchical'   => true,
            'public'         => true,
            'show_ui'        => true,
            'show_in_menu'   => false,
            'show_in_rest'   => true,
            'rewrite'        => [ 'slug' => 'kategoria', 'with_front' => false ],
        ] );
    }

    /** Creates the 4 fixed taxonomy terms if they don't exist yet. */
    public static function ensure_terms(): void {
        $terms = [
            'galeria'       => 'Galéria',
            'filmovy-klub'  => 'Filmový klub FK\'93',
            'kniznica'      => 'Knižnica',
            'top-podujatia' => 'Top podujatia',
        ];
        foreach ( $terms as $slug => $name ) {
            if ( ! get_term_by( 'slug', $slug, 'kss_event_cat' ) ) {
                wp_insert_term( $name, 'kss_event_cat', [ 'slug' => $slug ] );
            }
        }
    }

    public static function add_category_menu(): void {
        add_submenu_page(
            'kss-ticketing',
            'Kategórie podujatí',
            'Kategórie',
            'manage_options',
            'edit-tags.php?taxonomy=kss_event_cat&post_type=kss_event'
        );
    }

    // =========================================================================
    // WP post sync
    // =========================================================================

    /**
     * Create or update the WP post that mirrors a KSS event.
     * Called after KSS_DB::save_event() succeeds.
     */
    public static function sync_post( array $data, int $event_id ): void {
        $post_id = (int) self::get_post_id( $event_id );

        $wp_status = ( ( $data['status'] ?? 'draft' ) === 'active' ) ? 'publish' : 'draft';

        $post_arr = [
            'post_type'    => 'kss_event',
            'post_title'   => wp_strip_all_tags( $data['title'] ?? '' ),
            'post_content' => $data['description'] ?? '',
            'post_status'  => $wp_status,
        ];

        if ( ! empty( $data['event_slug'] ) ) {
            $post_arr['post_name'] = $data['event_slug'];
        }

        if ( $post_id && get_post( $post_id ) ) {
            $post_arr['ID'] = $post_id;
            wp_update_post( $post_arr );
        } else {
            $post_id = wp_insert_post( $post_arr );
            if ( is_wp_error( $post_id ) || ! $post_id ) return;
            update_post_meta( $post_id, '_kss_event_id', $event_id );
            // Save post_id → event row
            global $wpdb;
            $wpdb->update( $wpdb->prefix . 'kss_events', [ 'post_id' => $post_id ], [ 'id' => $event_id ] );
        }

        // Featured image (náhľad — used in program lists, NOT as Avada page header).
        if ( ! empty( $data['cover_image_id'] ) ) {
            set_post_thumbnail( $post_id, (int) $data['cover_image_id'] );
        }

        // Disable Avada page title bar for all kss_event posts.
        $fusion = get_post_meta( $post_id, '_fusion', true );
        if ( ! is_array( $fusion ) ) $fusion = [];
        $fusion['page_title_bar'] = 'hide';
        update_post_meta( $post_id, '_fusion', $fusion );

        // Taxonomy terms — sekcia (radio) + top flag (checkbox).
        if ( array_key_exists( 'kss_sekcia', $data ) || array_key_exists( 'kss_top', $data ) ) {
            $term_ids = [];
            $sekcia   = $data['kss_sekcia'] ?? '';
            if ( $sekcia ) {
                $t = get_term_by( 'slug', $sekcia, 'kss_event_cat' );
                if ( $t ) $term_ids[] = $t->term_id;
            }
            if ( ! empty( $data['kss_top'] ) ) {
                $t = get_term_by( 'slug', 'top-podujatia', 'kss_event_cat' );
                if ( $t ) $term_ids[] = $t->term_id;
            }
            wp_set_post_terms( $post_id, $term_ids, 'kss_event_cat' );
        }

        // Photo gallery
        if ( isset( $data['photo_gallery'] ) ) {
            update_post_meta( $post_id, '_kss_photo_gallery', sanitize_text_field( $data['photo_gallery'] ) );
        }
    }

    /** Returns the WP post_id for a KSS event (reads from DB). */
    public static function get_post_id( int $event_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->prefix}kss_events WHERE id = %d",
            $event_id
        ) );
    }

    /** Returns the public URL for a KSS event (CPT permalink or fallback). */
    public static function get_event_url( object $event ): string {
        if ( ! empty( $event->post_id ) ) {
            $url = get_permalink( (int) $event->post_id );
            if ( $url ) return $url;
        }
        // Fallback: kss_tickets shortcode page
        $page_id = get_option( 'kss_tickets_page_id' );
        if ( $page_id ) {
            return add_query_arg( 'event_id', $event->id, get_permalink( $page_id ) );
        }
        return home_url( '/' );
    }

    // =========================================================================
    // OG meta tags
    // =========================================================================

    public static function og_tags(): void {
        if ( ! is_singular( 'kss_event' ) ) return;

        $post     = get_queried_object();
        if ( ! $post ) return;

        $event_id = (int) get_post_meta( $post->ID, '_kss_event_id', true );
        $event    = $event_id ? KSS_DB::get_event( $event_id ) : null;

        $title = get_the_title( $post );
        $desc  = $event ? wp_strip_all_tags( $event->description ?? '' ) : '';
        $desc  = $desc ? mb_substr( $desc, 0, 200 ) : get_bloginfo( 'description' );
        $image = '';
        if ( $event && $event->cover_image_id ) {
            $image = (string) wp_get_attachment_image_url( (int) $event->cover_image_id, 'large' );
        }
        if ( ! $image ) {
            $image = (string) ( get_the_post_thumbnail_url( $post, 'large' ) ?: '' );
        }
        ?>
        <meta property="og:type" content="article">
        <meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
        <meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
        <meta property="og:url" content="<?php echo esc_url( get_permalink( $post ) ); ?>">
        <?php if ( $image ) : ?>
        <meta property="og:image" content="<?php echo esc_url( $image ); ?>">
        <?php endif; ?>
        <meta name="description" content="<?php echo esc_attr( $desc ); ?>">
        <?php
    }

    // =========================================================================
    // Single event content injection
    // =========================================================================

    public static function inject_event_content( string $content ): string {
        if ( ! is_singular( 'kss_event' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }

        $post     = get_queried_object();
        $event_id = (int) get_post_meta( $post->ID, '_kss_event_id', true );
        if ( ! $event_id ) return $content;

        $event = KSS_DB::get_event( $event_id );
        if ( ! $event ) return $content;

        // Poster for sidebar (falls back to cover/náhľad if no dedicated poster).
        $poster_id = ! empty( $event->poster_image_id ) ? (int) $event->poster_image_id
                   : ( ! empty( $event->cover_image_id ) ? (int) $event->cover_image_id : 0 );
        $cover_url = $poster_id ? wp_get_attachment_image_url( $poster_id, 'large' ) : '';
        $location  = trim( $event->venue_name ?? '' );

        // Date string
        $date_str = date_i18n( 'j. F Y', strtotime( $event->date_start ) );
        if ( $event->time_start ) {
            $date_str .= ', ' . substr( $event->time_start, 0, 5 ) . ' h';
        }
        if ( $event->date_end && $event->date_end !== $event->date_start ) {
            $date_str = date_i18n( 'j. F Y', strtotime( $event->date_start ) )
                      . ' – '
                      . date_i18n( 'j. F Y', strtotime( $event->date_end ) );
        }

        // Prices
        $prices   = KSS_Event::get_prices( $event_id );
        $min_price = $prices ? min( array_column( (array) $prices, 'price' ) ) : null;

        // Photo gallery
        $photo_gallery = get_post_meta( $post->ID, '_kss_photo_gallery', true );
        $gallery_ids   = $photo_gallery
            ? array_filter( array_map( 'intval', explode( ',', $photo_gallery ) ) )
            : [];

        ob_start();
        ?>
        <div class="kss-event-page">

            <!-- Two-column layout: poster LEFT, content RIGHT -->
            <div class="kss-event-layout">

                <!-- Left: poster + price + button -->
                <div class="kss-event-sidebar">
                    <?php if ( $cover_url ) : ?>
                    <div class="kss-event-sidebar-poster-box">
                        <img class="kss-event-sidebar-cover"
                             src="<?php echo esc_url( $cover_url ); ?>"
                             alt="<?php echo esc_attr( $event->title ); ?>">
                    </div>
                    <?php endif; ?>

                    <div class="kss-event-sidebar-info-box">
                        <div class="kss-event-sidebar-meta">
                            <div class="kss-event-meta-row">
                                <span class="kss-meta-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span>
                                <span><?php echo esc_html( $date_str ); ?></span>
                            </div>
                            <?php if ( $location ) : ?>
                            <div class="kss-event-meta-row">
                                <span class="kss-meta-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg></span>
                                <span><?php echo esc_html( $location ); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ( $min_price !== null && $min_price > 0 ) : ?>
                            <div class="kss-event-meta-row">
                                <span class="kss-meta-icon"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9z"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg></span>
                                <span>od <?php echo esc_html( number_format( (float) $min_price, 2, ',', ' ' ) ); ?> €</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ( $event->is_online && KSS_Event::is_online_open( $event ) ) : ?>
                            <a href="<?php echo esc_url( self::get_tickets_page_url( $event_id ) ); ?>" class="kss-btn-buy">Kúpiť vstupenku</a>
                        <?php elseif ( $event->show_on_pos && ! $event->is_online ) : ?>
                            <div class="kss-btn-pos-info">Vstupenky v pokladni</div>
                        <?php else : ?>
                            <div class="kss-btn-free-entry">Voľný vstup</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right: title + date + venue + description + gallery -->
                <div class="kss-event-main">

                    <h1 class="kss-single-event-title"><?php echo esc_html( $event->title ); ?></h1>

                    <?php if ( $content ) : ?>
                        <div class="kss-event-description"><?php echo $content; ?></div>
                    <?php endif; ?>

                    <?php if ( $gallery_ids ) : ?>
                        <div class="kss-photo-gallery">
                            <h3>Fotogaléria</h3>
                            <div class="kss-gallery-grid">
                            <?php foreach ( $gallery_ids as $att_id ) :
                                $img_url  = wp_get_attachment_image_url( $att_id, 'medium' );
                                $full_url = wp_get_attachment_image_url( $att_id, 'full' );
                                if ( ! $img_url ) continue;
                            ?>
                                <a href="<?php echo esc_url( $full_url ); ?>" class="kss-gallery-item" target="_blank">
                                    <img src="<?php echo esc_url( $img_url ); ?>" loading="lazy" alt="">
                                </a>
                            <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php
                    // Back link for child events
                    if ( ! empty( $event->parent_event_id ) ) :
                        $parent_ev = KSS_DB::get_event( (int) $event->parent_event_id );
                        if ( $parent_ev ) :
                            $parent_pid = KSS_CPT::get_post_id( (int) $parent_ev->id );
                            $parent_url = $parent_pid ? get_permalink( $parent_pid ) : '';
                            if ( $parent_url ) : ?>
                    <div class="kss-back-to-master">
                        <a href="<?php echo esc_url( $parent_url ); ?>" class="kss-back-link">
                            ← <?php echo esc_html( $parent_ev->title ); ?>
                        </a>
                    </div>
                            <?php endif;
                        endif;
                    endif;

                    // Termíny section for master events
                    $children = KSS_DB::get_child_events( $event_id );
                    if ( $children ) : ?>
                    <div class="kss-terminy">
                        <h2 class="kss-terminy-title"><?php esc_html_e( 'Termíny', KSS_TEXT_DOMAIN ); ?></h2>
                        <div class="kss-terminy-list">
                        <?php foreach ( $children as $ch ) :
                            $ch_pid = KSS_CPT::get_post_id( (int) $ch->id );
                            $ch_url = $ch_pid ? get_permalink( $ch_pid ) : '#';
                            $ch_date = date_i18n( 'j. F Y', strtotime( $ch->date_start ) );
                            if ( $ch->time_start ) $ch_date .= ', ' . substr( $ch->time_start, 0, 5 ) . ' h';
                            $ch_location = trim( $ch->venue_name ?? '' );
                            $ch_prices   = KSS_DB::get_event_prices( (int) $ch->id );
                            $ch_min      = $ch_prices ? min( array_column( (array) $ch_prices, 'price' ) ) : null;
                        ?>
                            <div class="kss-termin-row">
                                <div class="kss-termin-info">
                                    <span class="kss-termin-date"><?php echo esc_html( $ch_date ); ?></span>
                                    <?php if ( $ch_location ) : ?>
                                    <span class="kss-termin-location"><?php echo esc_html( $ch_location ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $ch_min !== null && $ch_min > 0 ) : ?>
                                    <span class="kss-termin-price">od <?php echo esc_html( number_format( (float) $ch_min, 2, ',', ' ' ) ); ?> €</span>
                                    <?php endif; ?>
                                </div>
                                <div class="kss-termin-action">
                                    <?php if ( $ch->is_online && KSS_Event::is_online_open( $ch ) ) : ?>
                                        <a href="<?php echo esc_url( self::get_tickets_page_url( (int) $ch->id ) ); ?>" class="kss-btn-buy kss-btn-sm">Kúpiť vstupenku</a>
                                    <?php elseif ( $ch->show_on_pos && ! $ch->is_online ) : ?>
                                        <a href="<?php echo esc_url( $ch_url ); ?>" class="kss-btn-pos-info kss-btn-sm">Vstupenky v pokladni</a>
                                    <?php else : ?>
                                        <a href="<?php echo esc_url( $ch_url ); ?>" class="kss-btn-free-entry kss-btn-sm">Voľný vstup</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>

            </div><!-- .kss-event-layout -->

        </div><!-- .kss-event-page -->
        <?php

        return ob_get_clean();
    }

    // =========================================================================
    // Tickets page URL helper
    // =========================================================================

    public static function get_tickets_page_url( int $event_id ): string {
        global $wpdb;
        $page_id = (int) $wpdb->get_var(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_status = 'publish' AND post_type = 'page'
               AND post_content LIKE '%[kss_tickets%'
             LIMIT 1"
        );
        if ( ! $page_id ) return '#';
        return add_query_arg( 'event_id', $event_id, get_permalink( $page_id ) );
    }

    // =========================================================================
    // Enqueue frontend assets
    // =========================================================================

    public static function enqueue(): void {
        $need_program = false;

        if ( is_singular( 'kss_event' ) ) {
            $need_program = true;
        }

        if ( is_page() ) {
            $content = get_post()->post_content ?? '';
            foreach ( [ 'kss_program', 'kss_archiv', 'kss_galeria', 'kss_fotoreporty' ] as $sc ) {
                if ( has_shortcode( $content, $sc ) ) { $need_program = true; break; }
            }
        }

        if ( $need_program ) {
            wp_enqueue_style( 'kss-program', KSS_PLUGIN_URL . 'assets/css/program.css', [], KSS_VERSION );
            // Inline override — runs after Avada so it wins.
            add_action( 'wp_head', [ __CLASS__, 'program_override_css' ], 999 );
        }

    }

    public static function program_override_css(): void {
        ?>
        <style>
        .kss-program { background:#21242a!important; border-radius:6px!important; padding:8px 28px!important; }
        .kss-program-month-title { color:#fff!important; border-bottom:1px solid #e05060!important; text-transform:uppercase!important; letter-spacing:.06em!important; margin-bottom:8px!important; }
        .kss-program-list { display:flex!important; flex-direction:column!important; }
        .kss-program-item { display:flex!important; align-items:center!important; padding:8px 0!important; border-bottom:1px solid rgba(255,255,255,.08)!important; border-top:none!important; border-left:none!important; border-right:none!important; background:transparent!important; text-decoration:none!important; color:#fff!important; box-shadow:none!important; margin:0!important; gap:0!important; }
        .kss-program-item:last-child { border-bottom:none!important; }
        .kss-program-item:hover { background:rgba(255,255,255,.07)!important; }
        .kss-program-item-thumb { flex:0 0 60px!important; width:60px!important; height:60px!important; min-width:60px!important; max-width:60px!important; overflow:hidden!important; border-radius:3px!important; margin-right:16px!important; margin-bottom:0!important; display:block!important; }
        .kss-program-item-thumb img { width:60px!important; height:60px!important; max-width:60px!important; min-width:0!important; object-fit:cover!important; display:block!important; margin:0!important; padding:0!important; border:none!important; }
        .kss-program-item-thumb-empty { width:60px!important; height:60px!important; background:#3a3a3a!important; }
        .kss-program-item-date { flex:0 0 60px!important; width:60px!important; display:flex!important; flex-direction:column!important; align-items:center!important; margin-right:20px!important; line-height:1.1!important; }
        .kss-program-item-day { font-size:1.5rem!important; font-weight:700!important; color:#e05060!important; line-height:1!important; display:block!important; }
        .kss-program-item-month { font-size:.78rem!important; color:#e05060!important; text-transform:lowercase!important; display:block!important; }
        .kss-program-item-info { flex:1!important; min-width:0!important; display:flex!important; flex-direction:column!important; gap:2px!important; }
        .kss-program-item-meta { font-size:.8rem!important; color:#aaa!important; line-height:1.3!important; display:block!important; }
        .kss-program-item-title { font-size:.95rem!important; font-weight:700!important; color:#fff!important; white-space:nowrap!important; overflow:hidden!important; text-overflow:ellipsis!important; display:block!important; margin:0!important; padding:0!important; }
        .kss-program-item-action { flex:0 0 auto!important; margin-left:16px!important; }
        .kss-pill { display:inline-block!important; padding:7px 18px!important; border-radius:4px!important; font-size:.8rem!important; font-weight:600!important; white-space:nowrap!important; text-transform:lowercase!important; }
        .kss-pill-buy,.kss-pill-pos { background:#e05060!important; color:#fff!important; }
        .kss-pill-free { background:transparent!important; color:#e05060!important; border:1px solid #e05060!important; }
        .kss-program-grid { display:grid!important; grid-template-columns:repeat(var(--kss-cols,4),1fr)!important; gap:16px!important; padding:16px!important; }
        .kss-program-card { display:flex!important; flex-direction:column!important; background:#2d2f35!important; border-radius:6px!important; overflow:hidden!important; text-decoration:none!important; color:inherit!important; }
        .kss-program-card-img { width:100%!important; aspect-ratio:3/2!important; object-fit:cover!important; display:block!important; }
        .kss-program-card-img-empty { width:100%!important; aspect-ratio:3/2!important; background:#3a3a3a!important; }
        .kss-program-card-body { padding:12px 14px 14px!important; display:flex!important; flex-direction:column!important; gap:4px!important; }
        .kss-program-card-title { font-size:.95rem!important; font-weight:700!important; color:#fff!important; line-height:1.3!important; }
        .kss-program-card-meta { font-size:.78rem!important; color:#aaa!important; line-height:1.3!important; }
        .kss-program--noimage .kss-program-item--noimage { display:flex!important; align-items:flex-start!important; padding:10px 0!important; border-bottom:1px solid rgba(255,255,255,.08)!important; background:transparent!important; text-decoration:none!important; color:inherit!important; gap:0!important; }
        .kss-program--noimage .kss-program-item--noimage:last-child { border-bottom:none!important; }
        .kss-program-item-desc { font-size:.82rem!important; color:#999!important; line-height:1.4!important; margin-top:2px!important; white-space:normal!important; }
        </style>
        <?php
    }

    // =========================================================================
    // Internal query helper
    // =========================================================================

    private static function query_events( array $args ): array {
        global $wpdb;
        $ev = $wpdb->prefix . 'kss_events';
        $vn = $wpdb->prefix . 'kss_venues';
        $hl = $wpdb->prefix . 'kss_halls';

        $where  = [ "e.status = 'active'" ];
        $params = [];
        $today  = current_time( 'Y-m-d' );

        if ( ! empty( $args['upcoming'] ) ) {
            $where[]  = 'e.date_start >= %s';
            $params[] = $today;
        }
        if ( ! empty( $args['past'] ) ) {
            $where[]  = 'e.date_start < %s';
            $params[] = $today;
        }
        if ( ! empty( $args['year'] ) ) {
            $where[]  = 'YEAR(e.date_start) = %d';
            $params[] = (int) $args['year'];
        }
        if ( ! empty( $args['event_type'] ) ) {
            $where[]  = 'e.event_type = %s';
            $params[] = $args['event_type'];
        }

        // Gallery filter: WP post meta _kss_photo_gallery must be non-empty.
        if ( ! empty( $args['has_gallery'] ) ) {
            $gal_ids = $wpdb->get_col(
                "SELECT CAST(meta_value AS UNSIGNED) FROM {$wpdb->postmeta}
                 WHERE meta_key = '_kss_photo_gallery' AND meta_value != '' AND meta_value IS NOT NULL"
            );
            // meta_value is post_id; we need kss_events.post_id
            $gal_post_ids = $wpdb->get_col(
                "SELECT post_id FROM {$wpdb->postmeta}
                 WHERE meta_key = '_kss_photo_gallery' AND meta_value != ''"
            );
            if ( empty( $gal_post_ids ) ) return [];
            $in      = implode( ',', array_map( 'intval', $gal_post_ids ) );
            $where[] = "e.post_id IN ({$in})";
        }

        // Category filter via WP taxonomy.
        $sekcia_slugs = [ 'galeria', 'filmovy-klub', 'kniznica' ];

        if ( ! empty( $args['category'] ) ) {
            // Explicit category: filter to posts with that exact term.
            $term = get_term_by( 'slug', sanitize_key( $args['category'] ), 'kss_event_cat' );
            if ( ! $term ) return [];
            $post_ids = get_posts( [
                'post_type'   => 'kss_event',
                'numberposts' => -1,
                'tax_query'   => [ [
                    'taxonomy' => 'kss_event_cat',
                    'field'    => 'term_id',
                    'terms'    => $term->term_id,
                ] ],
                'fields'      => 'ids',
            ] );
            if ( empty( $post_ids ) ) return [];
            $in      = implode( ',', array_map( 'intval', $post_ids ) );
            $where[] = "e.post_id IN ({$in})";
        } else {
            // Default (no category): exclude posts that have ONLY top-podujatia and no sekcia.
            $top_term = get_term_by( 'slug', 'top-podujatia', 'kss_event_cat' );
            if ( $top_term ) {
                $top_ids = get_posts( [
                    'post_type'   => 'kss_event',
                    'numberposts' => -1,
                    'tax_query'   => [ [
                        'taxonomy' => 'kss_event_cat',
                        'field'    => 'term_id',
                        'terms'    => $top_term->term_id,
                    ] ],
                    'fields' => 'ids',
                ] );
                if ( $top_ids ) {
                    // Posts with at least one sekcia term.
                    $sekcia_term_ids = array_filter( array_map(
                        function( $s ) { $t = get_term_by( 'slug', $s, 'kss_event_cat' ); return $t ? $t->term_id : 0; },
                        $sekcia_slugs
                    ) );
                    $sekcia_ids = $sekcia_term_ids ? get_posts( [
                        'post_type'   => 'kss_event',
                        'numberposts' => -1,
                        'tax_query'   => [ [
                            'taxonomy' => 'kss_event_cat',
                            'field'    => 'term_id',
                            'terms'    => array_values( $sekcia_term_ids ),
                            'operator' => 'IN',
                        ] ],
                        'fields' => 'ids',
                    ] ) : [];
                    // top-only = has top but no sekcia.
                    $top_only = array_diff( $top_ids, $sekcia_ids );
                    if ( $top_only ) {
                        $in      = implode( ',', array_map( 'intval', $top_only ) );
                        $where[] = "(e.post_id IS NULL OR e.post_id NOT IN ({$in}))";
                    }
                }
            }
        }

        $where_sql = 'WHERE ' . implode( ' AND ', $where );
        $order     = ! empty( $args['past'] ) ? 'DESC' : 'ASC';
        $limit_sql = ! empty( $args['limit'] ) ? 'LIMIT ' . (int) $args['limit'] : '';

        $sql = "SELECT e.*, v.name AS venue_name, h.name AS hall_name
                FROM {$ev} e
                LEFT JOIN {$vn} v ON e.venue_id = v.id
                LEFT JOIN {$hl} h ON e.hall_id  = h.id
                {$where_sql}
                ORDER BY e.date_start {$order}, e.time_start {$order}
                {$limit_sql}";

        if ( $params ) {
            $sql = $wpdb->prepare( $sql, $params );
        }
        return $wpdb->get_results( $sql ) ?: [];
    }

    // =========================================================================
    // Shortcodes
    // =========================================================================

    /** [kss_program category="slug" layout="list|grid|list-noimage" columns="4"] */
    public static function shortcode_program( array $atts ): string {
        $atts = shortcode_atts( [
            'category' => '',
            'layout'   => 'list',
            'columns'  => '4',
        ], $atts );

        $layout  = in_array( $atts['layout'], [ 'list', 'grid', 'list-noimage' ], true ) ? $atts['layout'] : 'list';
        $columns = max( 2, min( 4, (int) $atts['columns'] ) );

        $args = [ 'upcoming' => true ];
        if ( $atts['category'] ) $args['category'] = $atts['category'];
        $events = self::query_events( $args );

        if ( $layout === 'grid' ) {
            return self::render_program_grid( $events, $columns );
        }

        // Group by month for list layouts.
        $by_month = [];
        foreach ( $events as $ev ) {
            $key = date( 'Y-m', strtotime( $ev->date_start ) );
            $by_month[ $key ][] = $ev;
        }

        if ( $layout === 'list-noimage' ) {
            return self::render_program_list_noimage( $by_month );
        }

        return self::render_program_list( $by_month );
    }

    // ── layout: list ──────────────────────────────────────────────────────────
    private static function render_program_list( array $by_month ): string {
        ob_start(); ?>
        <div class="kss-program">
        <?php if ( empty( $by_month ) ) : ?>
            <p class="kss-no-events">Momentálne nie sú naplánované žiadne podujatia.</p>
        <?php endif; ?>
        <?php foreach ( $by_month as $month_key => $month_events ) :
            $month_label = ucfirst( date_i18n( 'F Y', strtotime( $month_key . '-01' ) ) ); ?>
            <div class="kss-program-month">
                <h3 class="kss-program-month-title"><?php echo esc_html( $month_label ); ?></h3>
                <div class="kss-program-list">
                <?php foreach ( $month_events as $ev ) :
                    $url      = self::get_event_url( $ev );
                    $cover    = $ev->cover_image_id ? wp_get_attachment_image_url( (int) $ev->cover_image_id, 'medium' ) : '';
                    $location = $ev->venue_name ?: '';
                ?>
                    <a href="<?php echo esc_url( $url ); ?>" class="kss-program-item">
                        <div class="kss-program-item-thumb">
                            <?php if ( $cover ) : ?>
                                <img src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( $ev->title ); ?>" loading="lazy">
                            <?php else : ?>
                                <div class="kss-program-item-thumb-empty"></div>
                            <?php endif; ?>
                        </div>
                        <div class="kss-program-item-date">
                            <span class="kss-program-item-day"><?php echo esc_html( date_i18n( 'j.', strtotime( $ev->date_start ) ) ); ?></span>
                            <span class="kss-program-item-month"><?php echo esc_html( date_i18n( 'M', strtotime( $ev->date_start ) ) ); ?></span>
                        </div>
                        <div class="kss-program-item-info">
                            <div class="kss-program-item-meta">
                                <?php
                                if ( $ev->time_start ) {
                                    echo esc_html( str_replace( ':', '.', substr( $ev->time_start, 0, 5 ) ) ) . ' h';
                                    if ( $location ) echo ' &bull; ' . esc_html( $location );
                                } elseif ( $location ) {
                                    echo esc_html( $location );
                                }
                                ?>
                            </div>
                            <div class="kss-program-item-title"><?php echo esc_html( $ev->title ); ?></div>
                        </div>
                        <div class="kss-program-item-action">
                            <?php if ( $ev->is_online ) { ?>
                                <span class="kss-pill kss-pill-buy">kúpiť vstupenky</span>
                            <?php } elseif ( $ev->show_on_pos ) { ?>
                                <span class="kss-pill kss-pill-pos">kúpiť vstupenky</span>
                            <?php } else { ?>
                                <span class="kss-pill kss-pill-free">voľný vstup</span>
                            <?php } ?>
                        </div>
                    </a>
                <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <?php return ob_get_clean();
    }

    // ── layout: grid ──────────────────────────────────────────────────────────
    private static function render_program_grid( array $events, int $columns ): string {
        ob_start(); ?>
        <div class="kss-program kss-program-grid" style="--kss-cols:<?php echo $columns; ?>">
        <?php if ( empty( $events ) ) : ?>
            <p class="kss-no-events">Momentálne nie sú naplánované žiadne podujatia.</p>
        <?php endif; ?>
        <?php foreach ( $events as $ev ) :
            $url      = self::get_event_url( $ev );
            $cover    = $ev->cover_image_id ? wp_get_attachment_image_url( (int) $ev->cover_image_id, 'large' ) : '';
            $location = $ev->venue_name ?: '';
            $date_str = date_i18n( 'j. F Y', strtotime( $ev->date_start ) );
            if ( $ev->time_start ) $date_str .= ', ' . str_replace( ':', '.', substr( $ev->time_start, 0, 5 ) ) . ' h';
        ?>
            <a href="<?php echo esc_url( $url ); ?>" class="kss-program-card">
                <?php if ( $cover ) : ?>
                    <img class="kss-program-card-img" src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( $ev->title ); ?>" loading="lazy">
                <?php else : ?>
                    <div class="kss-program-card-img-empty"></div>
                <?php endif; ?>
                <div class="kss-program-card-body">
                    <div class="kss-program-card-title"><?php echo esc_html( $ev->title ); ?></div>
                    <div class="kss-program-card-meta">
                        <?php echo esc_html( $date_str ); ?>
                        <?php if ( $location ) : ?><br><?php echo esc_html( $location ); ?><?php endif; ?>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
        </div>
        <?php return ob_get_clean();
    }

    // ── layout: list-noimage ──────────────────────────────────────────────────
    private static function render_program_list_noimage( array $by_month ): string {
        ob_start(); ?>
        <div class="kss-program kss-program--noimage">
        <?php if ( empty( $by_month ) ) : ?>
            <p class="kss-no-events">Momentálne nie sú naplánované žiadne podujatia.</p>
        <?php endif; ?>
        <?php foreach ( $by_month as $month_key => $month_events ) :
            $month_label = ucfirst( date_i18n( 'F Y', strtotime( $month_key . '-01' ) ) ); ?>
            <div class="kss-program-month">
                <h3 class="kss-program-month-title"><?php echo esc_html( $month_label ); ?></h3>
                <div class="kss-program-list">
                <?php foreach ( $month_events as $ev ) :
                    $url      = self::get_event_url( $ev );
                    $location = $ev->venue_name ?: '';
                    $desc_raw = wp_strip_all_tags( $ev->description ?? '' );
                    $desc     = mb_strlen( $desc_raw ) > 130 ? mb_substr( $desc_raw, 0, 127 ) . '…' : $desc_raw;
                ?>
                    <a href="<?php echo esc_url( $url ); ?>" class="kss-program-item kss-program-item--noimage">
                        <div class="kss-program-item-date">
                            <span class="kss-program-item-day"><?php echo esc_html( date_i18n( 'j.', strtotime( $ev->date_start ) ) ); ?></span>
                            <span class="kss-program-item-month"><?php echo esc_html( date_i18n( 'M', strtotime( $ev->date_start ) ) ); ?></span>
                        </div>
                        <div class="kss-program-item-info">
                            <div class="kss-program-item-meta">
                                <?php
                                if ( $ev->time_start ) {
                                    echo esc_html( str_replace( ':', '.', substr( $ev->time_start, 0, 5 ) ) ) . ' h';
                                    if ( $location ) echo ' &bull; ' . esc_html( $location );
                                } elseif ( $location ) {
                                    echo esc_html( $location );
                                }
                                ?>
                            </div>
                            <div class="kss-program-item-title"><?php echo esc_html( $ev->title ); ?></div>
                            <?php if ( $desc ) { ?>
                                <div class="kss-program-item-desc"><?php echo esc_html( $desc ); ?></div>
                            <?php } ?>
                        </div>
                        <div class="kss-program-item-action">
                            <?php if ( $ev->is_online ) { ?>
                                <span class="kss-pill kss-pill-buy">kúpiť vstupenky</span>
                            <?php } elseif ( $ev->show_on_pos ) { ?>
                                <span class="kss-pill kss-pill-pos">kúpiť vstupenky</span>
                            <?php } else { ?>
                                <span class="kss-pill kss-pill-free">voľný vstup</span>
                            <?php } ?>
                        </div>
                    </a>
                <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <?php return ob_get_clean();
    }

    /** [kss_archiv category="slug"] */
    public static function shortcode_archiv( array $atts ): string {
        $atts = shortcode_atts( [ 'category' => '' ], $atts );

        global $wpdb;
        $ev    = $wpdb->prefix . 'kss_events';
        $years = $wpdb->get_col(
            "SELECT DISTINCT YEAR(date_start) AS yr FROM {$ev}
             WHERE status = 'active' AND date_start < CURDATE()
             ORDER BY yr DESC"
        );

        $current_year = isset( $_GET['kss_rok'] ) ? (int) $_GET['kss_rok'] : (int) ( $years[0] ?? date( 'Y' ) );

        $args = [ 'past' => true, 'year' => $current_year ];
        if ( $atts['category'] ) $args['category'] = $atts['category'];

        $events = self::query_events( $args );

        ob_start();
        ?>
        <div class="kss-archiv">
            <?php if ( count( $years ) > 1 ) : ?>
            <div class="kss-archiv-years">
                <?php foreach ( $years as $yr ) : ?>
                    <a href="<?php echo esc_url( add_query_arg( 'kss_rok', $yr ) ); ?>"
                       class="kss-archiv-year-btn<?php echo $yr == $current_year ? ' active' : ''; ?>">
                        <?php echo esc_html( $yr ); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="kss-program-list">
            <?php foreach ( $events as $ev ) :
                $url      = self::get_event_url( $ev );
                $cover    = $ev->cover_image_id ? wp_get_attachment_image_url( (int) $ev->cover_image_id, 'medium' ) : '';
                $location = $ev->location_text ?: ( $ev->venue_name ?: '' );
            ?>
                <div class="kss-program-item">
                    <?php if ( $cover ) : ?>
                        <a href="<?php echo esc_url( $url ); ?>" class="kss-program-item-img">
                            <img src="<?php echo esc_url( $cover ); ?>" alt="<?php echo esc_attr( $ev->title ); ?>" loading="lazy">
                        </a>
                    <?php endif; ?>
                    <div class="kss-program-item-body">
                        <div class="kss-program-item-date"><?php echo esc_html( date_i18n( 'j. F Y', strtotime( $ev->date_start ) ) ); ?></div>
                        <h4 class="kss-program-item-title">
                            <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $ev->title ); ?></a>
                        </h4>
                        <?php if ( $location ) : ?>
                            <p class="kss-program-item-venue"><?php echo esc_html( $location ); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if ( empty( $events ) ) : ?>
                <p class="kss-no-events">Žiadne podujatia v roku <?php echo esc_html( $current_year ); ?>.</p>
            <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** [kss_galeria] — past exhibitions with photo gallery */
    public static function shortcode_galeria( array $atts ): string {
        $events = self::query_events( [ 'past' => true, 'event_type' => 'vystava', 'has_gallery' => true ] );

        ob_start();
        ?>
        <div class="kss-galeria">
        <?php foreach ( $events as $ev ) :
            $url     = self::get_event_url( $ev );
            $post_id = (int) ( $ev->post_id ?? 0 );
            $gallery = $post_id ? get_post_meta( $post_id, '_kss_photo_gallery', true ) : '';
            $cover   = $ev->cover_image_id ? wp_get_attachment_image_url( (int) $ev->cover_image_id, 'medium' ) : '';
            $thumb   = '';
            if ( $gallery ) {
                $ids   = array_filter( array_map( 'intval', explode( ',', $gallery ) ) );
                $first = reset( $ids );
                $thumb = $first ? wp_get_attachment_image_url( $first, 'medium' ) : '';
            }
            $thumb = $thumb ?: $cover;
            if ( ! $thumb ) continue;

            $date_label = date_i18n( 'Y', strtotime( $ev->date_start ) );
            if ( $ev->date_end && $ev->date_end !== $ev->date_start ) {
                $date_label = date_i18n( 'j. n.', strtotime( $ev->date_start ) )
                            . ' – '
                            . date_i18n( 'j. n. Y', strtotime( $ev->date_end ) );
            }
        ?>
            <div class="kss-galeria-item">
                <a href="<?php echo esc_url( $url ); ?>">
                    <img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $ev->title ); ?>" loading="lazy">
                    <div class="kss-galeria-item-info">
                        <h4><?php echo esc_html( $ev->title ); ?></h4>
                        <span><?php echo esc_html( $date_label ); ?></span>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
        <?php if ( empty( $events ) ) : ?>
            <p class="kss-no-events">Žiadne výstavy s fotogalériu.</p>
        <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /** [kss_fotoreporty] — all past events with photo gallery */
    public static function shortcode_fotoreporty( array $atts ): string {
        $events = self::query_events( [ 'past' => true, 'has_gallery' => true ] );

        ob_start();
        ?>
        <div class="kss-fotoreporty kss-program-list">
        <?php foreach ( $events as $ev ) :
            $url     = self::get_event_url( $ev );
            $post_id = (int) ( $ev->post_id ?? 0 );
            $gallery = $post_id ? get_post_meta( $post_id, '_kss_photo_gallery', true ) : '';
            $cover   = $ev->cover_image_id ? wp_get_attachment_image_url( (int) $ev->cover_image_id, 'medium' ) : '';
            $thumb   = '';
            $count   = 0;
            if ( $gallery ) {
                $ids   = array_filter( array_map( 'intval', explode( ',', $gallery ) ) );
                $first = reset( $ids );
                $thumb = $first ? wp_get_attachment_image_url( $first, 'medium' ) : '';
                $count = count( $ids );
            }
            $thumb = $thumb ?: $cover;
        ?>
            <div class="kss-program-item">
                <?php if ( $thumb ) : ?>
                    <a href="<?php echo esc_url( $url ); ?>" class="kss-program-item-img">
                        <img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $ev->title ); ?>" loading="lazy">
                    </a>
                <?php endif; ?>
                <div class="kss-program-item-body">
                    <div class="kss-program-item-date"><?php echo esc_html( date_i18n( 'j. F Y', strtotime( $ev->date_start ) ) ); ?></div>
                    <h4 class="kss-program-item-title">
                        <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $ev->title ); ?></a>
                    </h4>
                    <?php if ( $count ) : ?>
                        <p class="kss-program-item-venue"><?php echo esc_html( $count ); ?> fotografií</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ( empty( $events ) ) : ?>
            <p class="kss-no-events">Žiadne fotoreporty.</p>
        <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
