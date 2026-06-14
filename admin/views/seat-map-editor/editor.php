<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap kss-seat-map-editor">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Editor mapy miest', KSS_TEXT_DOMAIN ); ?></h1>

    <?php if ( isset( $_GET['kss_saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Mapa miest uložená.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>
    <?php if ( $hall && empty( $seats ) ) : ?>
        <div class="notice notice-warning" style="display:flex;align-items:center;gap:16px;padding:12px 16px">
            <span><?php printf( esc_html__( 'Sála „%s" nemá žiadne sedadlá.', KSS_TEXT_DOMAIN ), esc_html( $hall->name ) ); ?>
            <?php
            $name = mb_strtolower( $hall->name );
            $is_dk = str_contains( $name, 'hlavná' ) || str_contains( $name, 'balkón' ) || str_contains( $name, 'hlavna' ) || str_contains( $name, 'balkon' );
            if ( $is_dk ) :
            ?>
            <?php esc_html_e( 'Kliknite na tlačidlo na automatické naplnenie sedadiel podľa štandardného rozloženia Domu kultúry.', KSS_TEXT_DOMAIN ); ?>
            </span>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="flex-shrink:0">
                <?php wp_nonce_field( 'kss_seed_hall' ); ?>
                <input type="hidden" name="action"  value="kss_seed_hall">
                <input type="hidden" name="hall_id" value="<?php echo (int)$hall->id; ?>">
                <button type="submit" class="button button-primary"><?php esc_html_e( '⟳ Naplniť sedadlá', KSS_TEXT_DOMAIN ); ?></button>
            </form>
            <?php else : ?>
            <?php esc_html_e( 'Pridajte sedadlá manuálne alebo importujte CSV súbor.', KSS_TEXT_DOMAIN ); ?>
            </span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ( isset( $_GET['kss_error'] ) ) : ?>
        <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Chyba pri importe CSV.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>

    <!-- Hall selector (two-step: venue → hall) -->
    <div class="kss-editor-header" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <label><strong><?php esc_html_e( 'Priestor:', KSS_TEXT_DOMAIN ); ?></strong>
            <select id="kss-venue-switcher" style="margin-left:6px">
                <option value=""><?php esc_html_e( '– Vybrať priestor –', KSS_TEXT_DOMAIN ); ?></option>
                <?php foreach ( $venues as $v ) : ?>
                    <option value="<?php echo (int)$v->id; ?>" <?php selected( $current_venue_id, (int)$v->id ); ?>>
                        <?php echo esc_html( $v->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label id="kss-hall-label" style="<?php echo $current_venue_id ? '' : 'display:none'; ?>">
            <strong><?php esc_html_e( 'Sála:', KSS_TEXT_DOMAIN ); ?></strong>
            <select id="kss-hall-switcher" style="margin-left:6px">
                <option value=""><?php esc_html_e( '– Vybrať sálu –', KSS_TEXT_DOMAIN ); ?></option>
                <?php foreach ( $halls as $h ) : ?>
                    <option value="<?php echo (int)$h->id; ?>" <?php selected( $hall ? (int)$hall->id : 0, (int)$h->id ); ?>>
                        <?php echo esc_html( $h->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <a id="kss-goto-hall" class="button" href="#" style="display:none"><?php esc_html_e( 'Otvoriť', KSS_TEXT_DOMAIN ); ?></a>
    </div>

    <?php if ( $hall ) : ?>
    <div class="kss-editor-layout">

        <!-- Canvas area -->
        <div class="kss-editor-canvas-wrap">
            <div class="kss-canvas-toolbar">
                <button type="button" class="button" id="kss-tool-add"    title="<?php esc_attr_e( 'Pridať miesto', KSS_TEXT_DOMAIN ); ?>">&#x2795; <?php esc_html_e( 'Pridať', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-tool-add-element" title="<?php esc_attr_e( 'Pridať obdĺžnik / popisok', KSS_TEXT_DOMAIN ); ?>">&#x25AD; <?php esc_html_e( 'Prvok', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-tool-duplicate" title="<?php esc_attr_e( 'Duplikovať vybraté', KSS_TEXT_DOMAIN ); ?>">&#x2398; <?php esc_html_e( 'Duplikovať', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-tool-delete" title="<?php esc_attr_e( 'Vymazať vybraté', KSS_TEXT_DOMAIN ); ?>">&#x1F5D1; <?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-undo"        title="Undo">&#x21B6; <?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-redo"        title="Redo">&#x21B7; <?php esc_html_e( 'Vpred', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-grid-half" title="<?php esc_attr_e( 'Pol mriežky (12.5 px)', KSS_TEXT_DOMAIN ); ?>">½ mriežky</button>
                <span class="kss-separator">|</span>
                <button type="button" class="button" id="kss-zoom-in">+</button>
                <button type="button" class="button" id="kss-zoom-out">&minus;</button>
                <button type="button" class="button" id="kss-zoom-fit"><?php esc_html_e( 'Fit', KSS_TEXT_DOMAIN ); ?></button>
                <span class="kss-separator">|</span>
                <a id="kss-export-csv" class="button" href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=kss_export_seats_csv&hall_id=' . $hall->id . '&nonce=' . wp_create_nonce( 'kss_editor' ) ) ); ?>"><?php esc_html_e( '&#x2193; Exportovať CSV', KSS_TEXT_DOMAIN ); ?></a>
                <span class="kss-canvas-info" id="kss-seat-count">0 miest</span>
            </div>

            <!-- The SVG canvas (stage bar is drawn by KSSSeatRenderer) -->
            <div id="kss-canvas-container">
                <svg id="kss-seat-canvas" xmlns="http://www.w3.org/2000/svg"
                     width="700" height="600" style="display:block;cursor:default">
                    <defs>
                        <pattern id="grid" width="25" height="25" patternUnits="userSpaceOnUse">
                            <path d="M 25 0 L 0 0 0 25" fill="none" stroke="#e0e0e0" stroke-width="0.5"/>
                        </pattern>
                    </defs>
                    <rect width="100%" height="100%" fill="url(#grid)"/>
                    <g id="kss-elements-layer"></g>
                    <g id="kss-seats-layer"></g>
                    <g id="kss-selection-rect-layer"></g>
                </svg>
            </div>

            <!-- CSV import form -->
            <div class="kss-csv-import">
                <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'kss_import_seats_csv' ); ?>
                    <input type="hidden" name="action"  value="kss_import_seats_csv">
                    <input type="hidden" name="hall_id" value="<?php echo (int)$hall->id; ?>">
                    <label><?php esc_html_e( 'Importovať CSV:', KSS_TEXT_DOMAIN ); ?> <input type="file" name="csv_file" accept=".csv"></label>
                    <button type="submit" class="button"><?php esc_html_e( 'Importovať', KSS_TEXT_DOMAIN ); ?></button>
                    <span class="description"><?php esc_html_e( 'Nahradí existujúcu mapu miest pre túto sálu.', KSS_TEXT_DOMAIN ); ?></span>
                </form>
            </div>
        </div>

        <!-- Right: properties panel + sections -->
        <div class="kss-editor-sidebar">

            <!-- Seat properties panel (shown when a seat is selected) -->
            <div class="kss-card" id="kss-props-panel" style="display:none">
                <h3><?php esc_html_e( 'Vlastnosti miesta', KSS_TEXT_DOMAIN ); ?></h3>
                <table class="form-table kss-props-table">
                    <tr>
                        <th><?php esc_html_e( 'Sekcia', KSS_TEXT_DOMAIN ); ?></th>
                        <td>
                            <select id="prop-section">
                                <option value="PRÍZEMIE">PRÍZEMIE</option>
                                <option value="NULTÝ RAD">NULTÝ RAD</option>
                                <option value="PRÍSTAVKY">PRÍSTAVKY</option>
                                <option value="BALKÓN STRED">BALKÓN STRED</option>
                                <option value="BALKÓN ĽAVÝ BOK">BALKÓN ĽAVÝ BOK</option>
                                <option value="BALKÓN PRAVÝ BOK">BALKÓN PRAVÝ BOK</option>
                                <option value="PARKET">PARKET</option>
                                <option value="">– iná –</option>
                            </select>
                            <input type="text" id="prop-section-custom" placeholder="<?php esc_attr_e( 'Vlastná sekcia', KSS_TEXT_DOMAIN ); ?>" style="display:none;margin-top:4px">
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Rad', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="text" id="prop-row-label" class="small-text" placeholder="I."></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Poradie radu', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="prop-row-order" class="small-text" min="0"></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Č. miesta', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="prop-seat-number" class="small-text" min="1"></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Strana', KSS_TEXT_DOMAIN ); ?></th>
                        <td>
                            <select id="prop-seat-side">
                                <option value="P">P – pravá</option>
                                <option value="Ľ">Ľ – ľavá</option>
                                <option value="C">C – stred / kino</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Označenie', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="text" id="prop-seat-label" class="small-text" placeholder="1P"></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Úroveň', KSS_TEXT_DOMAIN ); ?></th>
                        <td>
                            <select id="prop-level">
                                <option value="ground">Prízemie</option>
                                <option value="balcony">Balkón</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Vchod', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="text" id="prop-entrance" class="regular-text" placeholder="Hlavný vchod"></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Cenová úroveň', KSS_TEXT_DOMAIN ); ?></th>
                        <td>
                            <select id="prop-price-tier">
                                <?php for ( $t = 1; $t <= 4; $t++ ) : ?>
                                    <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                                <?php endfor; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Viditeľné online', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="checkbox" id="prop-visible-online" checked></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Rotácia (°)', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="prop-rotation" class="small-text" value="0" min="-180" max="180"></td>
                    </tr>
                </table>
                <button type="button" class="button button-primary" id="kss-apply-props"><?php esc_html_e( 'Použiť', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-props-close"><?php esc_html_e( 'Zavrieť', KSS_TEXT_DOMAIN ); ?></button>
            </div>

            <!-- Element properties panel -->
            <div class="kss-card" id="kss-elem-panel" style="display:none">
                <h3><?php esc_html_e( 'Vlastnosti prvku', KSS_TEXT_DOMAIN ); ?></h3>
                <table class="form-table kss-props-table">
                    <tr><th><?php esc_html_e( 'Text', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="text" id="elem-text" class="regular-text" placeholder="JAVISKO"></td></tr>
                    <tr><th><?php esc_html_e( 'Šírka (px)', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="elem-width" class="small-text" value="120" min="10"></td></tr>
                    <tr><th><?php esc_html_e( 'Výška (px)', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="elem-height" class="small-text" value="28" min="10"></td></tr>
                    <tr><th><?php esc_html_e( 'Farba pozadia', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="color" id="elem-fill" value="#37474f"></td></tr>
                    <tr><th><?php esc_html_e( 'Farba textu', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="color" id="elem-text-color" value="#ffffff"></td></tr>
                    <tr><th><?php esc_html_e( 'Veľkosť písma', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="elem-font-size" class="small-text" value="11" min="6" max="48"></td></tr>
                    <tr><th><?php esc_html_e( 'Zaoblenie (px)', KSS_TEXT_DOMAIN ); ?></th>
                        <td><input type="number" id="elem-radius" class="small-text" value="4" min="0" max="50"></td></tr>
                </table>
                <button type="button" class="button button-primary" id="kss-apply-elem"><?php esc_html_e( 'Použiť', KSS_TEXT_DOMAIN ); ?></button>
                <button type="button" class="button" id="kss-elem-close"><?php esc_html_e( 'Zavrieť', KSS_TEXT_DOMAIN ); ?></button>
            </div>

            <!-- Sections panel -->
            <div class="kss-card" id="kss-sections-panel">
                <h3><?php esc_html_e( 'Sekcie', KSS_TEXT_DOMAIN ); ?></h3>
                <div id="kss-sections-list"></div>
            </div>

            <!-- Save form -->
            <div class="kss-card">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="kss-save-layout-form">
                    <?php wp_nonce_field( 'kss_save_seat_layout' ); ?>
                    <input type="hidden" name="action"   value="kss_save_seat_layout">
                    <input type="hidden" name="hall_id"  value="<?php echo (int)$hall->id; ?>">
                    <input type="hidden" name="seats_json"    id="kss-seats-json"    value="[]">
                    <input type="hidden" name="elements_json" id="kss-elements-json" value="[]">
                    <button type="submit" class="button button-primary button-large" id="kss-save-layout"><?php esc_html_e( 'Uložiť mapu miest', KSS_TEXT_DOMAIN ); ?></button>
                </form>
            </div>

        </div><!-- .kss-editor-sidebar -->
    </div><!-- .kss-editor-layout -->

    <script>
    var KSS_EditorData = {
        hall_id:  <?php echo (int)$hall->id; ?>,
        seats:    <?php echo wp_json_encode( array_values( $seats ) ); ?>,
        elements: <?php echo wp_json_encode( get_option( 'kss_hall_elements_' . (int)$hall->id, [] ) ); ?>,
        nonce:    '<?php echo wp_create_nonce( 'kss_editor' ); ?>',
        ajaxurl:  '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>'
    };
    </script>
    <?php else : ?>
    <p class="description"><?php esc_html_e( 'Vyberte priestor a sálu pre otvorenie editora.', KSS_TEXT_DOMAIN ); ?></p>
    <?php endif; ?>
    <script>
    (function(){
        var ajaxUrl  = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
        var nonce    = '<?php echo esc_js( wp_create_nonce( 'kss_admin' ) ); ?>';
        var baseUrl  = '<?php echo esc_js( admin_url( 'admin.php?page=kss-seat-map-editor&hall_id=' ) ); ?>';

        var venueSel = document.getElementById('kss-venue-switcher');
        var hallWrap = document.getElementById('kss-hall-label');
        var hallSel  = document.getElementById('kss-hall-switcher');
        var gotoBtn  = document.getElementById('kss-goto-hall');

        function syncGoto() {
            var id = hallSel ? hallSel.value : '';
            if ( id ) {
                gotoBtn.href = baseUrl + id;
                gotoBtn.style.display = 'inline-block';
            } else {
                gotoBtn.style.display = 'none';
            }
        }

        if ( venueSel ) {
            venueSel.addEventListener('change', function(){
                var venueId = this.value;
                hallWrap.style.display = 'none';
                gotoBtn.style.display  = 'none';
                hallSel.innerHTML      = '<option value=""><?php echo esc_js( __( '– Vybrať sálu –', KSS_TEXT_DOMAIN ) ); ?></option>';
                if ( ! venueId ) return;

                fetch( ajaxUrl + '?action=kss_get_halls&venue_id=' + venueId + '&nonce=' + nonce )
                    .then(function(r){ return r.json(); })
                    .then(function(resp){
                        if ( resp.success && resp.data.length ) {
                            resp.data.forEach(function(h){
                                var opt = document.createElement('option');
                                opt.value       = h.id;
                                opt.textContent = h.name;
                                hallSel.appendChild(opt);
                            });
                            hallWrap.style.display = '';
                        }
                    });
            });
        }

        if ( hallSel ) {
            hallSel.addEventListener('change', syncGoto);
            syncGoto();
        }
    })();
    </script>
</div>
