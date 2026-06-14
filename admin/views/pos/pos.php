<?php defined( 'ABSPATH' ) || exit; ?>
<div class="kss-pos-wrap" id="kss-pos-app">

    <!-- Top bar: event selector -->
    <div class="kss-pos-topbar">
        <div class="kss-pos-logo">KSS Pokladňa</div>
        <div class="kss-pos-event-select">
            <label><?php esc_html_e( 'Podujatie:', KSS_TEXT_DOMAIN ); ?>
                <select id="kss-pos-event-switcher">
                    <option value=""><?php esc_html_e( '– Vybrať podujatie –', KSS_TEXT_DOMAIN ); ?></option>
                    <?php foreach ( $events as $ev ) : ?>
                        <option value="<?php echo (int)$ev->id; ?>" <?php selected( $event ? $event->id : 0, $ev->id ); ?>>
                            <?php echo esc_html( $ev->title . ' — ' . date_i18n( 'd.m.Y H:i', strtotime( $ev->date_start . ' ' . $ev->time_start ) ) ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="kss-pos-cashier"><?php echo esc_html( wp_get_current_user()->display_name ); ?></div>
    </div>

    <div class="kss-pos-main">

        <!-- Left: seat map or unnumbered quantity selector -->
        <div class="kss-pos-left" id="kss-pos-left">
            <?php if ( $event ) : ?>
                <?php if ( $event->is_unnumbered ) : ?>
                    <!-- Unnumbered event: quantity selector -->
                    <div class="kss-unnumbered-selector" id="kss-unnumbered-panel">
                        <h3><?php echo esc_html( $event->title ); ?></h3>
                        <table class="kss-unnumbered-table">
                            <thead><tr>
                                <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                                <th><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></th>
                                <th><?php esc_html_e( 'Počet', KSS_TEXT_DOMAIN ); ?></th>
                                <th></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ( $prices as $p ) : ?>
                                <tr class="kss-price-row" data-tier="<?php echo (int)$p->tier; ?>" data-price="<?php echo esc_attr( $p->price ); ?>">
                                    <td><?php echo esc_html( number_format( $p->price, 2, ',', ' ' ) . ' €' ); ?></td>
                                    <td><?php echo esc_html( $p->name ); ?></td>
                                    <td>
                                        <input type="number" class="kss-qty-input small-text" value="0" min="0" max="200">
                                    </td>
                                    <td>
                                        <button type="button" class="button kss-add-qty">+</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <!-- Numbered event: SVG seat map -->
                    <div class="kss-pos-map-wrap">
                        <div class="kss-stage-bar"><?php esc_html_e( 'JAVISKO', KSS_TEXT_DOMAIN ); ?></div>
                        <svg id="kss-pos-seat-map" xmlns="http://www.w3.org/2000/svg"
                             width="640" height="520" style="display:block;border:1px solid #ddd">
                            <defs>
                                <pattern id="grid" width="25" height="25" patternUnits="userSpaceOnUse">
                                    <path d="M 25 0 L 0 0 0 25" fill="none" stroke="#f0f0f0" stroke-width="0.5"/>
                                </pattern>
                            </defs>
                            <rect width="100%" height="100%" fill="url(#grid)"/>
                            <g id="kss-pos-elements-layer"></g>
                            <g id="kss-pos-seats-layer"></g>
                        </svg>
                        <div class="kss-pos-map-legend">
                            <span class="kss-legend-item" style="background:#e8f5e9">Voľné</span>
                            <span class="kss-legend-item" style="background:#ff9800;color:#fff">Vybraté</span>
                            <span class="kss-legend-item" style="background:#fff176;border:2px solid #f9a825">Rezervované</span>
                            <span class="kss-legend-item" style="background:#b71c1c;color:#fff">Predané</span>
                            <span class="kss-legend-item" style="background:#bdbdbd">Blokované</span>
                        </div>
                    </div>
                <?php endif; ?>
            <?php else : ?>
                <div class="kss-pos-placeholder">
                    <p><?php esc_html_e( 'Vyberte podujatie zo zoznamu vyššie.', KSS_TEXT_DOMAIN ); ?></p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right: shopping cart panel -->
        <div class="kss-pos-right">
            <div class="kss-pos-cart-header"><?php esc_html_e( 'Nákupný košík', KSS_TEXT_DOMAIN ); ?></div>

            <div class="kss-pos-cart" id="kss-pos-cart">
                <table id="kss-cart-table" class="kss-cart-table">
                    <thead><tr>
                        <th><?php esc_html_e( 'Miesto', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Zľava', KSS_TEXT_DOMAIN ); ?></th>
                        <th></th>
                    </tr></thead>
                    <tbody id="kss-cart-items"></tbody>
                    <tfoot>
                        <tr><td colspan="4" class="kss-cart-total">
                            <?php esc_html_e( 'Spolu:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-cart-total-val">0,00 €</strong>
                        </td></tr>
                    </tfoot>
                </table>
            </div>

            <!-- Discount selector -->
            <div class="kss-pos-discount-bar" id="kss-discount-bar" style="display:none">
                <label><?php esc_html_e( 'Zľava na vybrané:', KSS_TEXT_DOMAIN ); ?>
                    <select id="kss-discount-select">
                        <option value=""><?php esc_html_e( '– bez zľavy –', KSS_TEXT_DOMAIN ); ?></option>
                        <?php foreach ( $discounts as $d ) : ?>
                            <option value="<?php echo (int)$d->id; ?>"
                                    data-type="<?php echo esc_attr( $d->type ); ?>"
                                    data-value="<?php echo esc_attr( $d->value ); ?>">
                                <?php echo esc_html( $d->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="button" id="kss-apply-discount"><?php esc_html_e( 'Použiť', KSS_TEXT_DOMAIN ); ?></button>
            </div>

            <!-- Customer info -->
            <div class="kss-pos-customer">
                <input type="text" id="kss-customer-name"  placeholder="<?php esc_attr_e( 'Meno a priezvisko', KSS_TEXT_DOMAIN ); ?>" class="regular-text">
                <input type="text" id="kss-customer-phone" placeholder="<?php esc_attr_e( 'Telefón', KSS_TEXT_DOMAIN ); ?>" class="regular-text" style="margin-top:4px">
            </div>

            <!-- Action buttons -->
            <div class="kss-pos-actions">
                <div class="kss-pos-payment-btns">
                    <button type="button" class="button kss-btn-payment kss-btn-cash" id="kss-btn-cash">
                        <?php esc_html_e( 'HOTOVÉ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="button kss-btn-payment kss-btn-card" id="kss-btn-card">
                        <?php esc_html_e( 'KARTOU', KSS_TEXT_DOMAIN ); ?>
                    </button>
                </div>
                <div class="kss-pos-action-btns">
                    <button type="button" class="button button-primary kss-btn-sell" id="kss-btn-sell" disabled>
                        <?php esc_html_e( 'PREDAŤ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="button kss-btn-discount" id="kss-btn-slevy" disabled>
                        <?php esc_html_e( 'ZĽAVY', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="button kss-btn-reserve" id="kss-btn-reserve" disabled>
                        <?php esc_html_e( 'REZERVOVAŤ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="button kss-btn-storno" id="kss-btn-storno">
                        <?php esc_html_e( 'STORNO', KSS_TEXT_DOMAIN ); ?>
                    </button>
                </div>
            </div>

            <!-- Status bar -->
            <div class="kss-pos-statusbar">
                <span><?php esc_html_e( 'Voľné:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-free">–</strong></span>
                <span><?php esc_html_e( 'Rezerv.:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-reserved">–</strong></span>
                <span><?php esc_html_e( 'Vybraté:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-selected">0</strong></span>
                <span><?php esc_html_e( 'Predané:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-sold">–</strong></span>
            </div>
        </div><!-- .kss-pos-right -->

    </div><!-- .kss-pos-main -->

    <!-- Modal / overlay for print confirmation -->
    <div id="kss-print-modal" class="kss-modal" style="display:none">
        <div class="kss-modal-box">
            <h3><?php esc_html_e( 'Vstupenky predané!', KSS_TEXT_DOMAIN ); ?></h3>
            <p id="kss-print-info"></p>
            <a id="kss-print-link" href="#" target="_blank" class="button button-primary"><?php esc_html_e( 'Tlačiť vstupenky (PDF)', KSS_TEXT_DOMAIN ); ?></a>
            <button type="button" class="button" id="kss-print-close"><?php esc_html_e( 'Zavrieť', KSS_TEXT_DOMAIN ); ?></button>
        </div>
    </div>
</div>

<script>
var KSS_POS_Data = {
    event_id:    <?php echo $event ? (int)$event->id : 0; ?>,
    is_unnum:    <?php echo $event && $event->is_unnumbered ? 'true' : 'false'; ?>,
    prices:      <?php echo wp_json_encode( array_values( $prices ) ); ?>,
    discounts:   <?php echo wp_json_encode( array_values( array_map( function($d) { return (array)$d; }, $discounts ) ) ); ?>,
    nonce:       '<?php echo wp_create_nonce( 'kss_pos' ); ?>',
    ajax_url:    '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',
    event_url:   '<?php echo esc_js( admin_url( 'admin.php?page=kss-pos&event_id=' ) ); ?>'
};
</script>
