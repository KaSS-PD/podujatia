<?php defined( 'ABSPATH' ) || exit;
/** @var object $event, array $prices, array $discounts */
$cover_url = $event->cover_image_id ? wp_get_attachment_image_url( (int)$event->cover_image_id, 'large' ) : '';
?>
<div class="kss-event-detail" id="kss-event-detail" data-event-id="<?php echo (int)$event->id; ?>">

    <?php if ( $cover_url ) : ?>
        <img class="kss-event-detail-cover" src="<?php echo esc_url( $cover_url ); ?>" alt="<?php echo esc_attr( $event->title ); ?>">
    <?php endif; ?>

    <h2 class="kss-event-detail-title"><?php echo esc_html( $event->title ); ?></h2>
    <p class="kss-event-detail-meta">
        <?php echo esc_html( date_i18n( 'd. F Y, H:i', strtotime( $event->date_start . ' ' . $event->time_start ) ) ); ?>
        &nbsp;·&nbsp;
        <?php echo esc_html( $event->venue_name . ' / ' . $event->hall_name ); ?>
    </p>

    <?php if ( $event->description ) : ?>
        <div class="kss-event-description"><?php echo wp_kses_post( $event->description ); ?></div>
    <?php endif; ?>

    <hr>

    <?php if ( $event->is_unnumbered ) : ?>
        <!-- Unnumbered: quantity selector -->
        <div class="kss-buy-unnumbered">
            <h3><?php esc_html_e( 'Vybrať vstupenky', KSS_TEXT_DOMAIN ); ?></h3>
            <table class="kss-public-prices">
                <thead><tr>
                    <th><?php esc_html_e( 'Kategória', KSS_TEXT_DOMAIN ); ?></th>
                    <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                    <th><?php esc_html_e( 'Počet', KSS_TEXT_DOMAIN ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $prices as $p ) : ?>
                    <tr class="kss-pub-price-row" data-tier="<?php echo (int)$p->tier; ?>" data-price="<?php echo esc_attr( $p->price ); ?>">
                        <td><?php echo esc_html( $p->name ); ?></td>
                        <td><?php echo esc_html( number_format( $p->price, 2, ',', ' ' ) . ' €' ); ?></td>
                        <td><input type="number" class="kss-qty-input" value="0" min="0" max="20" style="width:60px"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else : ?>
        <!-- Numbered: seat map -->
        <div class="kss-buy-numbered">
            <h3><?php esc_html_e( 'Vyberte miesta', KSS_TEXT_DOMAIN ); ?></h3>
            <div class="kss-pub-map-wrap">
                <div class="kss-stage-bar"><?php esc_html_e( 'JAVISKO', KSS_TEXT_DOMAIN ); ?></div>
                <svg id="kss-pub-seat-map" xmlns="http://www.w3.org/2000/svg"
                     width="640" height="520" style="display:block;border:1px solid #ddd;max-width:100%">
                    <defs>
                        <pattern id="grid" width="25" height="25" patternUnits="userSpaceOnUse">
                            <path d="M 25 0 L 0 0 0 25" fill="none" stroke="#f0f0f0" stroke-width="0.5"/>
                        </pattern>
                    </defs>
                    <rect width="100%" height="100%" fill="url(#grid)"/>
                    <g id="kss-pub-seats-layer"></g>
                </svg>
                <div class="kss-pub-map-legend">
                    <span class="kss-legend-item" style="background:#e8f5e9">Voľné</span>
                    <span class="kss-legend-item" style="background:#1565c0;color:#fff">Vybraté</span>
                    <span class="kss-legend-item" style="background:#bdbdbd">Obsadené</span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Cart panel -->
    <div class="kss-pub-cart" id="kss-pub-cart" style="display:none">
        <h3><?php esc_html_e( 'Váš výber', KSS_TEXT_DOMAIN ); ?></h3>
        <table class="kss-cart-table">
            <thead><tr>
                <th><?php esc_html_e( 'Miesto', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Kategória', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                <?php if ( ! empty( $discounts ) ) : ?>
                    <th><?php esc_html_e( 'Zľava', KSS_TEXT_DOMAIN ); ?></th>
                <?php endif; ?>
                <th></th>
            </tr></thead>
            <tbody id="kss-pub-cart-items"></tbody>
            <tfoot>
                <tr><td colspan="5" class="kss-cart-total">
                    <?php esc_html_e( 'Spolu:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-pub-total">0,00 €</strong>
                </td></tr>
            </tfoot>
        </table>

        <?php if ( ! empty( $discounts ) ) : ?>
            <div class="kss-pub-discount">
                <label><?php esc_html_e( 'Zľava:', KSS_TEXT_DOMAIN ); ?>
                    <select id="kss-pub-discount-sel">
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
            </div>
        <?php endif; ?>

        <button type="button" class="kss-btn kss-btn-primary" id="kss-pub-checkout"><?php esc_html_e( 'Pokračovať k platbe', KSS_TEXT_DOMAIN ); ?></button>
    </div>

</div>

<script>
var KSS_EventData = {
    event_id:     <?php echo (int)$event->id; ?>,
    is_unnum:     <?php echo $event->is_unnumbered ? 'true' : 'false'; ?>,
    prices:       <?php echo wp_json_encode( array_values( $prices ) ); ?>,
    discounts:    <?php echo wp_json_encode( array_values( array_map( function($d) { return (array)$d; }, $discounts ) ) ); ?>,
    page_url:     '<?php echo esc_js( get_permalink() ); ?>'
};
</script>
